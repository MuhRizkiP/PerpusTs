<?php

declare(strict_types=1);

use App\Http\Controllers\Admin\AnnouncementController as AdminAnnouncementController;
use App\Http\Controllers\Admin\AuditLogController as AdminAuditLogController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\FeaturedBookController as AdminFeaturedBookController;
use App\Http\Controllers\Admin\HiddenBookController as AdminHiddenBookController;
use App\Http\Controllers\Admin\ReviewController as AdminReviewController;
use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\LibraryController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReaderController;
use App\Http\Controllers\ReviewController;
use Illuminate\Support\Facades\Route;

// Public Catalog & Reader
Route::get('/', HomeController::class)->name('home');
Route::get('/explore', [CatalogController::class, 'explore'])->name('explore');
Route::get('/books/{id}', [CatalogController::class, 'show'])->whereNumber('id')->name('books.show');
Route::get('/books/{id}/cover', [CatalogController::class, 'cover'])->whereNumber('id')->name('books.cover');
Route::get('/books/{id}/read', ReaderController::class)->whereNumber('id')->name('books.read');

// Authentication
Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.attempt');
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])->name('register.store');
});

Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

// Authenticated User Features
Route::middleware(['auth', 'active'])->group(function (): void {
    Route::get('/library', [LibraryController::class, 'index'])->name('library');

    Route::post('/bookmarks', [LibraryController::class, 'storeBookmark'])->name('bookmarks.store');
    Route::delete('/bookmarks/{bookId}', [LibraryController::class, 'destroyBookmark'])->whereNumber('bookId')->name('bookmarks.destroy');

    Route::delete('/history/{bookId}', [LibraryController::class, 'destroyHistory'])->whereNumber('bookId')->name('history.destroy');
    Route::delete('/history', [LibraryController::class, 'clearHistory'])->name('history.clear');

    Route::put('/reading-status/{bookId}', [LibraryController::class, 'updateReadingStatus'])->whereNumber('bookId')->name('reading-status.update');

    Route::post('/collections', [LibraryController::class, 'storeCollection'])->name('collections.store');
    Route::put('/collections/{collection}', [LibraryController::class, 'updateCollection'])->name('collections.update');
    Route::delete('/collections/{collection}', [LibraryController::class, 'destroyCollection'])->name('collections.destroy');
    Route::post('/collections/{collection}/items', [LibraryController::class, 'addCollectionItem'])->name('collections.items.store');
    Route::delete('/collections/{collection}/items/{bookId}', [LibraryController::class, 'removeCollectionItem'])->whereNumber('bookId')->name('collections.items.destroy');

    Route::post('/books/{bookId}/reviews', [ReviewController::class, 'store'])->whereNumber('bookId')->name('reviews.store');
    Route::delete('/reviews/{review}', [ReviewController::class, 'destroy'])->name('reviews.destroy');

    Route::get('/profile', [ProfileController::class, 'show'])->name('profile');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

// Admin Panel
Route::prefix('admin')->name('admin.')->middleware(['auth', 'active', 'admin'])->group(function (): void {
    Route::get('/', AdminDashboardController::class)->name('dashboard');

    Route::get('/users', [AdminUserController::class, 'index'])->name('users.index');
    Route::patch('/users/{user}', [AdminUserController::class, 'update'])->name('users.update');
    Route::delete('/users/{user}', [AdminUserController::class, 'destroy'])->name('users.destroy');

    Route::get('/reviews', [AdminReviewController::class, 'index'])->name('reviews.index');
    Route::patch('/reviews/{review}/toggle', [AdminReviewController::class, 'toggleVisibility'])->name('reviews.toggle');

    Route::get('/featured', [AdminFeaturedBookController::class, 'index'])->name('featured.index');
    Route::post('/featured', [AdminFeaturedBookController::class, 'store'])->name('featured.store');
    Route::put('/featured/{bookId}', [AdminFeaturedBookController::class, 'update'])->whereNumber('bookId')->name('featured.update');
    Route::delete('/featured/{bookId}', [AdminFeaturedBookController::class, 'destroy'])->whereNumber('bookId')->name('featured.destroy');

    Route::get('/hidden', [AdminHiddenBookController::class, 'index'])->name('hidden.index');
    Route::post('/hidden', [AdminHiddenBookController::class, 'store'])->name('hidden.store');
    Route::delete('/hidden/{bookId}', [AdminHiddenBookController::class, 'destroy'])->whereNumber('bookId')->name('hidden.destroy');

    Route::get('/announcements', [AdminAnnouncementController::class, 'index'])->name('announcements.index');
    Route::post('/announcements', [AdminAnnouncementController::class, 'store'])->name('announcements.store');
    Route::put('/announcements/{announcement}', [AdminAnnouncementController::class, 'update'])->name('announcements.update');
    Route::delete('/announcements/{announcement}', [AdminAnnouncementController::class, 'destroy'])->name('announcements.destroy');

    Route::get('/logs', [AdminAuditLogController::class, 'index'])->name('logs.index');
});
