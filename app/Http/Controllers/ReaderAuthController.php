<?php

namespace App\Http\Controllers;

use App\Models\Reader;
use App\Services\ClerkAuthService;
use Illuminate\Http\Request;

class ReaderAuthController extends Controller
{
    public function syncSession(Request $request, ClerkAuthService $clerk)
    {
        if (! $clerk->isConfigured()) {
            return response()->json(['error' => 'Autentikasi pembaca belum dikonfigurasi.'], 503);
        }

        $data = $request->validate([
            'token' => ['required', 'string', 'max:4096'],
        ]);

        try {
            $reader = $clerk->syncReaderFromToken($data['token']);
        } catch (\Throwable $e) {
            return response()->json(['error' => $e->getMessage() ?: 'Verifikasi sesi Clerk gagal.'], 401);
        }

        $request->session()->regenerate();
        $request->session()->put('reader_id', $reader->id);
        $request->session()->save();

        return response()->json([
            'success' => true,
            'reader' => [
                'id' => $reader->id,
                'name' => $reader->name,
                'avatar_url' => $reader->avatar_url,
            ],
        ]);
    }

    public function logout(Request $request)
    {
        $request->session()->forget('reader_id');
        $request->session()->regenerateToken();

        return response()->json(['success' => true]);
    }

    public function me(Request $request)
    {
        $readerId = $request->session()->get('reader_id');
        $reader = $readerId ? Reader::where('is_banned', false)->find($readerId) : null;

        return response()->json([
            'reader' => $reader ? [
                'id' => $reader->id,
                'name' => $reader->name,
                'avatar_url' => $reader->avatar_url,
            ] : null,
        ]);
    }
}
