import { initializeApp } from 'firebase/app';
import {
  getAuth,
  GoogleAuthProvider,
  signInWithPopup,
  signOut,
  onAuthStateChanged,
  User,
} from 'firebase/auth';
import firebaseConfig from '../../firebase-applet-config.json' with { type: 'json' };

const app = initializeApp(firebaseConfig);
export const auth = getAuth(app);
export const googleAuthProvider = new GoogleAuthProvider();

export interface DbUserProfile {
  id: number;
  uid: string;
  username: string;
  email: string;
  role: 'user' | 'admin';
  is_active: number;
  full_name: string | null;
  bio: string | null;
  last_login_at: string | null;
  created_at: string;
}

let inMemoryToken: string | null = null;
let inMemoryProfile: DbUserProfile | null = null;

async function safeJson(res: Response): Promise<Record<string, any> | null> {
  const text = await res.text();
  if (!text || text.trimStart().startsWith('<')) return null;
  try {
    return JSON.parse(text);
  } catch {
    return null;
  }
}

async function syncProfileFromBackend(fbUser: User | null): Promise<void> {
  if (!fbUser) {
    inMemoryToken = null;
    inMemoryProfile = null;
    return;
  }

  try {
    const token = await fbUser.getIdToken();
    inMemoryToken = token;
    const res = await fetch('/api/auth/profile', {
      headers: { Authorization: `Bearer ${token}` },
    });
    const json = await safeJson(res);
    if (res.ok && json) {
      inMemoryProfile = json.data || null;
    } else {
      inMemoryProfile = null;
    }
  } catch {
    inMemoryProfile = null;
  }
}

let resolveInitialReady!: () => void;
const initialReady = new Promise<void>((resolve) => {
  resolveInitialReady = resolve;
});
let initialSettled = false;

onAuthStateChanged(auth, async (fbUser) => {
  await syncProfileFromBackend(fbUser);
  if (!initialSettled) {
    initialSettled = true;
    resolveInitialReady();
  }
});

const FirebaseAuthBridge = {
  ready: initialReady,

  async getToken(): Promise<string | null> {
    await initialReady;
    const fbUser = auth.currentUser;
    if (!fbUser) {
      inMemoryToken = null;
      return null;
    }
    inMemoryToken = await fbUser.getIdToken();
    return inMemoryToken;
  },

  getCachedToken(): string | null {
    return inMemoryToken;
  },

  getUser(): DbUserProfile | null {
    return inMemoryProfile;
  },

  async refreshProfile(): Promise<DbUserProfile | null> {
    await syncProfileFromBackend(auth.currentUser);
    return inMemoryProfile;
  },

  async signInWithGoogle(): Promise<{ token: string; user: DbUserProfile }> {
    const cred = await signInWithPopup(auth, googleAuthProvider);
    const token = await cred.user.getIdToken();
    inMemoryToken = token;

    const res = await fetch('/api/auth/profile', {
      headers: { Authorization: `Bearer ${token}` },
    });
    const json = await safeJson(res);
    if (!res.ok || !json || !json.success) {
      throw new Error(json?.message || 'Gagal memverifikasi akun di server.');
    }
    inMemoryProfile = json.data;
    return { token, user: json.data };
  },

  async signOutUser(): Promise<void> {
    inMemoryToken = null;
    inMemoryProfile = null;
    await signOut(auth);
  },
};

(window as unknown as { FirebaseAuthBridge: typeof FirebaseAuthBridge }).FirebaseAuthBridge = FirebaseAuthBridge;
