<?php

declare(strict_types=1);

use Studeo\Forum\Tests\Support\TestDatabase;
use Symfony\Component\Process\Process;

it('runs all migrations, models, actions, queries, and services under a long custom table prefix on both engines', function (): void {
    $packagePath = dirname(__DIR__, 2);
    $connection = TestDatabase::connection();

    $environment = array_filter([
        ...$_ENV,
        ...$_SERVER,
        'DB_CONNECTION' => TestDatabase::driver(),
        'DB_HOST' => $connection['host'],
        'DB_PORT' => (string) $connection['port'],
        'DB_DATABASE' => $connection['database'],
        'DB_USERNAME' => $connection['username'],
        'DB_PASSWORD' => $connection['password'],
    ], static fn (mixed $value): bool => is_string($value));

    $script = <<<'PHP'
require 'vendor/autoload.php';

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Schema;
use Orchestra\Testbench\Foundation\Application;
use Studeo\Forum\Actions\CreateForumAnswerAction;
use Studeo\Forum\Actions\CreateForumCommentAction;
use Studeo\Forum\Actions\CreateForumThreadAction;
use Studeo\Forum\Actions\MarkBestAnswerAction;
use Studeo\Forum\Actions\SaveForumChannelAction;
use Studeo\Forum\Actions\ToggleForumReactionAction;
use Studeo\Forum\Actions\UpdateForumThreadAction;
use Studeo\Forum\Contracts\ForumAuthorizationContext;
use Studeo\Forum\Contracts\ForumAuthorizer;
use Studeo\Forum\Data\ForumAnswerInput;
use Studeo\Forum\Data\ForumChannelInput;
use Studeo\Forum\Data\ForumCommentInput;
use Studeo\Forum\Data\ForumReactionInput;
use Studeo\Forum\Data\ForumThreadInput;
use Studeo\Forum\Enums\ForumReactionType;
use Studeo\Forum\Enums\ForumSlugEntityType;
use Studeo\Forum\ForumServiceProvider;
use Studeo\Forum\Models\ForumAnswer;
use Studeo\Forum\Models\ForumChannel;
use Studeo\Forum\Models\ForumComment;
use Studeo\Forum\Models\ForumFlag;
use Studeo\Forum\Models\ForumImage;
use Studeo\Forum\Models\ForumPost;
use Studeo\Forum\Models\ForumReaction;
use Studeo\Forum\Models\ForumReputationLedger;
use Studeo\Forum\Models\ForumSlugRedirect;
use Studeo\Forum\Models\ForumTag;
use Studeo\Forum\Models\ForumThread;
use Studeo\Forum\Models\ForumUserSuspension;
use Studeo\Forum\Queries\GetActiveSuspensionsQuery;
use Studeo\Forum\Queries\GetForumLeaderboardQuery;
use Studeo\Forum\Queries\GetForumTagsQuery;
use Studeo\Forum\Queries\GetPendingModerationQueueQuery;
use Studeo\Forum\Queries\GetRelatedThreadsQuery;
use Studeo\Forum\Queries\GetThreadBySlugQuery;
use Studeo\Forum\Queries\GetUserBookmarksQuery;
use Studeo\Forum\Queries\GetUserReputationHistoryQuery;
use Studeo\Forum\Queries\ResolveForumSlugRedirectQuery;
use Studeo\Forum\Services\CustomForumAbilityService;
use Studeo\Forum\Services\ForumAbilityCatalog;
use Studeo\Forum\Services\ForumSeoService;
use Studeo\Forum\Support\Tables;
use Studeo\Forum\Tests\Support\TestDatabase;
use Studeo\Images\ImagesServiceProvider;
use Studeo\Seo\SeoServiceProvider;

$app = Application::make()->createApplication();
Facade::setFacadeApplication($app);

$connection = TestDatabase::connection();
TestDatabase::assertSafe($connection['host'], $connection['database']);
$driver = TestDatabase::driver();

$app['config']->set('database.default', $driver);
$app['config']->set('database.connections.'.$driver, $connection);
$app['config']->set('app.key', 'base64:'.base64_encode(random_bytes(32)));
$app['config']->set('app.url', 'https://forum.example.test');

$app->register(ImagesServiceProvider::class);
$app->register(SeoServiceProvider::class);
$app->register(ForumServiceProvider::class);

$app['config']->set('forum.table_prefix', 'studeo_custom_long_prefix_2026_');
$app['config']->set('forum.tables.channels', 'boards');

$app->bind(ForumAuthorizer::class, fn (): ForumAuthorizer => new class implements ForumAuthorizer
{
    public function allows(ForumAuthorizationContext $context): bool
    {
        return true;
    }
});

$packageMigrations = glob(getcwd().'/database/migrations/*.php') ?: [];
sort($packageMigrations);
$fixtureMigration = getcwd().'/tests/Fixtures/database/migrations/2026_10_30_000001_create_forum_custom_abilities_table.php';
$migrationFiles = [...$packageMigrations, $fixtureMigration];

$migrations = array_map(static function (string $file): Migration {
    $instance = require $file;
    if (! $instance instanceof Migration) {
        fwrite(STDERR, "Invalid migration instance in {$file}\n");
        exit(1);
    }

    return $instance;
}, $migrationFiles);

$runDown = static function (array $instances): void {
    foreach (array_reverse($instances) as $migration) {
        $down = [$migration, 'down'];
        if (! is_callable($down)) {
            fwrite(STDERR, "Expected callable down method\n");
            exit(1);
        }
        $down();
    }
};

$runDown($migrations);

foreach ($migrations as $migration) {
    $up = [$migration, 'up'];
    if (! is_callable($up)) {
        fwrite(STDERR, "Expected callable up method\n");
        exit(1);
    }
    $up();
}

try {
    if (Tables::name('channels') !== 'studeo_custom_long_prefix_2026_boards') {
        fwrite(STDERR, "Expected custom suffix for channels table\n");
        exit(1);
    }

    foreach (Tables::KEYS as $key) {
        $tableName = Tables::name($key);
        if (! Schema::hasTable($tableName)) {
            fwrite(STDERR, "Missing table {$tableName}\n");
            exit(1);
        }
    }

    $modelMap = [
        'channels' => new ForumChannel(),
        'tags' => new ForumTag(),
        'threads' => new ForumThread(),
        'posts' => new ForumPost(),
        'answers' => new ForumAnswer(),
        'comments' => new ForumComment(),
        'reactions' => new ForumReaction(),
        'flags' => new ForumFlag(),
        'reputation_ledgers' => new ForumReputationLedger(),
        'user_suspensions' => new ForumUserSuspension(),
        'slug_redirects' => new ForumSlugRedirect(),
        'images' => new ForumImage(),
    ];

    foreach ($modelMap as $key => $model) {
        if ($model->getTable() !== Tables::name($key)) {
            fwrite(STDERR, "Model table mismatch for {$key}: {$model->getTable()}\n");
            exit(1);
        }
    }

    $expectedIndexes = [
        'channels' => [
            Tables::indexName('channels', ['is_pinned'], 'index'),
            Tables::indexName('channels', ['is_enabled'], 'index'),
        ],
        'threads' => [
            Tables::indexName('threads', ['is_enabled'], 'index'),
        ],
        'reactions' => [
            Tables::indexName('reactions', ['user_id', 'reactable_type', 'reactable_id', 'scope'], 'unique'),
            Tables::indexName('reactions', ['scope'], 'index'),
        ],
        'reputation_ledgers' => [
            Tables::indexName('reputation_ledgers', ['created_at'], 'index'),
            Tables::indexName('reputation_ledgers', ['actor_id'], 'index'),
        ],
        'user_suspensions' => [
            Tables::indexName('user_suspensions', ['suspended_until'], 'index'),
        ],
        'answers' => [
            Tables::indexName('answers', ['thread_id'], 'foreign'),
        ],
        'slug_redirects' => [
            Tables::indexName('slug_redirects', ['entity_type', 'old_slug'], 'unique'),
            Tables::indexName('slug_redirects', ['entity_type', 'entity_id'], 'index'),
        ],
        'images' => [
            Tables::indexName('images', ['directory'], 'unique'),
            Tables::indexName('images', ['imageable_type', 'imageable_id'], 'index'),
            Tables::indexName('images', ['imageable_id', 'created_at'], 'index'),
        ],
    ];

    foreach ($expectedIndexes as $tableKey => $expectedNames) {
        $actualNames = array_merge(
            array_map(
                static fn (array $index): string => (string) $index['name'],
                Schema::getIndexes(Tables::name($tableKey)),
            ),
            array_map(
                static fn (array $fk): string => (string) $fk['name'],
                Schema::getForeignKeys(Tables::name($tableKey)),
            ),
        );

        foreach ($expectedNames as $expectedName) {
            if (strlen($expectedName) > Tables::MAX_INDEX_NAME_LENGTH) {
                fwrite(STDERR, "Index name exceeds limit: {$expectedName}\n");
                exit(1);
            }

            if (! in_array($expectedName, $actualNames, true)) {
                fwrite(STDERR, "Missing index/fk {$expectedName} on {$tableKey}: ".implode(', ', $actualNames)."\n");
                exit(1);
            }
        }
    }

    $channel = $app->make(SaveForumChannelAction::class)(
        ForumChannelInput::fromValidated(['name' => 'Architecture Boards']),
        'actor-1',
    );

    $firstThread = $app->make(CreateForumThreadAction::class)(ForumThreadInput::fromValidated([
        'channel_id' => $channel->id,
        'author_id' => 'actor-1',
        'title' => 'First prefixed thread',
        'body' => 'Body for the first thread.',
        'tags' => ['database-portability', 'prefix-test'],
    ]));

    $secondThread = $app->make(CreateForumThreadAction::class)(ForumThreadInput::fromValidated([
        'channel_id' => $channel->id,
        'author_id' => 'actor-2',
        'title' => 'Second prefixed thread',
        'body' => 'Body for the second thread.',
        'tags' => ['database-portability'],
    ]));

    $post = $firstThread->post()->firstOrFail();

    $answer = $app->make(CreateForumAnswerAction::class)(ForumAnswerInput::fromValidated([
        'thread_id' => $firstThread->id,
        'author_id' => 'actor-2',
        'body' => 'A prefixed answer.',
    ]));

    $app->make(CreateForumCommentAction::class)(ForumCommentInput::fromValidated([
        'answer_id' => $answer->id,
        'author_id' => 'actor-1',
        'body' => '@actor-2 Thanks for the prefixed answer.',
    ]));

    $app->make(MarkBestAnswerAction::class)($firstThread, $answer, 'actor-1');

    $app->make(ToggleForumReactionAction::class)(ForumReactionInput::fromValidated([
        'user_id' => 'actor-2',
        'reactable_type' => 'post',
        'reactable_id' => $post->id,
        'type' => ForumReactionType::Like,
    ]));

    $app->make(ToggleForumReactionAction::class)(ForumReactionInput::fromValidated([
        'user_id' => 'actor-1',
        'reactable_type' => 'post',
        'reactable_id' => $post->id,
        'type' => ForumReactionType::Bookmark,
    ]));

    $post->refresh();
    if ($post->bookmarks_count !== 1) {
        fwrite(STDERR, "Bookmark counter mismatch on prefixed tables\n");
        exit(1);
    }

    $related = $app->make(GetRelatedThreadsQuery::class)($firstThread);
    if ($related->count() !== 1 || $related->first()?->id !== $secondThread->id) {
        fwrite(STDERR, "Related query failed on prefixed tables\n");
        exit(1);
    }

    $leaderboard = $app->make(GetForumLeaderboardQuery::class)();
    if ($leaderboard->isEmpty()) {
        fwrite(STDERR, "Leaderboard query returned empty on prefixed tables\n");
        exit(1);
    }

    $tags = $app->make(GetForumTagsQuery::class)();
    $detail = $app->make(GetThreadBySlugQuery::class)($firstThread->slug, 'actor-1');
    $modQueue = $app->make(GetPendingModerationQueueQuery::class)();
    $bookmarks = $app->make(GetUserBookmarksQuery::class)('actor-1');
    $repHistory = $app->make(GetUserReputationHistoryQuery::class)('actor-1');
    $suspensions = $app->make(GetActiveSuspensionsQuery::class)();

    if ($tags->isEmpty() || $detail === null || $modQueue->total() !== 0 || $bookmarks->total() !== 1 || $repHistory->total() === 0 || $suspensions->total() !== 0) {
        fwrite(STDERR, "New Step 8.5 queries failed on prefixed tables\n");
        exit(1);
    }

    $app->make(CustomForumAbilityService::class)->create([
        'key' => 'app.forum.prefixed_ability',
        'label' => 'Prefixed Ability',
        'description' => null,
        'enabled' => true,
    ]);

    if (! in_array('app.forum.prefixed_ability', $app->make(ForumAbilityCatalog::class)->keys(), true)) {
        fwrite(STDERR, "Custom ability missing from catalog on prefixed table\n");
        exit(1);
    }

    $oldSecondSlug = $secondThread->slug;

    $app->make(UpdateForumThreadAction::class)($secondThread, ForumThreadInput::fromValidated([
        'channel_id' => $channel->id,
        'author_id' => 'actor-2',
        'title' => 'Second prefixed thread',
        'body' => 'Body for the second thread.',
        'slug' => 'second-prefixed-renamed',
        'tags' => ['database-portability'],
    ]), 'actor-2');

    $redirect = $app->make(ResolveForumSlugRedirectQuery::class)(ForumSlugEntityType::Thread, $oldSecondSlug);
    $seoMeta = $app->make(ForumSeoService::class)->forThread($firstThread);

    if ($redirect === null || $redirect->current_slug !== 'second-prefixed-renamed' || ! $seoMeta->isPublic) {
        fwrite(STDERR, "SEO / slug redirect resolution failed on prefixed tables\n");
        exit(1);
    }

    $expectedMinimumRows = [
        'channels' => 1,
        'threads' => 2,
        'thread_tag' => 3,
        'posts' => 2,
        'answers' => 1,
        'comments' => 1,
        'reactions' => 2,
        'reputation_ledgers' => 3,
        'custom_abilities' => 1,
        'slug_redirects' => 1,
    ];

    foreach ($expectedMinimumRows as $key => $minimum) {
        $count = DB::table(Tables::name($key))->count();
        if ($count < $minimum) {
            fwrite(STDERR, "Expected at least {$minimum} rows in {$key}, found {$count}\n");
            exit(1);
        }
    }
} finally {
    $runDown($migrations);
}

foreach (Tables::KEYS as $key) {
    $tableName = Tables::name($key);
    if (Schema::hasTable($tableName)) {
        fwrite(STDERR, "Table still present after rollback: {$tableName}\n");
        exit(1);
    }
}

echo 'verified';
PHP;

    $process = new Process([
        PHP_BINARY,
        '-r',
        $script,
    ], $packagePath, $environment);
    $process->setInput('');
    $process->run();

    expect($process->getErrorOutput())->toBe('')
        ->and($process->isSuccessful())->toBeTrue()
        ->and($process->getOutput())->toBe('verified');
});
