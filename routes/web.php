<?php

use App\Http\Controllers\ArticleController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CommentController;
use App\Http\Controllers\ManagementController;
use App\Http\Controllers\MediaController;
use App\Http\Controllers\PublicController;
use App\Http\Controllers\ReaderAuthController;
use App\Http\Middleware\EnsureEditorialSession;
use App\Models\Article;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1');
Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth');
Route::post('/auth/clerk/session', [ReaderAuthController::class, 'syncSession'])->middleware('throttle:15,1');
Route::post('/auth/clerk/logout', [ReaderAuthController::class, 'logout']);
Route::get('/auth/clerk/me', [ReaderAuthController::class, 'me']);
Route::get('/media/{media}/{variant}', [MediaController::class, 'show'])->whereNumber('media');
Route::get('/author/{user}/avatar', [\App\Http\Controllers\ProfileController::class, 'publicAvatar'])->whereNumber('user');
Route::middleware(['auth', EnsureEditorialSession::class])->prefix('admin')->group(function () {
    Route::get('/', [\App\Http\Controllers\DashboardController::class, 'index'])->name('admin');
    Route::get('/profile', [\App\Http\Controllers\ProfileController::class,'edit']);
    Route::post('/profile', [\App\Http\Controllers\ProfileController::class,'update']);
    Route::get('/users/{user}/avatar', [\App\Http\Controllers\ProfileController::class,'avatar'])->whereNumber('user');
    Route::get('/articles', [ArticleController::class, 'index']);
    Route::post('/articles', [ArticleController::class, 'store']);
    Route::get('/articles/{article}/edit', [ArticleController::class, 'edit']);
    Route::put('/articles/{article}', [ArticleController::class, 'update']);
    Route::post('/articles/{article}/transition', [ArticleController::class, 'transition']);
    Route::get('/articles/{article}/preview', [ArticleController::class, 'preview']);
    Route::post('/articles/{article}/restore/{revision}', [ArticleController::class, 'restore'])->whereNumber('revision');
    Route::delete('/articles/{article}', [ArticleController::class, 'destroy']);
    Route::post('/articles/{article}/assign', [ArticleController::class, 'assign']);
    Route::get('/media', [MediaController::class, 'index']);
    Route::post('/media', [MediaController::class, 'store'])->middleware('throttle:20,1');
    Route::delete('/media/{media}', [MediaController::class, 'destroy']);
    Route::put('/media/{media}', [MediaController::class, 'update']);
    Route::get('/manage/{module}', [ManagementController::class, 'index']);
    Route::post('/manage/{module}', [ManagementController::class, 'store']);
    Route::delete('/manage/{module}/{id}', [ManagementController::class, 'destroy']);
    Route::get('/comments', [CommentController::class, 'adminIndex']);
    Route::post('/comments/{comment}/approve', [CommentController::class, 'approve']);
    Route::delete('/comments/{comment}', [CommentController::class, 'reject']);
});
Route::get('/', [PublicController::class, 'home']);
Route::get('/api/search/suggest', [PublicController::class, 'searchSuggest']);
Route::get('/api/categories/search', [PublicController::class, 'searchCategories']);
Route::get('/api/reader/me', function () {
    $readerId = session('reader_id');
    $reader = $readerId ? \App\Models\Reader::where('is_banned', false)->find($readerId) : null;
    return response()->json([
        'reader' => $reader ? [
            'id' => $reader->id,
            'name' => $reader->name,
            'avatar_url' => $reader->avatar_url,
        ] : null,
        'csrf_token' => csrf_token(),
    ]);
});
Route::get('/terbaru', [PublicController::class, 'listing']);
Route::get('/arsip', [PublicController::class, 'listing']);
Route::get('/cari', [PublicController::class, 'listing']);
Route::get('/{kind}/{slug}', [PublicController::class, 'listing'])->where('kind', 'kanal|tag|penulis');
Route::get('/berita/{slug}', [PublicController::class, 'articleBySlug']);
Route::get('/berita/{id}/{slug}', [PublicController::class, 'article']);
Route::post('/berita/{id}/view', [PublicController::class, 'view'])->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class, \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class]);
Route::post('/berita/{id}/react', [PublicController::class, 'react'])->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class, \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class]);
Route::post('/berita/{id}/comments', [CommentController::class, 'store'])->middleware('throttle:10,1');
Route::delete('/berita/{id}/comments/{comment}', [CommentController::class, 'destroy'])->middleware('throttle:20,1');
Route::get('/halaman/{slug}', [PublicController::class, 'page']);
Route::get('/rss.xml',[PublicController::class, 'rss']);
Route::get('/sitemap.xml',[PublicController::class, 'sitemap']);
