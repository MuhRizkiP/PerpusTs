# MYPERPUS — Perpustakaan Digital (Laravel 13)

Aplikasi perpustakaan digital berbasis **Laravel 13** (100% ekosistem Laravel: Blade, Tailwind CSS v4, Vite, Alpine.js, Eloquent ORM, dan Session Auth) hasil migrasi dari `PerpusTs`.

---

## Fitur Utama

### Pengunjung & Pembaca (`user`)
- **Beranda & Katalog ([HomeController](app/Http/Controllers/HomeController.php), [CatalogController](app/Http/Controllers/CatalogController.php)):** Menampilkan pengumuman aktif, buku pilihan editor, riwayat lanjut baca, serta eksplorasi katalog buku klasik dari Internet Archive dengan filter topik, pencarian, dan cache.
- **Detail Buku & Ulasan ([detail.blade.php](resources/views/detail.blade.php)):** Informasi buku, sinopsis, subjek, rata-rata rating, ulasan pembaca, tombol bookmark, status baca (`want`, `reading`, `finished`), dan manajemen rak koleksi.
- **Pembaca Teks Interaktif ([ReaderController](app/Http/Controllers/ReaderController.php), [reader.blade.php](resources/views/reader.blade.php)):** Paginasi teks buku otomatis, navigasi bab, progress bar, pengatur ukuran font (`A-` / `A+`), serta tema baca (`Terang`, `Sepia`, `Gelap`).
- **Library Pribadi ([LibraryController](app/Http/Controllers/LibraryController.php)):** Kelola Bookmark, Riwayat Bacaan, Status Baca, dan Rak Koleksi pribadi.
- **Autentikasi & Profil ([AuthController](app/Http/Controllers/AuthController.php), [ProfileController](app/Http/Controllers/ProfileController.php)):** Registrasi, login, logout berbasis Laravel Session Auth, edit profil, riwayat ulasan, dan hapus akun permanen.

### Administrator (`admin`)
- **Dashboard Statistik ([DashboardController](app/Http/Controllers/Admin/DashboardController.php)):** Ringkasan pengguna, bookmark, ulasan, buku pilihan/disembunyikan, 5 buku terpopuler, dan log aktivitas terbaru.
- **Manajemen Pengguna ([UserController](app/Http/Controllers/Admin/UserController.php)):** Pencarian, filter role (`user` / `admin`), aktivasi/nonaktifkan akun, dan hapus akun.
- **Moderasi Ulasan ([ReviewController](app/Http/Controllers/Admin/ReviewController.php)):** Toggle visibilitas ulasan (`visible` / `hidden`).
- **Kurasi Katalog ([FeaturedBookController](app/Http/Controllers/Admin/FeaturedBookController.php), [HiddenBookController](app/Http/Controllers/Admin/HiddenBookController.php)):** Kelola buku pilihan editor dan sembunyikan buku tertentu dari katalog publik.
- **Pengumuman & Log Aktivitas ([AnnouncementController](app/Http/Controllers/Admin/AnnouncementController.php), [AuditLogController](app/Http/Controllers/Admin/AuditLogController.php)):** Publikasi pengumuman dan pencatatan audit seluruh aksi admin.

---

## Teknologi yang Digunakan

- **Backend:** PHP 8.3+, Laravel 13, Eloquent ORM, Form Requests (`app/Http/Requests`), Services (`app/Services`), Policies (`app/Policies`), Middleware (`active`, `admin`).
- **Frontend:** Blade Templates & Components (`resources/views`), Tailwind CSS v4 (Vite), Alpine.js.
- **Database:** SQLite default (`database/database.sqlite`, mendukung PostgreSQL/MySQL via `.env`).
- **Testing:** PHPUnit Feature Tests (`tests/Feature`).

---

## Struktur Proyek

```text
app/
├── Http/
│   ├── Controllers/
│   │   ├── Admin/          # Dashboard, Users, Reviews, Featured, Hidden, Announcements, Logs
│   │   └── ...             # Auth, Home, Catalog, Reader, Library, Review, Profile
│   ├── Middleware/         # EnsureUserIsActive, EnsureUserIsAdmin
│   └── Requests/           # Form Request validation classes
├── Models/                 # 11 Eloquent Models (User, Bookmark, ReadingHistory, dll.)
├── Policies/               # BookCollectionPolicy, ReviewPolicy
└── Services/               # CatalogService, LibraryService, AuditLogService
database/
├── factories/              # UserFactory
├── migrations/             # Skema users & 10 tabel MYPERPUS
└── seeders/                # DatabaseSeeder (akun default & data contoh)
resources/
├── css/app.css             # Entry Tailwind CSS v4
├── js/app.js               # Entry Alpine.js
└── views/
    ├── admin/              # Tampilan panel admin
    ├── auth/               # Login & Register
    ├── components/         # Komponen Blade (book-card, flash)
    └── layouts/            # Layout utama (app, admin)
routes/
└── web.php                 # Definisi seluruh route aplikasi
tests/
└── Feature/                # ExampleTest, MyperpusFeatureTest
```

---

## Instalasi & Menjalankan Lokal

1. **Instal dependensi PHP & Node.js:**
   ```bash
   composer install
   npm install
   ```

2. **Siapkan environment & key aplikasi:**
   ```bash
   cp .env.example .env
   php artisan key:generate
   ```

3. **Jalankan migrasi dan seeder:**
   ```bash
   php artisan migrate:fresh --seed
   ```

4. **Build aset frontend (atau jalankan mode dev):**
   ```bash
   npm run build
   # atau untuk development: npm run dev
   ```

5. **Jalankan server Laravel:**
   ```bash
   php artisan serve
   ```
   Akses aplikasi di `http://127.0.0.1:8000`.

---

## Akun Default Seeder

| Role | Email | Password |
| :--- | :--- | :--- |
| **Admin** | `admin@myperpus.test` | `password` |
| **User** | `pembaca@myperpus.test` | `password` |

---

## Pengujian Otomatis

Jalankan seluruh unit dan feature test dengan:
```bash
php artisan test
```
