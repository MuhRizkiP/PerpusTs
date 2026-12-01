<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $reader['title'] }} - Reader MYPERPUS</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body
    x-data="{
        theme: localStorage.getItem('reader_theme') || 'light',
        fontSize: Number(localStorage.getItem('reader_font') || 18),
        setTheme(t) { this.theme = t; localStorage.setItem('reader_theme', t); },
        incFont() { if (this.fontSize < 28) { this.fontSize += 2; localStorage.setItem('reader_font', this.fontSize); } },
        decFont() { if (this.fontSize > 14) { this.fontSize -= 2; localStorage.setItem('reader_font', this.fontSize); } }
    }"
    :class="{
        'bg-slate-50 text-slate-900': theme === 'light',
        'bg-amber-50 text-amber-950': theme === 'sepia',
        'bg-slate-950 text-slate-100': theme === 'dark'
    }"
    class="min-h-screen flex flex-col transition-colors duration-200"
>
    <header class="sticky top-0 z-30 border-b border-slate-200/60 backdrop-blur px-4 sm:px-6 h-16 flex items-center justify-between gap-4"
            :class="theme === 'dark' ? 'bg-slate-900/90 border-slate-800' : (theme === 'sepia' ? 'bg-amber-100/90 border-amber-200' : 'bg-white/90')">
        <div class="flex items-center gap-3 min-w-0">
            <a href="{{ route('books.show', ['id' => $reader['book_id']]) }}"
               class="rounded-lg border border-current/20 px-3 py-1.5 text-xs font-semibold hover:opacity-80 shrink-0">
                &larr; Kembali
            </a>
            <div class="min-w-0">
                <h1 class="text-sm font-bold truncate">{{ $reader['title'] }}</h1>
                <p class="text-xs opacity-70 truncate">{{ $reader['authors'] }}</p>
            </div>
        </div>

        <div class="flex items-center gap-2 shrink-0">
            @if (! empty($reader['chapters']))
                <select onchange="if (this.value) window.location.href = this.value"
                        class="hidden md:block rounded-lg border border-slate-300 bg-white text-slate-800 px-2.5 py-1.5 text-xs">
                    <option value="">-- Lompat ke Bab --</option>
                    @foreach ($reader['chapters'] as $ch)
                        <option value="{{ route('books.read', ['id' => $reader['book_id'], 'page' => $ch['page']]) }}"
                                @selected($ch['page'] === $reader['page'])>
                            {{ \Illuminate\Support\Str::limit($ch['title'], 35) }} (Hal. {{ $ch['page'] }})
                        </option>
                    @endforeach
                </select>
            @endif

            <button type="button" @click="decFont()" class="rounded-lg border border-current/20 px-2.5 py-1 text-xs font-bold">A-</button>
            <button type="button" @click="incFont()" class="rounded-lg border border-current/20 px-2.5 py-1 text-xs font-bold">A+</button>

            <select x-model="theme" @change="setTheme(theme)"
                    class="rounded-lg border border-slate-300 bg-white text-slate-800 px-2.5 py-1.5 text-xs">
                <option value="light">Terang</option>
                <option value="sepia">Sepia</option>
                <option value="dark">Gelap</option>
            </select>
        </div>
    </header>

    @php
        $progress = $reader['total_pages'] > 0 ? round(($reader['page'] / $reader['total_pages']) * 100, 1) : 100;
    @endphp
    <div class="h-1 w-full bg-slate-200/40">
        <div class="h-full bg-indigo-600 transition-all" style="width: {{ $progress }}%"></div>
    </div>

    <main class="flex-1 max-w-3xl w-full mx-auto px-4 sm:px-6 py-8">
        <article class="rounded-2xl p-6 sm:p-10 shadow-sm border"
                 :class="theme === 'dark' ? 'bg-slate-900 border-slate-800' : (theme === 'sepia' ? 'bg-amber-50/80 border-amber-200' : 'bg-white border-slate-200')">
            <div class="font-serif leading-relaxed space-y-5" :style="`font-size: ${fontSize}px`">
                @foreach (explode("\n\n", $reader['content']) as $paragraph)
                    <p>{{ $paragraph }}</p>
                @endforeach
            </div>
        </article>

        <div class="mt-6 flex flex-wrap items-center justify-between gap-4">
            @if ($reader['page'] > 1)
                <a href="{{ route('books.read', ['id' => $reader['book_id'], 'page' => $reader['page'] - 1]) }}"
                   class="rounded-xl border border-current/20 px-4 py-2 text-sm font-semibold hover:opacity-80">
                    &larr; Sebelumnya
                </a>
            @else
                <span class="opacity-40 text-sm">&larr; Sebelumnya</span>
            @endif

            <form action="{{ route('books.read', ['id' => $reader['book_id']]) }}" method="GET" class="flex items-center gap-2 text-sm">
                <span>Halaman</span>
                <input type="number" name="page" min="1" max="{{ $reader['total_pages'] }}" value="{{ $reader['page'] }}"
                       class="w-16 rounded-lg border border-slate-300 bg-white text-slate-900 px-2 py-1 text-center text-sm">
                <span>dari {{ $reader['total_pages'] }}</span>
                <button type="submit" class="rounded-lg bg-indigo-600 px-3 py-1 text-xs font-semibold text-white">Buka</button>
            </form>

            @if ($reader['page'] < $reader['total_pages'])
                <a href="{{ route('books.read', ['id' => $reader['book_id'], 'page' => $reader['page'] + 1]) }}"
                   class="rounded-xl bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700">
                    Berikutnya &rarr;
                </a>
            @else
                <span class="opacity-40 text-sm">Akhir Buku</span>
            @endif
        </div>
    </main>
</body>
</html>
