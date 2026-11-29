import 'dotenv/config';
import express, { NextFunction, Request, Response } from 'express';
import path from 'node:path';
import { and, asc, avg, count, desc, eq, gte, ilike, ne, or } from 'drizzle-orm';
import { db } from './src/db/index.ts';
import {
  announcements,
  auditLogs,
  bookmarks,
  collectionItems,
  collections,
  featuredBooks,
  hiddenBooks,
  readingHistory,
  readingStatus,
  reviews,
  users,
} from './src/db/schema.ts';
import { AuthRequest, requireAdmin, requireAuth } from './src/middleware/auth.ts';
import { fetchBookCover, fetchBookDetail, fetchBooksList, fetchBookTextPage } from './src/services/openlibrary.ts';

const app = express();
const PORT = 3000;
const HOST = '0.0.0.0';

app.set('view engine', 'ejs');
app.set('views', path.join(process.cwd(), 'views'));

app.use(express.json({ limit: '1mb' }));
app.use(express.urlencoded({ extended: true }));
app.use(express.static(path.join(process.cwd(), 'public'), { index: false }));

// ── Response Helpers ──────────────────────────────────────────
function ok(res: Response, message: string, data: unknown = null, status = 200) {
  const payload: Record<string, unknown> = { success: true, message };
  if (data !== null) payload.data = data;
  return res.status(status).json(payload);
}

function fail(res: Response, message: string, status = 400, errors: string[] | null = null) {
  const payload: Record<string, unknown> = { success: false, message };
  if (errors !== null) payload.errors = errors;
  return res.status(status).json(payload);
}

function parsePagination(req: Request, defaultLimit = 10, maxLimit = 50) {
  const page = Math.max(1, parseInt(String(req.query.page ?? '1'), 10) || 1);
  let limit = parseInt(String(req.query.limit ?? String(defaultLimit)), 10) || defaultLimit;
  if (limit < 1) limit = defaultLimit;
  if (limit > maxLimit) limit = maxLimit;
  const offset = (page - 1) * limit;
  return { page, limit, offset };
}

function paginated(
  res: Response,
  message: string,
  items: unknown[],
  total: number,
  page: number,
  limit: number,
  extra: Record<string, unknown> = {}
) {
  const totalPages = Math.max(1, Math.ceil(total / limit));
  return res.status(200).json({
    success: true,
    message,
    data: items,
    pagination: {
      page,
      limit,
      total,
      totalPages,
      hasNext: page < totalPages,
      hasPrev: page > 1,
    },
    ...extra,
  });
}

function stripTags(val: unknown): string {
  return String(val ?? '').replace(/<[^>]*>/g, '');
}

function parsePositiveInt(val: unknown): number | null {
  const num = Number(val);
  if (!Number.isInteger(num) || num <= 0) return null;
  return num;
}

async function recordAudit(
  adminId: number,
  action: string,
  targetType: string,
  targetId: unknown = null,
  detail: unknown = null
) {
  try {
    await db.insert(auditLogs).values({
      adminId,
      action,
      targetType,
      targetId: targetId !== null && targetId !== undefined ? String(targetId) : null,
      detail:
        detail && typeof detail === 'object'
          ? JSON.stringify(detail)
          : detail !== null && detail !== undefined
            ? String(detail)
            : null,
    });
  } catch (error) {
    console.error('Failed to write audit log:', error);
  }
}

// ── Web Views (EJS) ───────────────────────────────────────────
const userPages = [
  ['/', 'index'],
  ['/index.html', 'index'],
  ['/explore', 'explore'],
  ['/explore.html', 'explore'],
  ['/detail', 'detail'],
  ['/detail.html', 'detail'],
  ['/reader', 'reader'],
  ['/reader.html', 'reader'],
  ['/library', 'library'],
  ['/library.html', 'library'],
  ['/login', 'login'],
  ['/login.html', 'login'],
  ['/register', 'register'],
  ['/register.html', 'register'],
  ['/profile', 'profile'],
  ['/profile.html', 'profile'],
] as const;

for (const [routePath, viewName] of userPages) {
  app.get(routePath, (_req, res) => res.render(viewName));
}

const adminPages = [
  ['/admin', 'admin/index'],
  ['/admin/', 'admin/index'],
  ['/admin/index.html', 'admin/index'],
  ['/admin/users', 'admin/users'],
  ['/admin/users.html', 'admin/users'],
  ['/admin/reviews', 'admin/reviews'],
  ['/admin/reviews.html', 'admin/reviews'],
  ['/admin/featured', 'admin/featured'],
  ['/admin/featured.html', 'admin/featured'],
  ['/admin/hidden', 'admin/hidden'],
  ['/admin/hidden.html', 'admin/hidden'],
  ['/admin/announcements', 'admin/announcements'],
  ['/admin/announcements.html', 'admin/announcements'],
  ['/admin/logs', 'admin/logs'],
  ['/admin/logs.html', 'admin/logs'],
] as const;

for (const [routePath, viewName] of adminPages) {
  app.get(routePath, (_req, res) => res.render(viewName));
}

// ── Health Check ──────────────────────────────────────────────
app.get('/api/health', (_req, res) => {
  res.json({
    success: true,
    message: 'Server MYPERPUS berjalan dengan baik',
    timestamp: new Date().toISOString(),
  });
});

// ── Book Catalog API (Open Library with Cache) ────────────────
async function handleBookList(req: Request, res: Response) {
  try {
    const search = typeof req.query.search === 'string' ? req.query.search : '';
    const topic = typeof req.query.topic === 'string' ? req.query.topic : '';
    const page = Math.max(1, parseInt(String(req.query.page ?? '1'), 10) || 1);
    const data = await fetchBooksList({ search, topic, page });
    return res.json(data);
  } catch (error) {
    console.error('Open Library list error:', error);
    return fail(res, 'Gagal mengambil data katalog buku.', 502);
  }
}

async function handleBookDetail(req: Request, res: Response) {
  const idStr = String(req.params.id);
  if (!/^\d+$/.test(idStr)) {
    return fail(res, 'ID buku tidak valid.', 400);
  }
  try {
    const book = await fetchBookDetail(Number(idStr));
    if (!book) {
      return fail(res, 'Buku tidak ditemukan.', 404);
    }
    return res.json(book);
  } catch (error) {
    console.error('Open Library detail error:', error);
    return fail(res, 'Gagal mengambil detail buku.', 502);
  }
}

app.get('/api/books', handleBookList);
app.get('/api/books/:id/cover', async (req: Request, res: Response) => {
  const bId = parsePositiveInt(req.params.id);
  if (!bId) return fail(res, 'ID buku tidak valid.', 400);
  try {
    const title = typeof req.query.title === 'string' ? req.query.title : undefined;
    const author = typeof req.query.author === 'string' ? req.query.author : undefined;
    const cover = await fetchBookCover(bId, title, author);
    res.setHeader('Content-Type', cover.contentType);
    res.setHeader('Cache-Control', 'public, max-age=86400');
    return res.send(cover.body);
  } catch (error) {
    console.error('Book cover error:', error);
    return fail(res, 'Gagal memuat sampul buku.', 502);
  }
});
app.get('/api/books/:id/read', async (req: Request, res: Response) => {
  const bId = parsePositiveInt(req.params.id);
  if (!bId) return fail(res, 'ID buku tidak valid.', 400);
  const page = Math.max(1, parseInt(String(req.query.page ?? '1'), 10) || 1);
  try {
    const data = await fetchBookTextPage(bId, page);
    if (!data) {
      return fail(res, 'Teks lengkap buku tidak tersedia.', 404);
    }
    return ok(res, 'Halaman buku berhasil dimuat', data);
  } catch (error) {
    console.error('Book reader error:', error);
    return fail(res, 'Gagal memuat isi buku.', 502);
  }
});
app.get('/api/books/:id', handleBookDetail);
app.get('/api/gutendex/books', handleBookList);
app.get('/api/gutendex/books/:id', handleBookDetail);

// ── Auth & Profile Routes (Firebase Auth + PostgreSQL) ────────
app.get('/api/auth/profile', requireAuth, (req: AuthRequest, res) => {
  const user = req.dbUser!;
  return ok(res, 'Profil berhasil dimuat', {
    id: user.id,
    uid: user.uid,
    username: user.username,
    email: user.email,
    role: user.role || 'user',
    is_active: user.isActive ? 1 : 0,
    full_name: user.fullName,
    bio: user.bio,
    last_login_at: user.lastLoginAt,
    created_at: user.createdAt,
  });
});

app.post('/api/auth/logout', requireAuth, (_req, res) => {
  return ok(res, 'Logout berhasil.');
});

app.put('/api/auth/profile', requireAuth, async (req: AuthRequest, res) => {
  const user = req.dbUser!;
  const body = req.body ?? {};
  const updates: Partial<typeof users.$inferInsert> = {};

  try {
    if (Object.prototype.hasOwnProperty.call(body, 'username')) {
      const raw = String(body.username ?? '').trim();
      if (raw.length < 3 || raw.length > 50 || !/^[a-zA-Z0-9_-]+$/.test(raw)) {
        return fail(res, 'Username tidak valid (3-50 karakter, huruf/angka/_/-)', 400);
      }
      const clean = stripTags(raw).trim().toLowerCase();
      const dup = await db
        .select({ id: users.id })
        .from(users)
        .where(and(eq(users.username, clean), ne(users.id, user.id)))
        .limit(1);

      if (dup.length > 0) {
        return fail(res, 'Username sudah digunakan oleh pengguna lain', 409);
      }
      updates.username = clean;
    }

    if (Object.prototype.hasOwnProperty.call(body, 'full_name')) {
      const cleanName = body.full_name ? stripTags(body.full_name).trim().slice(0, 100) : null;
      updates.fullName = cleanName;
      if (cleanName) updates.name = cleanName;
    }

    if (Object.prototype.hasOwnProperty.call(body, 'bio')) {
      updates.bio = body.bio ? stripTags(body.bio).trim().slice(0, 500) : null;
    }

    if (Object.keys(updates).length === 0) {
      return fail(res, 'Tidak ada data yang diperbarui', 400);
    }

    updates.updatedAt = new Date();
    const updatedRows = await db.update(users).set(updates).where(eq(users.id, user.id)).returning();
    const updated = updatedRows[0];

    return ok(res, 'Profil berhasil diperbarui', {
      id: updated.id,
      uid: updated.uid,
      username: updated.username,
      email: updated.email,
      role: updated.role,
      is_active: updated.isActive ? 1 : 0,
      full_name: updated.fullName,
      bio: updated.bio,
      created_at: updated.createdAt,
      updated_at: updated.updatedAt,
    });
  } catch (error) {
    console.error('Profile update failed:', error);
    return fail(res, 'Gagal memperbarui profil.', 500);
  }
});

app.delete('/api/auth/account', requireAuth, async (req: AuthRequest, res) => {
  const user = req.dbUser!;
  try {
    if (user.role === 'admin') {
      const activeAdmins = await db
        .select({ total: count() })
        .from(users)
        .where(and(eq(users.role, 'admin'), eq(users.isActive, true)));
      if (Number(activeAdmins[0]?.total ?? 0) <= 1) {
        return fail(res, 'Tidak dapat menghapus akun. Harus tersisa minimal satu Administrator aktif.', 400);
      }
    }

    await db.delete(users).where(eq(users.id, user.id));
    return ok(res, 'Akun Anda dan seluruh data terkait telah berhasil dihapus secara permanen.');
  } catch (error) {
    console.error('Account delete failed:', error);
    return fail(res, 'Gagal menghapus akun.', 500);
  }
});

// ── Public Catalog & Announcements ────────────────────────────
app.get('/api/catalog/featured', async (_req, res) => {
  try {
    const rows = await db
      .select({
        book_id: featuredBooks.bookId,
        title: featuredBooks.title,
        cover: featuredBooks.cover,
        authors: featuredBooks.authors,
        note: featuredBooks.note,
        sort_order: featuredBooks.sortOrder,
      })
      .from(featuredBooks)
      .orderBy(asc(featuredBooks.sortOrder), desc(featuredBooks.createdAt))
      .limit(12);
    return ok(res, 'Buku pilihan berhasil dimuat', rows);
  } catch (error) {
    console.error('Public featured error:', error);
    return fail(res, 'Gagal memuat buku pilihan.', 500);
  }
});

app.get('/api/catalog/hidden', async (_req, res) => {
  try {
    const rows = await db.select({ bookId: hiddenBooks.bookId }).from(hiddenBooks);
    return ok(
      res,
      'Daftar buku tersembunyi',
      rows.map((r) => r.bookId)
    );
  } catch (error) {
    console.error('Public hidden error:', error);
    return fail(res, 'Gagal memuat daftar buku tersembunyi.', 500);
  }
});

app.get('/api/announcements/active', async (_req, res) => {
  try {
    const rows = await db
      .select({
        id: announcements.id,
        title: announcements.title,
        content: announcements.content,
        created_at: announcements.createdAt,
      })
      .from(announcements)
      .where(eq(announcements.isActive, true))
      .orderBy(desc(announcements.createdAt))
      .limit(5);
    return ok(res, 'Pengumuman aktif', rows);
  } catch (error) {
    console.error('Public announcements error:', error);
    return fail(res, 'Gagal memuat pengumuman.', 500);
  }
});

app.get('/api/books/:bookId/reviews', async (req, res) => {
  const bId = parsePositiveInt(req.params.bookId);
  if (!bId) return fail(res, 'ID buku tidak valid', 400);

  const { page, limit, offset } = parsePagination(req, 10, 50);

  try {
    const whereCond = and(eq(reviews.bookId, bId), eq(reviews.status, 'visible'));

    const statsRows = await db
      .select({
        total: count(),
        avgRating: avg(reviews.rating),
      })
      .from(reviews)
      .where(whereCond);

    const total = Number(statsRows[0]?.total ?? 0);
    const avgVal = statsRows[0]?.avgRating ? Math.round(Number(statsRows[0].avgRating) * 10) / 10 : 0;

    const rows = await db
      .select({
        id: reviews.id,
        user_id: reviews.userId,
        rating: reviews.rating,
        content: reviews.content,
        created_at: reviews.createdAt,
        updated_at: reviews.updatedAt,
        username: users.username,
        full_name: users.fullName,
      })
      .from(reviews)
      .leftJoin(users, eq(reviews.userId, users.id))
      .where(whereCond)
      .orderBy(desc(reviews.createdAt))
      .limit(limit)
      .offset(offset);

    const items = rows.map((r) => ({
      ...r,
      username: r.username ?? 'Anonim',
    }));

    return paginated(res, 'Ulasan buku berhasil dimuat', items, total, page, limit, {
      stats: { average_rating: avgVal, total_reviews: total },
    });
  } catch (error) {
    console.error('Book reviews error:', error);
    return fail(res, 'Gagal memuat ulasan buku.', 500);
  }
});

// ── User Protected Routes ─────────────────────────────────────
app.get('/api/bookmarks', requireAuth, async (req: AuthRequest, res) => {
  try {
    const rows = await db
      .select({
        id: bookmarks.id,
        book_id: bookmarks.bookId,
        title: bookmarks.title,
        cover: bookmarks.cover,
        authors: bookmarks.authors,
        created_at: bookmarks.createdAt,
      })
      .from(bookmarks)
      .where(eq(bookmarks.userId, req.dbUser!.id))
      .orderBy(desc(bookmarks.createdAt));
    return ok(res, 'Daftar bookmark berhasil dimuat', rows);
  } catch (error) {
    console.error('Get bookmarks error:', error);
    return fail(res, 'Gagal memuat bookmark.', 500);
  }
});

app.post('/api/bookmarks', requireAuth, async (req: AuthRequest, res) => {
  const bookId = parsePositiveInt(req.body?.book_id);
  const title = req.body?.title;
  if (!bookId) return fail(res, 'ID buku tidak valid', 400);
  if (!title || typeof title !== 'string' || !title.trim()) return fail(res, 'Judul buku wajib diisi', 400);

  const cleanTitle = stripTags(title).trim().slice(0, 255);
  const cleanCover = typeof req.body?.cover === 'string' ? req.body.cover.trim() : '';
  const cleanAuthors = typeof req.body?.authors === 'string' ? stripTags(req.body.authors).trim().slice(0, 255) : '';

  try {
    const result = await db
      .insert(bookmarks)
      .values({
        userId: req.dbUser!.id,
        bookId,
        title: cleanTitle,
        cover: cleanCover,
        authors: cleanAuthors,
        createdAt: new Date(),
      })
      .onConflictDoUpdate({
        target: [bookmarks.userId, bookmarks.bookId],
        set: {
          title: cleanTitle,
          cover: cleanCover,
          authors: cleanAuthors,
          createdAt: new Date(),
        },
      })
      .returning();

    const bm = result[0];
    return ok(
      res,
      'Buku berhasil ditambahkan ke bookmark',
      { id: bm.id, book_id: bm.bookId, title: bm.title },
      201
    );
  } catch (error) {
    console.error('Add bookmark error:', error);
    return fail(res, 'Gagal menyimpan bookmark.', 500);
  }
});

app.delete('/api/bookmarks/:bookId', requireAuth, async (req: AuthRequest, res) => {
  const bId = parsePositiveInt(req.params.bookId);
  if (!bId) return fail(res, 'ID buku tidak valid', 400);

  try {
    const deleted = await db
      .delete(bookmarks)
      .where(and(eq(bookmarks.userId, req.dbUser!.id), eq(bookmarks.bookId, bId)))
      .returning({ id: bookmarks.id });
    return ok(res, 'Bookmark berhasil dihapus', { deleted: deleted.length > 0, book_id: bId });
  } catch (error) {
    console.error('Delete bookmark error:', error);
    return fail(res, 'Gagal menghapus bookmark.', 500);
  }
});

app.get('/api/history', requireAuth, async (req: AuthRequest, res) => {
  try {
    const rows = await db
      .select({
        id: readingHistory.id,
        book_id: readingHistory.bookId,
        title: readingHistory.title,
        cover: readingHistory.cover,
        authors: readingHistory.authors,
        last_read_at: readingHistory.lastReadAt,
        read_count: readingHistory.readCount,
      })
      .from(readingHistory)
      .where(eq(readingHistory.userId, req.dbUser!.id))
      .orderBy(desc(readingHistory.lastReadAt))
      .limit(50);
    return ok(res, 'Riwayat bacaan berhasil dimuat', rows);
  } catch (error) {
    console.error('Get history error:', error);
    return fail(res, 'Gagal memuat riwayat bacaan.', 500);
  }
});

app.post('/api/history', requireAuth, async (req: AuthRequest, res) => {
  const bookId = parsePositiveInt(req.body?.book_id);
  const title = req.body?.title;
  if (!bookId) return fail(res, 'ID buku tidak valid', 400);
  if (!title || typeof title !== 'string' || !title.trim()) return fail(res, 'Judul buku wajib diisi', 400);

  const userId = req.dbUser!.id;
  const cleanTitle = stripTags(title).trim().slice(0, 255);
  const cleanCover = typeof req.body?.cover === 'string' ? req.body.cover.trim() : '';
  const cleanAuthors = typeof req.body?.authors === 'string' ? stripTags(req.body.authors).trim().slice(0, 255) : '';

  try {
    const existing = await db
      .select({ id: readingHistory.id, readCount: readingHistory.readCount })
      .from(readingHistory)
      .where(and(eq(readingHistory.userId, userId), eq(readingHistory.bookId, bookId)))
      .limit(1);

    if (existing[0]) {
      await db
        .update(readingHistory)
        .set({
          title: cleanTitle,
          cover: cleanCover,
          authors: cleanAuthors,
          lastReadAt: new Date(),
          readCount: existing[0].readCount + 1,
        })
        .where(eq(readingHistory.id, existing[0].id));
    } else {
      await db
        .insert(readingHistory)
        .values({
          userId,
          bookId,
          title: cleanTitle,
          cover: cleanCover,
          authors: cleanAuthors,
          lastReadAt: new Date(),
          readCount: 1,
        })
        .onConflictDoNothing();
    }

    return ok(res, 'Riwayat bacaan berhasil diperbarui', { book_id: bookId }, 201);
  } catch (error) {
    console.error('Save history error:', error);
    return fail(res, 'Gagal menyimpan riwayat bacaan.', 500);
  }
});

app.delete('/api/history/:bookId', requireAuth, async (req: AuthRequest, res) => {
  const bId = parsePositiveInt(req.params.bookId);
  if (!bId) return fail(res, 'ID buku tidak valid', 400);

  try {
    const deleted = await db
      .delete(readingHistory)
      .where(and(eq(readingHistory.userId, req.dbUser!.id), eq(readingHistory.bookId, bId)))
      .returning({ id: readingHistory.id });
    return ok(res, 'Riwayat berhasil dihapus', { deleted: deleted.length > 0, book_id: bId });
  } catch (error) {
    console.error('Delete history item error:', error);
    return fail(res, 'Gagal menghapus riwayat.', 500);
  }
});

app.delete('/api/history', requireAuth, async (req: AuthRequest, res) => {
  try {
    const deleted = await db
      .delete(readingHistory)
      .where(eq(readingHistory.userId, req.dbUser!.id))
      .returning({ id: readingHistory.id });
    return ok(res, 'Seluruh riwayat bacaan berhasil dibersihkan', { total_deleted: deleted.length });
  } catch (error) {
    console.error('Clear history error:', error);
    return fail(res, 'Gagal membersihkan riwayat.', 500);
  }
});

app.get('/api/reading-status', requireAuth, async (req: AuthRequest, res) => {
  const statusParam = typeof req.query.status === 'string' ? req.query.status.trim().toLowerCase() : '';
  try {
    const whereCond =
      statusParam === 'want' || statusParam === 'reading' || statusParam === 'finished'
        ? and(eq(readingStatus.userId, req.dbUser!.id), eq(readingStatus.status, statusParam))
        : eq(readingStatus.userId, req.dbUser!.id);

    const rows = await db
      .select({
        id: readingStatus.id,
        book_id: readingStatus.bookId,
        title: readingStatus.title,
        cover: readingStatus.cover,
        status: readingStatus.status,
        updated_at: readingStatus.updatedAt,
      })
      .from(readingStatus)
      .where(whereCond)
      .orderBy(desc(readingStatus.updatedAt));

    return ok(res, 'Daftar status bacaan berhasil dimuat', rows);
  } catch (error) {
    console.error('Get reading status error:', error);
    return fail(res, 'Gagal memuat status bacaan.', 500);
  }
});

app.put('/api/reading-status/:bookId', requireAuth, async (req: AuthRequest, res) => {
  const bId = parsePositiveInt(req.params.bookId);
  if (!bId) return fail(res, 'ID buku tidak valid', 400);

  const userId = req.dbUser!.id;
  const rawStatus = req.body?.status;

  try {
    if (!rawStatus || rawStatus === 'none') {
      await db.delete(readingStatus).where(and(eq(readingStatus.userId, userId), eq(readingStatus.bookId, bId)));
      return ok(res, 'Status bacaan berhasil dihapus', { book_id: bId, status: null });
    }

    const cleanStatus = typeof rawStatus === 'string' ? rawStatus.trim().toLowerCase() : '';
    if (cleanStatus !== 'want' && cleanStatus !== 'reading' && cleanStatus !== 'finished') {
      return fail(res, "Status harus salah satu dari: 'want', 'reading', atau 'finished'", 400);
    }

    const cleanTitle =
      typeof req.body?.title === 'string' && req.body.title.trim()
        ? stripTags(req.body.title).trim().slice(0, 255)
        : `Buku #${bId}`;
    const cleanCover = typeof req.body?.cover === 'string' ? req.body.cover.trim() : '';

    await db
      .insert(readingStatus)
      .values({
        userId,
        bookId: bId,
        title: cleanTitle,
        cover: cleanCover,
        status: cleanStatus,
        updatedAt: new Date(),
      })
      .onConflictDoUpdate({
        target: [readingStatus.userId, readingStatus.bookId],
        set: {
          title: cleanTitle,
          cover: cleanCover,
          status: cleanStatus,
          updatedAt: new Date(),
        },
      });

    return ok(res, 'Status bacaan berhasil diperbarui', { book_id: bId, status: cleanStatus });
  } catch (error) {
    console.error('Upsert reading status error:', error);
    return fail(res, 'Gagal memperbarui status bacaan.', 500);
  }
});

app.get('/api/collections', requireAuth, async (req: AuthRequest, res) => {
  try {
    const rows = await db
      .select({
        id: collections.id,
        name: collections.name,
        description: collections.description,
        created_at: collections.createdAt,
        total_books: count(collectionItems.bookId),
      })
      .from(collections)
      .leftJoin(collectionItems, eq(collections.id, collectionItems.collectionId))
      .where(eq(collections.userId, req.dbUser!.id))
      .groupBy(collections.id)
      .orderBy(desc(collections.createdAt));

    return ok(
      res,
      'Koleksi berhasil dimuat',
      rows.map((r) => ({ ...r, total_books: Number(r.total_books) }))
    );
  } catch (error) {
    console.error('Get collections error:', error);
    return fail(res, 'Gagal memuat koleksi.', 500);
  }
});

app.post('/api/collections', requireAuth, async (req: AuthRequest, res) => {
  const name = req.body?.name;
  if (!name || typeof name !== 'string' || !name.trim()) {
    return fail(res, 'Nama koleksi wajib diisi', 400);
  }
  const cleanName = stripTags(name).trim();
  if (cleanName.length > 60) {
    return fail(res, 'Nama koleksi maksimal 60 karakter', 400);
  }
  const cleanDesc =
    typeof req.body?.description === 'string' && req.body.description.trim()
      ? stripTags(req.body.description).trim().slice(0, 500)
      : null;

  try {
    const inserted = await db
      .insert(collections)
      .values({
        userId: req.dbUser!.id,
        name: cleanName,
        description: cleanDesc,
      })
      .returning();

    const col = inserted[0];
    return ok(res, 'Koleksi berhasil dibuat', { id: col.id, name: col.name, description: col.description }, 201);
  } catch (error) {
    console.error('Create collection error:', error);
    return fail(res, 'Gagal membuat koleksi.', 500);
  }
});

app.get('/api/collections/:id', requireAuth, async (req: AuthRequest, res) => {
  const colId = parsePositiveInt(req.params.id);
  if (!colId) return fail(res, 'ID koleksi tidak valid', 400);

  try {
    const cols = await db
      .select()
      .from(collections)
      .where(and(eq(collections.id, colId), eq(collections.userId, req.dbUser!.id)))
      .limit(1);

    if (!cols[0]) return fail(res, 'Koleksi tidak ditemukan', 404);
    const col = cols[0];

    const items = await db
      .select({
        book_id: collectionItems.bookId,
        title: collectionItems.title,
        cover: collectionItems.cover,
        added_at: collectionItems.addedAt,
      })
      .from(collectionItems)
      .where(eq(collectionItems.collectionId, colId))
      .orderBy(desc(collectionItems.addedAt));

    return ok(res, 'Detail koleksi berhasil dimuat', {
      id: col.id,
      name: col.name,
      description: col.description,
      created_at: col.createdAt,
      items,
    });
  } catch (error) {
    console.error('Show collection error:', error);
    return fail(res, 'Gagal memuat detail koleksi.', 500);
  }
});

app.put('/api/collections/:id', requireAuth, async (req: AuthRequest, res) => {
  const colId = parsePositiveInt(req.params.id);
  if (!colId) return fail(res, 'ID koleksi tidak valid', 400);

  const name = req.body?.name;
  if (!name || typeof name !== 'string' || !name.trim()) {
    return fail(res, 'Nama koleksi wajib diisi', 400);
  }
  const cleanName = stripTags(name).trim();
  if (cleanName.length > 60) return fail(res, 'Nama koleksi maksimal 60 karakter', 400);

  const cleanDesc =
    typeof req.body?.description === 'string' && req.body.description.trim()
      ? stripTags(req.body.description).trim().slice(0, 500)
      : null;

  try {
    const updated = await db
      .update(collections)
      .set({ name: cleanName, description: cleanDesc })
      .where(and(eq(collections.id, colId), eq(collections.userId, req.dbUser!.id)))
      .returning();

    if (!updated[0]) return fail(res, 'Koleksi tidak ditemukan atau tidak ada perubahan', 404);
    return ok(res, 'Koleksi berhasil diperbarui', { id: updated[0].id, name: cleanName, description: cleanDesc });
  } catch (error) {
    console.error('Update collection error:', error);
    return fail(res, 'Gagal memperbarui koleksi.', 500);
  }
});

app.delete('/api/collections/:id', requireAuth, async (req: AuthRequest, res) => {
  const colId = parsePositiveInt(req.params.id);
  if (!colId) return fail(res, 'ID koleksi tidak valid', 400);

  try {
    const deleted = await db
      .delete(collections)
      .where(and(eq(collections.id, colId), eq(collections.userId, req.dbUser!.id)))
      .returning({ id: collections.id });

    if (deleted.length === 0) return fail(res, 'Koleksi tidak ditemukan', 404);
    return ok(res, 'Koleksi berhasil dihapus', { id: colId });
  } catch (error) {
    console.error('Delete collection error:', error);
    return fail(res, 'Gagal menghapus koleksi.', 500);
  }
});

app.post('/api/collections/:id/items', requireAuth, async (req: AuthRequest, res) => {
  const colId = parsePositiveInt(req.params.id);
  const bookId = parsePositiveInt(req.body?.book_id);
  const title = req.body?.title;
  if (!colId) return fail(res, 'ID koleksi tidak valid', 400);
  if (!bookId) return fail(res, 'ID buku tidak valid', 400);
  if (!title || typeof title !== 'string' || !title.trim()) return fail(res, 'Judul buku wajib diisi', 400);

  try {
    const owned = await db
      .select({ id: collections.id })
      .from(collections)
      .where(and(eq(collections.id, colId), eq(collections.userId, req.dbUser!.id)))
      .limit(1);

    if (!owned[0]) return fail(res, 'Koleksi tidak ditemukan', 404);

    const cleanTitle = stripTags(title).trim().slice(0, 255);
    const cleanCover = typeof req.body?.cover === 'string' ? req.body.cover.trim() : '';

    await db
      .insert(collectionItems)
      .values({
        collectionId: colId,
        bookId,
        title: cleanTitle,
        cover: cleanCover,
        addedAt: new Date(),
      })
      .onConflictDoUpdate({
        target: [collectionItems.collectionId, collectionItems.bookId],
        set: {
          title: cleanTitle,
          cover: cleanCover,
          addedAt: new Date(),
        },
      });

    return ok(res, 'Buku berhasil dimasukkan ke koleksi', { collection_id: colId, book_id: bookId }, 201);
  } catch (error) {
    console.error('Add collection item error:', error);
    return fail(res, 'Gagal menambahkan buku ke koleksi.', 500);
  }
});

app.delete('/api/collections/:id/items/:bookId', requireAuth, async (req: AuthRequest, res) => {
  const colId = parsePositiveInt(req.params.id);
  const bId = parsePositiveInt(req.params.bookId);
  if (!colId || !bId) return fail(res, 'Parameter tidak valid', 400);

  try {
    const owned = await db
      .select({ id: collections.id })
      .from(collections)
      .where(and(eq(collections.id, colId), eq(collections.userId, req.dbUser!.id)))
      .limit(1);

    if (!owned[0]) return fail(res, 'Koleksi tidak ditemukan', 404);

    const deleted = await db
      .delete(collectionItems)
      .where(and(eq(collectionItems.collectionId, colId), eq(collectionItems.bookId, bId)))
      .returning({ bookId: collectionItems.bookId });

    return ok(res, 'Buku berhasil dikeluarkan dari koleksi', {
      deleted: deleted.length > 0,
      collection_id: colId,
      book_id: bId,
    });
  } catch (error) {
    console.error('Remove collection item error:', error);
    return fail(res, 'Gagal mengeluarkan buku dari koleksi.', 500);
  }
});

app.get('/api/books/:bookId/me', requireAuth, async (req: AuthRequest, res) => {
  const bId = parsePositiveInt(req.params.bookId);
  if (!bId) return fail(res, 'ID buku tidak valid', 400);

  const userId = req.dbUser!.id;
  try {
    const [bmRows, stRows, revRows, colRows] = await Promise.all([
      db
        .select({ id: bookmarks.id, createdAt: bookmarks.createdAt })
        .from(bookmarks)
        .where(and(eq(bookmarks.userId, userId), eq(bookmarks.bookId, bId)))
        .limit(1),
      db
        .select({ status: readingStatus.status, updatedAt: readingStatus.updatedAt })
        .from(readingStatus)
        .where(and(eq(readingStatus.userId, userId), eq(readingStatus.bookId, bId)))
        .limit(1),
      db
        .select({
          id: reviews.id,
          rating: reviews.rating,
          content: reviews.content,
          status: reviews.status,
          created_at: reviews.createdAt,
          updated_at: reviews.updatedAt,
        })
        .from(reviews)
        .where(and(eq(reviews.userId, userId), eq(reviews.bookId, bId)))
        .limit(1),
      db
        .select({ id: collections.id, name: collections.name })
        .from(collections)
        .innerJoin(collectionItems, eq(collections.id, collectionItems.collectionId))
        .where(and(eq(collections.userId, userId), eq(collectionItems.bookId, bId))),
    ]);

    return ok(res, 'Data user untuk buku berhasil dimuat', {
      book_id: bId,
      is_bookmarked: Boolean(bmRows[0]),
      bookmark_date: bmRows[0]?.createdAt ?? null,
      reading_status: stRows[0]?.status ?? null,
      my_review: revRows[0] ?? null,
      in_collections: colRows,
    });
  } catch (error) {
    console.error('Book me error:', error);
    return fail(res, 'Gagal memuat data buku.', 500);
  }
});

app.post('/api/books/:bookId/reviews', requireAuth, async (req: AuthRequest, res) => {
  const bId = parsePositiveInt(req.params.bookId);
  if (!bId) return fail(res, 'ID buku tidak valid', 400);

  const rating = parsePositiveInt(req.body?.rating);
  if (!rating || rating < 1 || rating > 5) {
    return fail(res, 'Rating harus berupa angka antara 1 sampai 5', 400);
  }

  const rawContent = typeof req.body?.content === 'string' ? req.body.content.trim() : '';
  if (rawContent.length > 1000) {
    return fail(res, 'Konten ulasan maksimal 1000 karakter', 400);
  }
  const cleanContent = stripTags(rawContent);
  const cleanTitle =
    typeof req.body?.book_title === 'string' && req.body.book_title.trim()
      ? stripTags(req.body.book_title).trim().slice(0, 255)
      : `Buku #${bId}`;

  try {
    const saved = await db
      .insert(reviews)
      .values({
        userId: req.dbUser!.id,
        bookId: bId,
        bookTitle: cleanTitle,
        rating,
        content: cleanContent,
        status: 'visible',
        createdAt: new Date(),
        updatedAt: new Date(),
      })
      .onConflictDoUpdate({
        target: [reviews.userId, reviews.bookId],
        set: {
          bookTitle: cleanTitle,
          rating,
          content: cleanContent,
          status: 'visible',
          updatedAt: new Date(),
        },
      })
      .returning();

    return ok(
      res,
      'Ulasan Anda berhasil disimpan',
      { id: saved[0].id, book_id: bId, rating, content: cleanContent },
      201
    );
  } catch (error) {
    console.error('Submit review error:', error);
    return fail(res, 'Gagal menyimpan ulasan.', 500);
  }
});

app.delete('/api/reviews/:id', requireAuth, async (req: AuthRequest, res) => {
  const reviewId = parsePositiveInt(req.params.id);
  if (!reviewId) return fail(res, 'ID ulasan tidak valid', 400);

  try {
    const existing = await db.select().from(reviews).where(eq(reviews.id, reviewId)).limit(1);
    if (!existing[0]) return fail(res, 'Ulasan tidak ditemukan', 404);

    if (existing[0].userId !== req.dbUser!.id && req.dbUser!.role !== 'admin') {
      return fail(res, 'Anda tidak memiliki hak untuk menghapus ulasan ini', 403);
    }

    await db.delete(reviews).where(eq(reviews.id, reviewId));
    return ok(res, 'Ulasan berhasil dihapus', { id: reviewId });
  } catch (error) {
    console.error('Delete review error:', error);
    return fail(res, 'Gagal menghapus ulasan.', 500);
  }
});

app.post('/api/sync/local', requireAuth, async (req: AuthRequest, res) => {
  const userId = req.dbUser!.id;
  const localBookmarks = Array.isArray(req.body?.bookmarks) ? req.body.bookmarks.slice(0, 50) : [];
  const localHistory = Array.isArray(req.body?.history) ? req.body.history.slice(0, 50) : [];
  let syncedBookmarks = 0;
  let syncedHistory = 0;

  try {
    for (const item of localBookmarks) {
      if (!item || typeof item !== 'object') continue;
      const bId = parsePositiveInt(item.id);
      if (!bId) continue;
      await db
        .insert(bookmarks)
        .values({
          userId,
          bookId: bId,
          title: stripTags(item.judul ?? item.title ?? `Buku #${bId}`).trim().slice(0, 255),
          cover: typeof item.cover === 'string' ? item.cover.trim() : '',
          authors: typeof item.penulis === 'string' ? stripTags(item.penulis).trim().slice(0, 255) : '',
        })
        .onConflictDoNothing();
      syncedBookmarks++;
    }

    for (const item of localHistory) {
      if (!item || typeof item !== 'object') continue;
      const bId = parsePositiveInt(item.id);
      if (!bId) continue;
      const title = stripTags(item.judul ?? item.title ?? `Buku #${bId}`).trim().slice(0, 255);
      const cover = typeof item.cover === 'string' ? item.cover.trim() : '';
      const authors = typeof item.penulis === 'string' ? stripTags(item.penulis).trim().slice(0, 255) : '';

      await db
        .insert(readingHistory)
        .values({
          userId,
          bookId: bId,
          title,
          cover,
          authors,
          lastReadAt: new Date(),
          readCount: 1,
        })
        .onConflictDoUpdate({
          target: [readingHistory.userId, readingHistory.bookId],
          set: { title, cover, authors, lastReadAt: new Date() },
        });
      syncedHistory++;
    }

    return ok(res, 'Sinkronisasi data lokal selesai', {
      bookmarks_synced: syncedBookmarks,
      history_synced: syncedHistory,
    });
  } catch (error) {
    console.error('Sync local error:', error);
    return fail(res, 'Gagal menyinkronkan data lokal.', 500);
  }
});

app.get('/api/me/stats', requireAuth, async (req: AuthRequest, res) => {
  const userId = req.dbUser!.id;
  try {
    const [bm, fin, rd, rv, last] = await Promise.all([
      db.select({ total: count() }).from(bookmarks).where(eq(bookmarks.userId, userId)),
      db
        .select({ total: count() })
        .from(readingStatus)
        .where(and(eq(readingStatus.userId, userId), eq(readingStatus.status, 'finished'))),
      db
        .select({ total: count() })
        .from(readingStatus)
        .where(and(eq(readingStatus.userId, userId), eq(readingStatus.status, 'reading'))),
      db.select({ total: count() }).from(reviews).where(eq(reviews.userId, userId)),
      db
        .select({
          book_id: readingHistory.bookId,
          title: readingHistory.title,
          cover: readingHistory.cover,
          last_read_at: readingHistory.lastReadAt,
        })
        .from(readingHistory)
        .where(eq(readingHistory.userId, userId))
        .orderBy(desc(readingHistory.lastReadAt))
        .limit(1),
    ]);

    return ok(res, 'Statistik pengguna berhasil dimuat', {
      total_bookmarks: Number(bm[0]?.total ?? 0),
      total_finished: Number(fin[0]?.total ?? 0),
      total_reading: Number(rd[0]?.total ?? 0),
      total_reviews: Number(rv[0]?.total ?? 0),
      last_read_book: last[0] ?? null,
    });
  } catch (error) {
    console.error('Me stats error:', error);
    return fail(res, 'Gagal memuat statistik.', 500);
  }
});

app.get('/api/me/reviews', requireAuth, async (req: AuthRequest, res) => {
  try {
    const rows = await db
      .select({
        id: reviews.id,
        book_id: reviews.bookId,
        book_title: reviews.bookTitle,
        rating: reviews.rating,
        content: reviews.content,
        status: reviews.status,
        created_at: reviews.createdAt,
        updated_at: reviews.updatedAt,
      })
      .from(reviews)
      .where(eq(reviews.userId, req.dbUser!.id))
      .orderBy(desc(reviews.updatedAt));
    return ok(res, 'Daftar ulasan saya berhasil dimuat', rows);
  } catch (error) {
    console.error('Me reviews error:', error);
    return fail(res, 'Gagal memuat ulasan.', 500);
  }
});

// ── Admin Routes ──────────────────────────────────────────────
app.get('/api/admin/stats', requireAuth, requireAdmin, async (_req, res) => {
  const sevenDaysAgo = new Date(Date.now() - 7 * 24 * 60 * 60 * 1000);
  try {
    const [
      totalUsersRows,
      newUsersRows,
      totalBookmarksRows,
      totalReviewsRows,
      totalHiddenRows,
      totalFeaturedRows,
      topBookmarked,
      topReviewedRaw,
      recentLogsRaw,
    ] = await Promise.all([
      db.select({ total: count() }).from(users),
      db.select({ total: count() }).from(users).where(gte(users.createdAt, sevenDaysAgo)),
      db.select({ total: count() }).from(bookmarks),
      db.select({ total: count() }).from(reviews),
      db.select({ total: count() }).from(hiddenBooks),
      db.select({ total: count() }).from(featuredBooks),
      db
        .select({
          book_id: bookmarks.bookId,
          title: bookmarks.title,
          cover: bookmarks.cover,
          bookmark_count: count(bookmarks.userId),
        })
        .from(bookmarks)
        .groupBy(bookmarks.bookId, bookmarks.title, bookmarks.cover)
        .orderBy(desc(count(bookmarks.userId)))
        .limit(5),
      db
        .select({
          book_id: reviews.bookId,
          title: reviews.bookTitle,
          review_count: count(reviews.id),
          avg_rating: avg(reviews.rating),
        })
        .from(reviews)
        .groupBy(reviews.bookId, reviews.bookTitle)
        .orderBy(desc(count(reviews.id)))
        .limit(5),
      db
        .select({
          id: auditLogs.id,
          action: auditLogs.action,
          target_type: auditLogs.targetType,
          target_id: auditLogs.targetId,
          detail: auditLogs.detail,
          created_at: auditLogs.createdAt,
          admin_username: users.username,
        })
        .from(auditLogs)
        .leftJoin(users, eq(auditLogs.adminId, users.id))
        .orderBy(desc(auditLogs.createdAt))
        .limit(10),
    ]);

    return ok(res, 'Statistik admin berhasil dimuat', {
      overview: {
        total_users: Number(totalUsersRows[0]?.total ?? 0),
        new_users_7_days: Number(newUsersRows[0]?.total ?? 0),
        total_bookmarks: Number(totalBookmarksRows[0]?.total ?? 0),
        total_reviews: Number(totalReviewsRows[0]?.total ?? 0),
        total_hidden_books: Number(totalHiddenRows[0]?.total ?? 0),
        total_featured_books: Number(totalFeaturedRows[0]?.total ?? 0),
      },
      top_bookmarked: topBookmarked.map((b) => ({
        ...b,
        bookmark_count: Number(b.bookmark_count),
      })),
      top_reviewed: topReviewedRaw.map((r) => ({
        book_id: r.book_id,
        title: r.title,
        review_count: Number(r.review_count),
        avg_rating: r.avg_rating ? Math.round(Number(r.avg_rating) * 10) / 10 : 0,
      })),
      recent_logs: recentLogsRaw.map((l) => ({
        ...l,
        admin_username: l.admin_username ?? 'System',
      })),
    });
  } catch (error) {
    console.error('Admin stats error:', error);
    return fail(res, 'Gagal memuat statistik admin.', 500);
  }
});

app.get('/api/admin/users', requireAuth, requireAdmin, async (req, res) => {
  const { page, limit, offset } = parsePagination(req, 10, 50);
  const q = typeof req.query.q === 'string' ? req.query.q.trim() : '';
  const role = typeof req.query.role === 'string' ? req.query.role : '';
  const status = req.query.status;

  const conditions = [];
  if (q) {
    const term = `%${q}%`;
    conditions.push(or(ilike(users.username, term), ilike(users.email, term), ilike(users.fullName, term)));
  }
  if (role === 'user' || role === 'admin') {
    conditions.push(eq(users.role, role));
  }
  if (status !== undefined && status !== '') {
    conditions.push(eq(users.isActive, Number(status) === 1));
  }

  const whereClause = conditions.length > 0 ? and(...conditions) : undefined;

  try {
    const totalRows = await db.select({ total: count() }).from(users).where(whereClause);
    const total = Number(totalRows[0]?.total ?? 0);

    const rows = await db
      .select({
        id: users.id,
        username: users.username,
        email: users.email,
        role: users.role,
        isActive: users.isActive,
        full_name: users.fullName,
        bio: users.bio,
        last_login_at: users.lastLoginAt,
        created_at: users.createdAt,
      })
      .from(users)
      .where(whereClause)
      .orderBy(desc(users.createdAt))
      .limit(limit)
      .offset(offset);

    return paginated(
      res,
      'Daftar pengguna berhasil dimuat',
      rows.map((u) => ({
        id: u.id,
        username: u.username,
        email: u.email,
        role: u.role,
        is_active: u.isActive ? 1 : 0,
        full_name: u.full_name,
        bio: u.bio,
        last_login_at: u.last_login_at,
        created_at: u.created_at,
      })),
      total,
      page,
      limit
    );
  } catch (error) {
    console.error('Admin users error:', error);
    return fail(res, 'Gagal memuat daftar pengguna.', 500);
  }
});

app.patch('/api/admin/users/:id', requireAuth, requireAdmin, async (req: AuthRequest, res) => {
  const adminId = req.dbUser!.id;
  const targetId = parsePositiveInt(req.params.id);
  if (!targetId) return fail(res, 'ID pengguna tidak valid', 400);

  try {
    const found = await db.select().from(users).where(eq(users.id, targetId)).limit(1);
    const target = found[0];
    if (!target) return fail(res, 'Pengguna tidak ditemukan', 404);

    const role = req.body?.role;
    const isActive = req.body?.is_active;

    if (targetId === adminId) {
      if ((role && role !== 'admin') || (isActive !== undefined && Number(isActive) === 0)) {
        return fail(res, 'Anda tidak dapat menurunkan atau menonaktifkan akun Anda sendiri', 400);
      }
    }

    const willDemoteOrDeactivate =
      (role && role !== 'admin' && target.role === 'admin') ||
      (isActive !== undefined && Number(isActive) === 0 && target.role === 'admin');

    if (willDemoteOrDeactivate) {
      const otherAdmins = await db
        .select({ total: count() })
        .from(users)
        .where(and(eq(users.role, 'admin'), eq(users.isActive, true), ne(users.id, targetId)));
      if (Number(otherAdmins[0]?.total ?? 0) < 1) {
        return fail(res, 'Aksi ditolak. Harus selalu tersisa minimal satu Administrator aktif.', 400);
      }
    }

    const updates: Partial<typeof users.$inferInsert> = {};
    if (role === 'user' || role === 'admin') updates.role = role;
    if (isActive !== undefined) updates.isActive = Number(isActive) === 1;
    if (Object.keys(updates).length === 0) return fail(res, 'Tidak ada data perubahan yang diberikan', 400);

    updates.updatedAt = new Date();
    const updatedRows = await db.update(users).set(updates).where(eq(users.id, targetId)).returning();
    const updated = updatedRows[0];

    await recordAudit(adminId, 'UPDATE_USER', 'user', targetId, {
      changes: updates,
      target_username: updated.username,
    });

    return ok(res, 'Status pengguna berhasil diperbarui', {
      id: updated.id,
      username: updated.username,
      email: updated.email,
      role: updated.role,
      is_active: updated.isActive ? 1 : 0,
      full_name: updated.fullName,
    });
  } catch (error) {
    console.error('Admin update user error:', error);
    return fail(res, 'Gagal memperbarui pengguna.', 500);
  }
});

app.delete('/api/admin/users/:id', requireAuth, requireAdmin, async (req: AuthRequest, res) => {
  const adminId = req.dbUser!.id;
  const targetId = parsePositiveInt(req.params.id);
  if (!targetId) return fail(res, 'ID pengguna tidak valid', 400);
  if (targetId === adminId) return fail(res, 'Anda tidak dapat menghapus akun Anda sendiri dari dashboard', 400);

  try {
    const found = await db.select().from(users).where(eq(users.id, targetId)).limit(1);
    const target = found[0];
    if (!target) return fail(res, 'Pengguna tidak ditemukan', 404);

    if (target.role === 'admin') {
      const otherAdmins = await db
        .select({ total: count() })
        .from(users)
        .where(and(eq(users.role, 'admin'), eq(users.isActive, true), ne(users.id, targetId)));
      if (Number(otherAdmins[0]?.total ?? 0) < 1) {
        return fail(res, 'Tidak dapat menghapus. Harus tersisa minimal satu Administrator aktif.', 400);
      }
    }

    await db.delete(users).where(eq(users.id, targetId));
    await recordAudit(adminId, 'DELETE_USER', 'user', targetId, { deleted_username: target.username });
    return ok(res, `Pengguna ${target.username} berhasil dihapus.`);
  } catch (error) {
    console.error('Admin delete user error:', error);
    return fail(res, 'Gagal menghapus pengguna.', 500);
  }
});

app.get('/api/admin/reviews', requireAuth, requireAdmin, async (req, res) => {
  const { page, limit, offset } = parsePagination(req, 10, 50);
  const status = typeof req.query.status === 'string' ? req.query.status : '';
  const whereClause = status === 'visible' || status === 'hidden' ? eq(reviews.status, status) : undefined;

  try {
    const totalRows = await db.select({ total: count() }).from(reviews).where(whereClause);
    const total = Number(totalRows[0]?.total ?? 0);

    const rows = await db
      .select({
        id: reviews.id,
        user_id: reviews.userId,
        book_id: reviews.bookId,
        book_title: reviews.bookTitle,
        rating: reviews.rating,
        content: reviews.content,
        status: reviews.status,
        created_at: reviews.createdAt,
        updated_at: reviews.updatedAt,
        username: users.username,
        email: users.email,
      })
      .from(reviews)
      .leftJoin(users, eq(reviews.userId, users.id))
      .where(whereClause)
      .orderBy(desc(reviews.createdAt))
      .limit(limit)
      .offset(offset);

    return paginated(
      res,
      'Daftar ulasan admin berhasil dimuat',
      rows.map((r) => ({ ...r, username: r.username ?? 'Anonim', email: r.email ?? '' })),
      total,
      page,
      limit
    );
  } catch (error) {
    console.error('Admin reviews error:', error);
    return fail(res, 'Gagal memuat ulasan.', 500);
  }
});

app.patch('/api/admin/reviews/:id', requireAuth, requireAdmin, async (req: AuthRequest, res) => {
  const reviewId = parsePositiveInt(req.params.id);
  const status = req.body?.status;
  if (!reviewId) return fail(res, 'ID ulasan tidak valid', 400);
  if (status !== 'visible' && status !== 'hidden') {
    return fail(res, "Status ulasan harus 'visible' atau 'hidden'", 400);
  }

  try {
    const updated = await db
      .update(reviews)
      .set({ status, updatedAt: new Date() })
      .where(eq(reviews.id, reviewId))
      .returning();

    if (!updated[0]) return fail(res, 'Ulasan tidak ditemukan', 404);
    await recordAudit(req.dbUser!.id, 'MODERATE_REVIEW', 'review', reviewId, {
      new_status: status,
      book_id: updated[0].bookId,
    });
    return ok(res, `Status ulasan berhasil diubah menjadi ${status}`, { id: reviewId, status });
  } catch (error) {
    console.error('Admin update review error:', error);
    return fail(res, 'Gagal memoderasi ulasan.', 500);
  }
});

app.get('/api/admin/featured', requireAuth, requireAdmin, async (_req, res) => {
  try {
    const rows = await db
      .select({
        book_id: featuredBooks.bookId,
        title: featuredBooks.title,
        cover: featuredBooks.cover,
        authors: featuredBooks.authors,
        note: featuredBooks.note,
        sort_order: featuredBooks.sortOrder,
        created_at: featuredBooks.createdAt,
        added_by: users.username,
      })
      .from(featuredBooks)
      .leftJoin(users, eq(featuredBooks.createdBy, users.id))
      .orderBy(asc(featuredBooks.sortOrder), desc(featuredBooks.createdAt));

    return ok(
      res,
      'Daftar buku pilihan berhasil dimuat',
      rows.map((r) => ({ ...r, added_by: r.added_by ?? 'Admin' }))
    );
  } catch (error) {
    console.error('Admin featured error:', error);
    return fail(res, 'Gagal memuat buku pilihan.', 500);
  }
});

app.post('/api/admin/featured', requireAuth, requireAdmin, async (req: AuthRequest, res) => {
  const bookId = parsePositiveInt(req.body?.book_id);
  const title = req.body?.title;
  if (!bookId) return fail(res, 'ID buku tidak valid', 400);
  if (!title || typeof title !== 'string' || !title.trim()) return fail(res, 'Judul buku wajib diisi', 400);

  const cleanTitle = stripTags(title).trim().slice(0, 255);
  const cleanCover = typeof req.body?.cover === 'string' ? req.body.cover.trim() : '';
  const cleanAuthors = typeof req.body?.authors === 'string' ? stripTags(req.body.authors).trim().slice(0, 255) : '';
  const cleanNote = req.body?.note ? stripTags(req.body.note).trim().slice(0, 255) : null;
  const sortOrder = parseInt(String(req.body?.sort_order ?? '0'), 10) || 0;

  try {
    await db
      .insert(featuredBooks)
      .values({
        bookId,
        title: cleanTitle,
        cover: cleanCover,
        authors: cleanAuthors,
        note: cleanNote,
        sortOrder,
        createdBy: req.dbUser!.id,
        createdAt: new Date(),
      })
      .onConflictDoUpdate({
        target: featuredBooks.bookId,
        set: {
          title: cleanTitle,
          cover: cleanCover,
          authors: cleanAuthors,
          note: cleanNote,
          sortOrder,
          createdBy: req.dbUser!.id,
          createdAt: new Date(),
        },
      });

    await recordAudit(req.dbUser!.id, 'ADD_FEATURED_BOOK', 'book', bookId, { title: cleanTitle });
    return ok(res, 'Buku berhasil dijadikan buku pilihan', { book_id: bookId }, 201);
  } catch (error) {
    console.error('Admin store featured error:', error);
    return fail(res, 'Gagal menyimpan buku pilihan.', 500);
  }
});

app.put('/api/admin/featured/:bookId', requireAuth, requireAdmin, async (req: AuthRequest, res) => {
  const bId = parsePositiveInt(req.params.bookId);
  if (!bId) return fail(res, 'ID buku tidak valid', 400);

  try {
    const existing = await db.select().from(featuredBooks).where(eq(featuredBooks.bookId, bId)).limit(1);
    if (!existing[0]) return fail(res, 'Buku pilihan tidak ditemukan', 404);

    const note = Object.prototype.hasOwnProperty.call(req.body ?? {}, 'note')
      ? req.body.note
        ? stripTags(req.body.note).trim().slice(0, 255)
        : ''
      : existing[0].note;
    const sortOrder =
      req.body?.sort_order !== undefined ? parseInt(String(req.body.sort_order), 10) || 0 : existing[0].sortOrder;

    await db.update(featuredBooks).set({ note, sortOrder }).where(eq(featuredBooks.bookId, bId));
    await recordAudit(req.dbUser!.id, 'UPDATE_FEATURED_BOOK', 'book', bId, { sort_order: sortOrder });
    return ok(res, 'Buku pilihan berhasil diperbarui');
  } catch (error) {
    console.error('Admin update featured error:', error);
    return fail(res, 'Gagal memperbarui buku pilihan.', 500);
  }
});

app.delete('/api/admin/featured/:bookId', requireAuth, requireAdmin, async (req: AuthRequest, res) => {
  const bId = parsePositiveInt(req.params.bookId);
  if (!bId) return fail(res, 'ID buku tidak valid', 400);

  try {
    const deleted = await db
      .delete(featuredBooks)
      .where(eq(featuredBooks.bookId, bId))
      .returning({ bookId: featuredBooks.bookId });
    if (deleted.length === 0) return fail(res, 'Buku tidak ditemukan dalam daftar pilihan', 404);
    await recordAudit(req.dbUser!.id, 'REMOVE_FEATURED_BOOK', 'book', bId);
    return ok(res, 'Buku dihapus dari daftar pilihan');
  } catch (error) {
    console.error('Admin delete featured error:', error);
    return fail(res, 'Gagal menghapus buku pilihan.', 500);
  }
});

app.get('/api/admin/hidden', requireAuth, requireAdmin, async (_req, res) => {
  try {
    const rows = await db
      .select({
        book_id: hiddenBooks.bookId,
        title: hiddenBooks.title,
        reason: hiddenBooks.reason,
        created_at: hiddenBooks.createdAt,
        hidden_by: users.username,
      })
      .from(hiddenBooks)
      .leftJoin(users, eq(hiddenBooks.createdBy, users.id))
      .orderBy(desc(hiddenBooks.createdAt));

    return ok(
      res,
      'Daftar buku tersembunyi berhasil dimuat',
      rows.map((r) => ({ ...r, hidden_by: r.hidden_by ?? 'Admin' }))
    );
  } catch (error) {
    console.error('Admin hidden error:', error);
    return fail(res, 'Gagal memuat buku tersembunyi.', 500);
  }
});

app.post('/api/admin/hidden', requireAuth, requireAdmin, async (req: AuthRequest, res) => {
  const bookId = parsePositiveInt(req.body?.book_id);
  if (!bookId) return fail(res, 'ID buku tidak valid', 400);

  const cleanTitle = req.body?.title ? stripTags(req.body.title).trim().slice(0, 255) : `Buku #${bookId}`;
  const cleanReason = req.body?.reason
    ? stripTags(req.body.reason).trim().slice(0, 255)
    : 'Tidak sesuai kebijakan konten';

  try {
    await db
      .insert(hiddenBooks)
      .values({
        bookId,
        title: cleanTitle,
        reason: cleanReason,
        createdBy: req.dbUser!.id,
        createdAt: new Date(),
      })
      .onConflictDoUpdate({
        target: hiddenBooks.bookId,
        set: {
          title: cleanTitle,
          reason: cleanReason,
          createdBy: req.dbUser!.id,
          createdAt: new Date(),
        },
      });

    await recordAudit(req.dbUser!.id, 'HIDE_BOOK', 'book', bookId, { reason: cleanReason });
    return ok(res, 'Buku berhasil disembunyikan dari katalog publik', { book_id: bookId }, 201);
  } catch (error) {
    console.error('Admin hide book error:', error);
    return fail(res, 'Gagal menyembunyikan buku.', 500);
  }
});

app.delete('/api/admin/hidden/:bookId', requireAuth, requireAdmin, async (req: AuthRequest, res) => {
  const bId = parsePositiveInt(req.params.bookId);
  if (!bId) return fail(res, 'ID buku tidak valid', 400);

  try {
    const deleted = await db
      .delete(hiddenBooks)
      .where(eq(hiddenBooks.bookId, bId))
      .returning({ bookId: hiddenBooks.bookId });
    if (deleted.length === 0) return fail(res, 'Buku tidak ditemukan di daftar tersembunyi', 404);
    await recordAudit(req.dbUser!.id, 'UNHIDE_BOOK', 'book', bId);
    return ok(res, 'Buku berhasil dikembalikan ke katalog publik');
  } catch (error) {
    console.error('Admin unhide book error:', error);
    return fail(res, 'Gagal mengembalikan buku.', 500);
  }
});

app.get('/api/admin/announcements', requireAuth, requireAdmin, async (_req, res) => {
  try {
    const rows = await db
      .select({
        id: announcements.id,
        title: announcements.title,
        content: announcements.content,
        isActive: announcements.isActive,
        created_at: announcements.createdAt,
        author: users.username,
      })
      .from(announcements)
      .leftJoin(users, eq(announcements.createdBy, users.id))
      .orderBy(desc(announcements.createdAt));

    return ok(
      res,
      'Daftar pengumuman berhasil dimuat',
      rows.map((a) => ({
        id: a.id,
        title: a.title,
        content: a.content,
        is_active: a.isActive ? 1 : 0,
        created_at: a.created_at,
        author: a.author ?? 'Admin',
      }))
    );
  } catch (error) {
    console.error('Admin announcements error:', error);
    return fail(res, 'Gagal memuat pengumuman.', 500);
  }
});

app.post('/api/admin/announcements', requireAuth, requireAdmin, async (req: AuthRequest, res) => {
  const { title, content, is_active } = req.body ?? {};
  if (!title || typeof title !== 'string' || !content || typeof content !== 'string') {
    return fail(res, 'Judul dan isi pengumuman wajib diisi', 400);
  }
  const cleanTitle = stripTags(title).trim().slice(0, 150);
  const cleanContent = stripTags(content).trim().slice(0, 2000);
  const isActive = is_active !== undefined ? Number(is_active) === 1 : true;

  try {
    const inserted = await db
      .insert(announcements)
      .values({
        title: cleanTitle,
        content: cleanContent,
        isActive,
        createdBy: req.dbUser!.id,
      })
      .returning();

    const ann = inserted[0];
    await recordAudit(req.dbUser!.id, 'CREATE_ANNOUNCEMENT', 'announcement', ann.id, { title: cleanTitle });
    return ok(res, 'Pengumuman berhasil dibuat', { id: ann.id, title: cleanTitle, is_active: isActive ? 1 : 0 }, 201);
  } catch (error) {
    console.error('Admin create announcement error:', error);
    return fail(res, 'Gagal membuat pengumuman.', 500);
  }
});

app.put('/api/admin/announcements/:id', requireAuth, requireAdmin, async (req: AuthRequest, res) => {
  const annId = parsePositiveInt(req.params.id);
  if (!annId) return fail(res, 'ID pengumuman tidak valid', 400);

  const updates: Partial<typeof announcements.$inferInsert> = {};
  if (typeof req.body?.title === 'string' && req.body.title.trim()) {
    updates.title = stripTags(req.body.title).trim().slice(0, 150);
  }
  if (typeof req.body?.content === 'string' && req.body.content.trim()) {
    updates.content = stripTags(req.body.content).trim().slice(0, 2000);
  }
  if (req.body?.is_active !== undefined) {
    updates.isActive = Number(req.body.is_active) === 1;
  }
  if (Object.keys(updates).length === 0) return fail(res, 'Tidak ada data perubahan', 400);

  try {
    const updated = await db.update(announcements).set(updates).where(eq(announcements.id, annId)).returning();
    if (!updated[0]) return fail(res, 'Pengumuman tidak ditemukan', 404);
    await recordAudit(req.dbUser!.id, 'UPDATE_ANNOUNCEMENT', 'announcement', annId);
    return ok(res, 'Pengumuman berhasil diperbarui');
  } catch (error) {
    console.error('Admin update announcement error:', error);
    return fail(res, 'Gagal memperbarui pengumuman.', 500);
  }
});

app.delete('/api/admin/announcements/:id', requireAuth, requireAdmin, async (req: AuthRequest, res) => {
  const annId = parsePositiveInt(req.params.id);
  if (!annId) return fail(res, 'ID pengumuman tidak valid', 400);

  try {
    const deleted = await db.delete(announcements).where(eq(announcements.id, annId)).returning({ id: announcements.id });
    if (deleted.length === 0) return fail(res, 'Pengumuman tidak ditemukan', 404);
    await recordAudit(req.dbUser!.id, 'DELETE_ANNOUNCEMENT', 'announcement', annId);
    return ok(res, 'Pengumuman berhasil dihapus');
  } catch (error) {
    console.error('Admin delete announcement error:', error);
    return fail(res, 'Gagal menghapus pengumuman.', 500);
  }
});

app.get('/api/admin/logs', requireAuth, requireAdmin, async (req, res) => {
  const { page, limit, offset } = parsePagination(req, 15, 50);
  try {
    const totalRows = await db.select({ total: count() }).from(auditLogs);
    const total = Number(totalRows[0]?.total ?? 0);

    const rows = await db
      .select({
        id: auditLogs.id,
        action: auditLogs.action,
        target_type: auditLogs.targetType,
        target_id: auditLogs.targetId,
        detail: auditLogs.detail,
        created_at: auditLogs.createdAt,
        admin_username: users.username,
        admin_email: users.email,
      })
      .from(auditLogs)
      .leftJoin(users, eq(auditLogs.adminId, users.id))
      .orderBy(desc(auditLogs.createdAt))
      .limit(limit)
      .offset(offset);

    return paginated(
      res,
      'Log aktivitas berhasil dimuat',
      rows.map((l) => ({
        ...l,
        admin_username: l.admin_username ?? 'System',
        admin_email: l.admin_email ?? '',
      })),
      total,
      page,
      limit
    );
  } catch (error) {
    console.error('Admin logs error:', error);
    return fail(res, 'Gagal memuat log aktivitas.', 500);
  }
});

app.use('/api', (_req, res) => {
  return fail(res, 'Endpoint API tidak ditemukan.', 404);
});

app.use((err: unknown, req: Request, res: Response, _next: NextFunction) => {
  console.error('Unhandled server error:', err);
  if (req.path.startsWith('/api')) {
    return fail(res, 'Terjadi kesalahan pada server.', 500);
  }
  return res.status(500).send('Terjadi kesalahan pada server.');
});

app.listen(PORT, HOST, () => {
  console.log(`MYPERPUS server running at http://${HOST}:${PORT}`);
});
