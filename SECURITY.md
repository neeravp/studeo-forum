# Security

Please report suspected vulnerabilities privately to the package maintainer. Do not disclose credentials, private user data or an exploitable proof of concept in a public issue.

Forum does not authenticate users or select an authorization guard. Consuming applications must authenticate callers and provide authorization through the documented contract.

## Trust boundaries and authorization

- **Fail-closed host contracts**: `ForumServiceProvider` binds `DenyAllForumAuthorizer` for `ForumAuthorizer` by default so all privileged actions deny until a host authorizer is registered. HTTP actor resolution delegates to `ForumActorResolver` (`DefaultForumActorResolver`), reading only a scalar identifier without importing a host user model.
- **Unconditional guest write protection**: `ForumGuestAccessService` gates public reads behind `forum.guest_access.allow_reading` while unconditionally forbidding guest posting, commenting, voting, bookmarking, flagging, moderation, and actor-scoped endpoints (`HTTP 401`) regardless of `guest_access.allow_voting` or `guest_access.allow_posting`.
- **Action-level ability enforcement**: `CreateForumThreadAction` checks `ForumAbility::ThreadPin` and `ForumAbility::ThreadLock` alongside `ThreadCreate` whenever pinned or locked state is requested. `UpdateForumThreadAction` enforces `ThreadUpdate`, validates target channel existence, rejects locked threads (`ThreadLockedException`), and preserves `is_pinned` and `is_locked` (while `SaveThreadRequest` strips `author_id`, `is_pinned`, and `is_locked` from mass-assignment inputs).
- **Least-privilege moderation queue**: `ModerationController::queue()` restricts results to the subset of `post`, `answer`, and `comment` types for which the actor is granted `PostModerate`, `AnswerModerate`, or `CommentModerate`, failing with `AuthorizationException` if none are permitted, and `ModerationController::suspensions()` requires `ForumAbility::UserSuspend`.
- **Active suspension enforcement**: `ForumParticipationGuard` blocks suspended actors across thread, answer, and comment creation/editing as well as image uploads, reaction toggles, and content flagging.
- **Image upload validation and ownership**: `UploadForumImageAction` enforces `ForumParticipationGuard`, requires at least one authoring ability (`ThreadCreate`, `ThreadUpdate`, `AnswerCreate`, or `AnswerUpdate`), delegates magic-byte/type/pixel validation and EXIF-stripping WebP re-encoding to `studeo/images`, binds attachments only to images uploaded by the saving author (`ForumImageAttachmentService`), and deletes disk directories only after transaction commit.

## Input validation, path safety, and search

- **Slug validation and normalization**: `ChannelRules`, `TagRules`, and `ThreadRules` validate explicit slugs against lowercase ASCII alphanumeric segments separated by single hyphens. Domain actions normalize generated slugs and emit deterministic lowercase `thread-` and `tag-` fallbacks for blank or symbol-only inputs.
- **Canonical screen path validation**: `Screens::prefix()` and `Screens::pathFor()` reject URI schemes (`http:`, `javascript:`, protocol-relative prefixes), dot-segment traversal (`.`, `..`), query or fragment markers, backslashes, and control characters before building paths.
- **Search wildcard escaping**: `SearchForumThreadsQuery` skips empty or whitespace-only queries and escapes SQL `LIKE` wildcards (`!`, `%`, `_`) using `ESCAPE '!'`.

## Markdown rendering, PII, and SEO privacy

- **Sanitized Markdown**: `CommonMarkForumMarkdownRenderer` configures `html_input => 'escape'`, `allow_unsafe_links => false`, bounded `max_nesting_level`, keeps raw HTML escaped even inside `++underlined++` spans, and adds `rel="nofollow ugc noopener noreferrer"` to external links.
- **Non-PII author projection**: `ForumAuthorContract` exposes only `ForumAuthorData` (`id`, `name`, `username`, `avatar_url`) and never requests or serializes email addresses or credentials.
- **Fail-closed SEO metadata**: `ForumSeoService` emits `noindex, nofollow`, omits JSON-LD, scrubs metadata, and skips author or image generation whenever reading is restricted or a thread, channel, post, or deep-linked target is disabled or non-active, and encodes JSON-LD through `studeo/seo` (`serializeJsonLd()`) to protect inline `<script>` tags.

## Data and concurrency integrity

- **Row-level locking and idempotency**: Transactional `lockForUpdate()` guards protect reaction toggling, flag quarantine thresholds, best-answer assignment/unmarking, and answer deletion, alongside database uniqueness constraints and zero-floor guards preventing unsigned counter underflow.
- **Moderation state and cleanup**: Quarantine preserves existing `pending_moderation` and `spam` statuses rather than downgrading them to `flagged`, `ForumContentCleanupService` purges polymorphic `ForumReaction` and `ForumFlag` records on channel, thread, answer, and comment deletion, `DeleteForumThreadAction` reverses only the recorded `thread_created` ledger award, and `ForumReputationPolicyService` deduplicates one-shot reversals against the latest ledger entry.
