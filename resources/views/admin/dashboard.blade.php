@extends('layouts.admin')

@section('title', 'Dashboard Administrator - MYPERPUS')
@section('header', 'Ringkasan Statistik Sistem')

@section('content')
<div class="space-y-6">
    <div class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-6 gap-4">
        @foreach ([
            'Total Pengguna' => $stats['total_users'],
            'Pengguna Baru (7H)' => $stats['new_users'],
            'Total Bookmark' => $stats['total_bookmarks'],
            'Total Ulasan' => $stats['total_reviews'],
            'Buku Pilihan' => $stats['total_featured'],
            'Buku Disembunyikan' => $stats['total_hidden'],
        ] as $label => $value)
            <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                <div class="text-2xl font-extrabold text-slate-900">{{ number_format($value) }}</div>
                <div class="mt-1 text-xs text-slate-500">{{ $label }}</div>
            </div>
        @endforeach
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
            <h2 class="text-base font-bold text-slate-900 mb-3">📌 5 Buku Paling Populer (Bookmark)</h2>
            <div class="overflow-x-auto">
                <table class="w-full text-sm text-left">
                    <thead class="text-xs uppercase text-slate-500 border-b border-slate-200">
                        <tr>
                            <th class="py-2">Judul Buku</th>
                            <th class="py-2 text-right">Jumlah Simpan</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($topBookmarked as $row)
                            <tr>
                                <td class="py-2.5 font-medium text-slate-800">{{ $row->title }}</td>
                                <td class="py-2.5 text-right font-semibold text-indigo-600">{{ $row->total }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="2" class="py-4 text-center text-slate-400">Belum ada data.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
            <h2 class="text-base font-bold text-slate-900 mb-3">⭐ 5 Buku Paling Banyak Diulas</h2>
            <div class="overflow-x-auto">
                <table class="w-full text-sm text-left">
                    <thead class="text-xs uppercase text-slate-500 border-b border-slate-200">
                        <tr>
                            <th class="py-2">Judul Buku</th>
                            <th class="py-2 text-right">Ulasan</th>
                            <th class="py-2 text-right">Rata-rata</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($topReviewed as $row)
                            <tr>
                                <td class="py-2.5 font-medium text-slate-800">{{ $row->book_title }}</td>
                                <td class="py-2.5 text-right">{{ $row->total }}</td>
                                <td class="py-2.5 text-right text-amber-500 font-semibold">&#9733; {{ number_format((float) $row->avg_rating, 1) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="py-4 text-center text-slate-400">Belum ada data.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
        <div class="flex items-center justify-between mb-3">
            <h2 class="text-base font-bold text-slate-900">📜 Aktivitas Admin Terbaru</h2>
            <a href="{{ route('admin.logs.index') }}" class="text-xs font-semibold text-indigo-600 hover:underline">Lihat semua &rarr;</a>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm text-left">
                <thead class="text-xs uppercase text-slate-500 border-b border-slate-200">
                    <tr>
                        <th class="py-2">Waktu</th>
                        <th class="py-2">Admin</th>
                        <th class="py-2">Aksi</th>
                        <th class="py-2">Target</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($recentLogs as $log)
                        <tr>
                            <td class="py-2 text-xs text-slate-500">{{ $log->created_at?->format('d M Y H:i') }}</td>
                            <td class="py-2 font-medium">{{ $log->admin?->username ?? 'System' }}</td>
                            <td class="py-2"><span class="rounded bg-slate-100 px-2 py-0.5 text-xs font-mono">{{ $log->action }}</span></td>
                            <td class="py-2 text-xs text-slate-600">{{ $log->target_type }} #{{ $log->target_id }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="py-4 text-center text-slate-400">Belum ada log aktivitas.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
