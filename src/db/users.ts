import { count, eq } from 'drizzle-orm';
import { db } from './index.ts';
import { users } from './schema.ts';

function buildUsername(email: string, uid: string): string {
  const local = (email.split('@')[0] || 'user')
    .toLowerCase()
    .replace(/[^a-z0-9_-]/g, '')
    .slice(0, 32);
  const base = local.length >= 3 ? local : `user_${local}`;
  const suffix = uid.replace(/[^a-zA-Z0-9]/g, '').toLowerCase().slice(0, 6);
  return `${base}_${suffix}`.slice(0, 50);
}

export async function getOrCreateUser(uid: string, email: string, displayName?: string) {
  try {
    const cleanEmail = (email || `${uid}@users.local`).trim().toLowerCase();
    const cleanName = (displayName || cleanEmail.split('@')[0] || 'Pembaca').trim().slice(0, 100);
    const username = buildUsername(cleanEmail, uid);

    const existing = await db.select().from(users).where(eq(users.uid, uid)).limit(1);
    if (existing[0]) {
      const updated = await db
        .update(users)
        .set({
          email: cleanEmail,
          lastLoginAt: new Date(),
          updatedAt: new Date(),
        })
        .where(eq(users.uid, uid))
        .returning();
      return updated[0];
    }

    const adminEmailEnv = process.env.ADMIN_EMAIL?.trim().toLowerCase();
    let assignedRole = 'user';
    if (adminEmailEnv && cleanEmail === adminEmailEnv) {
      assignedRole = 'admin';
    } else {
      const adminCountRows = await db
        .select({ total: count() })
        .from(users)
        .where(eq(users.role, 'admin'));
      if (Number(adminCountRows[0]?.total ?? 0) === 0) {
        assignedRole = 'admin';
      }
    }

    const result = await db
      .insert(users)
      .values({
        uid,
        username,
        name: cleanName,
        fullName: cleanName,
        email: cleanEmail,
        role: assignedRole,
        isActive: true,
        lastLoginAt: new Date(),
      })
      .onConflictDoUpdate({
        target: users.uid,
        set: {
          email: cleanEmail,
          lastLoginAt: new Date(),
          updatedAt: new Date(),
        },
      })
      .returning();

    return result[0];
  } catch (error) {
    console.error('Database query failed in getOrCreateUser:', error);
    throw new Error('Database query failed. Please try again later.', { cause: error });
  }
}
