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
        Schema::create(Tables::name('reputation_ledgers'), function (Blueprint $table) {
            $table->id();
            $table->string('user_id', 36)->index(Tables::indexName('reputation_ledgers', ['user_id'], 'index'));
            $table->string('actor_id', 36)->nullable()->index(Tables::indexName('reputation_ledgers', ['actor_id'], 'index'));
            $table->integer('points');
            $table->string('action', 50)->index(Tables::indexName('reputation_ledgers', ['action'], 'index'));
            $table->string('reference_type', 30)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->timestamp('created_at')->index(Tables::indexName('reputation_ledgers', ['created_at'], 'index'));
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(Tables::name('reputation_ledgers'));
    }
};
