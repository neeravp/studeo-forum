<?php

declare(strict_types=1);

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Studeo\Forum\Contracts\ForumActorResolver;
use Studeo\Forum\Forum;
use Studeo\Forum\ForumServiceProvider;

afterEach(function (): void {
    Forum::flushState();
});

it('registers zero routes by default when forum.routes.enabled is false', function (): void {
    expect(config('forum.routes.enabled'))->toBeFalse()
        ->and(app('router')->getRoutes()->getRoutes())->toBeEmpty();
});

it('registers opt-in JSON API routes under configured prefix when enabled', function (): void {
    Forum::flushState();
    config()->set('forum.routes.enabled', true);
    config()->set('forum.routes.prefix', 'v1/community');

    (new ForumServiceProvider(app()))->boot();

    $routes = collect(app('router')->getRoutes()->getRoutes())
        ->filter(fn (Route $route): bool => str_starts_with((string) $route->getName(), 'forum.api.'));

    expect($routes)->not->toBeEmpty()
        ->and($routes->firstWhere(fn (Route $route): bool => $route->getName() === 'forum.api.threads.index')?->uri())
        ->toBe('v1/community/threads')
        ->and($routes->firstWhere(fn (Route $route): bool => $route->getName() === 'forum.api.threads.popular')?->uri())
        ->toBe('v1/community/threads/popular')
        ->and($routes->firstWhere(fn (Route $route): bool => $route->getName() === 'forum.api.channels.store')?->uri())
        ->toBe('v1/community/channels');
});

it('honors Forum::ignoreRoutes() before boot and rejects late ignoreRoutes() calls', function (): void {
    Forum::flushState();
    config()->set('forum.routes.enabled', true);

    Forum::ignoreRoutes();
    (new ForumServiceProvider(app()))->boot();

    expect(Forum::routesAreIgnored())->toBeTrue()
        ->and(app('router')->getRoutes()->getRoutes())->toBeEmpty();

    expect(fn () => Forum::ignoreRoutes())->toThrow(LogicException::class);
});

it('rejects non-boolean forum.routes.enabled configuration', function (): void {
    Forum::flushState();
    config()->set('forum.routes.enabled', 'yes');

    expect(fn () => (new ForumServiceProvider(app()))->boot())->toThrow(InvalidArgumentException::class);
});

it('resolves opaque scalar actor IDs via DefaultForumActorResolver without importing host user models', function (): void {
    $resolver = app(ForumActorResolver::class);

    expect($resolver->resolveActorId())->toBeNull();

    $request = Request::create('/api/forum/threads', 'GET');
    app()->instance('request', $request);

    $request->setUserResolver(fn (): Authenticatable => new class implements Authenticatable
    {
        public function getAuthIdentifierName(): string
        {
            return 'id';
        }

        public function getAuthIdentifier(): mixed
        {
            return '01JQ8USER00000000000000001';
        }

        public function getAuthPasswordName(): string
        {
            return 'password';
        }

        public function getAuthPassword(): string
        {
            return '';
        }

        public function getRememberToken(): ?string
        {
            return null;
        }

        public function setRememberToken($value): void {}

        public function getRememberTokenName(): string
        {
            return '';
        }
    });

    expect($resolver->resolveActorId())->toBe('01JQ8USER00000000000000001');
});
