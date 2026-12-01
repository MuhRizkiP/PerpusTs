@extends('layouts.admin')

@section('title', 'Manajemen Pengguna - Admin MYPERPUS')
@section('header', 'Manajemen Pengguna')

@section('content')
<div class="space-y-4">
    <form method="GET" action="{{ route('admin.users.index') }}" class="flex flex-wrap gap-3 rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
        <input type="text" name="search" value="{{ $search }}" placeholder="Cari username, nama, email..."
               class="flex-1 min-w-[200px] rounded-lg border border-slate-300 px-3 py-2 text-sm">
        <select name="role" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
            <option value="">Semua Role</option>
            <option value="user" @selected($role === 'user')>User</option>
            <option value="admin" @selected($role === 'admin')>Admin</option>
        </select>
        <button type="submit" class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white">Filter</button>
    </form>

    <div class="rounded-xl border border-slate-200 bg-white shadow-sm overflow-x-auto">
        <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 text-xs uppercase text-slate-500 border-b border-slate-200">
                <tr>
                    <th class="px-4 py-3">Pengguna</th>
                    <th class="px-4 py-3">Role</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3 text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach ($users as $u)
                    <tr>
                        <td class="px-4 py-3">
                            <div class="font-semibold text-slate-900">{{ $u->name }} <span class="text-xs text-slate-400">(&#64;{{ $u->username }})</span></div>
                            <div class="text-xs text-slate-500">{{ $u->email }}</div>
                        </td>
                        <td class="px-4 py-3">
                            <form method="POST" action="{{ route('admin.users.update', $u) }}">
                                @csrf
                                @method('PATCH')
                                <select name="role" onchange="this.form.submit()" class="rounded border border-slate-300 px-2 py-1 text-xs">
                                    <option value="user" @selected($u->role === 'user')>User</option>
                                    <option value="admin" @selected($u->role === 'admin')>Admin</option>
                                </select>
                            </form>
                        </td>
                        <td class="px-4 py-3">
                            <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $u->is_active ? 'bg-emerald-100 text-emerald-700' : 'bg-rose-100 text-rose-700' }}">
                                {{ $u->is_active ? 'Aktif' : 'Nonaktif' }}
                            </span>
                        </td>
                        <td class="px-4 py-3 text-right space-x-2">
                            <form method="POST" action="{{ route('admin.users.update', $u) }}" class="inline">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="is_active" value="{{ $u->is_active ? '0' : '1' }}">
                                <button type="submit" class="rounded border border-slate-300 px-2.5 py-1 text-xs font-semibold hover:bg-slate-50">
                                    {{ $u->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                </button>
                            </form>
                            @if ($u->id !== auth()->id())
                                <form method="POST" action="{{ route('admin.users.destroy', $u) }}" class="inline" onsubmit="return confirm('Hapus pengguna ini?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="rounded bg-rose-600 px-2.5 py-1 text-xs font-semibold text-white hover:bg-rose-700">Hapus</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    {{ $users->links() }}
</div>
@endsection
