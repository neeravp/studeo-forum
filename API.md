# API

What a consumer of studeo/forum can call. Observable behavior is specified in SPEC.md.

<!-- generated:contents -->
- [Namespace](#namespace)
- [Public components](#public-components)
  - [Actions](#actions)
  - [Queries](#queries)
  - [Models](#models)
  - [Data objects](#data-objects)
  - [Enums](#enums)
  - [Contracts](#contracts)
  - [Services](#services)
  - [Commands](#commands)
  - [Events](#events)
  - [Exceptions](#exceptions)
  - [Validation rules](#validation-rules)
  - [Screens](#screens)
  - [SEO and share cards](#seo-and-share-cards)
  - [HTTP API](#http-api)
  - [Frontend catalogue](#frontend-catalogue)
  - [Authorization](#authorization)
  - [Identity and content integration](#identity-and-content-integration)
- [Laravel integration](#laravel-integration)
- [Configuration](#configuration)
- [Stability](#stability)
<!-- /generated:contents -->

## Namespace

The public namespace is Studeo\\Forum\\. The package Composer autoload and Laravel provider use this namespace consistently.

## Public components

### Actions

SaveForumChannelAction, DeleteForumChannelAction, PinForumChannelAction, ToggleForumChannelEnabledAction, SaveForumTagAction, DeleteForumTagAction, CreateForumThreadAction, UpdateForumThreadAction, DeleteForumThreadAction, LockForumThreadAction, PinForumThreadAction, ToggleForumThreadEnabledAction, RecordForumThreadViewAction, CreateForumAnswerAction, UpdateForumAnswerAction, DeleteForumAnswerAction, MarkBestAnswerAction, UnmarkBestAnswerAction, CreateForumCommentAction, UpdateForumCommentAction, DeleteForumCommentAction, ToggleForumReactionAction, FlagForumContentAction, ModerateForumContentAction, SuspendForumUserAction, UnsuspendForumUserAction, UploadForumImageAction, PruneOrphanedForumImagesAction and AwardForumReputationPointsAction perform domain mutations. SaveForumChannelAction requires an explicit scalar actor ID, enforces ForumAbility::ChannelCreate or ForumAbility::ChannelUpdate based on create/update mode, and normalizes slugs safely. DeleteForumChannelAction, PinForumChannelAction and ToggleForumChannelEnabledAction enforce ForumAbility::ChannelDelete, ForumAbility::ChannelPin and ForumAbility::ChannelEnable respectively (with polymorphic and image cleanup via `ForumContentCleanupService` on deletion and idempotent state no-ops). SaveForumTagAction and DeleteForumTagAction require an explicit scalar actor ID, normalize tag slugs safely (with `tag-` fallbacks for blank or emoji identifiers), and enforce ForumAbility::TagCreate, ForumAbility::TagUpdate or ForumAbility::TagDelete. CreateForumThreadAction checks `ForumParticipationGuard`, verifies channel existence (`ForumContentNotFoundException::channel()`), enforces `ForumAbility::ThreadPin` or `ForumAbility::ThreadLock` when `is_pinned` or `is_locked` is enabled, normalizes slugs safely (with `thread-` fallbacks), filters profanity and link limits into pending moderation when triggered, attaches uploader-owned draft images (`ForumImageAttachmentService`), and awards `thread_created` only for active root posts. UpdateForumThreadAction requires explicit scalar actor IDs, checks `ForumParticipationGuard`, enforces `ForumAbility::ThreadUpdate`, rejects locked threads (`ThreadLockedException::forThreads()`), verifies target channel existence, preserves existing `is_pinned` and `is_locked` flags, preserves the original root post author, re-applies profanity and link moderation filtering across title and body updates, synchronizes attached/detached images, and synchronizes tags including empty arrays. DeleteForumThreadAction deletes owned discussion records cleanly (`ForumContentCleanupService` removes polymorphic reactions/flags and deletes attached `ForumImage` records and disk directories post-commit) and reverses the exact recorded `thread_created` ledger amount if previously awarded. ToggleForumThreadEnabledAction enforces `ForumAbility::ThreadEnable`. CreateForumAnswerAction, UpdateForumAnswerAction and DeleteForumAnswerAction enforce ForumAbility::AnswerCreate, ForumAbility::AnswerUpdate and ForumAbility::AnswerDelete: creation/editing checks suspensions (`ForumParticipationGuard`), locked threads, filters profanity/links into pending moderation (adjusting `answers_count`), and synchronizes body images, while deleting an answer locks the thread row, cleans up polymorphic reactions/flags and attached images, decrements active `answers_count`, clears `best_answer_id` if set (reversing best-answer bonus), and reverses awarded `answer_posted` points. UploadForumImageAction verifies authoring ability (`ThreadCreate`, `ThreadUpdate`, `AnswerCreate`, or `AnswerUpdate`), `forum.images.enabled`, and non-suspended status before storing WebP variants via `studeo/images` into unattached `ForumImage` rows and dispatching `ForumImageUploaded`, while PruneOrphanedForumImagesAction prunes stale unattached drafts past `forum.images.orphan_ttl_hours`. CreateForumCommentAction, UpdateForumCommentAction and DeleteForumCommentAction enforce ForumAbility::CommentCreate, ForumAbility::CommentUpdate and ForumAbility::CommentDelete across question (`post_id`) and answer (`answer_id`) targets (checking `ForumParticipationGuard`), maintaining target `comments_count` only when active and cleaning up polymorphic reactions and flags on deletion. MarkBestAnswerAction and UnmarkBestAnswerAction lock the thread row transactionally, target active `ForumAnswer` records via ForumAbility::ThreadUpdate, enforce idempotency on repeated mark/unmark calls, and award zero self-acceptance reputation. LockForumThreadAction and PinForumThreadAction enforce ForumAbility::ThreadLock and ForumAbility::ThreadPin respectively before persistence. ToggleForumReactionAction checks `ForumParticipationGuard`, enforces target-specific react abilities (`PostReact`, `AnswerReact`, `CommentReact`), separates `vote` (`like`/`dislike`) and `bookmark` reaction scopes, forbids self-voting while permitting self-bookmarking with zero reputation, locks reaction rows transactionally (`lockForUpdate()`), maintains `likes_count`, `dislikes_count` and `bookmarks_count` with zero-floor underflow guards, and records per-actor vote and `like_given` reputation transitions via `ForumReactionReputationService`. AwardForumReputationPointsAction enforces configured daily caps on positive non-reversal awards, deduplicates repeatable transition pairs (including one-shot reversals) by `(user_id, actor_id, reference_type, reference_id)` using the latest ledger entry, and appends uncapped exact-amount reversals. FlagForumContentAction checks `ForumParticipationGuard`, enforces target-specific flag abilities (`PostFlag`, `AnswerFlag`, `CommentFlag`), verifies and locks target existence (`lockForUpdate()`), rejects duplicate unresolved flags per user, and quarantines only `active` content to `flagged` at threshold without overwriting `pending_moderation` or `spam` (decrementing active answer/comment counters). ModerateForumContentAction enforces target-specific moderation abilities (`PostModerate`, `AnswerModerate`, `CommentModerate`) across `ForumPost`, `ForumAnswer` and `ForumComment`, resolves pending flags, adjusts active counters across transitions, and awards first-approval reputation (`thread_created` for posts, `answer_posted` for answers, only when `approved_at === null`). SuspendForumUserAction and UnsuspendForumUserAction enforce ForumAbility::UserSuspend to manage temporary or permanent suspensions idempotently. Every mutating action dispatches its scalar/enum domain event post-commit via `DB::afterCommit()`, suppressing dispatch on transaction rollbacks and idempotent no-ops (such as re-marking or already-unmarked best answers, unchanged channel/thread pin, lock or enable states, already-lifted suspensions, no-op moderation transitions, or zero-point reputation transitions), and throws a named `ForumException` subclass for domain rule violations rather than raw `DomainException` or `ModelNotFoundException` (`firstOrFail()`) errors. RecordForumThreadViewAction, PruneOrphanedForumImagesAction and AwardForumReputationPointsAction are actorless actions marked with `Studeo\Forum\Support\PublicAction`.

<!-- generated:actions -->
| Action | Call | Callable without an actor |
| --- | --- | --- |
| `AwardForumReputationPointsAction` | `__invoke(ForumReputationPointInput $data): ?ForumReputationLedger` | Internal reputation ledger accounting invoked by authorized domain actions. |
| `CreateForumAnswerAction` | `__invoke(ForumAnswerInput $data): ForumAnswer` | - |
| `CreateForumCommentAction` | `__invoke(ForumCommentInput $data): ForumComment` | - |
| `CreateForumThreadAction` | `__invoke(ForumThreadInput $data): ForumThread` | - |
| `DeleteForumAnswerAction` | `__invoke(ForumAnswer $answer, string $actorId): bool` | - |
| `DeleteForumChannelAction` | `__invoke(ForumChannel $channel, string $actorId): bool` | - |
| `DeleteForumCommentAction` | `__invoke(ForumComment $comment, string $actorId): bool` | - |
| `DeleteForumTagAction` | `__invoke(ForumTag $tag, string $actorId): bool` | - |
| `DeleteForumThreadAction` | `__invoke(ForumThread $thread, string $actorId): bool` | - |
| `FlagForumContentAction` | `__invoke(ForumFlagInput $data): ForumFlag` | - |
| `LockForumThreadAction` | `__invoke(ForumThread $thread, string $actorId, bool $lock = true): ForumThread` | - |
| `MarkBestAnswerAction` | `__invoke(ForumThread $thread, ForumAnswer $answer, string $userId): ForumThread` | - |
| `ModerateForumContentAction` | `__invoke(ForumPost\|ForumAnswer\|ForumComment $content, ForumPostStatus $status, string $actorId): ForumPost\|ForumAnswer\|ForumComment` | - |
| `PinForumChannelAction` | `__invoke(ForumChannel $channel, string $actorId, bool $pinned = true): ForumChannel` | - |
| `PinForumThreadAction` | `__invoke(ForumThread $thread, string $actorId, bool $pinned = true): ForumThread` | - |
| `PruneOrphanedForumImagesAction` | `__invoke(?int $olderThanHours = null): int` | Prunes unattached uploaded forum images past the configured orphan TTL. |
| `RecordForumThreadViewAction` | `__invoke(ForumThread\|int $thread): void` | Records anonymous thread view counts without a host actor. |
| `SaveForumChannelAction` | `__invoke(ForumChannelInput $data, string $actorId, ?ForumChannel $channel = null): ForumChannel` | - |
| `SaveForumTagAction` | `__invoke(ForumTagInput $data, string $actorId, ?ForumTag $tag = null): ForumTag` | - |
| `SuspendForumUserAction` | `__invoke(string $userId, string $reason, string $actorId, Carbon\|string\|null $until = null): ForumUserSuspension` | - |
| `ToggleForumChannelEnabledAction` | `__invoke(ForumChannel $channel, string $actorId, bool $enabled = true): ForumChannel` | - |
| `ToggleForumReactionAction` | `__invoke(ForumReactionInput $data): ForumReactionResultData` | - |
| `ToggleForumThreadEnabledAction` | `__invoke(ForumThread $thread, string $actorId, bool $enabled = true): ForumThread` | - |
| `UnmarkBestAnswerAction` | `__invoke(ForumThread $thread, string $userId): ForumThread` | - |
| `UnsuspendForumUserAction` | `__invoke(string $userId, string $actorId): bool` | - |
| `UpdateForumAnswerAction` | `__invoke(ForumAnswer $answer, string $body, string $actorId): ForumAnswer` | - |
| `UpdateForumCommentAction` | `__invoke(ForumComment $comment, string $body, string $actorId): ForumComment` | - |
| `UpdateForumThreadAction` | `__invoke(ForumThread $thread, ForumThreadInput $data, string $actorId): ForumThread` | - |
| `UploadForumImageAction` | `__invoke(SplFileInfo\|string $source, string $actorId): ForumUploadedImageData` | - |
<!-- /generated:actions -->

### Queries

GetForumChannelsQuery, GetForumTagsQuery, GetChannelThreadsQuery, GetThreadBySlugQuery, GetPopularThreadsQuery, GetTrendingThreadsQuery, GetRelatedThreadsQuery, SearchForumThreadsQuery, GetPendingModerationQueueQuery, GetUserBookmarksQuery, GetUserReputationHistoryQuery, GetForumLeaderboardQuery, GetActiveSuspensionsQuery and ResolveForumSlugRedirectQuery perform reads. Public thread and listing queries filter out disabled channels (`is_enabled = false`), disabled threads (`is_enabled = false`), and non-active root posts (`status != active`).

`GetForumChannelsQuery` accepts an optional `includeDisabled` boolean (default `false`) and returns a Laravel collection of `ForumChannelData` objects ordered pinned-first (`is_pinned`), sort `order`, and `name`, including `id`, `is_pinned`, `is_enabled`, and publicly visible `threads_count`.

`GetForumTagsQuery` accepts an optional `limit` and returns a Laravel collection of `ForumTagData` objects ordered by publicly visible `threads_count` descending and `name` ascending.

`GetChannelThreadsQuery` accepts optional `channelId`, `tagSlug`, `status`, `sort` (`latest`, `active`, `popular`, `unanswered`, `solved`), `perPage` and `page` arguments and returns a `LengthAwarePaginator` of `ForumThreadData` objects. Results are ordered pinned-first and then by the selected sort mode. Each result includes thread metadata (`answers_count`, `is_enabled`), root-post author/body/rendered `body_html`/counters, batch-resolved non-PII `author` metadata (`?ForumAuthorData`), channel name and loaded tag names.

`GetPopularThreadsQuery` accepts an optional `limit` and returns a Laravel collection of `ForumThreadData` objects ordered by root-post likes descending and thread views descending for publicly visible threads.

`GetTrendingThreadsQuery` accepts an optional `limit` and returns a Laravel collection of `ForumThreadData` objects for publicly visible threads created within the previous 30 days, ranked with the configured positive age-decay gravity formula and view weight.

`GetRelatedThreadsQuery` accepts a current `ForumThread` and optional `limit`, excludes that thread, and returns a Laravel collection of publicly visible `ForumThreadData` objects matching the current thread’s channel or tags, ordered newest-first.

`SearchForumThreadsQuery` accepts a search `term` and optional `perPage` and `page` arguments, returns an empty paginator immediately for empty or whitespace-only inputs, normalizes the term by trimming and lowercasing it while escaping SQL `LIKE` wildcards (`!`, `%`, `_` via `ESCAPE '!'`), and returns a `LengthAwarePaginator` of publicly visible `ForumThreadData` objects matching title, active root-post body, active answer body, active comment body or tag name substrings newest-first.

`GetPendingModerationQueueQuery` accepts optional `type` (`array|string|null` across `'post'`, `'answer'`, `'comment'`, returning empty on `[]`), `perPage` and `page` arguments and returns a `LengthAwarePaginator` of `ForumModerationItemData` objects covering pending-moderation/flagged content as well as active content carrying unresolved flags, ordered newest-first with unresolved `flags` (`ForumModerationFlagData`), rendered `body_html` (`render()` for posts/answers, `renderInline()` for comments), thread metadata and batch-resolved `author`.

`GetThreadBySlugQuery` accepts an exact `slug`, optional `viewerId` and `answerSort` (`votes`, `newest`, `oldest`), and returns either a complete `ForumThreadDetailData` object (question `ForumPostData` with inline-rendered comments, sorted active `ForumAnswerData` list with best answer pinned first, `best_answer_id` exposed only while the accepted answer remains `active`, inline-rendered comments, GFM/inline `body_html`, single-call batch-resolved `author` metadata across the thread tree, and optional `viewer_vote`/`viewer_bookmarked` state) or `null` when no publicly visible matching thread exists.

`GetUserBookmarksQuery` accepts a `userId` and optional `perPage` and `page` arguments, returning a `LengthAwarePaginator` of `ForumBookmarkData` rows for `bookmark`-scoped reactions targeting publicly visible active posts, answers and comments, newest-first, with rendered `body_html` and batch-resolved `author`.

`GetUserReputationHistoryQuery` accepts a `userId` and optional `perPage` and `page` arguments, returning a `LengthAwarePaginator` of `ForumReputationEntryData` rows ordered newest-first with batch-resolved non-null `actor` (`?ForumAuthorData`).

`GetForumLeaderboardQuery` accepts optional `period` and `limit` arguments. Supported periods are `all_time`, `week` and `month`; it returns a Laravel collection of `ForumLeaderboardData` rows ordered by summed reputation points descending, with each row containing `user_id`, `total_points`, `activity_count` and batch-resolved `author` (`?ForumAuthorData`).

`GetActiveSuspensionsQuery` accepts optional `perPage` and `page` arguments and returns a `LengthAwarePaginator` of `ForumUserSuspensionData` rows for active permanent and future-dated suspensions ordered newest-first with single-batch `user` (`?ForumAuthorData`) resolution.

`ResolveForumSlugRedirectQuery` accepts an entity type (`ForumSlugEntityType|string`), `oldSlug`, and `$onlyPublic = true`, returning a `ForumSlugRedirectData` (`301` status code, `current_slug`, and `target_path` respecting `Screens::prefix()`) or `null` when missing, hidden, unknown, or self-looping.

All author-bearing queries collect unique author/actor identifiers across the result set and invoke `ForumAuthorContract::resolveAuthors()` at most once (skipping the call on empty results).

<!-- generated:queries -->
| Query | Call |
| --- | --- |
| `GetActiveSuspensionsQuery` | `__invoke(int $perPage = 20, ?int $page = null): LengthAwarePaginator` |
| `GetChannelThreadsQuery` | `__invoke(?int $channelId = null, ?string $tagSlug = null, ?string $status = null, string $sort = 'latest', int $perPage = 20, ?int $page = null): LengthAwarePaginator` |
| `GetForumChannelsQuery` | `__invoke(bool $includeDisabled = false): Collection` |
| `GetForumLeaderboardQuery` | `__invoke(string $period = 'all_time', int $limit = 10): Collection` |
| `GetForumTagsQuery` | `__invoke(?int $limit = null): Collection` |
| `GetPendingModerationQueueQuery` | `__invoke(array\|string\|null $type = null, int $perPage = 20, ?int $page = null): LengthAwarePaginator` |
| `GetPopularThreadsQuery` | `__invoke(int $limit = 5): Collection` |
| `GetRelatedThreadsQuery` | `__invoke(ForumThread $currentThread, int $limit = 4): Collection` |
| `GetThreadBySlugQuery` | `__invoke(string $slug, ?string $viewerId = null, string $answerSort = 'votes'): ?ForumThreadDetailData` |
| `GetTrendingThreadsQuery` | `__invoke(int $limit = 5): Collection` |
| `GetUserBookmarksQuery` | `__invoke(string $userId, int $perPage = 20, ?int $page = null): LengthAwarePaginator` |
| `GetUserReputationHistoryQuery` | `__invoke(string $userId, int $perPage = 20, ?int $page = null): LengthAwarePaginator` |
| `ResolveForumSlugRedirectQuery` | `__invoke(ForumSlugEntityType\|string $entityType, string $oldSlug, bool $onlyPublic = true): ?ForumSlugRedirectData` |
| `SearchForumThreadsQuery` | `__invoke(string $term, int $perPage = 20, ?int $page = null): LengthAwarePaginator` |
<!-- /generated:queries -->

### Models

ForumChannel, ForumTag, ForumThread, ForumPost, ForumAnswer, ForumComment, ForumReaction, ForumFlag, ForumReputationLedger, ForumUserSuspension, ForumSlugRedirect and ForumImage are the package's Eloquent entities. There is no separate ForumReply entity and comments are flat per target rather than nested.

The target discussion relationships are:

```text
ForumChannel hasMany ForumThread
ForumThread hasOne ForumPost as post
ForumThread hasMany ForumAnswer
ForumThread belongsTo ForumAnswer as bestAnswer
ForumPost hasMany ForumComment
ForumAnswer hasMany ForumComment
ForumComment belongsTo ForumPost as post
ForumComment belongsTo ForumAnswer as answer
```

The root post is unique per thread and owns the initial authored question body and author ID. Full answers are `ForumAnswer` records. Short comments on either a question or an answer are flat `ForumComment` records. Forum does not own generic CMS entities; optional structured content belongs to `studeo/content`.

### Data objects

Data transfer objects are split into explicit `InputData` and `OutputData` representations under `Studeo\Forum\Support\InputData` and `Studeo\Forum\Support\OutputData`.

Input objects (`ForumChannelInput`, `ForumTagInput`, `ForumThreadInput`, `ForumAnswerInput`, `ForumCommentInput`, `ForumReactionInput`, `ForumFlagInput`, and `ForumReputationPointInput`) are `final readonly` classes extending `InputData` with `protected __construct(...)` and `fromValidated(array $payload): self`, omitting validation rules (which live in `Studeo\Forum\Rules\`).

Output objects (`ForumAuthorData`, `ForumChannelData`, `ForumTagData`, `ForumThreadData`, `ForumThreadDetailData`, `ForumPostData`, `ForumAnswerData`, `ForumCommentData`, `ForumModerationFlagData`, `ForumModerationItemData`, `ForumBookmarkData`, `ForumReputationEntryData`, `ForumLeaderboardData`, `ForumReactionResultData`, `ForumSlugRedirectData`, `ForumUploadedImageData`, and `ForumUserSuspensionData`) are `final readonly` classes extending `OutputData`. `ForumAuthorData` exposes typed non-PII author metadata (`id`, `name`, `?username`, `?avatar_url` without `email`). `ForumChannelData` includes `id`, `threads_count`, `is_pinned` and `is_enabled`. `ForumThreadData` requires its `post` relation to be eager-loaded or passed explicitly in `fromModel()` (avoiding hidden N+1 queries) and omits duplicate `tags_list`. `ForumPostData`, `ForumAnswerData` and `ForumCommentData` expose both raw Markdown `body` and sanitized `body_html`, along with `?ForumAuthorData $author`, optional `viewer_vote` and `viewer_bookmarked` flags. `ForumThreadDetailData` bundles thread metadata, question `ForumPostData`, and ordered `ForumAnswerData[]`. Both `InputData` and `OutputData` implement `Arrayable` and `JsonSerializable`; `OutputData::toArray()` converts property keys to `snake_case` and recursively converts nested data objects inside arrays, preserving nested authors, flags, answers and comments in both array and JSON output.

<!-- generated:data -->
| Data class | Kind | Properties |
| --- | --- | --- |
| `ForumAnswerData` | output | `int $thread_id, string $author_id, string $body, ?int $id, ForumPostStatus\|string $status, bool $is_best_answer, int $likes_count, int $dislikes_count, int $bookmarks_count, int $comments_count, Carbon\|string\|null $approved_at, Carbon\|string\|null $created_at, array $comments, string $body_html, ?ForumAuthorData $author, ?ForumReactionType $viewer_vote, bool $viewer_bookmarked` |
| `ForumAnswerInput` | input | `int $thread_id, string $author_id, string $body` |
| `ForumAuthorData` | output | `string $id, string $name, ?string $username, ?string $avatar_url` |
| `ForumBookmarkData` | output | `int $reaction_id, string $reactable_type, int $reactable_id, int $thread_id, string $thread_title, string $thread_slug, string $author_id, string $body, string $body_html, Carbon\|string\|null $bookmarked_at, ?ForumAuthorData $author` |
| `ForumChannelData` | output | `string $name, ?string $slug, ?string $description, int $order, ?int $id, int $threads_count, bool $is_pinned, bool $is_enabled` |
| `ForumChannelInput` | input | `string $name, ?string $slug, ?string $description, int $order` |
| `ForumCommentData` | output | `int $post_id, string $author_id, string $body, ?int $id, ?int $answer_id, ForumPostStatus\|string $status, int $likes_count, int $dislikes_count, int $bookmarks_count, Carbon\|string\|null $created_at, string $body_html, ?ForumAuthorData $author, ?ForumReactionType $viewer_vote, bool $viewer_bookmarked` |
| `ForumCommentInput` | input | `string $author_id, string $body, ?int $post_id, ?int $answer_id, ForumPostStatus\|string $status` |
| `ForumFlagInput` | input | `string $user_id, string $flaggable_type, int $flaggable_id, ForumFlagReason\|string $reason, ?string $notes` |
| `ForumLeaderboardData` | output | `string $user_id, int $total_points, int $activity_count, ?ForumAuthorData $author` |
| `ForumModerationFlagData` | output | `int $id, string $user_id, ForumFlagReason $reason, ?string $notes, Carbon\|string\|null $created_at` |
| `ForumModerationItemData` | output | `string $content_type, int $content_id, int $thread_id, string $author_id, string $body, string $body_html, ForumPostStatus $status, int $unresolved_flags_count, array $flags, ?string $thread_title, ?string $thread_slug, Carbon\|string\|null $created_at, ?ForumAuthorData $author` |
| `ForumPostData` | output | `int $thread_id, string $author_id, string $body, ?int $id, ForumPostStatus\|string $status, int $likes_count, int $dislikes_count, int $bookmarks_count, int $comments_count, Carbon\|string\|null $approved_at, Carbon\|string\|null $created_at, array $comments, string $body_html, ?ForumAuthorData $author, ?ForumReactionType $viewer_vote, bool $viewer_bookmarked` |
| `ForumReactionInput` | input | `string $user_id, string $reactable_type, int $reactable_id, ForumReactionType\|string $type` |
| `ForumReactionResultData` | output | `string $action, ?ForumReaction $reaction` |
| `ForumReputationEntryData` | output | `int $id, string $user_id, ?string $actor_id, int $points, string $action, ?string $reference_type, ?int $reference_id, Carbon\|string\|null $created_at, ?ForumAuthorData $actor` |
| `ForumReputationPointInput` | input | `string $user_id, int $points, string $action, ?string $reference_type, ?int $reference_id, ?string $actor_id, bool $is_reversal` |
| `ForumSlugRedirectData` | output | `ForumSlugEntityType $entity_type, int $entity_id, string $old_slug, string $current_slug, string $target_path, int $status_code` |
| `ForumTagData` | output | `int $id, string $name, string $slug, int $threads_count` |
| `ForumTagInput` | input | `string $name, ?string $slug` |
| `ForumThreadData` | output | `int $channel_id, string $author_id, string $title, string $body, ?int $id, ?string $slug, array $tags, bool $is_pinned, bool $is_locked, ?int $best_answer_id, int $likes_count, int $dislikes_count, int $bookmarks_count, int $answers_count, int $views_count, Carbon\|string\|null $created_at, ?string $channel_name, string $body_html, ?ForumAuthorData $author, bool $is_enabled` |
| `ForumThreadDetailData` | output | `int $id, int $channel_id, string $channel_name, string $channel_slug, string $title, string $slug, array $tags, bool $is_pinned, bool $is_locked, bool $is_enabled, ?int $best_answer_id, int $answers_count, int $views_count, Carbon\|string\|null $created_at, ForumPostData $question, array $answers` |
| `ForumThreadInput` | input | `int $channel_id, string $author_id, string $title, string $body, ?string $slug, array $tags, bool $is_pinned, bool $is_locked` |
| `ForumUploadedImageData` | output | `int $id, string $directory, string $url, string $srcset, int $width, int $height, string $preset` |
| `ForumUserSuspensionData` | output | `int $id, string $user_id, string $reason, Carbon\|string\|null $suspended_until, Carbon\|string\|null $created_at, ?ForumAuthorData $user` |
<!-- /generated:data -->

### Enums

ForumReactionType, ForumPostStatus, ForumFlagReason, ForumAbility and ForumSlugEntityType are string-backed domain values. ForumSlugEntityType enumerates redirectable entities (`channel`, `tag`, `thread`). ForumAbility exposes stable, namespaced core authorization identifiers for channels (including `forum.channel.pin`, `forum.channel.enable`), tags, threads (including `forum.thread.enable`), posts, answers, comments and approved moderation operations, including `forum.tag.create`, `forum.tag.update`, `forum.tag.delete`, `forum.thread.lock`, `forum.post.react`, `forum.answer.create`, `forum.answer.react`, `forum.comment.react`, `forum.post.flag`, `forum.answer.flag`, `forum.comment.flag`, `forum.post.moderate`, `forum.answer.moderate`, `forum.comment.moderate` and `forum.user.suspend`. Core values are not database records. `forum.reply.*` is not a canonical family.

<!-- generated:enums -->
| Enum | Case | Value |
| --- | --- | --- |
| `ForumAbility` | `ChannelCreate` | `forum.channel.create` |
| `ForumAbility` | `ChannelUpdate` | `forum.channel.update` |
| `ForumAbility` | `ChannelDelete` | `forum.channel.delete` |
| `ForumAbility` | `ChannelPin` | `forum.channel.pin` |
| `ForumAbility` | `ChannelEnable` | `forum.channel.enable` |
| `ForumAbility` | `TagCreate` | `forum.tag.create` |
| `ForumAbility` | `TagUpdate` | `forum.tag.update` |
| `ForumAbility` | `TagDelete` | `forum.tag.delete` |
| `ForumAbility` | `ThreadCreate` | `forum.thread.create` |
| `ForumAbility` | `ThreadUpdate` | `forum.thread.update` |
| `ForumAbility` | `ThreadDelete` | `forum.thread.delete` |
| `ForumAbility` | `ThreadPin` | `forum.thread.pin` |
| `ForumAbility` | `ThreadLock` | `forum.thread.lock` |
| `ForumAbility` | `ThreadEnable` | `forum.thread.enable` |
| `ForumAbility` | `PostCreate` | `forum.post.create` |
| `ForumAbility` | `PostUpdate` | `forum.post.update` |
| `ForumAbility` | `PostDelete` | `forum.post.delete` |
| `ForumAbility` | `PostReact` | `forum.post.react` |
| `ForumAbility` | `PostFlag` | `forum.post.flag` |
| `ForumAbility` | `PostModerate` | `forum.post.moderate` |
| `ForumAbility` | `AnswerCreate` | `forum.answer.create` |
| `ForumAbility` | `AnswerUpdate` | `forum.answer.update` |
| `ForumAbility` | `AnswerDelete` | `forum.answer.delete` |
| `ForumAbility` | `AnswerReact` | `forum.answer.react` |
| `ForumAbility` | `AnswerFlag` | `forum.answer.flag` |
| `ForumAbility` | `AnswerModerate` | `forum.answer.moderate` |
| `ForumAbility` | `CommentCreate` | `forum.comment.create` |
| `ForumAbility` | `CommentUpdate` | `forum.comment.update` |
| `ForumAbility` | `CommentDelete` | `forum.comment.delete` |
| `ForumAbility` | `CommentReact` | `forum.comment.react` |
| `ForumAbility` | `CommentFlag` | `forum.comment.flag` |
| `ForumAbility` | `CommentModerate` | `forum.comment.moderate` |
| `ForumAbility` | `UserSuspend` | `forum.user.suspend` |
| `ForumFlagReason` | `Spam` | `spam` |
| `ForumFlagReason` | `Inappropriate` | `inappropriate` |
| `ForumFlagReason` | `Harassment` | `harassment` |
| `ForumFlagReason` | `OffTopic` | `off_topic` |
| `ForumPostStatus` | `Active` | `active` |
| `ForumPostStatus` | `PendingModeration` | `pending_moderation` |
| `ForumPostStatus` | `Flagged` | `flagged` |
| `ForumPostStatus` | `Spam` | `spam` |
| `ForumReactionType` | `Like` | `like` |
| `ForumReactionType` | `Dislike` | `dislike` |
| `ForumReactionType` | `Bookmark` | `bookmark` |
| `ForumSlugEntityType` | `Channel` | `channel` |
| `ForumSlugEntityType` | `Tag` | `tag` |
| `ForumSlugEntityType` | `Thread` | `thread` |
<!-- /generated:enums -->

### Contracts

`ForumAuthorContract` represents the external author boundary with single (`resolveAuthor(string $authorId): ?ForumAuthorData`) and batch (`resolveAuthors(array $authorIds): array`) lookup methods returning typed non-PII `ForumAuthorData` objects; `ForumServiceProvider` registers `NullForumAuthorResolver` via `bindIf`. `ForumMarkdownRenderer` defines `render(string $markdown): string` (full GFM) and `renderInline(string $markdown): string` (inline formatting), bound by default via `bindIf` to `CommonMarkForumMarkdownRenderer`. `ForumActorResolver` exposes `resolveActorId(): ?string` to resolve opaque scalar caller identifiers for HTTP requests without importing host user models, bound by default via `bindIf` to `DefaultForumActorResolver`. `ForumReactableContract` is implemented by posts, answers and comments to manage like, dislike and bookmark counters; threads are not reactable. `ForumAuthorizer` accepts `ForumAuthorizationContext` through `allows(ForumAuthorizationContext $context): bool` and is implemented by the consuming application; `ForumServiceProvider` registers a fail-closed default (`DenyAllForumAuthorizer`) via `bindIf`, which the consuming application overrides with its own binding, and Forum does not provide an Identity-specific implementation.

<!-- generated:contracts -->
| Contract | Member |
| --- | --- |
| `ForumActorResolver` | `resolveActorId(): ?string` |
| `ForumAuthorContract` | `resolveAuthor(string $authorId): ?ForumAuthorData` |
| `ForumAuthorContract` | `resolveAuthors(array $authorIds): array` |
| `ForumAuthorizationContext` | `__construct(string $actorId, ForumAbility $ability, mixed $subject = null)` |
| `ForumAuthorizer` | `allows(ForumAuthorizationContext $context): bool` |
| `ForumMarkdownRenderer` | `render(string $markdown): string` |
| `ForumMarkdownRenderer` | `renderInline(string $markdown): string` |
| `ForumReactableContract` | `getId(): int` |
| `ForumReactableContract` | `getAuthorId(): string` |
| `ForumReactableContract` | `incrementLikes(): void` |
| `ForumReactableContract` | `decrementLikes(): void` |
| `ForumReactableContract` | `incrementDislikes(): void` |
| `ForumReactableContract` | `decrementDislikes(): void` |
| `ForumReactableContract` | `incrementBookmarks(): void` |
| `ForumReactableContract` | `decrementBookmarks(): void` |
<!-- /generated:contracts -->

### Services

`NullForumAuthorResolver`, `CommonMarkForumMarkdownRenderer`, `ForumAbilityCatalog`, `CustomForumAbilityService`, `ForumContentCleanupService`, `ForumGuestAccessService`, `ForumImageAttachmentService`, `ForumModerationTransitionService`, `ForumParticipationGuard`, `ForumProfanityFilterService`, `ForumReactionReputationService`, `ForumReputationPolicyService`, `ForumSlugRedirectService`, `ForumThreadShareCardBuilder`, `ForumThreadSeoBuilder`, `ForumListingSeoBuilder` and `ForumSeoService` implement safe null-author fallback resolution, sanitized GFM/inline and `++underlined++` CommonMark rendering (`html_input => 'escape'`, `allow_unsafe_links => false`, bounded `max_nesting_level`, external link `rel="nofollow ugc noopener noreferrer"`), custom-ability caching, custom-ability persistence (delegating format validation to `Studeo\Forum\Rules\CustomAbilityRules`), polymorphic reaction/flag snapshot/purge cleanup and post-commit attached image cleanup on content deletion, guest read-only / no-interaction policy evaluation, post/answer image attachment synchronization, moderation counter/first-approval transitions, shared active-suspension checks (`ensureNotSuspended()`), configuration-aware content filtering (with explicit `clearCache()` reset on `ForumProfanityFilterService` and `moderation.auto_filter_profanity` support), reaction-to-reputation transition mapping, ledger transition/daily-cap accounting (`resolveEffectivePoints()`), slug-redirect lifecycle management, and presentation-agnostic SEO metadata (`Studeo\Seo\Data\SeoMetaData`), `QAPage` JSON-LD, and share-card (`Studeo\Seo\Data\ShareCardData`, `Studeo\Seo\Data\ShareCardImageData`) orchestration backed by `studeo/seo` and `Studeo\Forum\Support\ForumSeoConfig`.

<!-- generated:services -->
| Service | Method |
| --- | --- |
| `CommonMarkForumMarkdownRenderer` | `render(string $markdown): string` |
| `CommonMarkForumMarkdownRenderer` | `renderInline(string $markdown): string` |
| `CustomForumAbilityService` | `create(array $attributes): int` |
| `CustomForumAbilityService` | `update(int $id, array $attributes): bool` |
| `CustomForumAbilityService` | `validatedAttributes(array $attributes): array` |
| `ForumAbilityCatalog` | `keys(): array` |
| `ForumAbilityCatalog` | `has(string $key): bool` |
| `ForumAbilityCatalog` | `forget(): void` |
| `ForumContentCleanupService` | `snapshotForChannel(ForumChannel $channel): array` |
| `ForumContentCleanupService` | `snapshotForThread(ForumThread $thread): array` |
| `ForumContentCleanupService` | `snapshotForAnswer(ForumAnswer $answer): array` |
| `ForumContentCleanupService` | `purgeTargets(array $targets): void` |
| `ForumContentCleanupService` | `purgeComment(int $commentId): void` |
| `ForumGuestAccessService` | `allowsGuestReading(): bool` |
| `ForumGuestAccessService` | `allowsGuestVoting(): bool` |
| `ForumGuestAccessService` | `allowsGuestPosting(): bool` |
| `ForumGuestAccessService` | `canRead(?string $actorId): bool` |
| `ForumGuestAccessService` | `canVote(?string $actorId): bool` |
| `ForumGuestAccessService` | `canBookmark(?string $actorId): bool` |
| `ForumGuestAccessService` | `canPost(?string $actorId): bool` |
| `ForumGuestAccessService` | `canInteract(?string $actorId): bool` |
| `ForumImageAttachmentService` | `syncForTarget(string $type, int $id, string $body, string $uploaderId): void` |
| `ForumListingSeoBuilder` | `buildListing(string $path, array $query, string $defaultSort, string $sortParam, string $title, ?string $description, bool $isPublic, ?string $baseUrl, array $extraSchemas = [], bool $generateImage = true): SeoMetaData` |
| `ForumListingSeoBuilder` | `buildSearch(?string $title = null, ?string $baseUrl = null, ?string $pathPrefix = null): SeoMetaData` |
| `ForumListingSeoBuilder` | `buildScreen(string $screenKey, array $parameters = [], ?string $title = null, ?string $description = null, ?string $baseUrl = null, ?string $pathPrefix = null): SeoMetaData` |
| `ForumListingSeoBuilder` | `breadcrumbs(string $label, string $path, ?string $baseUrl, ?string $pathPrefix): ?array` |
| `ForumModerationTransitionService` | `adjustCountersForStatusChange(ForumPost\|ForumAnswer\|ForumComment $content, ForumPostStatus $previousStatus, ForumPostStatus $newStatus): void` |
| `ForumModerationTransitionService` | `decrementCounterForTarget(string $type, int $id): void` |
| `ForumModerationTransitionService` | `firstApprovalReputationInput(ForumPost\|ForumAnswer\|ForumComment $content, ForumPostStatus $previousStatus, ForumPostStatus $newStatus, bool $wasNeverApproved): ?ForumReputationPointInput` |
| `ForumParticipationGuard` | `ensureNotSuspended(string $userId): void` |
| `ForumProfanityFilterService` | `clearCache(): void` |
| `ForumProfanityFilterService` | `containsProfanity(string $text): bool` |
| `ForumProfanityFilterService` | `loadBannedKeywords(): array` |
| `ForumProfanityFilterService` | `exceedsLinkLimit(string $text): bool` |
| `ForumProfanityFilterService` | `countLinks(string $text): int` |
| `ForumReactionReputationService` | `transitionsFor(string $authorId, string $actorId, ForumReactionType $type, string $referenceType, int $referenceId, bool $reverting): array` |
| `ForumReputationPolicyService` | `resolveEffectivePoints(ForumReputationPointInput $data): int` |
| `ForumSeoService` | `forThread(ForumThread $thread, ?string $baseUrl = null, ?string $pathPrefix = null, bool $generateImage = true): SeoMetaData` |
| `ForumSeoService` | `forThreadShareCard(ForumThread $thread, ?int $answerId = null, ?int $commentId = null, ?string $baseUrl = null, ?string $pathPrefix = null, bool $generateImage = true): ShareCardData` |
| `ForumSeoService` | `forIndex(array $query = [], ?string $title = null, ?string $description = null, ?string $baseUrl = null, ?string $pathPrefix = null, bool $generateImage = true): SeoMetaData` |
| `ForumSeoService` | `forChannel(ForumChannel $channel, array $query = [], ?string $baseUrl = null, ?string $pathPrefix = null, bool $generateImage = true): SeoMetaData` |
| `ForumSeoService` | `forTag(ForumTag $tag, array $query = [], ?string $baseUrl = null, ?string $pathPrefix = null, bool $generateImage = true): SeoMetaData` |
| `ForumSeoService` | `forLeaderboard(array $query = [], ?string $title = null, ?string $description = null, ?string $baseUrl = null, ?string $pathPrefix = null, bool $generateImage = true): SeoMetaData` |
| `ForumSeoService` | `forSearch(?string $title = null, ?string $baseUrl = null, ?string $pathPrefix = null): SeoMetaData` |
| `ForumSeoService` | `forScreen(string $screenKey, array $parameters = [], ?string $title = null, ?string $description = null, ?string $baseUrl = null, ?string $pathPrefix = null): SeoMetaData` |
| `ForumSeoService` | `canonicalThreadUrl(ForumThread\|string $threadOrSlug, array $query = [], ?string $baseUrl = null, ?string $pathPrefix = null): string` |
| `ForumSeoService` | `threadShareUrl(ForumThread\|string $threadOrSlug, ?int $answerId = null, ?int $commentId = null, array $query = [], ?string $baseUrl = null, ?string $pathPrefix = null): string` |
| `ForumSeoService` | `canonicalUrlForRedirect(ForumSlugRedirectData $redirect, ?string $baseUrl = null, ?string $pathPrefix = null): string` |
| `ForumSeoService` | `serializeJsonLd(SeoMetaData $meta): ?string` |
| `ForumSlugRedirectService` | `recordSlugChange(ForumSlugEntityType $entityType, int $entityId, ?string $previousSlug, string $currentSlug): void` |
| `ForumSlugRedirectService` | `forgetForEntity(ForumSlugEntityType $entityType, int $entityId): void` |
| `ForumSlugRedirectService` | `forgetForEntities(ForumSlugEntityType $entityType, array $entityIds): void` |
| `ForumThreadSeoBuilder` | `build(ForumThread $thread, ?string $baseUrl = null, ?string $pathPrefix = null, bool $generateImage = true): SeoMetaData` |
| `ForumThreadShareCardBuilder` | `isThreadPublic(ForumThread $thread): bool` |
| `ForumThreadShareCardBuilder` | `build(ForumThread $thread, ?int $answerId = null, ?int $commentId = null, ?string $baseUrl = null, ?string $pathPrefix = null, bool $generateImage = true, ?array $resolvedAuthors = null): ShareCardData` |
| `ForumThreadShareCardBuilder` | `toSeoAuthor(?ForumAuthorData $author): ?AuthorData` |
| `NullForumAuthorResolver` | `resolveAuthor(string $authorId): ?ForumAuthorData` |
| `NullForumAuthorResolver` | `resolveAuthors(array $authorIds): array` |
<!-- /generated:services -->

### Commands

The package registers Artisan scaffolding commands when running in the console.

<!-- generated:commands -->
| Command | Description |
| --- | --- |
| `forum:abilities {--force : Replace the generated files if they already exist}` | Scaffold custom forum ability storage for the consuming application |
| `forum:install {--force : Overwrite existing published configuration and migration files} {--frontend= : Frontend package guidance to display: none, livewire or inertia} {--abilities : Also scaffold optional custom forum abilities via forum:abilities}` | Install Studeo Forum configuration, migrations, and optional frontend setup guidance |
<!-- /generated:commands -->

### Events

Domain events under `Studeo\Forum\Events\` are `final readonly` classes carrying scalar and enum payloads (never Eloquent models) and are dispatched only after the enclosing database transaction commits (`DB::afterCommit()`):

- `Studeo\Forum\Events\ForumChannelSaved` (`int $channelId, string $slug, string $actorId, bool $isCreated`)
- `Studeo\Forum\Events\ForumChannelDeleted` (`int $channelId, string $slug, string $actorId`)
- `Studeo\Forum\Events\ForumChannelPinned` (`int $channelId, string $actorId, bool $isPinned`)
- `Studeo\Forum\Events\ForumChannelEnabledToggled` (`int $channelId, string $actorId, bool $isEnabled`)
- `Studeo\Forum\Events\ForumTagSaved` (`int $tagId, string $slug, string $actorId, bool $isCreated`)
- `Studeo\Forum\Events\ForumTagDeleted` (`int $tagId, string $slug, string $actorId`)
- `Studeo\Forum\Events\ForumThreadCreated` (`int $threadId, int $postId, int $channelId, string $authorId, ForumPostStatus $status`)
- `Studeo\Forum\Events\ForumThreadUpdated` (`int $threadId, int $channelId, string $actorId`)
- `Studeo\Forum\Events\ForumThreadDeleted` (`int $threadId, int $channelId, string $authorId, string $actorId`)
- `Studeo\Forum\Events\ForumThreadPinned` (`int $threadId, string $actorId, bool $isPinned`)
- `Studeo\Forum\Events\ForumThreadLocked` (`int $threadId, string $actorId, bool $isLocked`)
- `Studeo\Forum\Events\ForumThreadEnabledToggled` (`int $threadId, string $actorId, bool $isEnabled`)
- `Studeo\Forum\Events\ForumAnswerCreated` (`int $answerId, int $threadId, string $authorId, ForumPostStatus $status`)
- `Studeo\Forum\Events\ForumAnswerUpdated` (`int $answerId, int $threadId, string $actorId, ForumPostStatus $status`)
- `Studeo\Forum\Events\ForumAnswerDeleted` (`int $answerId, int $threadId, string $authorId, string $actorId`)
- `Studeo\Forum\Events\ForumCommentCreated` (`int $commentId, int $postId, ?int $answerId, string $authorId, ForumPostStatus $status`)
- `Studeo\Forum\Events\ForumCommentUpdated` (`int $commentId, int $postId, ?int $answerId, string $actorId, ForumPostStatus $status`)
- `Studeo\Forum\Events\ForumCommentDeleted` (`int $commentId, int $postId, ?int $answerId, string $authorId, string $actorId`)
- `Studeo\Forum\Events\BestAnswerMarked` (`int $threadId, int $answerId, ?int $previousAnswerId, string $actorId`)
- `Studeo\Forum\Events\BestAnswerUnmarked` (`int $threadId, int $previousAnswerId, string $actorId`)
- `Studeo\Forum\Events\ForumReactionToggled` (`string $userId, string $reactableType, int $reactableId, ForumReactionType $type, string $scope, string $action`)
- `Studeo\Forum\Events\ForumContentFlagged` (`int $flagId, string $userId, string $flaggableType, int $flaggableId, ForumFlagReason $reason, bool $quarantined`)
- `Studeo\Forum\Events\ForumContentModerated` (`string $contentType, int $contentId, int $threadId, string $actorId, ForumPostStatus $previousStatus, ForumPostStatus $status`)
- `Studeo\Forum\Events\ForumUserSuspended` (`int $suspensionId, string $userId, string $actorId, string $reason, ?string $suspendedUntil`)
- `Studeo\Forum\Events\ForumUserUnsuspended` (`string $userId, string $actorId`)
- `Studeo\Forum\Events\ForumReputationAwarded` (`int $ledgerId, string $userId, ?string $actorId, int $points, string $action, ?string $referenceType, ?int $referenceId`)
- `Studeo\Forum\Events\ForumImageUploaded` (`int $imageId, string $userId, string $directory, string $preset, int $width, int $height`)

### Exceptions

Domain rule violations throw `final` subclasses extending `abstract class Studeo\Forum\Exceptions\ForumException extends DomainException` (including `ForumContentNotFoundException::channel()`, `ForumContentNotFoundException::comment()`, `ForumImageException::uploadsDisabled()`, `ThreadLockedException::forThreads()`, and `UnsupportedTargetTypeException::moderatable()`), while `ForumAuthorizer` denials continue throwing `Illuminate\Auth\Access\AuthorizationException`:

<!-- generated:exceptions -->
| Exception | Extends |
| --- | --- |
| `DuplicateFlagException` | `ForumException` |
| `ForumContentNotFoundException` | `ForumException` |
| `ForumException` | `DomainException` |
| `ForumImageException` | `ForumException` |
| `InvalidBestAnswerException` | `ForumException` |
| `InvalidCommentTargetException` | `ForumException` |
| `SelfReactionNotAllowedException` | `ForumException` |
| `ThreadLockedException` | `ForumException` |
| `UnsupportedTargetTypeException` | `ForumException` |
| `UserSuspendedException` | `ForumException` |
<!-- /generated:exceptions -->

### Validation rules

Public format-only validation rule classes under `Studeo\Forum\Rules\` expose static `rules(): array` without database `exists` or `unique` checks:

<!-- generated:rules -->
| Rule class | Call |
| --- | --- |
| `AnswerRules` | `rules(): array` |
| `ChannelRules` | `rules(): array` |
| `CommentRules` | `rules(): array` |
| `CustomAbilityRules` | `rules(): array` |
| `FlagRules` | `rules(): array` |
| `ImageRules` | `rules(): array` |
| `ReactionRules` | `rules(): array` |
| `ReputationPointRules` | `rules(): array` |
| `SuspensionRules` | `rules(): array` |
| `TagRules` | `rules(): array` |
| `ThreadRules` | `rules(): array` |
<!-- /generated:rules -->

### Screens

`Studeo\Forum\Screens` exposes `all()`, `prefix(?string $override = null)`, `name(string $key)`, `path(string $key, ?string $prefix = null)`, `pathFor(string $key, array $parameters = [], ?string $prefix = null)`, `requires(string $key)`, `then(string $key, string $verb)`, `allowsGuest(string $key)` and `requiresAuth(string $key)` for canonical screen metadata shared across optional frontend integrations. `Studeo\Forum\Forum` exposes `ignoreRoutes()`, `routesAreIgnored()`, `shouldRegisterRoutes(bool $configEnabled)` and `flushState()`.

### SEO and share cards

`ForumSeoService` and its collaborators (`ForumThreadSeoBuilder`, `ForumThreadShareCardBuilder`, `ForumListingSeoBuilder`, `Support\ForumSeoConfig`) integrate with `studeo/seo` (`Studeo\Seo\Data\SeoMetaData`, `Studeo\Seo\Data\ShareCardData`, `Studeo\Seo\Data\ShareCardImageData`, `Studeo\Seo\Enums\RobotsDirective`, `Studeo\Seo\Services\OgImageGenerator`, and `Studeo\Seo\Contracts\OgImageDriver`) to provide headless thread, listing, leaderboard, search, screen, deep-link share-card, and `QAPage`/`BreadcrumbList` JSON-LD outputs with fail-closed privacy.

### HTTP API

When `forum.routes.enabled` is `true` and `Forum::ignoreRoutes()` has not been called, `ForumServiceProvider` loads the opt-in JSON endpoints under `forum.routes.prefix` (`api/forum` by default). `Studeo\Forum\Http\DefaultForumActorResolver` implements `ForumActorResolver`, `Studeo\Forum\Http\ActorContext` resolves the active request actor, `SaveThreadRequest` excludes `author_id`, `is_pinned`, and `is_locked`, `ModerationController::queue()` limits results to the actor's granted `PostModerate`/`AnswerModerate`/`CommentModerate` types, `ModerationController::suspensions()` requires `ForumAbility::UserSuspend`, `ImageController::store()` delegates multipart uploads to `UploadForumImageAction`, write and state controllers hydrate rendered `body_html` in responses, `ForumExceptionResponder` maps `ForumException` subclasses to HTTP `403`/`404`/`409`/`422` JSON responses, and `Studeo\Forum\Http\Middleware\EnsureForumJsonResponse`, `EnsureForumGuestReadAllowed`, and `EnsureForumActorAuthenticated` enforce JSON negotiation and guest read-only / authenticated write boundaries. `Studeo\Forum\Screens` validates prefixes and route parameters (`Screens::prefix()`, `Screens::pathFor()`) against schemes, dot-segment traversal, query/fragment injection, backslashes, and control characters.

### Frontend catalogue

`Studeo\Forum\Support\FrontendCatalogue` (`all()`, `find(string $key)`, `keys()`), `Studeo\Forum\Support\Frontend` and `Studeo\Forum\Support\InstalledPackages` (`has(string $package)`) back `forum:install` guidance for `studeo/forum-livewire` (`livewire`) and `studeo/forum-inertia-vue` (`inertia`) without adding frontend package dependencies to core.

### Authorization

Forum publishes canonical abilities as package-owned API, not as mutable application configuration. Consumers map those identifiers to their own roles and assignments. ForumAuthorizationContext carries the scalar actor ID, ability and optional subject to the host-supplied ForumAuthorizer. SaveForumChannelAction checks ForumAbility::ChannelCreate or ForumAbility::ChannelUpdate, DeleteForumChannelAction checks ForumAbility::ChannelDelete, PinForumChannelAction checks ForumAbility::ChannelPin, ToggleForumChannelEnabledAction checks ForumAbility::ChannelEnable, SaveForumTagAction checks ForumAbility::TagCreate or ForumAbility::TagUpdate, DeleteForumTagAction checks ForumAbility::TagDelete, CreateForumThreadAction checks ForumAbility::ThreadCreate (and ForumAbility::ThreadPin / ForumAbility::ThreadLock when requested), UpdateForumThreadAction/MarkBestAnswerAction/UnmarkBestAnswerAction check ForumAbility::ThreadUpdate, DeleteForumThreadAction checks ForumAbility::ThreadDelete, PinForumThreadAction checks ForumAbility::ThreadPin, LockForumThreadAction checks ForumAbility::ThreadLock, ToggleForumThreadEnabledAction checks ForumAbility::ThreadEnable, CreateForumAnswerAction/UpdateForumAnswerAction/DeleteForumAnswerAction check ForumAbility::AnswerCreate/AnswerUpdate/AnswerDelete, CreateForumCommentAction/UpdateForumCommentAction/DeleteForumCommentAction check ForumAbility::CommentCreate/CommentUpdate/CommentDelete, ToggleForumReactionAction checks ForumAbility::PostReact, ForumAbility::AnswerReact or ForumAbility::CommentReact, FlagForumContentAction checks ForumAbility::PostFlag, ForumAbility::AnswerFlag or ForumAbility::CommentFlag, ModerateForumContentAction checks ForumAbility::PostModerate, ForumAbility::AnswerModerate or ForumAbility::CommentModerate, UploadForumImageAction requires any of ThreadCreate, ThreadUpdate, AnswerCreate or AnswerUpdate, and SuspendForumUserAction/UnsuspendForumUserAction check ForumAbility::UserSuspend before persistence; denied requests throw AuthorizationException. Actorless internal or public-entry actions (`AwardForumReputationPointsAction`, `PruneOrphanedForumImagesAction`, `RecordForumThreadViewAction`) carry the `Studeo\Forum\Support\PublicAction` attribute.

CustomForumAbilityService, CustomForumAbility and ForumAbilityCatalog are the extension seam for consuming applications. CustomForumAbilityService exposes `create(array $attributes): int`, `update(int $id, array $attributes): bool` and `validatedAttributes(array $attributes): array`; it validates the `app.forum.*` namespace, enforces unique keys on creation and immutable keys on update, persists only the approved metadata and invalidates the catalog after writes. Custom abilities are stored in the consumer-owned `forum_custom_abilities` table. ForumAbilityCatalog exposes `keys(): array`, `has(string $key): bool` and `forget(): void`, falling back to core enum keys when the optional `forum_custom_abilities` table is absent and failing closed for disabled or unknown keys; it never stores role mappings or actor-specific decisions.

### Identity and content integration

Forum author and actor identifiers are opaque scalar values supplied by the host application and must support UUID or ULID contracts. Forum does not import a host user model or require a host user foreign key; host applications may bind `ForumAuthorContract` to hydrate typed non-PII `ForumAuthorData` metadata (`id`, `name`, `username`, `avatar_url`). A Forum post may optionally integrate with a `studeo/content` document for structured content; this is not required by the core API.

## Laravel integration

ForumServiceProvider merges package configuration, registers `bindIf` defaults for `ForumAuthorizer` (`DenyAllForumAuthorizer`), `ForumAuthorContract` (`NullForumAuthorResolver`), `ForumMarkdownRenderer` (`CommonMarkForumMarkdownRenderer`), and `ForumActorResolver` (`DefaultForumActorResolver`), loads package migrations, registers opt-in JSON API routes only when `forum.routes.enabled` is `true` and `Forum::ignoreRoutes()` has not been called, registers the `forum:abilities` and `forum:install` commands, and exposes `forum-config` and `forum-migrations` publish tags when running in the console. The core package registers zero routes by default and zero views. Optional integrations are separate packages named `studeo/forum-livewire` and `studeo/forum-inertia-vue`, each owning its own `<package>:install` command.

## Configuration

The forum configuration contains `table_prefix`, `tables`, `reputation`, `moderation`, `guest_access`, `search`, `routes`, `screens`, `seo` and `images` sections. `Studeo\Forum\Support\Tables` resolves configured table names (`Tables::name()`) and deterministic bounded index, unique, foreign-key and check-constraint names (`Tables::indexName()`), allowing consuming applications to customize the shared prefix or per-table suffixes across PostgreSQL and MySQL. Configuration may provide ability metadata or feature settings, but it is not the source of truth for canonical authorization identifiers. The optional forum:abilities command publishes the custom-ability migration and model using the configured custom abilities table name.

## Stability

The exact method signatures, constructor inputs, validation rules, return types and exceptions must be copied from the implementation and covered by focused tests before a release contract is declared complete.
