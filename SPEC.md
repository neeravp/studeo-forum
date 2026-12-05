# Specification

Observable behavior of studeo/forum. Public names and signatures are listed in API.md; implementation structure is not part of this specification.

## Scope

The package manages channels, tags, threads, root posts, answers, flat comments, reactions, flags, suspensions, moderation states and reputation ledger entries. It does not manage host users, authentication or frontend rendering.

## Identity

External authors and users are opaque scalar IDs. The package does not require an external users table and must support UUID or ULID values supplied by the host Identity contract. Authentication is performed by the host application before a Forum operation is called. When resolving author profiles via `ForumAuthorContract`, only non-PII `ForumAuthorData` metadata (`id`, `name`, `username`, `avatar_url`) crosses the boundary (no `email`), defaulting safely to `NullForumAuthorResolver` when unbound.

## Content

- Channels and tags have unique names and slugs. Explicit channel, tag and thread slugs enforce lowercase alphanumeric hyphenated format (`regex`), while blank, symbol-only or emoji-only names/titles generate clean lowercase `tag-` or `thread-` fallback slugs. Channels may be pinned (`is_pinned`) and enabled/disabled (`is_enabled`); deleting a channel cascades its owned threads, posts, answers and comments, while deleting a tag detaches thread associations without deleting threads. Updating a channel, tag or thread slug records the retired slug in `forum_slug_redirects` (`ForumSlugRedirect`), prevents self-redirect loops when renaming back or creating an entity with a retired slug, and removes stale redirects on deletion.
- Threads belong to channels, carry discussion metadata including a title, slug, `is_pinned`, `is_locked`, `is_enabled` and `answers_count`, and are filtered from public reads when disabled or attached to a disabled channel or non-active root post. Creating a thread requires `ThreadPin` or `ThreadLock` abilities when `is_pinned` or `is_locked` is enabled and verifies target channel existence; updating a thread enforces active-suspension checks, rejects locked threads, verifies target channel existence, preserves existing pin and lock flags, and re-applies profanity/link moderation filtering across title and body edits.
- Each thread has exactly one root post (the Question).
- Root posts belong to threads and contain the authored body and author ID.
- Answers (`ForumAnswer`) belong to threads, enforce active moderation filtering on creation and editing, adjust `answers_count` when active, and award `answer_posted` reputation when active (reversing awarded `answer_posted` and `best_answer_marked` points on deletion).
- Comments (`ForumComment`) belong to a root post (`answer_id = null` for question comments) or to an answer (`answer_id != null`), remain flat per target without nesting, re-filter edited content, and adjust `comments_count` on the target post or answer only when active.
- Threads may be pinned, locked, enabled/disabled, viewed and assigned an optional active best-answer `ForumAnswer` under transactional row locks (which can be explicitly unmarked idempotently or reverts to null if the answer is deleted).
- Deleting a channel, thread, answer or comment also removes orphaned polymorphic `ForumReaction` and `ForumFlag` records (`ForumContentCleanupService`) and deletes attached `ForumImage` (`forum_images`) records and disk directories post-commit (`DB::afterCommit()`). Deleting a thread reverses the actual recorded `thread_created` ledger award for that thread if one exists.
- Authored discussion bodies store canonical Markdown in `body`. Server-side reads render sanitized HTML into `body_html` via `ForumMarkdownRenderer` (full GitHub Flavored Markdown plus safe `++underlined++` inline syntax for questions and answers via `render()`, inline formatting only for short comments via `renderInline()`), escaping raw HTML (`html_input => 'escape'`), blocking unsafe URI schemes (`allow_unsafe_links => false`), bounding block nesting (`max_nesting_level`), and adding `rel="nofollow ugc noopener noreferrer"` to external links.
- Image uploads (`UploadForumImageAction`) require `forum.images.enabled = true`, non-suspended status (`ForumParticipationGuard`), and at least one authoring ability (`ThreadCreate`, `ThreadUpdate`, `AnswerCreate`, `AnswerUpdate`), storing WebP variants via `studeo/images` into unattached `ForumImage` records. Saving or editing threads and answers attaches matching uploader-owned images (`ForumImageAttachmentService`) and detaches removed ones, while `PruneOrphanedForumImagesAction` prunes unattached drafts older than `forum.images.orphan_ttl_hours`.

The root post is the single source of truth for the thread's initial body and author. Thread metadata must not duplicate those values.

## Reactions

Reactions target posts, answers and comments only. Threads are not reactable. Reactions are separated by scope (`vote` for `like`/`dislike` and `bookmark` for `bookmark`) and are unique per `(user_id, reactable_type, reactable_id, scope)`, allowing votes and bookmarks to coexist independently. Toggling a reaction checks active suspensions via `ForumParticipationGuard`, locks existing rows transactionally (`lockForUpdate()`), creates, changes or removes the user's current reaction within that scope, and maintains `likes_count`, `dislikes_count` and `bookmarks_count` on posts, answers and comments with zero-floor underflow guards. Self-voting (`like`/`dislike` on own content) is rejected, while self-bookmarking is allowed and records zero reputation.

## Moderation

Posts, answers and comments have explicit active, pending moderation, flagged or spam states. Flags identify a user, target (`post`, `answer` or `comment`), reason and optional notes, block suspended actors (`ForumParticipationGuard`), prevent duplicate unresolved flags by the same user on the same target under transactional row locking, require an existing target, and may be resolved. Configured profanity filtering (`moderation.auto_filter_profanity`), link limits and quarantine thresholds prevent filtered or flagged content from becoming active and decrement active answer/comment counters when active targets are quarantined or edited into pending moderation; quarantine transitions only `active` targets to `flagged` without overwriting `pending_moderation` or `spam`. Unified moderation across posts, answers and comments settles unresolved flags, keeps `answers_count` and `comments_count` synchronized across transitions, and awards first-approval reputation (`thread_created` on first post approval, `answer_posted` on first answer approval when `approved_at === null`). Suspensions may be temporary or permanent and may be lifted idempotently.

Authorization is supplied by the host application. The package must not infer permission from an imported application model.

The canonical core abilities exposed by `ForumAbility` are:

<!-- generated:abilities -->
| Case | Identifier |
| --- | --- |
| `ChannelCreate` | `forum.channel.create` |
| `ChannelUpdate` | `forum.channel.update` |
| `ChannelDelete` | `forum.channel.delete` |
| `ChannelPin` | `forum.channel.pin` |
| `ChannelEnable` | `forum.channel.enable` |
| `TagCreate` | `forum.tag.create` |
| `TagUpdate` | `forum.tag.update` |
| `TagDelete` | `forum.tag.delete` |
| `ThreadCreate` | `forum.thread.create` |
| `ThreadUpdate` | `forum.thread.update` |
| `ThreadDelete` | `forum.thread.delete` |
| `ThreadPin` | `forum.thread.pin` |
| `ThreadLock` | `forum.thread.lock` |
| `ThreadEnable` | `forum.thread.enable` |
| `PostCreate` | `forum.post.create` |
| `PostUpdate` | `forum.post.update` |
| `PostDelete` | `forum.post.delete` |
| `PostReact` | `forum.post.react` |
| `PostFlag` | `forum.post.flag` |
| `PostModerate` | `forum.post.moderate` |
| `AnswerCreate` | `forum.answer.create` |
| `AnswerUpdate` | `forum.answer.update` |
| `AnswerDelete` | `forum.answer.delete` |
| `AnswerReact` | `forum.answer.react` |
| `AnswerFlag` | `forum.answer.flag` |
| `AnswerModerate` | `forum.answer.moderate` |
| `CommentCreate` | `forum.comment.create` |
| `CommentUpdate` | `forum.comment.update` |
| `CommentDelete` | `forum.comment.delete` |
| `CommentReact` | `forum.comment.react` |
| `CommentFlag` | `forum.comment.flag` |
| `CommentModerate` | `forum.comment.moderate` |
| `UserSuspend` | `forum.user.suspend` |
<!-- /generated:abilities -->

Reaction authorization is explicit through `forum.post.react`, `forum.answer.react` and `forum.comment.react`; these abilities cover like, dislike and bookmark toggles. Flagging and moderation are explicit through `forum.post.flag`/`forum.post.moderate`, `forum.answer.flag`/`forum.answer.moderate` and `forum.comment.flag`/`forum.comment.moderate`. There is no separate `forum.reaction.*` or `forum.reply.*` family.

Ability identifiers are package-owned and are not renamed by consuming applications.

Forum defines a canonical ability catalog in package-owned code. Ability identifiers are namespaced, stable and part of the public contract. Consuming applications map those identifiers to their own roles and assignments; they do not rename or redefine Forum abilities. The ForumAbility enum is the discovery mechanism. Configuration may contain descriptive metadata or feature settings, but is not authoritative for the identifiers.

Core abilities are never stored in forum_custom_abilities. The optional table contains only consuming-application abilities under the app.forum.* namespace. The forum:abilities command may publish the migration and the CustomForumAbility model. The generated migration includes a unique key index and a case-sensitive `CHECK` constraint enforcing a non-empty lowercase `app.forum._%` prefix across PostgreSQL and MySQL/MariaDB without altering host column collation.

## Reputation

When enabled, named events append configured point entries to the immutable ledger. Positive non-reversal awards are subject to the configured daily cap. Ledger entries track an optional `actor_id` (such as the voter or best-answer marker). Repeatable transition pairs (`like_received`/`like_removed`, `dislike_received`/`dislike_removed`, `like_given`/`like_given_removed`, `best_answer_marked`/`best_answer_unmarked`) evaluate the latest ledger entry per `(user_id, actor_id, reference_type, reference_id)` across both forward awards and reversals (`ForumReputationPolicyService`) so multiple voters award points independently, toggling restores net reputation cleanly, and duplicate one-shot reversals are ignored. Reversals write new append-only entries negating the exact previously awarded points (skipping zero-capped awards) and never consume or fail against the daily cap. Liking content awards `reputation.points.like_given` to the voter subject to the daily cap and exact reversal on unlike or switch to dislike. Self-accepted best answers award zero reputation.

## Queries

Queries return channels, threads, thread details, moderation candidates, related/trending/popular/search results and leaderboard data as described by API.md. Filtering, ordering, pagination, ranking formulas, batch author resolution (`ForumAuthorContract::resolveAuthors()` invoked at most once per non-empty query result set), Markdown rendering (`body_html`) and serialization are public behavior and must be tested against their documented signatures.

`GetForumChannelsQuery` returns `ForumChannelData` results ordered pinned-first, then sort order and name, with `threads_count` reflecting publicly visible threads (`is_enabled`, enabled channel and active root post), excluding disabled channels unless requested.

`GetForumTagsQuery` returns `ForumTagData` results ordered by publicly visible `threads_count` descending and name ascending, with an optional limit.

`GetChannelThreadsQuery` returns paginated `LengthAwarePaginator` `ForumThreadData` results for publicly visible threads ordered with pinned threads first (`is_pinned`). It supports optional channel ID, tag slug, `unanswered` / `solved` status filters and `latest`, `active`, `popular`, `unanswered` and `solved` sort modes, mapping root-post author/body/counters, `answers_count`, channel name and loaded tag names into each item.

`GetPopularThreadsQuery` returns `ForumThreadData` results for publicly visible threads ordered by root-post likes descending and thread views descending, applying its positive result limit after ranking, and includes the same mapped thread, root-post, channel and tag fields.

`GetTrendingThreadsQuery` considers publicly visible threads created within the previous 30 days, ranks them using the configured gravity decay and view weight across non-negative elapsed hours together with root-post likes/comments, thread `answers_count` and thread views, applies its positive result limit, and returns the same mapped thread data shape.

`GetRelatedThreadsQuery` excludes the current thread, returns publicly visible threads from the same channel or sharing at least one tag, orders them newest-first, applies its positive result limit, and returns the mapped thread data shape with channel and tag names.

`SearchForumThreadsQuery` trims and lowercases the search term, returns an empty paginator immediately for empty or whitespace-only inputs, escapes SQL `LIKE` wildcards (`!`, `%`, `_` with `ESCAPE '!'`), matches the escaped substring across publicly visible thread titles, active root-post bodies, active answer bodies, active comment bodies and tag names, orders matches newest-first, and returns paginated `LengthAwarePaginator` `ForumThreadData` results.

`GetPendingModerationQueueQuery` aggregates posts, answers and comments with `pending_moderation` or `flagged` status or unresolved flags (optionally filtered by a single type or array of types from `'post'`, `'answer'` and `'comment'`, returning an empty paginator for an empty array), orders the queue newest-first, resolves page authors in a single batch and unresolved flags per target, renders Markdown HTML, and returns paginated `LengthAwarePaginator` `ForumModerationItemData` results.

`GetThreadBySlugQuery` returns `ForumThreadDetailData` for a publicly visible thread matching an exact slug (with full active question, sorted active answers best-answer-first, `best_answer_id` masked to `null` when the accepted answer is non-active, active inline comments, single-batch author resolution and optional viewer vote/bookmark state) or `null` when missing or hidden.

`GetUserBookmarksQuery` returns paginated `LengthAwarePaginator` `ForumBookmarkData` results for bookmarks targeting publicly visible active posts, answers and comments, newest-first.

`GetUserReputationHistoryQuery` returns paginated `LengthAwarePaginator` `ForumReputationEntryData` results for a user's ledger entries newest-first with single-batch actor resolution.

`GetForumLeaderboardQuery` groups immutable reputation entries by user, supports `all_time`, `week` and `month` periods, orders by summed points descending, includes activity counts, applies its positive result limit, and returns `ForumLeaderboardData`.

`GetActiveSuspensionsQuery` returns paginated `LengthAwarePaginator` `ForumUserSuspensionData` results for active permanent and future-dated suspensions newest-first with single-batch `ForumAuthorContract` resolution.

`ResolveForumSlugRedirectQuery` resolves retired channel, tag and thread slugs stored in `forum_slug_redirects` (`ForumSlugRedirect`) to single-hop HTTP `301` `ForumSlugRedirectData` targets using the configured `forum.screens.prefix`, enforcing public visibility unless `$onlyPublic` is `false` and guarding against self-redirect loops and unknown entity types.

Data objects separate input payloads from read projections. `*Input` classes extend `Studeo\Forum\Support\InputData`, protect their constructors, accept validated payloads via `fromValidated(array $payload)`, and omit validation rules. Format-only Laravel validation rules live in dedicated `Studeo\Forum\Rules\` classes exposing static `rules(): array` without database `exists` or `unique` lookups, and `CustomForumAbilityService` delegates its format validation to `CustomAbilityRules`. `*Data` classes extend `Studeo\Forum\Support\OutputData`, omit `rules()`, and expose static factory mappings (`fromModel()` or `fromTarget()`) for persisted channels, tags, threads, thread details, posts, answers, comments, moderation queue items/flags, bookmarks, reputation ledger entries, uploaded images and active suspensions. `ForumThreadData::fromModel()` requires an eager-loaded or explicit root post so list serialization never triggers lazy-load N+1 queries. `toArray()` recursively converts nested data objects inside arrays (`OutputData::toArray()` normalizes keys to `snake_case`), and `jsonSerialize()` delegates to `toArray()` so nested comments remain JSON arrays.

## Events and exceptions

Mutating actions dispatch `final readonly` scalar/enum domain events under `Studeo\Forum\Events\` via `DB::afterCommit()`, ensuring events never fire when an enclosing database transaction rolls back or when an idempotent/no-op branch performs no change (`MarkBestAnswerAction` re-marking the current best answer, `UnmarkBestAnswerAction` when unset, `PinForumThreadAction` / `LockForumThreadAction` / `PinForumChannelAction` / `ToggleForumChannelEnabledAction` / `ToggleForumThreadEnabledAction` re-applying the current flag, `UnsuspendForumUserAction` when not suspended, `ModerateForumContentAction` re-applying the current status with no resolved flags, or zero-point / skipped `AwardForumReputationPointsAction` calls).

<!-- generated:events -->
| Event | Constructor properties |
| --- | --- |
| `BestAnswerMarked` | `int $threadId, int $answerId, ?int $previousAnswerId, string $actorId` |
| `BestAnswerUnmarked` | `int $threadId, int $previousAnswerId, string $actorId` |
| `ForumAnswerCreated` | `int $answerId, int $threadId, string $authorId, ForumPostStatus $status` |
| `ForumAnswerDeleted` | `int $answerId, int $threadId, string $authorId, string $actorId` |
| `ForumAnswerUpdated` | `int $answerId, int $threadId, string $actorId, ForumPostStatus $status` |
| `ForumChannelDeleted` | `int $channelId, string $slug, string $actorId` |
| `ForumChannelEnabledToggled` | `int $channelId, string $actorId, bool $isEnabled` |
| `ForumChannelPinned` | `int $channelId, string $actorId, bool $isPinned` |
| `ForumChannelSaved` | `int $channelId, string $slug, string $actorId, bool $isCreated` |
| `ForumCommentCreated` | `int $commentId, int $postId, ?int $answerId, string $authorId, ForumPostStatus $status` |
| `ForumCommentDeleted` | `int $commentId, int $postId, ?int $answerId, string $authorId, string $actorId` |
| `ForumCommentUpdated` | `int $commentId, int $postId, ?int $answerId, string $actorId, ForumPostStatus $status` |
| `ForumContentFlagged` | `int $flagId, string $userId, string $flaggableType, int $flaggableId, ForumFlagReason $reason, bool $quarantined` |
| `ForumContentModerated` | `string $contentType, int $contentId, int $threadId, string $actorId, ForumPostStatus $previousStatus, ForumPostStatus $status` |
| `ForumImageUploaded` | `int $imageId, string $userId, string $directory, string $preset, int $width, int $height` |
| `ForumReactionToggled` | `string $userId, string $reactableType, int $reactableId, ForumReactionType $type, string $scope, string $action` |
| `ForumReputationAwarded` | `int $ledgerId, string $userId, ?string $actorId, int $points, string $action, ?string $referenceType, ?int $referenceId` |
| `ForumTagDeleted` | `int $tagId, string $slug, string $actorId` |
| `ForumTagSaved` | `int $tagId, string $slug, string $actorId, bool $isCreated` |
| `ForumThreadCreated` | `int $threadId, int $postId, int $channelId, string $authorId, ForumPostStatus $status` |
| `ForumThreadDeleted` | `int $threadId, int $channelId, string $authorId, string $actorId` |
| `ForumThreadEnabledToggled` | `int $threadId, string $actorId, bool $isEnabled` |
| `ForumThreadLocked` | `int $threadId, string $actorId, bool $isLocked` |
| `ForumThreadPinned` | `int $threadId, string $actorId, bool $isPinned` |
| `ForumThreadUpdated` | `int $threadId, int $channelId, string $actorId` |
| `ForumUserSuspended` | `int $suspensionId, string $userId, string $actorId, string $reason, ?string $suspendedUntil` |
| `ForumUserUnsuspended` | `string $userId, string $actorId` |
<!-- /generated:events -->

Domain rule failures throw typed `final` subclasses of `abstract Studeo\Forum\Exceptions\ForumException` (which extends `DomainException`), replacing raw `DomainException` and `firstOrFail()` target-missing failures in mutating actions. Host authorization denials via `ForumAuthorizer` continue throwing `Illuminate\Auth\Access\AuthorizationException`.

## SEO and share cards

`ForumSeoService` delegates canonical URL normalization, `RobotsDirective` resolution, Markdown plain-text excerpt extraction, JSON-LD construction/serialization, fail-closed privacy enforcement, and optional PNG share-card image generation to `studeo/seo` while preserving Forum's headless boundary (optional frontends own `<meta>`, `<link rel="canonical">`, and JSON-LD `<script>` tag rendering).

- **Base URL and screen prefix:** Canonical URLs resolve `forum.seo.base_url` -> `seo.base_url` -> `app.url`, and combine it with the normalized `forum.screens.prefix` (defaulting to `/forum`, supporting `/` for root mounting).
- **Canonical URLs and robots:** Thread URLs canonicalize to `{base}{prefix}/threads/{slug}` (stripping tracking parameters, `answer_sort`, and fragment anchors `#answer-{id}` / `#comment-{id}`, while share URLs retain optional deep-link fragments). Public index, channel, tag and leaderboard listings drop default query parameters (`page=1`, default sort/period, empty filters), retain self-referencing canonicals for unfiltered `page >= 2`, and emit `noindex, follow` toward the clean base URL when filtered or sorted. Search canonicalizes to `{base}{prefix}/search` with `noindex, nofollow` and zero JSON-LD. Auth-only screens emit `noindex, nofollow` with zero public metadata.
- **Structured data and share cards:** Public threads emit `QAPage` (`Question`, active `acceptedAnswer` from `best_answer_id`, active `suggestedAnswer` items, `upvoteCount`, `answerCount`, non-PII author names) and `BreadcrumbList` JSON-LD encoded safely against XSS (`serializeJsonLd()`), Open Graph (`article`) and Twitter Card tags, and in-app share-card payloads (`forThreadShareCard()`) supporting root, active answer (`#answer-{id}`), and active comment (`#comment-{id}`) targets as well as `Studeo\Seo\Data\ShareCardImageData` rendering via `Studeo\Seo\Services\OgImageGenerator`.
- **Fail-closed privacy:** Whenever `forum.guest_access.allow_reading` is `false`, or when a channel, thread, root post, or deep-linked target is disabled or non-active, Forum emits `noindex, nofollow`, omits JSON-LD, scrubs titles, descriptions, excerpts, eyebrows, authors, tags, stats, and fallback image URLs, and never triggers OG image generation or author lookups.

## Screens

`Studeo\Forum\Screens` defines the canonical screen metadata map shared across optional frontend integrations for parity without registering web routes or views in core. `Screens::prefix()` reads and normalizes `forum.screens.prefix` (default `/forum`), and `Screens::pathFor()` builds parameter-substituted paths; both reject URI schemes, dot-segment traversal (`.` / `..`), query or fragment markers, backslashes and control characters (`InvalidArgumentException`). Read screens (`index`, `channel`, `tag`, `search`, `thread.show`, `leaderboard`) allow guest access only when `forum.guest_access.allow_reading` is `true`; interactive and moderation screens (`thread.create`, `thread.edit`, `bookmarks`, `moderation`, `channels.manage`, `tags.manage`) always require authentication.

<!-- generated:screens -->
| Key | Route name | Path | Requires | Then |
| --- | --- | --- | --- | --- |
| `index` | `forum.screens.index` | `/forum` | read | - |
| `channel` | `forum.screens.channel` | `/forum/channels/{channel}` | read | - |
| `tag` | `forum.screens.tag` | `/forum/tags/{tag}` | read | - |
| `search` | `forum.screens.search` | `/forum/search` | read | - |
| `thread.show` | `forum.screens.thread.show` | `/forum/threads/{thread}` | read | `destroy=index` |
| `thread.create` | `forum.screens.thread.create` | `/forum/threads/create` | auth | `store=thread.show` |
| `thread.edit` | `forum.screens.thread.edit` | `/forum/threads/{thread}/edit` | auth | `update=thread.show, destroy=index` |
| `bookmarks` | `forum.screens.bookmarks` | `/forum/bookmarks` | auth | - |
| `leaderboard` | `forum.screens.leaderboard` | `/forum/leaderboard` | read | - |
| `moderation` | `forum.screens.moderation` | `/forum/moderation` | auth | - |
| `channels.manage` | `forum.screens.channels.manage` | `/forum/manage/channels` | auth | - |
| `tags.manage` | `forum.screens.tags.manage` | `/forum/manage/tags` | auth | - |
<!-- /generated:screens -->

## Optional HTTP API and guest access

Opt-in JSON HTTP routes are disabled by default (`forum.routes.enabled = false`) and may also be suppressed programmatically before provider boot via `Forum::ignoreRoutes()`. When enabled, routes are mounted under `forum.routes.prefix` (`api/forum` by default) with `forum.routes.middleware`, `EnsureForumJsonResponse` (forcing JSON negotiation), and `SubstituteBindings`.

- `ForumActorResolver` resolves the current scalar actor ID from incoming HTTP requests (defaulting via `bindIf` to `DefaultForumActorResolver`, which reads `Authenticatable::getAuthIdentifier()` without importing any host User model).
- `ForumGuestAccessService` enforces `forum.guest_access.*` (`allow_reading` defaults to `true`, gating guest access to public read endpoints with HTTP `401` JSON when `false`), while unconditionally forbidding guest voting, bookmarking, posting, commenting, flagging, moderation, and actor-scoped discovery endpoints (`401` JSON regardless of `guest_access.allow_voting` or `guest_access.allow_posting`).
- Request bodies never override caller identity or moderation status: controllers inject `actor_id`/`user_id` from `ForumActorResolver`, `SaveThreadRequest` excludes `author_id`, `is_pinned` and `is_locked`, `ModerationController::queue()` scopes requests to the actor's granted `PostModerate`/`AnswerModerate`/`CommentModerate` abilities, and HTTP write/state responses hydrate rendered `body_html`. `ForumExceptionResponder` maps `ForumContentNotFoundException` to `404`, `UserSuspendedException` to `403`, `DuplicateFlagException` to `409`, and remaining `ForumException` subclasses to `422` (`AuthorizationException` returns `403`).

<!-- generated:routes -->
| Method | Path | Route Name |
| --- | --- | --- |
| `DELETE` | `/api/forum/answers/{answer}` | `forum.api.answers.destroy` |
| `POST` | `/api/forum/threads/{thread}/answers` | `forum.api.answers.store` |
| `PUT` | `/api/forum/answers/{answer}` | `forum.api.answers.update` |
| `DELETE` | `/api/forum/channels/{channel}` | `forum.api.channels.destroy` |
| `PATCH` | `/api/forum/channels/{channel}/enabled` | `forum.api.channels.enabled` |
| `GET` | `/api/forum/channels` | `forum.api.channels.index` |
| `PATCH` | `/api/forum/channels/{channel}/pin` | `forum.api.channels.pin` |
| `POST` | `/api/forum/channels` | `forum.api.channels.store` |
| `PUT` | `/api/forum/channels/{channel}` | `forum.api.channels.update` |
| `DELETE` | `/api/forum/comments/{comment}` | `forum.api.comments.destroy` |
| `POST` | `/api/forum/comments` | `forum.api.comments.store` |
| `PUT` | `/api/forum/comments/{comment}` | `forum.api.comments.update` |
| `POST` | `/api/forum/flags` | `forum.api.flags.store` |
| `POST` | `/api/forum/images` | `forum.api.images.store` |
| `GET` | `/api/forum/leaderboard` | `forum.api.leaderboard.index` |
| `GET` | `/api/forum/me/bookmarks` | `forum.api.me.bookmarks` |
| `GET` | `/api/forum/me/reputation` | `forum.api.me.reputation` |
| `PATCH` | `/api/forum/moderation/{type}/{id}` | `forum.api.moderation.moderate` |
| `GET` | `/api/forum/moderation/queue` | `forum.api.moderation.queue` |
| `POST` | `/api/forum/reactions` | `forum.api.reactions.toggle` |
| `DELETE` | `/api/forum/suspensions/{userId}` | `forum.api.suspensions.destroy` |
| `GET` | `/api/forum/suspensions` | `forum.api.suspensions.index` |
| `POST` | `/api/forum/suspensions` | `forum.api.suspensions.store` |
| `DELETE` | `/api/forum/tags/{tag}` | `forum.api.tags.destroy` |
| `GET` | `/api/forum/tags` | `forum.api.tags.index` |
| `POST` | `/api/forum/tags` | `forum.api.tags.store` |
| `PUT` | `/api/forum/tags/{tag}` | `forum.api.tags.update` |
| `PATCH` | `/api/forum/threads/{thread}/best-answer/{answer}` | `forum.api.threads.best-answer.mark` |
| `DELETE` | `/api/forum/threads/{thread}/best-answer` | `forum.api.threads.best-answer.unmark` |
| `DELETE` | `/api/forum/threads/{thread}` | `forum.api.threads.destroy` |
| `PATCH` | `/api/forum/threads/{thread}/enabled` | `forum.api.threads.enabled` |
| `GET` | `/api/forum/threads` | `forum.api.threads.index` |
| `PATCH` | `/api/forum/threads/{thread}/lock` | `forum.api.threads.lock` |
| `PATCH` | `/api/forum/threads/{thread}/pin` | `forum.api.threads.pin` |
| `GET` | `/api/forum/threads/popular` | `forum.api.threads.popular` |
| `GET` | `/api/forum/threads/{slug}/related` | `forum.api.threads.related` |
| `GET` | `/api/forum/threads/search` | `forum.api.threads.search` |
| `GET` | `/api/forum/threads/{slug}` | `forum.api.threads.show` |
| `POST` | `/api/forum/threads` | `forum.api.threads.store` |
| `GET` | `/api/forum/threads/trending` | `forum.api.threads.trending` |
| `PUT` | `/api/forum/threads/{thread}` | `forum.api.threads.update` |
<!-- /generated:routes -->

## Installer and configuration

The package configuration controls table naming, reputation enablement and points, moderation filtering and thresholds, guest access settings, search weights, opt-in HTTP API routing, screen path prefixes (`screens.prefix`), SEO overrides (`seo.*`), and image upload behavior (`images.*`).

`Studeo\Forum\ForumServiceProvider` merges the package configuration, binds via `bindIf` the fail-closed default `ForumAuthorizer`, `NullForumAuthorResolver` for `ForumAuthorContract`, `CommonMarkForumMarkdownRenderer` for `ForumMarkdownRenderer`, and `DefaultForumActorResolver` for `ForumActorResolver`, loads the package migrations, registers `forum:abilities` and `forum:install`, and publishes configuration and migrations under the `forum-config` and `forum-migrations` tags. `forum:install` refuses production execution and unknown `--frontend` values, publishes `forum-config` and `forum-migrations` idempotently (respecting `--force`), optionally runs `forum:abilities` (`--abilities`), and displays next-step instructions using `Support\FrontendCatalogue` without running `composer require` or shipping views.

<!-- generated:config-keys -->
| Config Key | Type | Default |
| --- | --- | --- |
| `table_prefix` | `string` | `'forum_'` |
| `tables.channels` | `string` | `'channels'` |
| `tables.tags` | `string` | `'tags'` |
| `tables.threads` | `string` | `'threads'` |
| `tables.thread_tag` | `string` | `'thread_tag'` |
| `tables.posts` | `string` | `'posts'` |
| `tables.answers` | `string` | `'answers'` |
| `tables.comments` | `string` | `'comments'` |
| `tables.reactions` | `string` | `'reactions'` |
| `tables.flags` | `string` | `'flags'` |
| `tables.reputation_ledgers` | `string` | `'reputation_ledgers'` |
| `tables.user_suspensions` | `string` | `'user_suspensions'` |
| `tables.custom_abilities` | `string` | `'custom_abilities'` |
| `tables.slug_redirects` | `string` | `'slug_redirects'` |
| `tables.images` | `string` | `'images'` |
| `reputation.enabled` | `bool` | `true` |
| `reputation.points.thread_created` | `int` | `20` |
| `reputation.points.answer_posted` | `int` | `15` |
| `reputation.points.best_answer_marked` | `int` | `25` |
| `reputation.points.like_received` | `int` | `5` |
| `reputation.points.dislike_received` | `int` | `-2` |
| `reputation.points.like_given` | `int` | `1` |
| `reputation.daily_cap` | `int` | `150` |
| `moderation.auto_filter_profanity` | `bool` | `true` |
| `moderation.banned_words_file` | `string` | `'resources/banned_words.txt'` |
| `moderation.banned_keywords` | `array` | `['abuse', 'viagra', 'casino', 'free-crypto', 'scam', 'warez', 'porn']` |
| `moderation.max_links_per_reply` | `int` | `3` |
| `moderation.flag_threshold_for_quarantine` | `int` | `3` |
| `guest_access.allow_reading` | `bool` | `true` |
| `guest_access.allow_voting` | `bool` | `false` |
| `guest_access.allow_posting` | `bool` | `false` |
| `search.trending_gravity_decay` | `float` | `1.5` |
| `search.popular_views_weight` | `float` | `0.1` |
| `routes.enabled` | `bool` | `false` |
| `routes.prefix` | `string` | `'api/forum'` |
| `routes.middleware` | `array` | `['api']` |
| `screens.prefix` | `string` | `'/forum'` |
| `seo.base_url` | `null` | `null` |
| `seo.site_name` | `null` | `null` |
| `seo.brand_name` | `null` | `null` |
| `seo.theme` | `null` | `null` |
| `seo.accent_color` | `null` | `null` |
| `seo.fallback_image_url` | `null` | `null` |
| `seo.twitter_site` | `null` | `null` |
| `images.enabled` | `bool` | `true` |
| `images.preset` | `string` | `'image'` |
| `images.orphan_ttl_hours` | `int` | `24` |
<!-- /generated:config-keys -->

## Authorization integration

ForumAuthorizer is implemented by the consuming application and resolved through the Laravel container; the default binding fails closed (`DenyAllForumAuthorizer`) until the consuming application binds an implementation. Its implementation may delegate to Identity or another authorization system. ForumAuthorizationContext contains the scalar actor ID, canonical ability and optional subject. A generated adapter must fail closed until configured.

CustomForumAbilityService is the supported application-level write path for custom ability creation and metadata updates, and custom ability keys are immutable after creation. Controllers, commands, actions and importers use the service. Model events delegate to its validation. Raw SQL bypasses application validation and must rely on database constraints and explicitly invalidate or rebuild ForumAbilityCatalog. The catalog caches only core and enabled custom ability keys, never roles or actor-specific decisions; it falls back to core enum keys when `forum_custom_abilities` has not been installed and fails closed on disabled or unknown keys.

Database CHECK constraints and triggers vary by database engine and version. README.md documents the target database versions and warns against engines or settings that silently ignore or disable CHECK enforcement. Trigger recipes are optional database-specific hardening.

## Content integration

Forum does not own generic CMS entities. Structured content is provided by the optional `studeo/content` package, whose hierarchy is `ContentDocument → ContentSection → ContentArticle → ContentBlock`. A Forum post may integrate with that package without making it a core dependency.

## Compatibility

The public namespace is Studeo\\Forum\\. Composer autoloading, class declarations, tests and provider registration use this namespace consistently. Forum supports PostgreSQL and MySQL, resolves configurable table names through `forum.table_prefix` and `forum.tables`, derives bounded portable index and constraint names via `Studeo\Forum\Support\Tables`, and refuses in its test bootstrap to run against non-local hosts or database names not ending in `_test`.
