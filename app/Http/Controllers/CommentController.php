<?php

namespace App\Http\Controllers;

use App\Models\Article;
use App\Models\ArticleComment;
use App\Models\Reader;
use Illuminate\Http\Request;

class CommentController extends Controller
{
    public function store(Request $request, string $id)
    {
        $readerId = $request->session()->get('reader_id');
        $reader = $readerId ? Reader::find($readerId) : null;

        if (! $reader) {
            return response()->json(['error' => 'Silakan masuk terlebih dahulu untuk berkomentar.'], 401);
        }
        if ($reader->is_banned) {
            return response()->json(['error' => 'Akun pembaca ini sedang dibatasi.'], 403);
        }

        $realId = Article::decodeHash($id);
        if (! $realId) {
            return response()->json(['error' => 'Artikel tidak ditemukan.'], 404);
        }
        $article = Article::published()->findOrFail($realId);

        $data = $request->validate([
            'body' => ['required', 'string', 'min:2', 'max:1500'],
            'parent_id' => ['nullable', 'integer'],
        ]);

        $rawBody = trim($data['body']);
        if (preg_match('/(<\s*script|<\s*iframe|<\s*object|<\s*embed|<\s*svg|javascript\s*:|vbscript\s*:|data\s*:\s*text\/html|on[a-z]+\s*=|<\?php)/i', $rawBody)) {
            return response()->json(['error' => 'Komentar mengandung karakter atau kode yang tidak diizinkan.'], 422);
        }

        $body = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', strip_tags($rawBody));
        $body = trim((string) $body);
        if (mb_strlen($body) < 2) {
            return response()->json(['error' => 'Komentar tidak valid atau terlalu pendek.'], 422);
        }

        $parentId = null;
        if (! empty($data['parent_id'])) {
            $parent = ArticleComment::visible()
                ->where('id', (int) $data['parent_id'])
                ->where('article_id', $article->id)
                ->whereNull('parent_id')
                ->first();
            if (! $parent) {
                return response()->json(['error' => 'Komentar induk tidak ditemukan.'], 422);
            }
            $parentId = $parent->id;
        }

        $comment = ArticleComment::create([
            'article_id' => $article->id,
            'reader_id' => $reader->id,
            'parent_id' => $parentId,
            'body' => $body,
            'status' => 'pending',
            'ip_address' => $request->ip(),
        ]);

        $count = ArticleComment::visible()->where('article_id', $article->id)->count();

        return response()->json([
            'success' => true,
            'pending' => true,
            'message' => 'Komentar Anda telah dikirim dan menunggu persetujuan admin.',
            'comments_count' => $count,
            'comment' => [
                'id' => $comment->id,
                'parent_id' => $comment->parent_id,
                'author_name' => $reader->name,
                'avatar_url' => $reader->avatar_url,
                'body' => $comment->body,
                'created_at_human' => 'Menunggu persetujuan',
                'can_delete' => true,
            ],
        ], 201);
    }

    public function destroy(Request $request, string $id, ArticleComment $comment)
    {
        $realId = Article::decodeHash($id);
        if (! $realId || (int) $comment->article_id !== (int) $realId) {
            return response()->json(['error' => 'Komentar tidak ditemukan.'], 404);
        }

        $readerId = $request->session()->get('reader_id');
        $isOwner = $readerId && (int) $comment->reader_id === (int) $readerId;
        $isAdmin = $request->user() && $request->user()->active && $request->user()->isAdministrator();

        if (! $isOwner && ! $isAdmin) {
            return response()->json(['error' => 'Anda tidak berhak menghapus komentar ini.'], 403);
        }

        $comment->delete();

        $count = ArticleComment::visible()->where('article_id', $realId)->count();

        return response()->json([
            'success' => true,
            'comments_count' => $count,
        ]);
    }

    public function adminIndex()
    {
        $comments = ArticleComment::with(['article:id,title,slug', 'reader:id,name,email'])
            ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")
            ->latest('id')
            ->paginate(30);

        return view('admin.comments', compact('comments'));
    }

    public function approve(ArticleComment $comment)
    {
        $comment->update(['status' => 'visible']);

        return back()->with('notice', 'Komentar telah disetujui dan ditayangkan.');
    }

    public function reject(ArticleComment $comment)
    {
        $comment->delete();

        return back()->with('notice', 'Komentar telah ditolak dan dihapus.');
    }
}
