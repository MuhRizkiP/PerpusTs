@props([
    'bookId',
    'title',
    'authors' => 'Penulis Klasik',
    'cover' => null,
    'badge' => null,
])

<a href="{{ route('books.show', ['id' => $bookId]) }}"
   class="group flex flex-col overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm transition hover:-translate-y-1 hover:shadow-md">
    <div class="relative aspect-[2/3] w-full overflow-hidden bg-slate-100">
        <img
            src="{{ $cover ?: route('books.cover', ['id' => $bookId, 'title' => $title, 'author' => $authors]) }}"
            alt="{{ $title }}"
            loading="lazy"
            class="h-full w-full object-cover transition duration-300 group-hover:scale-105"
        >
        @if ($badge)
            <span class="absolute top-2 left-2 rounded-full bg-amber-500/95 px-2.5 py-0.5 text-[11px] font-semibold text-white shadow">
                {{ $badge }}
            </span>
        @endif
    </div>
    <div class="flex flex-1 flex-col justify-between p-3">
        <h3 class="line-clamp-2 text-sm font-semibold text-slate-900 group-hover:text-indigo-600">
            {{ $title }}
        </h3>
        <p class="mt-1 line-clamp-1 text-xs text-slate-500">
            {{ $authors }}
        </p>
    </div>
</a>
