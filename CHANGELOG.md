# Changelog

Breaking and notable changes per release, following [Keep a Changelog](https://keepachangelog.com/en/1.1.0/). While the version is `0.x`, a minor release may break.

## [Unreleased]

## [0.1.0]

First release: headless Laravel discussion forum core under `Studeo\Forum\` with channels, tags, threads, Q&A answers, best-answer resolution, flat comments, scope-separated vote and bookmark reactions, flags, user suspensions, unified moderation, append-only capped reputation ledger with exact reversals, batch non-PII author resolution (`ForumAuthorData`), sanitized CommonMark GFM and inline underline rendering, optional WebP image attachments via `studeo/images`, headless SEO metadata and slug redirects via `studeo/seo`, canonical `ForumAbility` enum and `forum:abilities` custom ability scaffolder, canonical `Screens` map, opt-in JSON HTTP API (`Forum::ignoreRoutes()`), `php artisan forum:install`, `InputData`/`OutputData` DTOs, post-commit domain events, and dual PostgreSQL/MySQL support.
