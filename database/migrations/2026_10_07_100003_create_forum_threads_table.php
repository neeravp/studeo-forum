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
        Schema::create(Tables::name('threads'), function (Blueprint $table) {
            $table->id();
            $table->foreignId('channel_id')->constrained(
                Tables::name('channels'),
                indexName: Tables::indexName('threads', ['channel_id'], 'foreign'),
            )->cascadeOnDelete();
            $table->string('title');
            $table->string('slug')->unique(Tables::indexName('threads', ['slug'], 'unique'));
            $table->boolean('is_pinned')->default(false);
            $table->boolean('is_locked')->default(false);
            $table->boolean('is_enabled')->default(true)->index(Tables::indexName('threads', ['is_enabled'], 'index'));
            $table->unsignedInteger('views_count')->default(0);
            $table->unsignedInteger('answers_count')->default(0);
            $table->unsignedBigInteger('best_answer_id')->nullable()->index(Tables::indexName('threads', ['best_answer_id'], 'index'));
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(Tables::name('threads'));
    }
};
