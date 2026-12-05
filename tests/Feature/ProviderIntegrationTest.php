<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\FileViewFinder;
use Studeo\Forum\Actions\CreateForumThreadAction;
use Studeo\Forum\Contracts\ForumActorResolver;
use Studeo\Forum\Contracts\ForumAuthorContract;
use Studeo\Forum\Contracts\ForumAuthorizationContext;
use Studeo\Forum\Contracts\ForumAuthorizer;
use Studeo\Forum\Contracts\ForumMarkdownRenderer;
use Studeo\Forum\Data\ForumAuthorData;
use Studeo\Forum\Data\ForumThreadInput;
use Studeo\Forum\Enums\ForumAbility;
use Studeo\Forum\ForumServiceProvider;
use Studeo\Forum\Http\DefaultForumActorResolver;
use Studeo\Forum\Models\ForumChannel;
use Studeo\Forum\Queries\ResolveForumSlugRedirectQuery;
use Studeo\Forum\Services\CommonMarkForumMarkdownRenderer;
use Studeo\Forum\Services\ForumSeoService;
use Studeo\Forum\Services\NullForumAuthorResolver;
use Studeo\Forum\Support\DenyAllForumAuthorizer;

it('registers the headless package integration surface and publish tags without routes or views', function (): void {
    $viewFinder = app('view')->getFinder();

    if (! $viewFinder instanceof FileViewFinder) {
        throw new RuntimeException('Expected Laravel to register a file view finder.');
    }

    $root = dirname(__DIR__, 2);
    $configSource = "{$root}/config/forum.php";
    $migrationsSource = "{$root}/database/migrations";

    expect(app()->getProvider(ForumServiceProvider::class))->toBeInstanceOf(ForumServiceProvider::class)
        ->and(config('forum.reputation.enabled'))->toBeTrue()
        ->and(config('forum.routes.enabled'))->toBeFalse()
        ->and(config('forum.screens.prefix'))->toBe('/forum')
        ->and(config('forum.seo.base_url'))->toBeNull()
        ->and(config('forum.images.enabled'))->toBeTrue()
        ->and(Schema::hasTable('forum_channels'))->toBeTrue()
        ->and(Schema::hasTable('forum_threads'))->toBeTrue()
        ->and(Schema::hasTable('forum_posts'))->toBeTrue()
        ->and(Schema::hasTable('forum_slug_redirects'))->toBeTrue()
        ->and(Schema::hasTable('forum_images'))->toBeTrue()
        ->and(app(ForumSeoService::class))->toBeInstanceOf(ForumSeoService::class)
        ->and(app(ResolveForumSlugRedirectQuery::class))->toBeInstanceOf(ResolveForumSlugRedirectQuery::class)
        ->and($viewFinder->getHints())->not->toHaveKey('forum')
        ->and(app('router')->getRoutes()->getRoutes())->toBeEmpty()
        ->and(is_file($configSource))->toBeTrue()
        ->and(is_dir($migrationsSource))->toBeTrue()
        ->and(ServiceProvider::pathsToPublish(ForumServiceProvider::class, 'forum-config'))
        ->toBe([$configSource => app()->configPath('forum.php')])
        ->and(ServiceProvider::pathsToPublish(ForumServiceProvider::class, 'forum-migrations'))
        ->toBe([$migrationsSource => app()->databasePath('migrations')]);
});

it('binds a fail-closed default authorizer unless the host overrides it', function (): void {
    app()->offsetUnset(ForumAuthorizer::class);
    (new ForumServiceProvider(app()))->register();

    $authorizer = app(ForumAuthorizer::class);

    expect($authorizer)->toBeInstanceOf(DenyAllForumAuthorizer::class)
        ->and($authorizer->allows(new ForumAuthorizationContext('user-1', ForumAbility::ThreadCreate, 1)))->toBeFalse();

    $channel = ForumChannel::factory()->create();

    expect(fn () => app(CreateForumThreadAction::class)(ForumThreadInput::fromValidated([
        'channel_id' => $channel->id,
        'author_id' => 'user-1',
        'title' => 'Blocked without host binding',
        'body' => 'Should fail closed.',
    ])))->toThrow(AuthorizationException::class);

    app()->bind(ForumAuthorizer::class, fn (): ForumAuthorizer => new class implements ForumAuthorizer
    {
        public function allows(ForumAuthorizationContext $context): bool
        {
            return true;
        }
    });
    (new ForumServiceProvider(app()))->register();

    expect(app(ForumAuthorizer::class)->allows(new ForumAuthorizationContext('user-1', ForumAbility::ThreadCreate, 1)))->toBeTrue();
});

it('binds NullForumAuthorResolver by default via bindIf and preserves host author resolver overrides', function (): void {
    app()->offsetUnset(ForumAuthorContract::class);
    (new ForumServiceProvider(app()))->register();

    $defaultResolver = app(ForumAuthorContract::class);

    expect($defaultResolver)->toBeInstanceOf(NullForumAuthorResolver::class)
        ->and($defaultResolver->resolveAuthor('user-1'))->toBeNull()
        ->and($defaultResolver->resolveAuthors(['user-1']))->toBe([]);

    $customResolver = new class implements ForumAuthorContract
    {
        public function resolveAuthor(string $authorId): ?ForumAuthorData
        {
            return $authorId === '' ? null : new ForumAuthorData(id: $authorId, name: 'Host User');
        }

        /**
         * @param  list<string>  $authorIds
         * @return array<string, ForumAuthorData>
         */
        public function resolveAuthors(array $authorIds): array
        {
            $resolved = [];
            foreach ($authorIds as $authorId) {
                $resolved[$authorId] = new ForumAuthorData(id: $authorId, name: 'Host User');
            }

            return $resolved;
        }
    };

    app()->instance(ForumAuthorContract::class, $customResolver);
    (new ForumServiceProvider(app()))->register();

    $resolved = app(ForumAuthorContract::class);

    expect($resolved)->toBe($customResolver)
        ->and($resolved->resolveAuthor('user-1')?->name)->toBe('Host User');
});

it('binds CommonMarkForumMarkdownRenderer by default via bindIf and preserves host renderer overrides', function (): void {
    app()->offsetUnset(ForumMarkdownRenderer::class);
    (new ForumServiceProvider(app()))->register();

    expect(app(ForumMarkdownRenderer::class))->toBeInstanceOf(CommonMarkForumMarkdownRenderer::class);

    $customRenderer = new class implements ForumMarkdownRenderer
    {
        public function render(string $markdown): string
        {
            return 'custom:'.$markdown;
        }

        public function renderInline(string $markdown): string
        {
            return 'inline:'.$markdown;
        }
    };

    app()->instance(ForumMarkdownRenderer::class, $customRenderer);
    (new ForumServiceProvider(app()))->register();

    expect(app(ForumMarkdownRenderer::class))->toBe($customRenderer)
        ->and(app(ForumMarkdownRenderer::class)->render('hi'))->toBe('custom:hi');
});

it('binds DefaultForumActorResolver by default via bindIf and preserves host actor resolver overrides', function (): void {
    app()->offsetUnset(ForumActorResolver::class);
    (new ForumServiceProvider(app()))->register();

    $defaultResolver = app(ForumActorResolver::class);

    expect($defaultResolver)->toBeInstanceOf(DefaultForumActorResolver::class)
        ->and($defaultResolver->resolveActorId())->toBeNull();

    $customResolver = new class implements ForumActorResolver
    {
        public function resolveActorId(): string
        {
            return 'host-actor-42';
        }
    };

    app()->instance(ForumActorResolver::class, $customResolver);
    (new ForumServiceProvider(app()))->register();

    expect(app(ForumActorResolver::class))->toBe($customResolver)
        ->and(app(ForumActorResolver::class)->resolveActorId())->toBe('host-actor-42');
});
