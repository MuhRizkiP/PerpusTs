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

export interface BookReaderPage {
  book_id: number;
  identifier: string;
  title: string;
  authors: string;
  page: number;
  total_pages: number;
  total_characters: number;
  content: string;
  chapters: Array<{ title: string; page: number }>;
}

interface CacheEntry<T> {
  data: T;
  expiresAt: number;
}

interface ParsedBookText {
  identifier: string;
  title: string;
  authors: string;
  pages: string[];
  chapters: Array<{ title: string; page: number }>;
  totalCharacters: number;
  expiresAt: number;
}

const listCache = new Map<string, CacheEntry<BookListResponse>>();
const detailCache = new Map<number, CacheEntry<NormalizedBook | null>>();
const idToIdentifier = new Map<number, string>();
const coverCache = new Map<string, CacheEntry<{ contentType: string; body: Buffer }>>();
const textCache = new Map<number, ParsedBookText>();
const inFlightList = new Map<string, Promise<BookListResponse>>();
const inFlightDetail = new Map<number, Promise<NormalizedBook | null>>();
const inFlightText = new Map<number, Promise<ParsedBookText | null>>();

const LIST_TTL_MS = 15 * 60 * 1000;
const DETAIL_TTL_MS = 60 * 60 * 1000;
const TEXT_TTL_MS = 60 * 60 * 1000;
const COVER_TTL_MS = 24 * 60 * 60 * 1000;

const LANG_MAP: Record<string, string> = {
  eng: 'en',
  en: 'en',
  ind: 'id',
  id: 'id',
  fre: 'fr',
  fra: 'fr',
  ger: 'de',
  deu: 'de',
  spa: 'es',
  ita: 'it',
  dut: 'nl',
  nld: 'nl',
  por: 'pt',
  lat: 'la',
};

function sleep(ms: number): Promise<void> {
  return new Promise((resolve) => setTimeout(resolve, ms));
}

function hashIdentifier(identifier: string): number {
  let hash = 2166136261;
  for (let i = 0; i < identifier.length; i++) {
    hash ^= identifier.charCodeAt(i);
    hash = Math.imul(hash, 16777619);
  }
  return 10_000_000 + ((hash >>> 0) % 2_000_000_000);
}

function identifierToNumericId(identifier: string): number {
  const gutMatch = identifier.match(/(\d+)gut$/i);
  if (gutMatch) {
    const n = Number(gutMatch[1]);
    if (Number.isSafeInteger(n) && n > 0) {
      const existing = idToIdentifier.get(n);
      if (!existing || existing === identifier) {
        idToIdentifier.set(n, identifier);
        return n;
      }
    }
  }
  const hashed = hashIdentifier(identifier);
  idToIdentifier.set(hashed, identifier);
  return hashed;
}

function fetchRawOnce(
  url: string,
  timeoutMs: number,
  redirectsLeft: number
): Promise<{ status: number; contentType: string; body: Buffer }> {
  return new Promise((resolve, reject) => {
    const req = https.get(
      url,
      {
        family: 4,
        agent: false,
        headers: {
          'User-Agent': 'MYPERPUS/2.0 (Open Library Reader)',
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
          fetchRawOnce(nextUrl, timeoutMs, redirectsLeft - 1).then(resolve, reject);
          return;
        }

        const chunks: Buffer[] = [];
        upstream.on('data', (chunk: Buffer) => chunks.push(chunk));
        upstream.on('end', () => {
          resolve({
            status,
            contentType: String(upstream.headers['content-type'] || 'application/octet-stream'),
            body: Buffer.concat(chunks),
          });
        });
        upstream.on('error', reject);
      }
    );

    req.setTimeout(timeoutMs, () => req.destroy(new Error('Upstream request timeout')));
    req.on('error', reject);
  });
}

async function fetchRawWithRetry(
  url: string,
  timeoutMs = 12000,
  attempts = 3
): Promise<{ status: number; contentType: string; body: Buffer }> {
  let lastErr: unknown;
  for (let i = 0; i < attempts; i++) {
    try {
      const res = await fetchRawOnce(url, timeoutMs, 5);
      if (res.status >= 500 && i < attempts - 1) {
        await sleep(300 * (i + 1));
        continue;
      }
      return res;
    } catch (err) {
      lastErr = err;
      if (i < attempts - 1) await sleep(300 * (i + 1));
    }
  }
  throw lastErr;
}

async function fetchJsonWithRetry(url: string, timeoutMs = 10000): Promise<{ status: number; data: unknown }> {
  const res = await fetchRawWithRetry(url, timeoutMs, 3);
  if (res.status === 404) return { status: 404, data: null };
  if (res.status < 200 || res.status >= 300) {
    throw new Error(`Archive.org HTTP ${res.status}`);
  }
  const text = res.body.toString('utf8').trim();
  if (!text || text.startsWith('<')) {
    throw new Error('Upstream returned non-JSON response');
  }
  return { status: res.status, data: JSON.parse(text) };
}

function toStringArray(val: unknown): string[] {
  if (Array.isArray(val)) return val.map((v) => String(v ?? '').trim()).filter(Boolean);
  if (typeof val === 'string' && val.trim()) return [val.trim()];
  return [];
}

function cleanDescription(raw: unknown): string {
  const text = Array.isArray(raw) ? raw.map((x) => String(x || '')).join('\n') : String(raw || '');
  return text
    .replace(/<br\s*\/?>/gi, '\n')
    .replace(/<[^>]+>/g, '')
    .replace(/^Book from Project Gutenberg:\s*/i, '')
    .trim();
}

function toCategoryShelves(subjects: string[], fallbackTopic?: string): string[] {
  const cleaned = subjects
    .map((s) => s.split('--')[0].trim())
    .filter((s) => s.length > 2 && s.length < 36 && !/^[A-Z]{1,3}$/.test(s))
    .filter((s, idx, arr) => arr.indexOf(s) === idx)
    .slice(0, 4)
    .map((s) => `Category: ${s}`);
  if (fallbackTopic) {
    const label = `Category: ${fallbackTopic.charAt(0).toUpperCase() + fallbackTopic.slice(1)}`;
    if (!cleaned.includes(label)) cleaned.unshift(label);
  }
  return cleaned.length > 0 ? cleaned : ['Category: Literature'];
}

interface ArchiveDoc {
  identifier?: string;
  title?: string;
  creator?: string | string[];
  downloads?: number;
  subject?: string | string[];
  description?: string | string[];
  language?: string | string[];
}

function normalizeArchiveDoc(doc: ArchiveDoc, fallbackTopic?: string): NormalizedBook | null {
  if (!doc.identifier || !doc.title) return null;
  if (/\b(my secret life|mutzenbacher|fanny hill|erotica)\b/i.test(doc.title)) return null;
  const id = identifierToNumericId(doc.identifier);
  const authorsList = toStringArray(doc.creator);
  const primaryAuthor = authorsList[0] || 'Penulis Klasik';
  const subjects = toStringArray(doc.subject).slice(0, 8);
  const langs = toStringArray(doc.language)
    .map((l) => LANG_MAP[l.toLowerCase()] || l.slice(0, 2).toLowerCase())
    .filter((l, i, a) => l && a.indexOf(l) === i);
  const desc = cleanDescription(doc.description);
  const coverUrl = `/api/books/${id}/cover?title=${encodeURIComponent(doc.title)}&author=${encodeURIComponent(primaryAuthor)}`;

  const book: NormalizedBook = {
    id,
    ol_key: doc.identifier,
    title: doc.title,
    authors: authorsList.length > 0 ? authorsList.map((name) => ({ name })) : [{ name: 'Penulis Klasik' }],
    subjects,
    bookshelves: toCategoryShelves(subjects, fallbackTopic),
    languages: langs.length > 0 ? langs : ['en'],
    copyright: false,
    download_count: Number(doc.downloads || 1000),
    summaries: desc ? [desc] : [],
    formats: {
      'image/jpeg': coverUrl,
      'text/html': `/reader.html?id=${id}`,
    },
  };

  detailCache.set(id, { data: book, expiresAt: Date.now() + DETAIL_TTL_MS });
  return book;
}

function buildArchiveQuery(search: string, topic: string): string {
  const base =
    'collection:gutenberg AND mediatype:texts AND language:eng AND NOT subject:erotica AND NOT title:("My Secret Life" OR "Mutzenbacher" OR "Fanny Hill")';
  if (search) {
    const safeSearch = search.replace(/["()]/g, ' ').trim();
    return `${base} AND (title:(${safeSearch}) OR creator:(${safeSearch}) OR subject:(${safeSearch}) OR ${safeSearch})`;
  }
  if (topic === 'adventure') {
    return `${base} AND (subject:adventure OR subject:"sea stories" OR subject:"adventure stories")`;
  }
  if (topic === 'romance') {
    return `${base} AND (subject:romance OR subject:"love stories" OR title:(pride OR jane OR love))`;
  }
  if (topic) {
    return `${base} AND subject:"${topic.replace(/"/g, '')}"`;
  }
  return `${base} AND (subject:"Detective and mystery stories" OR subject:"Science fiction" OR subject:"Fantasy literature" OR subject:"Horror tales" OR subject:"English fiction")`;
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
  if (existingPromise) return existingPromise;

  const promise = (async (): Promise<BookListResponse> => {
    const rows = 24;
    const fields = ['identifier', 'title', 'creator', 'downloads', 'subject', 'description', 'language']
      .map((f) => `fl[]=${f}`)
      .join('&');

    let q = buildArchiveQuery(search, topic);
    let url = `https://archive.org/advancedsearch.php?q=${encodeURIComponent(q)}&${fields}&sort[]=downloads+desc&rows=${rows}&page=${page}&output=json`;

    let res = await fetchJsonWithRetry(url, 10000);
    let respObj = ((res.data as { response?: { numFound?: number; docs?: ArchiveDoc[] } }) || {}).response;

    // Fallback to general open-text Archive.org books if a specific keyword wasn't in Gutenberg
    if (search && (!respObj?.docs || respObj.docs.length === 0)) {
      const safeSearch = search.replace(/["()]/g, ' ').trim();
      q = `mediatype:texts AND format:"DjVuTXT" AND (${safeSearch})`;
      url = `https://archive.org/advancedsearch.php?q=${encodeURIComponent(q)}&${fields}&sort[]=downloads+desc&rows=${rows}&page=${page}&output=json`;
      res = await fetchJsonWithRetry(url, 10000);
      respObj = ((res.data as { response?: { numFound?: number; docs?: ArchiveDoc[] } }) || {}).response;
    }

    const docs = respObj?.docs || [];
    const results: NormalizedBook[] = [];
    for (const doc of docs) {
      const book = normalizeArchiveDoc(doc, topic || undefined);
      if (book) results.push(book);
    }

    const total = Number(respObj?.numFound ?? results.length);
    const offset = (page - 1) * rows;
    const payload: BookListResponse = {
      count: total,
      next: offset + results.length < total ? `/api/books?page=${page + 1}` : null,
      previous: page > 1 ? `/api/books?page=${page - 1}` : null,
      results,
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

async function resolveIdentifierForBookId(bookId: number): Promise<string | null> {
  const known = idToIdentifier.get(bookId);
  if (known) return known;

  const cachedDetail = detailCache.get(bookId);
  if (cachedDetail?.data?.ol_key) {
    idToIdentifier.set(bookId, cachedDetail.data.ol_key);
    return cachedDetail.data.ol_key;
  }

  // Query Archive.org Gutenberg collection by padded Gutenberg suffix (*00015gut or *1342gut)
  const padded = String(bookId).padStart(5, '0');
  const q = `collection:gutenberg AND (identifier:*${padded}gut OR identifier:*${bookId}gut)`;
  const url = `https://archive.org/advancedsearch.php?q=${encodeURIComponent(q)}&fl[]=identifier,title,creator,downloads,subject,description,language&rows=3&page=1&output=json`;

  try {
    const res = await fetchJsonWithRetry(url, 8000);
    const docs = ((res.data as { response?: { docs?: ArchiveDoc[] } }) || {}).response?.docs || [];
    for (const doc of docs) {
      if (!doc.identifier) continue;
      const m = doc.identifier.match(/(\d+)gut$/i);
      if (m && Number(m[1]) === bookId) {
        idToIdentifier.set(bookId, doc.identifier);
        normalizeArchiveDoc(doc);
        return doc.identifier;
      }
    }
    if (docs[0]?.identifier) {
      idToIdentifier.set(bookId, docs[0].identifier);
      normalizeArchiveDoc(docs[0]);
      return docs[0].identifier;
    }
  } catch {
    // ignore lookup error
  }

  return null;
}

export async function fetchBookDetail(bookId: number): Promise<NormalizedBook | null> {
  const cached = detailCache.get(bookId);
  if (cached && cached.expiresAt > Date.now()) {
    return cached.data;
  }

  const existingPromise = inFlightDetail.get(bookId);
  if (existingPromise) return existingPromise;

  const promise = (async (): Promise<NormalizedBook | null> => {
    const identifier = await resolveIdentifierForBookId(bookId);
    if (!identifier) {
      detailCache.set(bookId, { data: null, expiresAt: Date.now() + 5 * 60 * 1000 });
      return null;
    }

    const afterLookup = detailCache.get(bookId);
    if (afterLookup && afterLookup.expiresAt > Date.now() && afterLookup.data) {
      return afterLookup.data;
    }

    const metaRes = await fetchJsonWithRetry(`https://archive.org/metadata/${encodeURIComponent(identifier)}`, 9000);
    if (metaRes.status === 404 || !metaRes.data) {
      detailCache.set(bookId, { data: null, expiresAt: Date.now() + 5 * 60 * 1000 });
      return null;
    }

    const meta = (metaRes.data as { metadata?: ArchiveDoc }).metadata;
    if (!meta?.title) {
      detailCache.set(bookId, { data: null, expiresAt: Date.now() + 5 * 60 * 1000 });
      return null;
    }

    const book = normalizeArchiveDoc({ ...meta, identifier });
    if (book) {
      detailCache.set(bookId, { data: book, expiresAt: Date.now() + DETAIL_TTL_MS });
    }
    return book;
  })();

  inFlightDetail.set(bookId, promise);
  try {
    return await promise;
  } finally {
    inFlightDetail.delete(bookId);
  }
}

function escapeXml(str: string): string {
  return str
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;');
}

function wrapLines(text: string, maxChars: number, maxLines: number): string[] {
  const words = text.trim().split(/\s+/);
  const lines: string[] = [];
  let current = '';
  for (const w of words) {
    if ((current + ' ' + w).trim().length <= maxChars) {
      current = (current + ' ' + w).trim();
    } else {
      if (current) lines.push(current);
      current = w;
      if (lines.length === maxLines - 1) break;
    }
  }
  if (current && lines.length < maxLines) lines.push(current);
  if (lines.length === maxLines && words.join(' ').length > lines.join(' ').length) {
    lines[maxLines - 1] = lines[maxLines - 1].slice(0, Math.max(0, maxChars - 3)) + '...';
  }
  return lines;
}

const COVER_PALETTES = [
  ['#1e293b', '#334155', '#f8fafc', '#cbd5e1'],
  ['#3f2e21', '#5c4033', '#fef3c7', '#fde68a'],
  ['#14362b', '#1e4d3b', '#ecfdf5', '#a7f3d0'],
  ['#312e81', '#3730a3', '#eef2ff', '#c7d2fe'],
  ['#4c1d24', '#6b2530', '#fff1f2', '#fecdd3'],
  ['#164e63', '#155e75', '#ecfeff', '#a5f3fc'],
];

function buildTypographicCoverSvg(bookId: number, title: string, author: string): Buffer {
  const [bg1, bg2, fg, accent] = COVER_PALETTES[Math.abs(bookId) % COVER_PALETTES.length];
  const titleLines = wrapLines(title || `Buku #${bookId}`, 16, 4);
  const authorLines = wrapLines(author || 'Edisi Terbuka', 22, 2);

  const titleSvg = titleLines
    .map(
      (line, idx) =>
        `<text x="150" y="${155 + idx * 32}" text-anchor="middle" fill="${fg}" font-family="Georgia, serif" font-size="22" font-weight="bold">${escapeXml(line)}</text>`
    )
    .join('');

  const authorSvg = authorLines
    .map(
      (line, idx) =>
        `<text x="150" y="${330 + idx * 20}" text-anchor="middle" fill="${accent}" font-family="Georgia, serif" font-size="14">${escapeXml(line)}</text>`
    )
    .join('');

  const svg = `<svg xmlns="http://www.w3.org/2000/svg" width="300" height="450" viewBox="0 0 300 450">
  <defs>
    <linearGradient id="g" x1="0" y1="0" x2="1" y2="1">
      <stop offset="0%" stop-color="${bg1}"/>
      <stop offset="100%" stop-color="${bg2}"/>
    </linearGradient>
  </defs>
  <rect width="300" height="450" fill="url(#g)" rx="8"/>
  <rect x="16" y="16" width="268" height="418" fill="none" stroke="${accent}" stroke-opacity="0.35" stroke-width="1.5" rx="4"/>
  <text x="150" y="56" text-anchor="middle" fill="${accent}" font-family="sans-serif" font-size="11" letter-spacing="3" font-weight="600">MYPERPUS • EDISI TERBUKA</text>
  <line x1="80" y1="74" x2="220" y2="74" stroke="${accent}" stroke-opacity="0.4" stroke-width="1"/>
  ${titleSvg}
  <line x1="100" y1="302" x2="200" y2="302" stroke="${accent}" stroke-opacity="0.35" stroke-width="1"/>
  ${authorSvg}
  <text x="150" y="410" text-anchor="middle" fill="${accent}" fill-opacity="0.7" font-family="sans-serif" font-size="10" letter-spacing="1.5">DOMAIN PUBLIK GRATIS</text>
</svg>`;

  return Buffer.from(svg, 'utf8');
}

export async function fetchBookCover(
  bookId: number,
  fallbackTitle?: string,
  fallbackAuthor?: string
): Promise<{ contentType: string; body: Buffer }> {
  const key = `${bookId}`;
  const cached = coverCache.get(key);
  if (cached && cached.expiresAt > Date.now()) {
    return cached.data;
  }

  const identifier = await resolveIdentifierForBookId(bookId);
  const detail = detailCache.get(bookId)?.data;
  const title = fallbackTitle || detail?.title || `Buku #${bookId}`;
  const author = fallbackAuthor || detail?.authors?.[0]?.name || 'Penulis Klasik';

  if (identifier) {
    try {
      const imgRes = await fetchRawWithRetry(`https://archive.org/services/img/${encodeURIComponent(identifier)}`, 5000, 1);
      // Only use Archive.org cover if it's a real image (> 6KB), not IA's 3.7KB generic icon
      if (
        imgRes.status === 200 &&
        imgRes.contentType.startsWith('image/') &&
        imgRes.body.length > 6000
      ) {
        const result = { contentType: imgRes.contentType, body: imgRes.body };
        coverCache.set(key, { data: result, expiresAt: Date.now() + COVER_TTL_MS });
        return result;
      }
    } catch {
      // fall through to clean SVG cover
    }
  }

  const svgResult = {
    contentType: 'image/svg+xml; charset=utf-8',
    body: buildTypographicCoverSvg(bookId, title, author),
  };
  coverCache.set(key, { data: svgResult, expiresAt: Date.now() + COVER_TTL_MS });
  return svgResult;
}

function stripGutenbergBoilerplate(rawText: string): string {
  let text = rawText.replace(/\r\n/g, '\n').replace(/\r/g, '\n');

  const startMatch = text.match(/\*\*\*\s*START OF (?:THIS|THE) PROJECT GUTENBERG EBOOK[^\n]*\*\*\*/i);
  if (startMatch && startMatch.index !== undefined) {
    text = text.slice(startMatch.index + startMatch[0].length);
  }

  const endMatch = text.match(/\*\*\*\s*END OF (?:THIS|THE) PROJECT GUTENBERG EBOOK[^\n]*\*\*\*/i);
  if (endMatch && endMatch.index !== undefined) {
    text = text.slice(0, endMatch.index);
  }

  // Collapse hard-wrapped single newlines into flowing paragraphs while keeping double-newline paragraph breaks
  const paragraphs = text
    .split(/\n{2,}/)
    .map((para) =>
      para
        .split('\n')
        .map((line) => line.trim())
        .filter(Boolean)
        .join(' ')
    )
    .filter(Boolean);

  return paragraphs.join('\n\n');
}

function paginateBookText(
  cleanText: string
): { pages: string[]; chapters: Array<{ title: string; page: number }> } {
  const TARGET_CHARS = 3400;
  const paragraphs = cleanText.split('\n\n').filter(Boolean);
  const pages: string[] = [];
  const chapters: Array<{ title: string; page: number }> = [];

  const chapterRegex = /^(chapter|book|part|act|letter|epilogue|prologue|preface|introduction)\b[^\n]{0,70}$/i;
  let currentParts: string[] = [];
  let currentLen = 0;

  for (const para of paragraphs) {
    const isHeading = para.length <= 80 && chapterRegex.test(para);

    // Start new page before major chapter if current page already has substantial content
    if (isHeading && currentLen >= 900) {
      pages.push(currentParts.join('\n\n'));
      currentParts = [];
      currentLen = 0;
    }

    if (isHeading && chapters.length < 150) {
      chapters.push({ title: para, page: pages.length + 1 });
    }

    currentParts.push(para);
    currentLen += para.length + 2;

    if (currentLen >= TARGET_CHARS) {
      pages.push(currentParts.join('\n\n'));
      currentParts = [];
      currentLen = 0;
    }
  }

  if (currentParts.length > 0) {
    pages.push(currentParts.join('\n\n'));
  }

  if (pages.length === 0) {
    pages.push('Konten teks buku ini tidak tersedia dalam format teks terbaca.');
  }

  return { pages, chapters };
}

async function loadFullParsedBook(bookId: number): Promise<ParsedBookText | null> {
  const cached = textCache.get(bookId);
  if (cached && cached.expiresAt > Date.now()) {
    return cached;
  }

  const existingPromise = inFlightText.get(bookId);
  if (existingPromise) return existingPromise;

  const promise = (async (): Promise<ParsedBookText | null> => {
    const detail = await fetchBookDetail(bookId);
    const identifier = detail?.ol_key || (await resolveIdentifierForBookId(bookId));
    if (!identifier) return null;

    const filesRes = await fetchJsonWithRetry(
      `https://archive.org/metadata/${encodeURIComponent(identifier)}/files`,
      10000
    );
    const files = ((filesRes.data as { result?: Array<{ name?: string; format?: string; size?: string }> }) || {}).result || [];

    // Prefer clean UTF-8/plain Gutenberg .txt over OCR _djvu.txt, excluding *_meta.txt
    const txtCandidates = files.filter(
      (f) =>
        f.name &&
        /\.txt$/i.test(f.name) &&
        !/_meta\.txt$/i.test(f.name) &&
        f.format !== 'Metadata'
    );
    const bestFile =
      txtCandidates.find((f) => /-0\.txt$/i.test(f.name!)) ||
      txtCandidates.find((f) => /-8\.txt$/i.test(f.name!)) ||
      txtCandidates.find((f) => f.format === 'Text' && !/_djvu\.txt$/i.test(f.name!)) ||
      txtCandidates.find((f) => !/_djvu\.txt$/i.test(f.name!)) ||
      txtCandidates[0];

    if (!bestFile?.name) return null;

    const downloadUrl = `https://archive.org/download/${encodeURIComponent(identifier)}/${encodeURIComponent(bestFile.name)}`;
    const dlRes = await fetchRawWithRetry(downloadUrl, 20000, 3);
    if (dlRes.status < 200 || dlRes.status >= 300 || dlRes.body.length === 0) {
      return null;
    }

    const rawText = dlRes.body.toString('utf8');
    const cleanText = stripGutenbergBoilerplate(rawText);
    const { pages, chapters } = paginateBookText(cleanText);

    // Keep text cache bounded (max 25 full books)
    if (textCache.size >= 25) {
      const oldestKey = textCache.keys().next().value;
      if (oldestKey !== undefined) textCache.delete(oldestKey);
    }

    const parsed: ParsedBookText = {
      identifier,
      title: detail?.title || `Buku #${bookId}`,
      authors: detail?.authors?.map((a) => a.name).join(', ') || 'Penulis Klasik',
      pages,
      chapters,
      totalCharacters: cleanText.length,
      expiresAt: Date.now() + TEXT_TTL_MS,
    };

    textCache.set(bookId, parsed);
    return parsed;
  })();

  inFlightText.set(bookId, promise);
  try {
    return await promise;
  } finally {
    inFlightText.delete(bookId);
  }
}

export async function fetchBookTextPage(bookId: number, requestedPage = 1): Promise<BookReaderPage | null> {
  const parsed = await loadFullParsedBook(bookId);
  if (!parsed) return null;

  const totalPages = parsed.pages.length;
  const page = Math.min(Math.max(1, requestedPage), totalPages);

  return {
    book_id: bookId,
    identifier: parsed.identifier,
    title: parsed.title,
    authors: parsed.authors,
    page,
    total_pages: totalPages,
    total_characters: parsed.totalCharacters,
    content: parsed.pages[page - 1],
    chapters: parsed.chapters,
  };
}
