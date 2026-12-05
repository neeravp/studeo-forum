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
        $this->createAnswersTable();
        $this->attachThreadBestAnswerForeignKey();
        $this->attachCommentAnswerForeignKey();
    }

    public function down(): void
    {
        $this->dropForeignKeyIfExists('comments', Tables::indexName('comments', ['answer_id'], 'foreign'));
        $this->dropForeignKeyIfExists('threads', Tables::indexName('threads', ['best_answer_id'], 'foreign'));
        Schema::dropIfExists(Tables::name('answers'));
    }

    private function createAnswersTable(): void
    {
        Schema::create(Tables::name('answers'), function (Blueprint $table) {
            $table->id();
            $table->foreignId('thread_id')->constrained(
                Tables::name('threads'),
                indexName: Tables::indexName('answers', ['thread_id'], 'foreign'),
            )->cascadeOnDelete();
            $table->string('author_id', 36)->index(Tables::indexName('answers', ['author_id'], 'index'));
            $table->text('body');
            $table->string('status', 30)->default('active')->index(Tables::indexName('answers', ['status'], 'index'));
            $table->unsignedInteger('likes_count')->default(0);
            $table->unsignedInteger('dislikes_count')->default(0);
            $table->unsignedInteger('bookmarks_count')->default(0);
            $table->unsignedInteger('comments_count')->default(0);
            $table->timestamp('approved_at')->nullable()->index(Tables::indexName('answers', ['approved_at'], 'index'));
            $table->timestamps();
        });
    }

    private function attachThreadBestAnswerForeignKey(): void
    {
        Schema::table(Tables::name('threads'), function (Blueprint $table) {
            $table->foreign('best_answer_id', Tables::indexName('threads', ['best_answer_id'], 'foreign'))
                ->references('id')
                ->on(Tables::name('answers'))
                ->nullOnDelete();
        });
    }

    private function attachCommentAnswerForeignKey(): void
    {
        Schema::table(Tables::name('comments'), function (Blueprint $table) {
            $table->foreign('answer_id', Tables::indexName('comments', ['answer_id'], 'foreign'))
                ->references('id')
                ->on(Tables::name('answers'))
                ->cascadeOnDelete();
        });
    }

    private function dropForeignKeyIfExists(string $tableKey, string $constraintName): void
    {
        $tableName = Tables::name($tableKey);

        if (! Schema::hasTable($tableName)) {
            return;
        }

        if (! $this->hasForeignKey($tableName, $constraintName)) {
            return;
        }

        Schema::table($tableName, static function (Blueprint $table) use ($constraintName): void {
            $table->dropForeign($constraintName);
        });
    }

    private function hasForeignKey(string $tableName, string $constraintName): bool
    {
        $existing = array_map(
            static fn (array $foreignKey): string => strtolower((string) ($foreignKey['name'] ?? '')),
            Schema::getForeignKeys($tableName),
        );

        return in_array(strtolower($constraintName), $existing, true);
    }
};
