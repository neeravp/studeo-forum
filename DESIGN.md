# Design

Why studeo/forum is shaped as it is. Observable behavior is in SPEC.md and the supported surface is in API.md.

## Purpose

Forum provides discussion channels, tags, threads, root questions, answers, flat comments, reactions, reputation and moderation as a reusable Laravel package. It is useful without a presentation layer and must not force a host application's identity, authorization or frontend choices.

## Principles

1. **Headless by default.** The core package exposes domain actions, queries, data objects and integration contracts. Frontends are optional.
2. **Scalar external identity.** Authors and users are represented by scalar IDs. Identity authenticates callers and supplies those IDs; Forum does not depend on Identity models.
3. **Explicit integration.** Authorization, UI and host application policy enter through contracts or adapters, not hidden model imports or global assumptions.
4. **One home for each rule.** Design principles live here, observable behavior in SPEC.md, public signatures in API.md, and implementation invariants in the package's maintenance records.
5. **Transactions for mutations.** Multi-write actions use native database transactions and return the resulting domain object or data.
6. **Ledger history is immutable.** Reputation changes append entries. A correction or reversal must be represented as a new entry.
7. **Configuration controls policy.** Reputation values, caps and moderation thresholds are configuration, not scattered literals.
8. **Small narrative workflows.** Actions read as domain steps and queries remain focused read pipelines. Repositories and presentation layers are not added without a recorded decision. Mutating actions emit `final readonly` scalar/enum events post-commit via `DB::afterCommit()`, throw named `ForumException` subclasses for domain violations, and keep format-only validation rules in dedicated `Studeo\Forum\Rules\` classes rather than `*Input` DTOs.
9. **No speculative frontend coupling.** Optional integrations are separate packages named `studeo/forum-livewire` and `studeo/forum-inertia-vue`; they are not core dependencies. Core ships `Studeo\Forum\Screens`, `Support\FrontendCatalogue`, and `forum:install` (publishing config/migrations and printing setup guidance), while each optional frontend package owns its own `<package>:install` command.
10. **One root post per thread.** A thread is a discussion container belonging to a channel and has exactly one root post.
11. **Dedicated answers and flat comments.** `ForumAnswer` holds full answers on a thread, while `ForumComment` holds flat comments on either the root question or a specific answer (with replies handled via `@username` mentions); Forum does not have a separate `ForumReply` entity or nested comments.
12. **Content integration is optional.** Forum may integrate with the separate `studeo/content` package for structured post content, but the Forum core does not depend on it.

## Authentication and authorization

Forum does not authenticate users. The caller supplies an actor ID after Identity has authenticated the request. Forum publishes canonical namespaced abilities through package-owned code and exposes ForumAuthorizer with ForumAuthorizationContext as its authorization seam. Each operation that requires permission uses that seam. Forum may provide useful policy inputs, but it must not require a User model or select a guard itself.

Ability identifiers are stable package API, not application-configurable role names. The consuming application owns roles, assignments and mappings from roles to Forum abilities. Configuration may describe abilities or enable features, but it must not silently change the security meaning of a core ability.

Core abilities are cases of the ForumAbility backed enum and are never stored in the database. The optional forum_custom_abilities table is an application extension registry for custom abilities under the app.forum.* namespace. CustomForumAbilityService is the supported write path; the database unique index and CHECK constraint provide defense in depth. ForumAbilityCatalog caches only the stateless known-ability list, never role mappings or actor decisions.

## Moderation and reputation

Moderation should stay understandable: explicit post states, a single configured quarantine threshold, idempotent state transitions and auditable flag resolution. Reputation should use named events, enablement, configured amounts, daily caps and append-only reversals. Any behavior beyond these rules needs a decision before implementation.

## Forum entity boundary

The frozen Forum discussion hierarchy is:

```text
ForumChannel → ForumThread → ForumPost (root question) → ForumComment
                           → ForumAnswer → ForumComment
```

`ForumChannel` tracks ordering, `is_pinned`, and `is_enabled` visibility; `ForumThread` owns discussion metadata such as title, slug, pinning, locking, `is_enabled`, `answers_count` and optional `best_answer_id` (foreign-keyed to `ForumAnswer` with `nullOnDelete()`). `ForumPost` owns the root authored question body and author identity, unique by `thread_id`. `ForumAnswer` owns full answers to the thread. `ForumComment` rows belong to the root post (`answer_id = null` for question comments) or to an answer (`answer_id != null`), staying flat per target. Public reads enforce enabled-channel, enabled-thread, and active-content visibility, paginate browsable/moderation/bookmark/reputation collections, and expose full thread graphs through `ForumThreadDetailData`, while unified moderation transitions share `ForumModerationTransitionService`.

Forum reactions are one polymorphic `ForumReaction` entity rather than separate like/dislike models, scoped into independent `vote` and `bookmark` lanes so bookmarks coexist with votes without overwriting them. Reactions target `ForumPost`, `ForumAnswer` and `ForumComment` records only; threads are not reactable.

Authors and actors are opaque scalar IDs. The storage design must support the host Identity contract's UUID or ULID values and must not require a host user table or foreign key. Optional non-PII author metadata crosses the boundary via `ForumAuthorContract` batch lookup (`ForumAuthorData`) without storing profile data in Forum, while canonical Markdown bodies are rendered and sanitized server-side through `ForumMarkdownRenderer`. `ForumImage` tracks uploaded WebP image sets stored via `studeo/images`, attaching them to root questions and answers on save and removing deleted or orphaned image directories post-commit.

Canonical abilities are package-owned stable API values spanning `forum.channel.*`, `forum.tag.*`, `forum.thread.*`, `forum.post.*`, `forum.answer.*`, `forum.comment.*` and `forum.user.suspend`.

## Structured content integration

The separate `studeo/content` package owns reusable website, blog and structured-content concepts:

```text
consumer → ContentDocument → ContentSection → ContentArticle → ContentBlock
```

Forum remains usable with ordinary post bodies. A Forum post may optionally own or reference a ContentDocument through an integration, while Forum continues to own channels, threads, posts, comments and reactions.

## Deferred decisions

The exact Forum-to-Content integration adapter (`studeo/content`) remains deferred. The core remains headless and scalar-ID based: `ForumServiceProvider` registers zero views, loads opt-in JSON API routes only when `forum.routes.enabled` is `true` and `Forum::ignoreRoutes()` is unused, resolves HTTP actors through `ForumActorResolver`, delegates generic SEO primitives and optional Chromium OG share-card rendering to `studeo/seo` while Forum owns `forum_slug_redirects` (`ForumSlugRedirect`) and privacy/visibility gating (`ForumSeoService`), delegates WebP image validation and storage to `studeo/images` while Forum owns `forum_images` (`ForumImage`), and publishes configuration and migrations via `forum-config` and `forum-migrations`.
