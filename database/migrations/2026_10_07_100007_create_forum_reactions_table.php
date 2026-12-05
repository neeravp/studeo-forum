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
        Schema::create(Tables::name('reactions'), function (Blueprint $table) {
            $table->id();
            $table->string('user_id', 36)->index(Tables::indexName('reactions', ['user_id'], 'index'));
            $table->string('reactable_type', 30);
            $table->unsignedBigInteger('reactable_id');
            $table->string('scope', 20)->default('vote')->index(Tables::indexName('reactions', ['scope'], 'index'));
            $table->string('type', 30)->index(Tables::indexName('reactions', ['type'], 'index'));
            $table->timestamp('created_at')->nullable();

            $table->unique(
                ['user_id', 'reactable_type', 'reactable_id', 'scope'],
                Tables::indexName('reactions', ['user_id', 'reactable_type', 'reactable_id', 'scope'], 'unique'),
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(Tables::name('reactions'));
    }
};
