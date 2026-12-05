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
        Schema::create(Tables::name('tags'), function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique(Tables::indexName('tags', ['name'], 'unique'));
            $table->string('slug')->unique(Tables::indexName('tags', ['slug'], 'unique'));
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(Tables::name('tags'));
    }
};
