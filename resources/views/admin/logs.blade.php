@extends('layouts.admin')

@section('title', 'Log Aktivitas Admin - MYPERPUS')
@section('header', 'Log Aktivitas Administrator')

@section('content')
<div class="space-y-4">
    <div class="rounded-xl border border-slate-200 bg-white shadow-sm overflow-x-auto">
        <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 text-xs uppercase text-slate-500 border-b border-slate-200">
                <tr>
                    <th class="px-4 py-3">Waktu</th>
                    <th class="px-4 py-3">Admin</th>
                    <th class="px-4 py-3">Aksi</th>
                    <th class="px-4 py-3">Target</th>
                    <th class="px-4 py-3">Detail</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($logs as $log)
                    <tr>
                        <td class="px-4 py-3 text-xs text-slate-500">{{ $log->created_at?->format('d M Y H:i:s') }}</td>
                        <td class="px-4 py-3 font-medium">{{ $log->admin?->username ?? 'System' }}</td>
                        <td class="px-4 py-3"><span class="rounded bg-slate-100 px-2 py-0.5 text-xs font-mono">{{ $log->action }}</span></td>
                        <td class="px-4 py-3 text-xs">{{ $log->target_type }} #{{ $log->target_id }}</td>
                        <td class="px-4 py-3 text-xs text-slate-500 font-mono">{{ $log->detail }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-6 text-center text-slate-400">Belum ada log aktivitas.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $logs->links() }}
</div>
@endsection
