<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Studeo\Forum\Support\Tables;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(Tables::name('posts'), function (Blueprint $table) {
            $table->id();
            $table->foreignId('thread_id')->constrained(
                Tables::name('threads'),
                indexName: Tables::indexName('posts', ['thread_id'], 'foreign'),
            )->cascadeOnDelete();
            $table->string('author_id', 36)->index(Tables::indexName('posts', ['author_id'], 'index'));
            $table->text('body');
            $table->string('status', 30)->default('active')->index(Tables::indexName('posts', ['status'], 'index'));
            $table->unsignedInteger('likes_count')->default(0);
            $table->unsignedInteger('dislikes_count')->default(0);
            $table->unsignedInteger('bookmarks_count')->default(0);
            $table->unsignedInteger('comments_count')->default(0);
            $table->timestamp('approved_at')->nullable()->index(Tables::indexName('posts', ['approved_at'], 'index'));
            $table->timestamps();
            $table->unique('thread_id', Tables::indexName('posts', ['thread_id'], 'unique'));
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(Tables::name('posts'));
    }
};
