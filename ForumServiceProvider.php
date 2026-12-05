<?php

declare(strict_types=1);

namespace Studeo\Forum;

use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;
use Studeo\Forum\Console\ForumAbilitiesCommand;
use Studeo\Forum\Console\ForumInstallCommand;
use Studeo\Forum\Contracts\ForumActorResolver;
use Studeo\Forum\Contracts\ForumAuthorContract;
use Studeo\Forum\Contracts\ForumAuthorizer;
use Studeo\Forum\Contracts\ForumMarkdownRenderer;
use Studeo\Forum\Http\DefaultForumActorResolver;
use Studeo\Forum\Services\CommonMarkForumMarkdownRenderer;
use Studeo\Forum\Services\NullForumAuthorResolver;
use Studeo\Forum\Support\DenyAllForumAuthorizer;

final class ForumServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(
            __DIR__.'/config/forum.php',
            'forum'
        );

        $this->app->bindIf(ForumAuthorizer::class, DenyAllForumAuthorizer::class);
        $this->app->bindIf(ForumAuthorContract::class, NullForumAuthorResolver::class);
        $this->app->bindIf(ForumMarkdownRenderer::class, CommonMarkForumMarkdownRenderer::class);
        $this->app->bindIf(ForumActorResolver::class, DefaultForumActorResolver::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(
            __DIR__.'/database/migrations'
        );

        $this->registerRoutes();

        if (! $this->app->runningInConsole()) {
            return;
        }

        $this->commands([
            ForumAbilitiesCommand::class,
            ForumInstallCommand::class,
        ]);

        $this->publishes([
            __DIR__.'/config/forum.php' => $this->app->configPath('forum.php'),
        ], 'forum-config');

        $this->publishes([
            __DIR__.'/database/migrations' => $this->app->databasePath('migrations'),
        ], 'forum-migrations');
    }

    private function registerRoutes(): void
    {
        $enabled = config('forum.routes.enabled', false);

        if (! is_bool($enabled)) {
            throw new InvalidArgumentException('Configuration key [forum.routes.enabled] must be true or false.');
        }

        if (! Forum::shouldRegisterRoutes($enabled)) {
            return;
        }

        $this->loadRoutesFrom(__DIR__.'/routes/api.php');
    }
}
