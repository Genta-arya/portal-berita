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

        $body = trim($data['body']);
        if ($body === '') {
            return response()->json(['error' => 'Komentar tidak boleh kosong.'], 422);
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
            'status' => 'visible',
            'ip_address' => $request->ip(),
        ]);

        $count = ArticleComment::visible()->where('article_id', $article->id)->count();

        return response()->json([
            'success' => true,
            'comments_count' => $count,
            'comment' => [
                'id' => $comment->id,
                'parent_id' => $comment->parent_id,
                'author_name' => $reader->name,
                'avatar_url' => $reader->avatar_url,
                'body' => $comment->body,
                'created_at_human' => 'Baru saja',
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
}
