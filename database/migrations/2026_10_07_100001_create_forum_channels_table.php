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
        Schema::create(Tables::name('channels'), function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique(Tables::indexName('channels', ['name'], 'unique'));
            $table->string('slug')->unique(Tables::indexName('channels', ['slug'], 'unique'));
            $table->text('description')->nullable();
            $table->unsignedInteger('order')->default(0);
            $table->boolean('is_pinned')->default(false)->index(Tables::indexName('channels', ['is_pinned'], 'index'));
            $table->boolean('is_enabled')->default(true)->index(Tables::indexName('channels', ['is_enabled'], 'index'));
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(Tables::name('channels'));
    }
};
