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
        $tableName = Tables::name('custom_abilities');

        Schema::create($tableName, function (Blueprint $table): void {
            $table->id();
            $table->string('key', 100)->unique(Tables::indexName('custom_abilities', ['key'], 'unique'));
            $table->string('label', 255);
            $table->text('description')->nullable();
            $table->boolean('enabled')->default(true)->index(Tables::indexName('custom_abilities', ['enabled'], 'index'));
            $table->timestamps();
        });

        $connection = Schema::getConnection();
        $connection->getSchemaBuilder();
        $grammar = $connection->getSchemaGrammar();
        $table = $grammar->wrapTable($tableName);
        $column = $grammar->wrap('key');
        $constraint = $grammar->wrap(Tables::indexName('custom_abilities', ['key', 'namespace'], 'check'));

        $expression = match ($connection->getDriverName()) {
            'mysql', 'mariadb' => "convert({$column} using utf8mb4) collate utf8mb4_bin like 'app.forum._%'",
            default => "{$column} like 'app.forum._%'",
        };

        $connection->statement("alter table {$table} add constraint {$constraint} check ({$expression})");
    }

    public function down(): void
    {
        Schema::dropIfExists(Tables::name('custom_abilities'));
    }
};
