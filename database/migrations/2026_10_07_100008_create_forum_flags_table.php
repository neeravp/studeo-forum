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
        Schema::create(Tables::name('flags'), function (Blueprint $table) {
            $table->id();
            $table->string('user_id', 36)->index(Tables::indexName('flags', ['user_id'], 'index'));
            $table->string('flaggable_type', 30);
            $table->unsignedBigInteger('flaggable_id');
            $table->string('reason', 30);
            $table->text('notes')->nullable();
            $table->timestamp('resolved_at')->nullable()->index(Tables::indexName('flags', ['resolved_at'], 'index'));
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(Tables::name('flags'));
    }
};
