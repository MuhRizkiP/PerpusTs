<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Announcement;
use App\Models\AuditLog;
use App\Models\BookCollection;
use App\Models\Bookmark;
use App\Models\CollectionItem;
use App\Models\FeaturedBook;
use App\Models\ReadingHistory;
use App\Models\ReadingStatus;
use App\Models\Review;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $admin = User::query()->updateOrCreate(
            ['email' => 'admin@myperpus.test'],
            [
                'username' => 'admin',
                'name' => 'Administrator',
                'full_name' => 'Administrator MYPERPUS',
                'role' => 'admin',
                'is_active' => true,
                'bio' => 'Pengelola katalog dan moderasi MYPERPUS.',
                'password' => Hash::make('password'),
            ]
        );

        $member = User::query()->updateOrCreate(
            ['email' => 'pembaca@myperpus.test'],
            [
                'username' => 'pembaca',
                'name' => 'Pembaca Setia',
                'full_name' => 'Pembaca Setia MYPERPUS',
                'role' => 'user',
                'is_active' => true,
                'bio' => 'Pecinta novel klasik dan literatur dunia.',
                'password' => Hash::make('password'),
            ]
        );

        User::factory(5)->create();

        $sampleBooks = [
            [
                'book_id' => 1342,
                'title' => 'Pride and Prejudice',
                'authors' => 'Jane Austen',
                'cover' => 'https://archive.org/services/img/prideprejudice00aust',
                'note' => 'Klasik romansa Inggris sepanjang masa.',
            ],
            [
                'book_id' => 84,
                'title' => 'Frankenstein; Or, The Modern Prometheus',
                'authors' => 'Mary Wollstonecraft Shelley',
                'cover' => 'https://archive.org/services/img/frankensteinor00shel',
                'note' => 'Karya pionir fiksi ilmiah gotik.',
            ],
            [
                'book_id' => 1661,
                'title' => 'The Adventures of Sherlock Holmes',
                'authors' => 'Arthur Conan Doyle',
                'cover' => 'https://archive.org/services/img/adventuresofsher00doyl',
                'note' => 'Kumpulan kisah detektif paling ikonik.',
            ],
        ];

        foreach ($sampleBooks as $index => $book) {
            FeaturedBook::query()->updateOrCreate(
                ['book_id' => $book['book_id']],
                [
                    'title' => $book['title'],
                    'cover' => $book['cover'],
                    'authors' => $book['authors'],
                    'note' => $book['note'],
                    'sort_order' => $index + 1,
                    'created_by' => $admin->id,
                ]
            );
        }

        Bookmark::query()->updateOrCreate(
            ['user_id' => $member->id, 'book_id' => 1342],
            [
                'title' => 'Pride and Prejudice',
                'cover' => 'https://archive.org/services/img/prideprejudice00aust',
                'authors' => 'Jane Austen',
            ]
        );

        ReadingHistory::query()->updateOrCreate(
            ['user_id' => $member->id, 'book_id' => 1342],
            [
                'title' => 'Pride and Prejudice',
                'cover' => 'https://archive.org/services/img/prideprejudice00aust',
                'authors' => 'Jane Austen',
                'last_read_at' => now(),
                'read_count' => 3,
            ]
        );

        ReadingStatus::query()->updateOrCreate(
            ['user_id' => $member->id, 'book_id' => 1342],
            [
                'title' => 'Pride and Prejudice',
                'cover' => 'https://archive.org/services/img/prideprejudice00aust',
                'status' => 'reading',
                'updated_at' => now(),
            ]
        );

        $collection = BookCollection::query()->firstOrCreate(
            ['user_id' => $member->id, 'name' => 'Klasik Favorit'],
            ['description' => 'Daftar bacaan sastra klasik pilihan.']
        );

        CollectionItem::query()->updateOrCreate(
            ['collection_id' => $collection->id, 'book_id' => 1342],
            [
                'title' => 'Pride and Prejudice',
                'cover' => 'https://archive.org/services/img/prideprejudice00aust',
            ]
        );

        Review::query()->updateOrCreate(
            ['user_id' => $member->id, 'book_id' => 1342],
            [
                'book_title' => 'Pride and Prejudice',
                'rating' => 5,
                'content' => 'Dialognya tajam, karakternya kuat, dan sangat menyenangkan untuk dibaca ulang.',
                'status' => 'visible',
            ]
        );

        Announcement::query()->firstOrCreate(
            ['title' => 'Selamat Datang di MYPERPUS Laravel 13'],
            [
                'content' => 'Nikmati ribuan koleksi buku klasik gratis lengkap dengan rak koleksi pribadi, status membaca, dan pembaca teks interaktif.',
                'is_active' => true,
                'created_by' => $admin->id,
            ]
        );

        AuditLog::query()->create([
            'admin_id' => $admin->id,
            'action' => 'SEED_INITIAL_DATA',
            'target_type' => 'system',
            'target_id' => '1',
            'detail' => json_encode(['note' => 'Initial Laravel 13 database seed']),
        ]);
    }
}
