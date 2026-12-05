# studeo/forum

Headless Laravel discussion forums with channels, tags, threads, root questions, answers, flat comments, reactions, moderation and reputation.

## Table of Contents

<!-- generated:contents -->
- [Status](#status)
- [What it provides](#what-it-provides)
- [What it does not provide](#what-it-does-not-provide)
- [Authorization extensions](#authorization-extensions)
- [Installation](#installation)
- [Documentation](#documentation)
- [Quality gates](#quality-gates)
- [License](#license)
<!-- /generated:contents -->

## Status

Published for the maintainer's own use and offered as-is under the MIT license. The version line is `0.x`: a minor release may break, so pin `^0.1`. Issues and pull requests may go unanswered; forks are welcome. Security reports go through the private reporting route in [SECURITY.md](SECURITY.md). Optional frontend integrations (`studeo/forum-livewire`, `studeo/forum-inertia-vue`) are separate packages.

## What it provides

- Discussion channels, tags, threads, root questions, answers and flat comments
- Best-answer, pin, lock and view workflows
- Reactions, flags, suspensions and moderation states
- Configurable reputation ledger and leaderboard queries
- Typed non-PII author boundary (`ForumAuthorData` batch resolution) and sanitized server-side CommonMark rendering (`ForumMarkdownRenderer`, including `++underlined++` inline syntax)
- Optional WebP image uploads and attachment lifecycle (`ForumImage`, `UploadForumImageAction`, `PruneOrphanedForumImagesAction`) via `studeo/images` (`ext-imagick`)
- Canonical `Studeo\Forum\Screens` metadata map, opt-in JSON HTTP routes (`forum.routes.enabled` / `Forum::ignoreRoutes()`), and guest read-only policy enforcement (`ForumGuestAccessService`)
- Headless SEO metadata (`QAPage` JSON-LD, Open Graph, Twitter Cards), canonical URLs, slug redirect tracking (`ForumSlugRedirect`), and social share cards via `studeo/seo`
- `forum:install` setup command (`Support\FrontendCatalogue`) and `forum:abilities` custom ability scaffolder
- Typed data objects and focused query/action classes

## What it does not provide

Forum does not authenticate users, own a users table, choose an authorization guard or render a frontend. Identity is expected to authenticate callers and provide scalar actor IDs (or via `ForumActorResolver` for HTTP requests). Authorization is supplied by the host application.

The core is headless and registers zero views and zero routes by default. Optional integrations are separate packages named `studeo/forum-livewire` and `studeo/forum-inertia-vue`; neither is a core dependency. Each optional frontend owns its own `<package>:install` command, while `forum:install` publishes core config/migrations and displays setup guidance.

## Authorization extensions

Forum core abilities are defined only by the ForumAbility backed enum. Forum actions never load core abilities from the database.

Applications that need custom abilities may run forum:abilities. The command publishes exactly two files: a migration for forum_custom_abilities and App\Models\CustomForumAbility. It refuses to overwrite existing files unless --force is supplied and never overwrites any other file.

Custom abilities must use the app.forum.* namespace. Use CustomForumAbilityService from controllers, commands, actions and importers. Raw SQL bypasses this service and requires database constraints plus explicit ForumAbilityCatalog cache invalidation or rebuild.

The generated migration includes a unique key index and a CHECK constraint. Consumers must verify their database version and settings because older MySQL versions ignored CHECK constraints, and SQLite and MariaDB can disable CHECK enforcement. Database-specific trigger recipes are optional hardening and are documented separately.

## Installation

```bash
composer require studeo/forum:^0.1
php artisan forum:install
```

Run `php artisan forum:install` with optional `--frontend=none|livewire|inertia`, `--abilities`, and `--force`. Laravel package discovery registers `Studeo\Forum\ForumServiceProvider`; the core remains headless and does not require a frontend package. The provider merges configuration, registers `bindIf` defaults for `ForumAuthorizer`, `ForumAuthorContract`, `ForumMarkdownRenderer`, and `ForumActorResolver`, loads migrations, registers `forum:abilities` and `forum:install`, exposes `forum-config` and `forum-migrations` publish tags, and loads opt-in JSON API routes only when `forum.routes.enabled` is `true` and `Forum::ignoreRoutes()` has not been called, with zero views registered by core.

## Documentation

- DESIGN.md describes principles and boundaries.
- SPEC.md describes observable behavior.
- API.md describes the public surface.
- SECURITY.md describes the security model and hardening controls.

## Quality gates

The package uses Pint for formatting, Larastan/PHPStan for static analysis, and `studeo/check` for architectural compliance. The test suite verifies both PostgreSQL and MySQL and refuses non-local hosts or database names not ending in `_test`.

Run the package-local checks with:

```bash
php -d memory_limit=1G vendor/bin/pest < /dev/null
php -d memory_limit=1G vendor/bin/pest -c phpunit.mysql.xml.dist < /dev/null
vendor/bin/pint --test
php -d memory_limit=1G vendor/bin/phpstan analyse -c phpstan.neon.dist --memory-limit=1G < /dev/null
vendor/bin/check < /dev/null
```

## License

MIT.
