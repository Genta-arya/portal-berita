<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\ArticleComment;
use App\Models\Category;
use App\Models\Reader;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ClerkReaderCommentsTest extends TestCase
{
    use RefreshDatabase;

    private function createPublishedArticle(): Article
    {
        $author = User::create([
            'name' => 'Editor',
            'email' => 'editor@example.test',
            'password' => 'secret123',
            'role' => 'editor',
            'active' => true,
        ]);
        $category = Category::create(['name' => 'Daerah', 'slug' => 'daerah', 'active' => true]);

        $article = new Article([
            'title' => 'Berita Uji Komentar Clerk',
            'slug' => 'berita-uji-komentar-clerk',
            'summary' => 'Ringkasan berita.',
            'body' => '<p>Isi berita uji coba.</p>',
            'category_id' => $category->id,
        ]);
        $article->author_id = $author->id;
        $article->status = 'published';
        $article->published_at = now()->subMinute();
        $article->save();

        return $article;
    }

    private function b64Url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    public function test_guest_cannot_post_comment(): void
    {
        $article = $this->createPublishedArticle();
        $hash = Article::hashId($article->id);

        $this->postJson("/berita/{$hash}/comments", ['body' => 'Halo!'])
            ->assertStatus(401);
    }

    public function test_clerk_rs256_session_sync_and_comment_lifecycle(): void
    {
        $article = $this->createPublishedArticle();
        $hash = Article::hashId($article->id);

        $host = 'test-clerk.clerk.accounts.dev';
        $pk = 'pk_test_'.$this->b64Url($host.'$');
        config([
            'services.clerk.publishable_key' => $pk,
            'services.clerk.secret_key' => 'sk_test_dummy_secret',
            'services.clerk.frontend_api' => null,
        ]);

        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $details = openssl_pkey_get_details($key);
        $kid = 'kid_test_1';

        $header = $this->b64Url(json_encode(['alg' => 'RS256', 'typ' => 'JWT', 'kid' => $kid]));
        $claims = $this->b64Url(json_encode([
            'sub' => 'user_clerk_123',
            'iss' => "https://{$host}",
            'nbf' => time() - 10,
            'exp' => time() + 300,
        ]));
        openssl_sign("{$header}.{$claims}", $sig, $key, OPENSSL_ALGO_SHA256);
        $jwt = "{$header}.{$claims}.".$this->b64Url($sig);

        Http::fake([
            "https://{$host}/.well-known/jwks.json" => Http::response([
                'keys' => [[
                    'kty' => 'RSA',
                    'kid' => $kid,
                    'n' => $this->b64Url($details['rsa']['n']),
                    'e' => $this->b64Url($details['rsa']['e']),
                ]],
            ]),
            'https://api.clerk.com/v1/users/user_clerk_123' => Http::response([
                'id' => 'user_clerk_123',
                'first_name' => 'Genta',
                'last_name' => 'Pembaca',
                'image_url' => 'https://img.clerk.com/avatar.png',
                'primary_email_address_id' => 'idn_1',
                'email_addresses' => [
                    ['id' => 'idn_1', 'email_address' => 'genta@example.com'],
                ],
            ]),
        ]);

        $this->postJson('/auth/clerk/session', ['token' => 'invalid.jwt.token'])
            ->assertStatus(401);

        $this->postJson('/auth/clerk/session', ['token' => $jwt])
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('reader.name', 'Genta Pembaca');

        $this->assertDatabaseHas('readers', [
            'clerk_user_id' => 'user_clerk_123',
            'email' => 'genta@example.com',
        ]);

        // Reject XSS / malware injection payload
        $this->postJson("/berita/{$hash}/comments", [
            'body' => 'Mantap! <script>alert(1)</script>',
        ])->assertStatus(422);

        // Post valid top-level comment (starts as pending until admin approves)
        $res = $this->postJson("/berita/{$hash}/comments", [
            'body' => 'Berita sangat informatif.',
        ])->assertStatus(201)
            ->assertJsonPath('pending', true)
            ->assertJsonPath('comments_count', 0);

        $parentId = $res->json('comment.id');

        // Pending comment is not visible publicly yet
        $this->get("/berita/{$article->slug}")
            ->assertOk()
            ->assertDontSee('Berita sangat informatif.');

        // Approve comment as admin
        \App\Models\ArticleComment::whereKey($parentId)->update(['status' => 'visible']);

        // Post reply (also starts as pending)
        $replyRes = $this->postJson("/berita/{$hash}/comments", [
            'body' => 'Setuju banget',
            'parent_id' => $parentId,
        ])->assertStatus(201)->assertJsonPath('pending', true);

        \App\Models\ArticleComment::whereKey($replyRes->json('comment.id'))->update(['status' => 'visible']);

        // Article page shows approved reader and comment body
        $this->get("/berita/{$article->slug}")
            ->assertOk()
            ->assertSee('Genta Pembaca')
            ->assertSee('Berita sangat informatif.')
            ->assertSee('Setuju banget');

        // Another reader cannot delete
        $other = Reader::create(['clerk_user_id' => 'user_other', 'name' => 'Lain']);
        $this->withSession(['reader_id' => $other->id])
            ->deleteJson("/berita/{$hash}/comments/{$parentId}")
            ->assertStatus(403);

        // Owner can delete (cascades reply)
        $owner = Reader::where('clerk_user_id', 'user_clerk_123')->firstOrFail();
        $this->withSession(['reader_id' => $owner->id])
            ->deleteJson("/berita/{$hash}/comments/{$parentId}")
            ->assertStatus(200)
            ->assertJsonPath('comments_count', 0);

        $this->assertSame(0, ArticleComment::count());

        // Logout clears reader session
        $this->postJson('/auth/clerk/logout')->assertOk();
        $this->getJson('/auth/clerk/me')->assertOk()->assertJsonPath('reader', null);
    }
}
