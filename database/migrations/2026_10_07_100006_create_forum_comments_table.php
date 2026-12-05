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
        Schema::create(Tables::name('comments'), function (Blueprint $table) {
            $table->id();
            $table->foreignId('post_id')->constrained(
                Tables::name('posts'),
                indexName: Tables::indexName('comments', ['post_id'], 'foreign'),
            )->cascadeOnDelete();
            $table->unsignedBigInteger('answer_id')->nullable()->index(Tables::indexName('comments', ['answer_id'], 'index'));
            $table->string('author_id', 36)->index(Tables::indexName('comments', ['author_id'], 'index'));
            $table->text('body');
            $table->string('status', 30)->default('active')->index(Tables::indexName('comments', ['status'], 'index'));
            $table->unsignedInteger('likes_count')->default(0);
            $table->unsignedInteger('dislikes_count')->default(0);
            $table->unsignedInteger('bookmarks_count')->default(0);
            $table->timestamp('approved_at')->nullable()->index(Tables::indexName('comments', ['approved_at'], 'index'));
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(Tables::name('comments'));
    }
};
