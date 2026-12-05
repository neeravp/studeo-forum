<?php

declare(strict_types=1);

namespace Studeo\Forum\Console;

use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;

final class ForumAbilitiesCommand extends Command
{
    protected $signature = 'forum:abilities {--force : Replace the generated files if they already exist}';

    protected $description = 'Scaffold custom forum ability storage for the consuming application';

    public function __construct(private readonly Filesystem $files)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $paths = $this->generatedPaths();

        if ($this->shouldSkipExistingFiles($paths)) {
            return $this->handleExistingFiles($paths);
        }

        $this->writeFiles($paths);
        $this->components->info('Forum custom ability files generated.');

        return self::SUCCESS;
    }

    /**
     * @return array{migration: string, model: string}
     */
    private function generatedPaths(): array
    {
        return [
            'migration' => $this->migrationPath(),
            'model' => base_path('app/Models/CustomForumAbility.php'),
        ];
    }

    private function migrationPath(): string
    {
        $existing = $this->files->glob(base_path('database/migrations/*_create_forum_custom_abilities_table.php')) ?: [];

        return $existing[0] ?? base_path('database/migrations/'.date('Y_m_d_His').'_create_forum_custom_abilities_table.php');
    }

    /**
     * @param  array{migration: string, model: string}  $paths
     */
    private function hasExistingFiles(array $paths): bool
    {
        return $this->files->exists($paths['migration']) || $this->files->exists($paths['model']);
    }

    /**
     * @param  array{migration: string, model: string}  $paths
     */
    private function shouldSkipExistingFiles(array $paths): bool
    {
        return $this->hasExistingFiles($paths) && ! (bool) $this->option('force');
    }

    /**
     * @param  array{migration: string, model: string}  $paths
     */
    private function handleExistingFiles(array $paths): int
    {
        if ($this->filesMatchGeneratedContents($paths)) {
            $this->components->info('Forum custom ability files already exist; skipped.');

            return self::SUCCESS;
        }

        $this->components->error($this->existingFilesMessage($paths));

        return self::FAILURE;
    }

    /**
     * @param  array{migration: string, model: string}  $paths
     */
    private function filesMatchGeneratedContents(array $paths): bool
    {
        return $this->files->exists($paths['migration'])
            && $this->files->exists($paths['model'])
            && $this->files->get($paths['migration']) === $this->migrationContents()
            && $this->files->get($paths['model']) === $this->modelContents();
    }

    /**
     * @param  array{migration: string, model: string}  $paths
     */
    private function existingFilesMessage(array $paths): string
    {
        return 'Refusing to overwrite existing files. Use --force to replace '.implode(' and ', array_filter([
            $this->files->exists($paths['migration']) ? $paths['migration'] : null,
            $this->files->exists($paths['model']) ? $paths['model'] : null,
        ])).'.';
    }

    /**
     * @param  array{migration: string, model: string}  $paths
     */
    private function writeFiles(array $paths): void
    {
        $this->files->ensureDirectoryExists(dirname($paths['migration']));
        $this->files->ensureDirectoryExists(dirname($paths['model']));
        $this->files->put($paths['migration'], $this->migrationContents());
        $this->files->put($paths['model'], $this->modelContents());
    }

    private function migrationContents(): string
    {
        return <<<'PHP'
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

        Schema::create($tableName, function (Blueprint $table) {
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
PHP."\n";
    }

    private function modelContents(): string
    {
        return <<<'PHP'
<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;
use Studeo\Forum\Services\CustomForumAbilityService;
use Studeo\Forum\Support\Tables;

class CustomForumAbility extends Model
{
    protected $fillable = [
        'key',
        'label',
        'description',
        'enabled',
    ];

    public function getTable(): string
    {
        return Tables::name('custom_abilities');
    }

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $ability): void {
            app(CustomForumAbilityService::class)->validatedAttributes($ability->getAttributes());
        });

        static::updating(function (self $ability): void {
            if ($ability->isDirty('key')) {
                throw new LogicException('Custom ability keys cannot be changed after creation.');
            }
        });
    }
}
PHP."\n";
    }
}
