import https from 'node:https';

export interface NormalizedBook {
  id: number;
  ol_key: string;
  title: string;
  authors: Array<{ name: string }>;
  subjects: string[];
  bookshelves: string[];
  languages: string[];
  copyright: boolean | null;
  download_count: number;
  summaries: string[];
  formats: Record<string, string>;
}

export interface BookListResponse {
  count: number;
  next: string | null;
  previous: string | null;
  results: NormalizedBook[];
}

interface CacheEntry<T> {
  data: T;
  expiresAt: number;
}

const listCache = new Map<string, CacheEntry<BookListResponse>>();
const detailCache = new Map<number, CacheEntry<NormalizedBook | null>>();
const inFlightList = new Map<string, Promise<BookListResponse>>();
const inFlightDetail = new Map<number, Promise<NormalizedBook | null>>();

const LIST_TTL_MS = 15 * 60 * 1000;
const DETAIL_TTL_MS = 60 * 60 * 1000;

function sleep(ms: number): Promise<void> {
  return new Promise((resolve) => setTimeout(resolve, ms));
}

function stripHtmlToText(html: unknown): string {
  if (typeof html !== 'string') return '';
  return html
    .replace(/<br\s*\/?>/gi, '\n')
    .replace(/<\/p>/gi, '\n\n')
    .replace(/<[^>]+>/g, '')
    .replace(/&nbsp;/g, ' ')
    .replace(/&amp;/g, '&')
    .replace(/&quot;/g, '"')
    .replace(/&#39;|&apos;/g, "'")
    .replace(/&lt;/g, '<')
    .replace(/&gt;/g, '>')
    .replace(/\n{3,}/g, '\n\n')
    .trim();
}

function highResArtwork(url?: string): string {
  if (!url) return '';
  return url.replace(/\/\d+x\d+bb\.(jpg|png|webp)/i, '/600x600bb.$1');
}

function fetchJsonOnce(
  url: string,
  timeoutMs: number,
  redirectsLeft: number
): Promise<{ status: number; data: unknown }> {
  return new Promise((resolve, reject) => {
    const req = https.get(
      url,
      {
        family: 4,
        agent: false,
        headers: {
          'User-Agent': 'MYPERPUS/2.0',
          Accept: 'application/json',
          Connection: 'close',
        },
      },
      (upstream) => {
        const status = upstream.statusCode ?? 500;
        if (
          (status === 301 || status === 302 || status === 307 || status === 308) &&
          upstream.headers.location &&
          redirectsLeft > 0
        ) {
          upstream.resume();
          const nextUrl = new URL(upstream.headers.location, url).toString();
          fetchJsonOnce(nextUrl, timeoutMs, redirectsLeft - 1).then(resolve, reject);
          return;
        }

        const chunks: Buffer[] = [];
        upstream.on('data', (chunk: Buffer) => chunks.push(chunk));
        upstream.on('end', () => {
          const raw = Buffer.concat(chunks).toString('utf8').trim();
          if (status === 404) {
            resolve({ status: 404, data: null });
            return;
          }
          if (status < 200 || status >= 300) {
            reject(new Error(`Upstream HTTP ${status}`));
            return;
          }
          if (!raw || raw.startsWith('<')) {
            reject(new Error('Upstream returned non-JSON response'));
            return;
          }
          try {
            resolve({ status, data: JSON.parse(raw) });
          } catch {
            reject(new Error('Invalid JSON from upstream catalog'));
          }
        });
        upstream.on('error', reject);
      }
    );

    req.setTimeout(timeoutMs, () => req.destroy(new Error('Upstream request timeout')));
    req.on('error', reject);
  });
}

async function fetchJsonWithRetry(url: string, timeoutMs = 8000, attempts = 3): Promise<{ status: number; data: unknown }> {
  let lastError: unknown;
  for (let i = 0; i < attempts; i++) {
    try {
      return await fetchJsonOnce(url, timeoutMs, 3);
    } catch (err) {
      lastError = err;
      if (i < attempts - 1) {
        await sleep(250 * (i + 1));
      }
    }
  }
  throw lastError;
}

interface ITunesEbookItem {
  trackId?: number;
  trackName?: string;
  artistName?: string;
  artworkUrl100?: string;
  artworkUrl60?: string;
  genres?: string[];
  description?: string;
  trackViewUrl?: string;
  formattedPrice?: string;
  price?: number;
  userRatingCount?: number;
  averageUserRating?: number;
}

function normalizeITunesBook(item: ITunesEbookItem, fallbackTopic?: string): NormalizedBook | null {
  if (!item.trackId || !item.trackName) return null;

  const rawGenres = (item.genres || []).filter((g) => g && g !== 'Books' && g !== 'Buku');
  const genres = rawGenres.length > 0 ? rawGenres : fallbackTopic ? [fallbackTopic] : ['Literature'];
  const bookshelves = genres.slice(0, 5).map((g) => `Category: ${g}`);
  const cover = highResArtwork(item.artworkUrl100 || item.artworkUrl60);
  const desc = stripHtmlToText(item.description);
  const downloads = ((item.userRatingCount || 12) * 45) + 500;
  const isFree = item.price === 0 || item.formattedPrice === 'Free' || item.formattedPrice === 'Gratis';

  const book: NormalizedBook = {
    id: item.trackId,
    ol_key: `ITUNES_${item.trackId}`,
    title: item.trackName,
    authors: item.artistName ? [{ name: item.artistName }] : [{ name: 'Penulis tidak diketahui' }],
    subjects: genres.slice(0, 8),
    bookshelves,
    languages: ['en'],
    copyright: !isFree,
    download_count: downloads,
    summaries: desc ? [desc] : [],
    formats: {
      'image/jpeg': cover,
      'text/html': item.trackViewUrl || `https://books.apple.com/book/id${item.trackId}`,
    },
  };

  detailCache.set(item.trackId, { data: book, expiresAt: Date.now() + DETAIL_TTL_MS });
  return book;
}

function buildSearchTerm(search: string, topic: string): string {
  if (search) return search;
  if (topic === 'adventure') return 'adventure fiction novel';
  if (topic === 'romance') return 'romance novel';
  if (topic) return `${topic} book`;
  return 'classic fiction novel';
}

export async function fetchBooksList(params: {
  search?: string;
  topic?: string;
  page?: number;
}): Promise<BookListResponse> {
  const search = params.search?.trim() || '';
  const topic = params.topic?.trim().toLowerCase() || '';
  const page = Math.max(1, params.page || 1);
  const cacheKey = `list:${search}:${topic}:${page}`;

  const cached = listCache.get(cacheKey);
  if (cached && cached.expiresAt > Date.now()) {
    return cached.data;
  }

  const existingPromise = inFlightList.get(cacheKey);
  if (existingPromise) {
    return existingPromise;
  }

  const promise = (async (): Promise<BookListResponse> => {
    const limit = 24;
    const fetchLimit = Math.min(200, page * limit);
    const term = buildSearchTerm(search, topic);
    const url = `https://itunes.apple.com/search?term=${encodeURIComponent(term)}&media=ebook&entity=ebook&limit=${fetchLimit}&country=us`;

    const res = await fetchJsonWithRetry(url, 8000, 3);
    const body = (res.data || {}) as { resultCount?: number; results?: ITunesEbookItem[] };

    const normalized: NormalizedBook[] = [];
    const seenIds = new Set<number>();
    const topicLabel = topic ? topic.charAt(0).toUpperCase() + topic.slice(1) : undefined;

    for (const item of body.results || []) {
      const book = normalizeITunesBook(item, topicLabel);
      if (book && !seenIds.has(book.id)) {
        seenIds.add(book.id);
        normalized.push(book);
      }
    }

    const offset = (page - 1) * limit;
    const pageResults = normalized.slice(offset, offset + limit);

    const payload: BookListResponse = {
      count: normalized.length,
      next:
        offset + pageResults.length < normalized.length
          ? `/api/books?${search ? `search=${encodeURIComponent(search)}&` : topic ? `topic=${encodeURIComponent(topic)}&` : ''}page=${page + 1}`
          : null,
      previous: page > 1 ? `/api/books?page=${page - 1}` : null,
      results: pageResults,
    };

    listCache.set(cacheKey, { data: payload, expiresAt: Date.now() + LIST_TTL_MS });
    return payload;
  })();

  inFlightList.set(cacheKey, promise);
  try {
    return await promise;
  } finally {
    inFlightList.delete(cacheKey);
  }
}

async function fetchLegacyOpenLibraryDetail(bookId: number): Promise<NormalizedBook | null> {
  try {
    const res = await fetchJsonWithRetry(`https://openlibrary.org/works/OL${bookId}W.json`, 6000, 2);
    if (res.status === 404 || !res.data) return null;

    const w = res.data as {
      title?: string;
      description?: string | { value?: string };
      covers?: number[];
      subjects?: string[];
    };

    const rawDesc =
      typeof w.description === 'string'
        ? w.description
        : typeof w.description?.value === 'string'
          ? w.description.value
          : '';
    const coverId = Array.isArray(w.covers) ? w.covers.find((c) => typeof c === 'number' && c > 0) : undefined;
    const cover = coverId ? `https://covers.openlibrary.org/b/id/${coverId}-L.jpg` : '';
    const subjects = Array.isArray(w.subjects) ? w.subjects.slice(0, 8) : [];

    return {
      id: bookId,
      ol_key: `OL${bookId}W`,
      title: w.title || `Buku #${bookId}`,
      authors: [{ name: 'Penulis Klasik' }],
      subjects,
      bookshelves: subjects.slice(0, 4).map((s) => `Category: ${s}`),
      languages: ['en'],
      copyright: false,
      download_count: 1000,
      summaries: rawDesc ? [rawDesc] : [],
      formats: {
        'image/jpeg': cover,
        'text/html': `https://openlibrary.org/works/OL${bookId}W`,
      },
    };
  } catch {
    return null;
  }
}

export async function fetchBookDetail(bookId: number): Promise<NormalizedBook | null> {
  const cached = detailCache.get(bookId);
  if (cached && cached.expiresAt > Date.now()) {
    return cached.data;
  }

  const existingPromise = inFlightDetail.get(bookId);
  if (existingPromise) {
    return existingPromise;
  }

  const promise = (async (): Promise<NormalizedBook | null> => {
    // 1. Lookup on Apple Books / iTunes API
    const url = `https://itunes.apple.com/lookup?id=${bookId}&entity=ebook`;
    const res = await fetchJsonWithRetry(url, 8000, 3);
    const body = (res.data || {}) as { resultCount?: number; results?: ITunesEbookItem[] };

    const first = body.results?.[0];
    if (first && first.trackId) {
      return normalizeITunesBook(first);
    }

    // 2. Fallback for legacy smaller numeric IDs (Open Library Work IDs)
    if (bookId < 100_000_000) {
      const legacy = await fetchLegacyOpenLibraryDetail(bookId);
      if (legacy) {
        detailCache.set(bookId, { data: legacy, expiresAt: Date.now() + DETAIL_TTL_MS });
        return legacy;
      }
    }

    detailCache.set(bookId, { data: null, expiresAt: Date.now() + 5 * 60 * 1000 });
    return null;
  })();

  inFlightDetail.set(bookId, promise);
  try {
    return await promise;
  } finally {
    inFlightDetail.delete(bookId);
  }
}
