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
        Schema::create(Tables::name('user_suspensions'), function (Blueprint $table) {
            $table->id();
            $table->string('user_id', 36)->unique(Tables::indexName('user_suspensions', ['user_id'], 'unique'));
            $table->text('reason');
            $table->timestamp('suspended_until')->nullable()->index(Tables::indexName('user_suspensions', ['suspended_until'], 'index'));
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(Tables::name('user_suspensions'));
    }
};
