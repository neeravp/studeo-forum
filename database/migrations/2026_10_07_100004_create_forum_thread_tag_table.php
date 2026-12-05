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
        Schema::create(Tables::name('thread_tag'), function (Blueprint $table) {
            $table->foreignId('thread_id')->constrained(
                Tables::name('threads'),
                indexName: Tables::indexName('thread_tag', ['thread_id'], 'foreign'),
            )->cascadeOnDelete();
            $table->foreignId('tag_id')->constrained(
                Tables::name('tags'),
                indexName: Tables::indexName('thread_tag', ['tag_id'], 'foreign'),
            )->cascadeOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->primary(['thread_id', 'tag_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(Tables::name('thread_tag'));
    }
};
