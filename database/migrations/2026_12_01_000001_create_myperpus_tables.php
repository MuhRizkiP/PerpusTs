<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bookmarks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('book_id');
            $table->text('title');
            $table->text('cover')->nullable();
            $table->text('authors')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['user_id', 'book_id'], 'bookmarks_user_book_idx');
        });

        Schema::create('reading_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('book_id');
            $table->text('title');
            $table->text('cover')->nullable();
            $table->text('authors')->nullable();
            $table->timestamp('last_read_at')->useCurrent();
            $table->unsignedInteger('read_count')->default(1);

            $table->unique(['user_id', 'book_id'], 'reading_history_user_book_idx');
        });

        Schema::create('reading_status', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('book_id');
            $table->text('title');
            $table->text('cover')->nullable();
            $table->string('status', 20);
            $table->timestamp('updated_at')->useCurrent();

            $table->unique(['user_id', 'book_id'], 'reading_status_user_book_idx');
        });

        Schema::create('collections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->text('description')->nullable();
            $table->timestamps();
        });

        Schema::create('collection_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('collection_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('book_id');
            $table->text('title');
            $table->text('cover')->nullable();
            $table->timestamp('added_at')->useCurrent();

            $table->unique(['collection_id', 'book_id'], 'collection_items_unique_idx');
        });

        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('book_id');
            $table->text('book_title');
            $table->unsignedTinyInteger('rating');
            $table->text('content')->nullable();
            $table->string('status', 20)->default('visible');
            $table->timestamps();

            $table->unique(['user_id', 'book_id'], 'reviews_user_book_idx');
        });

        Schema::create('featured_books', function (Blueprint $table) {
            $table->unsignedBigInteger('book_id')->primary();
            $table->text('title');
            $table->text('cover')->nullable();
            $table->text('authors')->nullable();
            $table->string('note', 255)->nullable();
            $table->integer('sort_order')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('hidden_books', function (Blueprint $table) {
            $table->unsignedBigInteger('book_id')->primary();
            $table->text('title')->nullable();
            $table->string('reason', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('announcements', function (Blueprint $table) {
            $table->id();
            $table->string('title', 150);
            $table->text('content');
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('admin_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 100);
            $table->string('target_type', 50);
            $table->string('target_id', 50)->nullable();
            $table->text('detail')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('announcements');
        Schema::dropIfExists('hidden_books');
        Schema::dropIfExists('featured_books');
        Schema::dropIfExists('reviews');
        Schema::dropIfExists('collection_items');
        Schema::dropIfExists('collections');
        Schema::dropIfExists('reading_status');
        Schema::dropIfExists('reading_history');
        Schema::dropIfExists('bookmarks');
    }
};
