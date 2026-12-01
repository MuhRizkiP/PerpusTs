<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'Admin MYPERPUS')</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-100 text-slate-900 antialiased" x-data="{ sidebarOpen: false }">
    <div class="min-h-screen flex">
        <!-- Sidebar -->
        <aside class="fixed inset-y-0 left-0 z-40 w-64 bg-slate-900 text-slate-200 flex flex-col transition-transform lg:static lg:translate-x-0"
               :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full'">
            <div class="h-16 flex items-center justify-between px-5 border-b border-slate-800">
                <a href="{{ route('admin.dashboard') }}" class="text-lg font-extrabold tracking-tight text-white">
                    MYPERPUS <span class="text-xs font-semibold text-indigo-400 uppercase">Admin</span>
                </a>
                <button type="button" @click="sidebarOpen = false" class="lg:hidden text-slate-400 hover:text-white">&times;</button>
            </div>

            <nav class="flex-1 p-4 space-y-1 text-sm">
                <a href="{{ route('admin.dashboard') }}" class="block rounded-lg px-3 py-2 {{ request()->routeIs('admin.dashboard') ? 'bg-indigo-600 text-white font-semibold' : 'text-slate-300 hover:bg-slate-800' }}">Dashboard</a>
                <a href="{{ route('admin.users.index') }}" class="block rounded-lg px-3 py-2 {{ request()->routeIs('admin.users.*') ? 'bg-indigo-600 text-white font-semibold' : 'text-slate-300 hover:bg-slate-800' }}">Pengguna</a>
                <a href="{{ route('admin.reviews.index') }}" class="block rounded-lg px-3 py-2 {{ request()->routeIs('admin.reviews.*') ? 'bg-indigo-600 text-white font-semibold' : 'text-slate-300 hover:bg-slate-800' }}">Moderasi Ulasan</a>
                <a href="{{ route('admin.featured.index') }}" class="block rounded-lg px-3 py-2 {{ request()->routeIs('admin.featured.*') ? 'bg-indigo-600 text-white font-semibold' : 'text-slate-300 hover:bg-slate-800' }}">Buku Pilihan</a>
                <a href="{{ route('admin.hidden.index') }}" class="block rounded-lg px-3 py-2 {{ request()->routeIs('admin.hidden.*') ? 'bg-indigo-600 text-white font-semibold' : 'text-slate-300 hover:bg-slate-800' }}">Sembunyikan Buku</a>
                <a href="{{ route('admin.announcements.index') }}" class="block rounded-lg px-3 py-2 {{ request()->routeIs('admin.announcements.*') ? 'bg-indigo-600 text-white font-semibold' : 'text-slate-300 hover:bg-slate-800' }}">Pengumuman</a>
                <a href="{{ route('admin.logs.index') }}" class="block rounded-lg px-3 py-2 {{ request()->routeIs('admin.logs.*') ? 'bg-indigo-600 text-white font-semibold' : 'text-slate-300 hover:bg-slate-800' }}">Log Aktivitas</a>
            </nav>

            <div class="p-4 border-t border-slate-800 text-sm">
                <a href="{{ route('home') }}" class="block rounded-lg px-3 py-2 text-slate-300 hover:bg-slate-800">Buka Website Utama &rarr;</a>
            </div>
        </aside>

        <!-- Main -->
        <div class="flex-1 flex flex-col min-w-0">
            <header class="h-16 bg-white border-b border-slate-200 px-4 sm:px-6 flex items-center justify-between">
                <div class="flex items-center gap-3">
                    <button type="button" @click="sidebarOpen = true" class="lg:hidden rounded-lg border border-slate-200 p-2 text-slate-600">
                        &#9776;
                    </button>
                    <h1 class="text-base sm:text-lg font-bold text-slate-800">@yield('header', 'Panel Administrator')</h1>
                </div>

                <div class="flex items-center gap-3 text-sm">
                    <span class="hidden sm:inline text-slate-600">Halo, <strong>{{ auth()->user()->name }}</strong></span>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="rounded-lg bg-rose-600 px-3 py-1.5 font-semibold text-white hover:bg-rose-700">Keluar</button>
                    </form>
                </div>
            </header>

            <x-flash />

            <main class="flex-1 p-4 sm:p-6">
                @yield('content')
            </main>
        </div>
    </div>
</body>
</html>
