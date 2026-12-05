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
        Schema::create(Tables::name('slug_redirects'), function (Blueprint $table) {
            $table->id();
            $table->string('entity_type', 30);
            $table->unsignedBigInteger('entity_id');
            $table->string('old_slug', 255);
            $table->timestamps();

            $table->unique(
                ['entity_type', 'old_slug'],
                Tables::indexName('slug_redirects', ['entity_type', 'old_slug'], 'unique'),
            );
            $table->index(
                ['entity_type', 'entity_id'],
                Tables::indexName('slug_redirects', ['entity_type', 'entity_id'], 'index'),
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(Tables::name('slug_redirects'));
    }
};
