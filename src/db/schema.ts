import { relations } from 'drizzle-orm';
import {
  bigint,
  boolean,
  integer,
  pgTable,
  primaryKey,
  serial,
  text,
  timestamp,
  uniqueIndex,
  varchar,
} from 'drizzle-orm/pg-core';

// 1. Users (linked to Firebase Auth UID)
export const users = pgTable('users', {
  id: serial('id').primaryKey(),
  uid: text('uid').notNull().unique(),
  username: varchar('username', { length: 50 }).notNull().unique(),
  name: text('name').notNull(),
  fullName: varchar('full_name', { length: 100 }),
  email: text('email').notNull(),
  role: varchar('role', { length: 20 }).notNull().default('user'),
  isActive: boolean('is_active').notNull().default(true),
  bio: text('bio'),
  lastLoginAt: timestamp('last_login_at'),
  createdAt: timestamp('created_at').defaultNow().notNull(),
  updatedAt: timestamp('updated_at').defaultNow().notNull(),
});

// 2. Bookmarks
export const bookmarks = pgTable(
  'bookmarks',
  {
    id: serial('id').primaryKey(),
    userId: integer('user_id')
      .references(() => users.id, { onDelete: 'cascade' })
      .notNull(),
    bookId: bigint('book_id', { mode: 'number' }).notNull(),
    title: text('title').notNull(),
    cover: text('cover'),
    authors: text('authors'),
    createdAt: timestamp('created_at').defaultNow().notNull(),
  },
  (table) => [uniqueIndex('bookmarks_user_book_idx').on(table.userId, table.bookId)]
);

// 3. Reading History
export const readingHistory = pgTable(
  'reading_history',
  {
    id: serial('id').primaryKey(),
    userId: integer('user_id')
      .references(() => users.id, { onDelete: 'cascade' })
      .notNull(),
    bookId: bigint('book_id', { mode: 'number' }).notNull(),
    title: text('title').notNull(),
    cover: text('cover'),
    authors: text('authors'),
    lastReadAt: timestamp('last_read_at').defaultNow().notNull(),
    readCount: integer('read_count').default(1).notNull(),
  },
  (table) => [uniqueIndex('reading_history_user_book_idx').on(table.userId, table.bookId)]
);

// 4. Reading Status ('want', 'reading', 'finished')
export const readingStatus = pgTable(
  'reading_status',
  {
    id: serial('id').primaryKey(),
    userId: integer('user_id')
      .references(() => users.id, { onDelete: 'cascade' })
      .notNull(),
    bookId: bigint('book_id', { mode: 'number' }).notNull(),
    title: text('title').notNull(),
    cover: text('cover'),
    status: varchar('status', { length: 20 }).notNull(),
    updatedAt: timestamp('updated_at').defaultNow().notNull(),
  },
  (table) => [uniqueIndex('reading_status_user_book_idx').on(table.userId, table.bookId)]
);

// 5. Collections (Rak Buku)
export const collections = pgTable('collections', {
  id: serial('id').primaryKey(),
  userId: integer('user_id')
    .references(() => users.id, { onDelete: 'cascade' })
    .notNull(),
  name: varchar('name', { length: 60 }).notNull(),
  description: text('description'),
  createdAt: timestamp('created_at').defaultNow().notNull(),
});

// 6. Collection Items
export const collectionItems = pgTable(
  'collection_items',
  {
    collectionId: integer('collection_id')
      .references(() => collections.id, { onDelete: 'cascade' })
      .notNull(),
    bookId: bigint('book_id', { mode: 'number' }).notNull(),
    title: text('title').notNull(),
    cover: text('cover'),
    addedAt: timestamp('added_at').defaultNow().notNull(),
  },
  (table) => [primaryKey({ columns: [table.collectionId, table.bookId] })]
);

// 7. Reviews & Ratings
export const reviews = pgTable(
  'reviews',
  {
    id: serial('id').primaryKey(),
    userId: integer('user_id')
      .references(() => users.id, { onDelete: 'cascade' })
      .notNull(),
    bookId: bigint('book_id', { mode: 'number' }).notNull(),
    bookTitle: text('book_title').notNull(),
    rating: integer('rating').notNull(),
    content: text('content'),
    status: varchar('status', { length: 20 }).notNull().default('visible'),
    createdAt: timestamp('created_at').defaultNow().notNull(),
    updatedAt: timestamp('updated_at').defaultNow().notNull(),
  },
  (table) => [uniqueIndex('reviews_user_book_idx').on(table.userId, table.bookId)]
);

// 8. Featured Books (Buku Pilihan Admin)
export const featuredBooks = pgTable('featured_books', {
  bookId: bigint('book_id', { mode: 'number' }).primaryKey(),
  title: text('title').notNull(),
  cover: text('cover'),
  authors: text('authors'),
  note: varchar('note', { length: 255 }),
  sortOrder: integer('sort_order').default(0).notNull(),
  createdBy: integer('created_by').references(() => users.id, { onDelete: 'set null' }),
  createdAt: timestamp('created_at').defaultNow().notNull(),
});

// 9. Hidden Books (Buku Disembunyikan Admin)
export const hiddenBooks = pgTable('hidden_books', {
  bookId: bigint('book_id', { mode: 'number' }).primaryKey(),
  title: text('title'),
  reason: varchar('reason', { length: 255 }),
  createdBy: integer('created_by').references(() => users.id, { onDelete: 'set null' }),
  createdAt: timestamp('created_at').defaultNow().notNull(),
});

// 10. Announcements
export const announcements = pgTable('announcements', {
  id: serial('id').primaryKey(),
  title: varchar('title', { length: 150 }).notNull(),
  content: text('content').notNull(),
  isActive: boolean('is_active').default(true).notNull(),
  createdBy: integer('created_by').references(() => users.id, { onDelete: 'set null' }),
  createdAt: timestamp('created_at').defaultNow().notNull(),
});

// 11. Audit Logs
export const auditLogs = pgTable('audit_logs', {
  id: serial('id').primaryKey(),
  adminId: integer('admin_id').references(() => users.id, { onDelete: 'set null' }),
  action: varchar('action', { length: 100 }).notNull(),
  targetType: varchar('target_type', { length: 50 }).notNull(),
  targetId: varchar('target_id', { length: 50 }),
  detail: text('detail'),
  createdAt: timestamp('created_at').defaultNow().notNull(),
});

// Relations
export const usersRelations = relations(users, ({ many }) => ({
  bookmarks: many(bookmarks),
  readingHistory: many(readingHistory),
  readingStatuses: many(readingStatus),
  collections: many(collections),
  reviews: many(reviews),
}));

export const collectionsRelations = relations(collections, ({ one, many }) => ({
  user: one(users, {
    fields: [collections.userId],
    references: [users.id],
  }),
  items: many(collectionItems),
}));

export const collectionItemsRelations = relations(collectionItems, ({ one }) => ({
  collection: one(collections, {
    fields: [collectionItems.collectionId],
    references: [collections.id],
  }),
}));

export const reviewsRelations = relations(reviews, ({ one }) => ({
  user: one(users, {
    fields: [reviews.userId],
    references: [users.id],
  }),
}));

export const auditLogsRelations = relations(auditLogs, ({ one }) => ({
  admin: one(users, {
    fields: [auditLogs.adminId],
    references: [users.id],
  }),
}));
