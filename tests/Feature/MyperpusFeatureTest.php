<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\BookCollection;
use App\Models\HiddenBook;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MyperpusFeatureTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_can_register_login_and_logout(): void
    {
        $response = $this->post(route('register.store'), [
            'username' => 'rizki_dev',
            'name' => 'Rizki Pratama',
            'email' => 'rizki@example.com',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ]);

        $response->assertRedirect(route('home'));
        $this->assertAuthenticated();
        $this->assertDatabaseHas('users', [
            'email' => 'rizki@example.com',
            'username' => 'rizki_dev',
        ]);

        $this->post(route('logout'))->assertRedirect(route('home'));
        $this->assertGuest();

        $this->post(route('login.attempt'), [
            'email' => 'rizki@example.com',
            'password' => 'secret123',
        ])->assertRedirect();

        $this->assertAuthenticated();
    }

    public function test_inactive_user_cannot_login(): void
    {
        $user = User::factory()->inactive()->create([
            'password' => 'secret123',
        ]);

        $response = $this->post(route('login.attempt'), [
            'email' => $user->email,
            'password' => 'secret123',
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_catalog_and_reader_work_with_mocked_archive(): void
    {
        Http::fake([
            'https://archive.org/advancedsearch.php*' => Http::response([
                'response' => [
                    'numFound' => 1,
                    'docs' => [[
                        'identifier' => 'prideprejudice01342gut',
                        'title' => 'Pride and Prejudice',
                        'creator' => 'Jane Austen',
                        'downloads' => 50000,
                        'subject' => ['Romance'],
                        'language' => ['eng'],
                    ]],
                ],
            ]),
            'https://archive.org/metadata/prideprejudice01342gut' => Http::response([
                'metadata' => [
                    'title' => 'Pride and Prejudice',
                    'creator' => 'Jane Austen',
                    'subject' => ['Romance'],
                    'description' => 'Classic novel.',
                    'language' => 'eng',
                ],
            ]),
            'https://archive.org/metadata/prideprejudice01342gut/files' => Http::response([
                'result' => [
                    ['name' => '1342-0.txt', 'format' => 'Text'],
                ],
            ]),
            'https://archive.org/download/prideprejudice01342gut/*' => Http::response(
                "CHAPTER I\n\nIt is a truth universally acknowledged, that a single man in possession of a good fortune, must be in want of a wife."
            ),
        ]);

        $user = User::factory()->create();

        $this->get(route('home'))->assertOk()->assertSee('MYPERPUS');
        $this->get(route('explore'))->assertOk()->assertSee('Pride and Prejudice');
        $this->get(route('books.show', ['id' => 1342]))->assertOk()->assertSee('Jane Austen');

        $this->actingAs($user)
            ->get(route('books.read', ['id' => 1342]))
            ->assertOk()
            ->assertSee('universally acknowledged');

        $this->assertDatabaseHas('reading_history', [
            'user_id' => $user->id,
            'book_id' => 1342,
        ]);

        HiddenBook::query()->create(['book_id' => 1342, 'title' => 'Pride and Prejudice']);
        $this->get(route('books.show', ['id' => 1342]))->assertNotFound();
    }

    public function test_authenticated_user_can_manage_library_collections_and_reviews(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        $this->actingAs($user);

        $this->post(route('bookmarks.store'), [
            'book_id' => 84,
            'title' => 'Frankenstein',
            'authors' => 'Mary Shelley',
        ])->assertRedirect();
        $this->assertDatabaseHas('bookmarks', ['user_id' => $user->id, 'book_id' => 84]);

        $this->put(route('reading-status.update', ['bookId' => 84]), [
            'status' => 'reading',
            'title' => 'Frankenstein',
        ])->assertRedirect();
        $this->assertDatabaseHas('reading_status', ['user_id' => $user->id, 'book_id' => 84, 'status' => 'reading']);

        $this->post(route('collections.store'), [
            'name' => 'Gotik Klasik',
            'description' => 'Koleksi horor klasik',
        ])->assertRedirect();

        $collection = BookCollection::query()->where('user_id', $user->id)->firstOrFail();

        $this->post(route('collections.items.store', $collection), [
            'book_id' => 84,
            'title' => 'Frankenstein',
        ])->assertRedirect();
        $this->assertDatabaseHas('collection_items', ['collection_id' => $collection->id, 'book_id' => 84]);

        $this->post(route('reviews.store', ['bookId' => 84]), [
            'book_title' => 'Frankenstein',
            'rating' => 5,
            'content' => 'Luar biasa!',
        ])->assertRedirect();
        $review = Review::query()->where('user_id', $user->id)->where('book_id', 84)->firstOrFail();

        // Another user cannot delete collection or review
        $this->actingAs($otherUser);
        $this->delete(route('collections.destroy', $collection))->assertForbidden();
        $this->delete(route('reviews.destroy', $review))->assertForbidden();
    }

    public function test_admin_panel_authorization_and_actions(): void
    {
        $member = User::factory()->create();
        $admin = User::factory()->admin()->create();

        $this->actingAs($member)
            ->get(route('admin.dashboard'))
            ->assertForbidden();

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Ringkasan Statistik Sistem');

        $this->actingAs($admin)
            ->patch(route('admin.users.update', $member), ['is_active' => false])
            ->assertRedirect();

        $this->assertFalse($member->fresh()->is_active);
        $this->assertDatabaseHas('audit_logs', [
            'admin_id' => $admin->id,
            'action' => 'UPDATE_USER',
            'target_id' => (string) $member->id,
        ]);

        $this->actingAs($admin)
            ->post(route('admin.announcements.store'), [
                'title' => 'Info Pemeliharaan',
                'content' => 'Server berjalan normal.',
                'is_active' => '1',
            ])->assertRedirect();

        $this->assertDatabaseHas('announcements', ['title' => 'Info Pemeliharaan']);
    }
}
