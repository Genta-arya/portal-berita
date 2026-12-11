@extends('layouts.admin')

@section('content')
<div class="panel">
    <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:16px">
        <div>
            <h1 style="margin:0;font-size:1.5rem">Moderasi Komentar Pembaca</h1>
            <p style="margin:4px 0 0;color:#64748b;font-size:.9rem">Komentar baru berstatus menunggu sampai disetujui admin.</p>
        </div>
    </div>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Pembaca</th>
                    <th>Komentar</th>
                    <th>Artikel</th>
                    <th>Status</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse($comments as $comment)
                    <tr>
                        <td>
                            <strong>{{ $comment->reader?->name ?? 'Pembaca' }}</strong><br>
                            <small style="color:#64748b">{{ $comment->reader?->email ?? '-' }}</small>
                        </td>
                        <td style="max-width:420px;white-space:pre-wrap;word-break:break-word">{{ $comment->body }}</td>
                        <td>
                            @if($comment->article)
                                <a href="/berita/{{ $comment->article->slug }}" target="_blank" rel="noopener">{{ $comment->article->title }}</a>
                            @else
                                -
                            @endif
                        </td>
                        <td>
                            @if($comment->status === 'pending')
                                <span class="status" style="background:#fef3c7;color:#92400e">Menunggu</span>
                            @else
                                <span class="status">Tayang</span>
                            @endif
                        </td>
                        <td>
                            <div style="display:flex;gap:8px;flex-wrap:wrap">
                                @if($comment->status !== 'visible')
                                    <form method="post" action="/admin/comments/{{ $comment->id }}/approve">
                                        @csrf
                                        <button type="submit">Setujui</button>
                                    </form>
                                @endif
                                <form method="post" action="/admin/comments/{{ $comment->id }}" onsubmit="return confirm('Hapus komentar ini?')">
                                    @csrf
                                    @method('delete')
                                    <button type="submit" class="danger">Hapus</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" style="text-align:center;color:#64748b;padding:24px">Belum ada komentar pembaca.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div style="margin-top:16px">
        {{ $comments->links() }}
    </div>
</div>
@endsection
