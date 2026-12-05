<?php

declare(strict_types=1);

use Illuminate\Pagination\LengthAwarePaginator;
use Studeo\Forum\Contracts\ForumActorResolver;
use Studeo\Forum\Contracts\ForumAuthorContract;
use Studeo\Forum\Contracts\ForumAuthorizationContext;
use Studeo\Forum\Contracts\ForumAuthorizer;
use Studeo\Forum\Data\ForumAuthorData;
use Studeo\Forum\Data\ForumUserSuspensionData;
use Studeo\Forum\Enums\ForumAbility;
use Studeo\Forum\Forum;
use Studeo\Forum\ForumServiceProvider;
use Studeo\Forum\Models\ForumUserSuspension;
use Studeo\Forum\Queries\GetActiveSuspensionsQuery;

use function Pest\Laravel\getJson;

afterEach(function (): void {
    Forum::flushState();
});

it('returns paginated active suspensions newest-first, excludes expired ones, and batch-resolves authors once', function (): void {
    $spy = new class implements ForumAuthorContract
    {
        public int $batchCalls = 0;

        /** @var list<string> */
        public array $requestedIds = [];

        public function resolveAuthor(string $authorId): ?ForumAuthorData
        {
            return $authorId === '' ? null : new ForumAuthorData(id: $authorId, name: "User {$authorId}");
        }

        /**
         * @param  list<string>  $authorIds
         * @return array<string, ForumAuthorData>
         */
        public function resolveAuthors(array $authorIds): array
        {
            $this->batchCalls++;
            $this->requestedIds = $authorIds;

            $resolved = [];
            foreach ($authorIds as $id) {
                $resolved[$id] = new ForumAuthorData(id: $id, name: "User {$id}", username: $id);
            }

            return $resolved;
        }
    };

    app()->instance(ForumAuthorContract::class, $spy);

    $empty = app(GetActiveSuspensionsQuery::class)();
    expect($empty)->toBeInstanceOf(LengthAwarePaginator::class)
        ->and($empty->total())->toBe(0)
        ->and($spy->batchCalls)->toBe(0);

    $permanent = ForumUserSuspension::factory()->create([
        'user_id' => 'user-1',
        'reason' => 'Repeated spam',
        'suspended_until' => null,
    ]);
    $temporary = ForumUserSuspension::factory()->create([
        'user_id' => 'user-2',
        'reason' => 'Cooldown',
        'suspended_until' => now()->addDays(5),
    ]);
    ForumUserSuspension::factory()->create([
        'user_id' => 'user-expired',
        'reason' => 'Expired ban',
        'suspended_until' => now()->subMinute(),
    ]);

    $page = app(GetActiveSuspensionsQuery::class)(perPage: 10);

    expect($page)->toBeInstanceOf(LengthAwarePaginator::class)
        ->and($page->total())->toBe(2)
        ->and($spy->batchCalls)->toBe(1)
        ->and($spy->requestedIds)->toContain('user-1', 'user-2')
        ->and($spy->requestedIds)->not->toContain('user-expired');

    /** @var list<ForumUserSuspensionData> $items */
    $items = $page->items();

    expect($items[0])->toBeInstanceOf(ForumUserSuspensionData::class)
        ->and($items[0]->id)->toBe($temporary->id)
        ->and($items[0]->user_id)->toBe('user-2')
        ->and($items[0]->user?->name)->toBe('User user-2')
        ->and($items[1]->id)->toBe($permanent->id)
        ->and($items[1]->suspended_until)->toBeNull()
        ->and($items[1]->user?->name)->toBe('User user-1');
});

it('exposes GET /api/forum/suspensions guarded by guest auth and ForumAbility::UserSuspend', function (): void {
    config()->set('forum.routes.enabled', true);
    (new ForumServiceProvider(app()))->boot();

    ForumUserSuspension::factory()->create(['user_id' => 'user-1', 'reason' => 'Spam', 'suspended_until' => null]);

    app()->instance(ForumActorResolver::class, new class implements ForumActorResolver
    {
        public function resolveActorId(): ?string
        {
            return null;
        }
    });

    getJson('/api/forum/suspensions')->assertUnauthorized();

    app()->instance(ForumActorResolver::class, new class implements ForumActorResolver
    {
        public function resolveActorId(): string
        {
            return 'mod-1';
        }
    });

    app()->bind(ForumAuthorizer::class, fn (): ForumAuthorizer => new class implements ForumAuthorizer
    {
        public function allows(ForumAuthorizationContext $context): bool
        {
            return $context->ability !== ForumAbility::UserSuspend;
        }
    });

    getJson('/api/forum/suspensions')->assertForbidden();

    app()->bind(ForumAuthorizer::class, fn (): ForumAuthorizer => new class implements ForumAuthorizer
    {
        public function allows(ForumAuthorizationContext $context): bool
        {
            return $context->ability === ForumAbility::UserSuspend;
        }
    });

    getJson('/api/forum/suspensions')
        ->assertOk()
        ->assertJsonPath('total', 1)
        ->assertJsonPath('data.0.user_id', 'user-1');
});
