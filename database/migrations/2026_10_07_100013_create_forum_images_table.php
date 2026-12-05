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
        Schema::create(Tables::name('images'), function (Blueprint $table) {
            $table->id();
            $table->string('user_id', 36);
            $table->string('disk', 64);
            $table->string('directory', 255);
            $table->string('preset', 64);
            $table->unsignedInteger('width');
            $table->unsignedInteger('height');
            $table->string('imageable_type', 30)->nullable();
            $table->unsignedBigInteger('imageable_id')->nullable();
            $table->timestamps();

            $table->unique(
                ['directory'],
                Tables::indexName('images', ['directory'], 'unique'),
            );
            $table->index(
                ['user_id'],
                Tables::indexName('images', ['user_id'], 'index'),
            );
            $table->index(
                ['imageable_type', 'imageable_id'],
                Tables::indexName('images', ['imageable_type', 'imageable_id'], 'index'),
            );
            $table->index(
                ['imageable_id', 'created_at'],
                Tables::indexName('images', ['imageable_id', 'created_at'], 'index'),
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(Tables::name('images'));
    }
};
