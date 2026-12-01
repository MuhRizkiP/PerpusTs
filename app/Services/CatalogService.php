<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

class CatalogService
{
    private const LANG_MAP = [
        'eng' => 'en',
        'en' => 'en',
        'ind' => 'id',
        'id' => 'id',
        'fre' => 'fr',
        'fra' => 'fr',
        'ger' => 'de',
        'deu' => 'de',
        'spa' => 'es',
        'ita' => 'it',
        'dut' => 'nl',
        'nld' => 'nl',
        'por' => 'pt',
        'lat' => 'la',
    ];

    /**
     * @return array{count: int, page: int, has_next: bool, has_prev: bool, results: array<int, array<string, mixed>>}
     */
    public function fetchBooksList(string $search = '', string $topic = '', int $page = 1): array
    {
        $search = trim($search);
        $topic = strtolower(trim($topic));
        $page = max(1, $page);
        $cacheKey = 'catalog:list:' . md5("{$search}|{$topic}|{$page}");

        return Cache::remember($cacheKey, now()->addMinutes(15), function () use ($search, $topic, $page): array {
            $rows = 24;
            $q = $this->buildArchiveQuery($search, $topic);
            $response = $this->queryArchiveSearch($q, $rows, $page);

            if ($search !== '' && empty($response['docs'])) {
                $safeSearch = trim(str_replace(['"', '(', ')'], ' ', $search));
                $fallbackQuery = "mediatype:texts AND format:\"DjVuTXT\" AND ({$safeSearch})";
                $response = $this->queryArchiveSearch($fallbackQuery, $rows, $page);
            }

            $docs = $response['docs'] ?? [];
            $results = [];
            foreach ($docs as $doc) {
                $normalized = $this->normalizeArchiveDoc($doc, $topic !== '' ? $topic : null);
                if ($normalized !== null) {
                    $results[] = $normalized;
                }
            }

            $total = (int) ($response['numFound'] ?? count($results));
            $offset = ($page - 1) * $rows;

            return [
                'count' => $total,
                'page' => $page,
                'has_next' => ($offset + count($results)) < $total,
                'has_prev' => $page > 1,
                'results' => $results,
            ];
        });
    }

    /**
     * @return array<string, mixed>|null
     */
    public function fetchBookDetail(int $bookId): ?array
    {
        $cacheKey = "catalog:detail:{$bookId}";

        return Cache::remember($cacheKey, now()->addHour(), function () use ($bookId): ?array {
            $identifier = $this->resolveIdentifierForBookId($bookId);
            if ($identifier === null) {
                return null;
            }

            try {
                $res = Http::timeout(9)
                    ->retry(2, 200)
                    ->acceptJson()
                    ->get('https://archive.org/metadata/' . rawurlencode($identifier));

                if (! $res->successful()) {
                    return null;
                }

                $meta = $res->json('metadata');
                if (! is_array($meta) || empty($meta['title'])) {
                    return null;
                }

                $doc = [
                    'identifier' => $identifier,
                    'title' => $meta['title'],
                    'creator' => $meta['creator'] ?? null,
                    'subject' => $meta['subject'] ?? null,
                    'description' => $meta['description'] ?? null,
                    'language' => $meta['language'] ?? null,
                ];

                return $this->normalizeArchiveDoc($doc);
            } catch (Throwable) {
                return null;
            }
        });
    }

    /**
     * @return array{content_type: string, body: string}
     */
    public function fetchBookCover(int $bookId, ?string $title = null, ?string $author = null): array
    {
        $identifier = Cache::get("catalog:id_map:{$bookId}");
        if (! is_string($identifier) || $identifier === '') {
            $detail = $this->fetchBookDetail($bookId);
            $identifier = $detail['ol_key'] ?? null;
        }

        if (is_string($identifier) && $identifier !== '') {
            $cacheKey = "catalog:cover:{$identifier}";
            $cached = Cache::get($cacheKey);
            if (is_array($cached) && isset($cached['content_type'], $cached['body'])) {
                return $cached;
            }

            try {
                $res = Http::timeout(6)
                    ->get('https://archive.org/services/img/' . rawurlencode($identifier));

                $contentType = $res->header('Content-Type') ?: 'image/jpeg';
                if ($res->successful() && str_starts_with($contentType, 'image/') && strlen($res->body()) > 500) {
                    $payload = [
                        'content_type' => $contentType,
                        'body' => base64_encode($res->body()),
                    ];
                    Cache::put($cacheKey, $payload, now()->addDay());

                    return [
                        'content_type' => $contentType,
                        'body' => $res->body(),
                    ];
                }
            } catch (Throwable) {
                // Fall back to generated SVG cover
            }
        }

        return [
            'content_type' => 'image/svg+xml; charset=utf-8',
            'body' => $this->generateFallbackSvgCover($title ?: "Buku #{$bookId}", $author ?: 'MYPERPUS'),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function fetchBookTextPage(int $bookId, int $requestedPage = 1): ?array
    {
        $parsed = Cache::remember("catalog:text:{$bookId}", now()->addHour(), function () use ($bookId): ?array {
            $detail = $this->fetchBookDetail($bookId);
            $identifier = $detail['ol_key'] ?? $this->resolveIdentifierForBookId($bookId);
            if (! is_string($identifier) || $identifier === '') {
                return null;
            }

            try {
                $filesRes = Http::timeout(10)
                    ->retry(2, 200)
                    ->acceptJson()
                    ->get('https://archive.org/metadata/' . rawurlencode($identifier) . '/files');

                if (! $filesRes->successful()) {
                    return null;
                }

                $files = $filesRes->json('result') ?? [];
                $txtCandidates = array_values(array_filter($files, static function (mixed $file): bool {
                    if (! is_array($file) || empty($file['name'])) {
                        return false;
                    }
                    $name = (string) $file['name'];

                    return (bool) preg_match('/\.txt$/i', $name)
                        && ! preg_match('/_meta\.txt$/i', $name)
                        && ($file['format'] ?? '') !== 'Metadata';
                }));

                $bestFile = $this->pickBestTextFile($txtCandidates);
                if ($bestFile === null) {
                    return null;
                }

                $downloadUrl = 'https://archive.org/download/' . rawurlencode($identifier) . '/' . rawurlencode($bestFile);
                $dlRes = Http::timeout(20)->retry(2, 300)->get($downloadUrl);
                if (! $dlRes->successful() || $dlRes->body() === '') {
                    return null;
                }

                $cleanText = $this->stripGutenbergBoilerplate($dlRes->body());
                ['pages' => $pages, 'chapters' => $chapters] = $this->paginateBookText($cleanText);

                $authors = 'Penulis Klasik';
                if (! empty($detail['authors']) && is_array($detail['authors'])) {
                    $authors = implode(', ', array_map(static fn (array $a): string => (string) ($a['name'] ?? ''), $detail['authors']));
                }

                return [
                    'identifier' => $identifier,
                    'title' => (string) ($detail['title'] ?? "Buku #{$bookId}"),
                    'authors' => $authors,
                    'pages' => $pages,
                    'chapters' => $chapters,
                    'total_characters' => mb_strlen($cleanText),
                ];
            } catch (Throwable) {
                return null;
            }
        });

        if (! is_array($parsed) || empty($parsed['pages'])) {
            return null;
        }

        $totalPages = count($parsed['pages']);
        $page = min(max(1, $requestedPage), $totalPages);

        return [
            'book_id' => $bookId,
            'identifier' => $parsed['identifier'],
            'title' => $parsed['title'],
            'authors' => $parsed['authors'],
            'page' => $page,
            'total_pages' => $totalPages,
            'total_characters' => $parsed['total_characters'],
            'content' => $parsed['pages'][$page - 1],
            'chapters' => $parsed['chapters'],
        ];
    }

    /**
     * @return array{numFound?: int, docs?: array<int, array<string, mixed>>}
     */
    private function queryArchiveSearch(string $query, int $rows, int $page): array
    {
        try {
            $res = Http::timeout(10)
                ->retry(2, 200)
                ->acceptJson()
                ->get('https://archive.org/advancedsearch.php', [
                    'q' => $query,
                    'fl' => ['identifier', 'title', 'creator', 'downloads', 'subject', 'description', 'language'],
                    'sort' => ['downloads desc'],
                    'rows' => $rows,
                    'page' => $page,
                    'output' => 'json',
                ]);

            if (! $res->successful()) {
                return [];
            }

            $response = $res->json('response');

            return is_array($response) ? $response : [];
        } catch (Throwable) {
            return [];
        }
    }

    private function buildArchiveQuery(string $search, string $topic): string
    {
        $base = 'collection:gutenberg AND mediatype:texts AND language:eng AND NOT subject:erotica AND NOT title:("My Secret Life" OR "Mutzenbacher" OR "Fanny Hill")';

        if ($search !== '') {
            $safeSearch = trim(str_replace(['"', '(', ')'], ' ', $search));

            return "{$base} AND (title:({$safeSearch}) OR creator:({$safeSearch}) OR subject:({$safeSearch}) OR {$safeSearch})";
        }

        if ($topic === 'adventure') {
            return "{$base} AND (subject:adventure OR subject:\"sea stories\" OR subject:\"adventure stories\")";
        }

        if ($topic === 'romance') {
            return "{$base} AND (subject:romance OR subject:\"love stories\" OR title:(pride OR jane OR love))";
        }

        if ($topic !== '') {
            $safeTopic = str_replace('"', '', $topic);

            return "{$base} AND subject:\"{$safeTopic}\"";
        }

        return "{$base} AND (subject:\"Detective and mystery stories\" OR subject:\"Science fiction\" OR subject:\"Fantasy literature\" OR subject:\"Horror tales\" OR subject:\"English fiction\")";
    }

    private function resolveIdentifierForBookId(int $bookId): ?string
    {
        $mapped = Cache::get("catalog:id_map:{$bookId}");
        if (is_string($mapped) && $mapped !== '') {
            return $mapped;
        }

        $padded = str_pad((string) $bookId, 5, '0', STR_PAD_LEFT);
        $query = "collection:gutenberg AND (identifier:*{$padded}gut OR identifier:*{$bookId}gut)";
        $response = $this->queryArchiveSearch($query, 3, 1);
        $docs = $response['docs'] ?? [];

        foreach ($docs as $doc) {
            $identifier = $doc['identifier'] ?? null;
            if (! is_string($identifier)) {
                continue;
            }
            if (preg_match('/(\d+)gut$/i', $identifier, $m) && (int) $m[1] === $bookId) {
                Cache::put("catalog:id_map:{$bookId}", $identifier, now()->addDays(7));
                $this->normalizeArchiveDoc($doc);

                return $identifier;
            }
        }

        if (! empty($docs[0]['identifier'])) {
            $identifier = (string) $docs[0]['identifier'];
            Cache::put("catalog:id_map:{$bookId}", $identifier, now()->addDays(7));

            return $identifier;
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $doc
     * @return array<string, mixed>|null
     */
    private function normalizeArchiveDoc(array $doc, ?string $fallbackTopic = null): ?array
    {
        $identifier = $doc['identifier'] ?? null;
        $title = $doc['title'] ?? null;
        if (! is_string($identifier) || $identifier === '' || empty($title)) {
            return null;
        }

        $titleStr = is_array($title) ? (string) ($title[0] ?? '') : (string) $title;
        $id = $this->identifierToNumericId($identifier);
        Cache::put("catalog:id_map:{$id}", $identifier, now()->addDays(7));

        $authorsRaw = is_array($doc['creator'] ?? null)
            ? $doc['creator']
            : (! empty($doc['creator']) ? [(string) $doc['creator']] : []);
        $authors = array_values(array_filter(array_map(static fn (mixed $a): string => trim((string) $a), $authorsRaw)));
        if ($authors === []) {
            $authors = ['Penulis Klasik'];
        }

        $subjectsRaw = is_array($doc['subject'] ?? null)
            ? $doc['subject']
            : (! empty($doc['subject']) ? [(string) $doc['subject']] : []);
        $subjects = array_slice(array_values(array_filter(array_map(static fn (mixed $s): string => trim((string) $s), $subjectsRaw))), 0, 8);

        $langsRaw = is_array($doc['language'] ?? null)
            ? $doc['language']
            : (! empty($doc['language']) ? [(string) $doc['language']] : ['eng']);
        $languages = array_values(array_unique(array_map(static function (mixed $l): string {
            $key = strtolower(trim((string) $l));

            return self::LANG_MAP[$key] ?? substr($key, 0, 2);
        }, $langsRaw)));

        $descRaw = is_array($doc['description'] ?? null) ? ($doc['description'][0] ?? '') : ($doc['description'] ?? '');
        $desc = trim(strip_tags((string) $descRaw));

        return [
            'id' => $id,
            'ol_key' => $identifier,
            'title' => $titleStr,
            'authors' => array_map(static fn (string $name): array => ['name' => $name], $authors),
            'author_names' => implode(', ', $authors),
            'subjects' => $subjects,
            'bookshelves' => $this->toCategoryShelves($subjects, $fallbackTopic),
            'languages' => $languages !== [] ? $languages : ['en'],
            'download_count' => (int) ($doc['downloads'] ?? 1000),
            'summaries' => $desc !== '' ? [$desc] : [],
            'cover_url' => route('books.cover', ['id' => $id, 'title' => $titleStr, 'author' => implode(', ', $authors)]),
        ];
    }

    private function identifierToNumericId(string $identifier): int
    {
        if (preg_match('/(\d+)gut$/i', $identifier, $m)) {
            $num = (int) $m[1];
            if ($num > 0) {
                return $num;
            }
        }

        $hash = crc32($identifier);

        return 10_000_000 + ($hash % 2_000_000_000);
    }

    /**
     * @param  array<int, string>  $subjects
     * @return array<int, string>
     */
    private function toCategoryShelves(array $subjects, ?string $fallbackTopic = null): array
    {
        $shelves = [];
        $joined = strtolower(implode(' ', $subjects));
        $checks = [
            'Adventure' => ['adventure', 'sea stories'],
            'Romance' => ['romance', 'love'],
            'Mystery' => ['detective', 'mystery'],
            'Science Fiction' => ['science fiction'],
            'Fantasy' => ['fantasy'],
            'Horror' => ['horror', 'ghost'],
        ];

        foreach ($checks as $label => $keywords) {
            foreach ($keywords as $keyword) {
                if (str_contains($joined, $keyword)) {
                    $shelves[] = $label;
                    break;
                }
            }
        }

        if ($shelves === [] && $fallbackTopic !== null) {
            $shelves[] = ucfirst($fallbackTopic);
        }

        return $shelves !== [] ? array_values(array_unique($shelves)) : ['Klasik'];
    }

    /**
     * @param  array<int, array<string, mixed>>  $candidates
     */
    private function pickBestTextFile(array $candidates): ?string
    {
        $patterns = [
            static fn (array $f): bool => (bool) preg_match('/-0\.txt$/i', (string) $f['name']),
            static fn (array $f): bool => (bool) preg_match('/-8\.txt$/i', (string) $f['name']),
            static fn (array $f): bool => ($f['format'] ?? '') === 'Text' && ! preg_match('/_djvu\.txt$/i', (string) $f['name']),
            static fn (array $f): bool => ! preg_match('/_djvu\.txt$/i', (string) $f['name']),
        ];

        foreach ($patterns as $matcher) {
            foreach ($candidates as $file) {
                if ($matcher($file)) {
                    return (string) $file['name'];
                }
            }
        }

        return isset($candidates[0]['name']) ? (string) $candidates[0]['name'] : null;
    }

    private function stripGutenbergBoilerplate(string $rawText): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $rawText);

        if (preg_match('/\*\*\*\s*START OF (?:THE|THIS) PROJECT GUTENBERG EBOOK[^\n]*\n/i', $text, $m, PREG_OFFSET_CAPTURE)) {
            $text = substr($text, $m[0][1] + strlen($m[0][0]));
        }

        if (preg_match('/\*\*\*\s*END OF (?:THE|THIS) PROJECT GUTENBERG EBOOK/i', $text, $m, PREG_OFFSET_CAPTURE)) {
            $text = substr($text, 0, $m[0][1]);
        }

        $blocks = preg_split("/\n{2,}/", trim($text)) ?: [];
        $paragraphs = [];
        foreach ($blocks as $block) {
            $lines = array_filter(array_map('trim', explode("\n", $block)));
            if ($lines !== []) {
                $paragraphs[] = implode(' ', $lines);
            }
        }

        return implode("\n\n", $paragraphs);
    }

    /**
     * @return array{pages: array<int, string>, chapters: array<int, array{title: string, page: int}>}
     */
    private function paginateBookText(string $cleanText): array
    {
        $targetChars = 3400;
        $paragraphs = array_values(array_filter(explode("\n\n", $cleanText)));
        $pages = [];
        $chapters = [];
        $currentParts = [];
        $currentLen = 0;

        foreach ($paragraphs as $para) {
            $isHeading = mb_strlen($para) <= 80
                && (bool) preg_match('/^(chapter|book|part|act|letter|epilogue|prologue|preface|introduction)\b[^\n]{0,70}$/i', $para);

            if ($isHeading && $currentLen >= 900) {
                $pages[] = implode("\n\n", $currentParts);
                $currentParts = [];
                $currentLen = 0;
            }

            if ($isHeading && count($chapters) < 150) {
                $chapters[] = ['title' => $para, 'page' => count($pages) + 1];
            }

            $currentParts[] = $para;
            $currentLen += mb_strlen($para) + 2;

            if ($currentLen >= $targetChars) {
                $pages[] = implode("\n\n", $currentParts);
                $currentParts = [];
                $currentLen = 0;
            }
        }

        if ($currentParts !== []) {
            $pages[] = implode("\n\n", $currentParts);
        }

        if ($pages === []) {
            $pages[] = 'Konten teks buku ini tidak tersedia dalam format teks terbaca.';
        }

        return ['pages' => $pages, 'chapters' => $chapters];
    }

    private function generateFallbackSvgCover(string $title, string $author): string
    {
        $safeTitle = htmlspecialchars(mb_strimwidth($title, 0, 42, '...'), ENT_QUOTES, 'UTF-8');
        $safeAuthor = htmlspecialchars(mb_strimwidth($author, 0, 32, '...'), ENT_QUOTES, 'UTF-8');

        return <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" width="320" height="480" viewBox="0 0 320 480">
  <defs>
    <linearGradient id="bg" x1="0" y1="0" x2="1" y2="1">
      <stop offset="0%" stop-color="#1e293b"/>
      <stop offset="100%" stop-color="#0f172a"/>
    </linearGradient>
  </defs>
  <rect width="320" height="480" fill="url(#bg)"/>
  <rect x="20" y="20" width="280" height="440" rx="12" fill="none" stroke="#475569" stroke-width="2"/>
  <text x="160" y="90" text-anchor="middle" fill="#38bdf8" font-family="sans-serif" font-size="14" font-weight="bold">MYPERPUS</text>
  <text x="160" y="220" text-anchor="middle" fill="#f8fafc" font-family="serif" font-size="20" font-weight="bold">{$safeTitle}</text>
  <text x="160" y="265" text-anchor="middle" fill="#94a3b8" font-family="sans-serif" font-size="14">{$safeAuthor}</text>
</svg>
SVG;
    }
}
