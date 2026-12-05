<?php

declare(strict_types=1);

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Event;
use Studeo\Forum\Actions\CreateForumAnswerAction;
use Studeo\Forum\Actions\CreateForumCommentAction;
use Studeo\Forum\Actions\FlagForumContentAction;
use Studeo\Forum\Actions\ModerateForumContentAction;
use Studeo\Forum\Contracts\ForumAuthorContract;
use Studeo\Forum\Data\ForumAnswerInput;
use Studeo\Forum\Data\ForumAuthorData;
use Studeo\Forum\Data\ForumCommentInput;
use Studeo\Forum\Data\ForumFlagInput;
use Studeo\Forum\Data\ForumModerationItemData;
use Studeo\Forum\Enums\ForumFlagReason;
use Studeo\Forum\Enums\ForumPostStatus;
use Studeo\Forum\Events\ForumContentModerated;
use Studeo\Forum\Models\ForumAnswer;
use Studeo\Forum\Models\ForumChannel;
use Studeo\Forum\Models\ForumComment;
use Studeo\Forum\Models\ForumFlag;
use Studeo\Forum\Models\ForumPost;
use Studeo\Forum\Models\ForumReputationLedger;
use Studeo\Forum\Models\ForumThread;
use Studeo\Forum\Queries\GetPendingModerationQueueQuery;

it('moderates posts, answers and comments, adjusting counters, flags and first-approval reputation', function (): void {
    $thread = ForumThread::factory()->create(['answers_count' => 0]);
    $rootPost = $thread->post()->firstOrFail();

    $pendingPost = ForumPost::factory()->pending()->create(['author_id' => 'post-author']);
    $pendingAnswer = app(CreateForumAnswerAction::class)(ForumAnswerInput::fromValidated([
        'thread_id' => $thread->id,
        'author_id' => 'answer-author',
        'body' => 'Pending viagra answer.',
    ]));
    $pendingComment = app(CreateForumCommentAction::class)(ForumCommentInput::fromValidated([
        'post_id' => $rootPost->id,
        'author_id' => 'comment-author',
        'body' => 'Pending scam comment.',
    ]));

    expect(ForumThread::findOrFail($thread->id)->answers_count)->toBe(0)
        ->and(ForumPost::findOrFail($rootPost->id)->comments_count)->toBe(0);

    Event::fake([ForumContentModerated::class]);

    $approvedPost = app(ModerateForumContentAction::class)($pendingPost, ForumPostStatus::Active, 'mod-1');
    $approvedAnswer = app(ModerateForumContentAction::class)($pendingAnswer, ForumPostStatus::Active, 'mod-1');
    $approvedComment = app(ModerateForumContentAction::class)($pendingComment, ForumPostStatus::Active, 'mod-1');

    expect($approvedPost->status)->toBe(ForumPostStatus::Active)
        ->and($approvedPost->approved_at)->not->toBeNull()
        ->and($approvedAnswer->status)->toBe(ForumPostStatus::Active)
        ->and($approvedAnswer->approved_at)->not->toBeNull()
        ->and($approvedComment->status)->toBe(ForumPostStatus::Active)
        ->and($approvedComment->approved_at)->not->toBeNull()
        ->and(ForumThread::findOrFail($thread->id)->answers_count)->toBe(1)
        ->and(ForumPost::findOrFail($rootPost->id)->comments_count)->toBe(1);

    forumDatabaseHas('forum_reputation_ledgers', [
        'user_id' => 'post-author',
        'action' => 'thread_created',
        'reference_type' => 'thread',
        'reference_id' => $pendingPost->thread_id,
    ]);
    forumDatabaseHas('forum_reputation_ledgers', [
        'user_id' => 'answer-author',
        'action' => 'answer_posted',
        'reference_type' => 'answer',
        'reference_id' => $pendingAnswer->id,
    ]);
    expect(ForumReputationLedger::query()->where('user_id', 'comment-author')->count())->toBe(0);

    Event::assertDispatched(ForumContentModerated::class, 3);
    Event::assertDispatched(ForumContentModerated::class, static fn (ForumContentModerated $e): bool => $e->contentType === 'answer'
        && $e->contentId === $pendingAnswer->id
        && $e->threadId === $thread->id
        && $e->actorId === 'mod-1'
        && $e->previousStatus === ForumPostStatus::PendingModeration
        && $e->status === ForumPostStatus::Active);

    $spamAnswer = app(ModerateForumContentAction::class)($approvedAnswer, ForumPostStatus::Spam, 'mod-2');
    $spamComment = app(ModerateForumContentAction::class)($approvedComment, ForumPostStatus::Spam, 'mod-2');

    expect($spamAnswer->status)->toBe(ForumPostStatus::Spam)
        ->and($spamComment->status)->toBe(ForumPostStatus::Spam)
        ->and(ForumThread::findOrFail($thread->id)->answers_count)->toBe(0)
        ->and(ForumPost::findOrFail($rootPost->id)->comments_count)->toBe(0);

    app(ModerateForumContentAction::class)($spamAnswer, ForumPostStatus::Active, 'mod-2');
    expect(ForumThread::findOrFail($thread->id)->answers_count)->toBe(1)
        ->and(ForumReputationLedger::query()->where('user_id', 'answer-author')->where('action', 'answer_posted')->count())->toBe(1);

    Event::fake([ForumContentModerated::class]);
    app(ModerateForumContentAction::class)($spamAnswer, ForumPostStatus::Active, 'mod-2');
    Event::assertNotDispatched(ForumContentModerated::class);
});

it('decrements active counters on quarantine flagging and restores accurately on approval', function (): void {
    config()->set('forum.moderation.flag_threshold_for_quarantine', 1);
    $thread = ForumThread::factory()->create(['answers_count' => 0]);
    $post = $thread->post()->firstOrFail();

    $answer = app(CreateForumAnswerAction::class)(ForumAnswerInput::fromValidated([
        'thread_id' => $thread->id,
        'author_id' => 'answer-author',
        'body' => 'Clean answer initially.',
    ]));
    $comment = app(CreateForumCommentAction::class)(ForumCommentInput::fromValidated([
        'answer_id' => $answer->id,
        'author_id' => 'comment-author',
        'body' => 'Clean comment initially.',
    ]));

    expect(ForumThread::findOrFail($thread->id)->answers_count)->toBe(1)
        ->and(ForumAnswer::findOrFail($answer->id)->comments_count)->toBe(1);

    app(FlagForumContentAction::class)(ForumFlagInput::fromValidated([
        'user_id' => 'reporter-1',
        'flaggable_type' => 'answer',
        'flaggable_id' => $answer->id,
        'reason' => ForumFlagReason::Spam,
    ]));
    app(FlagForumContentAction::class)(ForumFlagInput::fromValidated([
        'user_id' => 'reporter-2',
        'flaggable_type' => 'comment',
        'flaggable_id' => $comment->id,
        'reason' => ForumFlagReason::Spam,
    ]));

    expect(ForumThread::findOrFail($thread->id)->answers_count)->toBe(0)
        ->and(ForumAnswer::findOrFail($answer->id)->comments_count)->toBe(0);

    app(ModerateForumContentAction::class)($answer->refresh(), ForumPostStatus::Active, 'mod-1');
    app(ModerateForumContentAction::class)($comment->refresh(), ForumPostStatus::Active, 'mod-1');

    expect(ForumThread::findOrFail($thread->id)->answers_count)->toBe(1)
        ->and(ForumAnswer::findOrFail($answer->id)->comments_count)->toBe(1);
});

it('returns a paginated unified moderation queue across posts, answers and comments with flags and batch authors', function (): void {
    $fake = new class implements ForumAuthorContract
    {
        public int $batchCalls = 0;

        public function resolveAuthor(string $authorId): ?ForumAuthorData
        {
            return null;
        }

        public function resolveAuthors(array $authorIds): array
        {
            $this->batchCalls++;

            $out = [];
            foreach ($authorIds as $id) {
                $out[$id] = new ForumAuthorData(id: $id, name: "Name {$id}");
            }

            return $out;
        }
    };
    app()->instance(ForumAuthorContract::class, $fake);

    $channel = ForumChannel::factory()->create();
    $thread = ForumThread::factory()->create([
        'channel_id' => $channel->id,
        'title' => 'Unified Moderation Thread',
        'slug' => 'unified-moderation-thread',
    ]);
    $activePost = $thread->post()->firstOrFail();

    $pendingPost = ForumPost::factory()->pending()->create([
        'author_id' => 'u-post',
        'body' => 'Pending **question** <script>bad</script>',
        'created_at' => now()->subMinutes(30),
    ]);
    $flaggedAnswer = ForumAnswer::factory()->flagged()->create([
        'thread_id' => $thread->id,
        'author_id' => 'u-answer',
        'body' => 'Flagged **answer**',
        'created_at' => now()->subMinutes(20),
    ]);
    $activeFlaggedComment = ForumComment::factory()->create([
        'post_id' => $activePost->id,
        'author_id' => 'u-comment',
        'body' => 'Active flagged **comment**',
        'status' => ForumPostStatus::Active,
        'created_at' => now()->subMinutes(10),
    ]);
    ForumFlag::factory()->create([
        'user_id' => 'flagger-1',
        'flaggable_type' => 'comment',
        'flaggable_id' => $activeFlaggedComment->id,
        'reason' => ForumFlagReason::Inappropriate,
        'notes' => 'Needs review',
        'resolved_at' => null,
    ]);
    ForumFlag::factory()->create([
        'user_id' => 'flagger-2',
        'flaggable_type' => 'comment',
        'flaggable_id' => $activeFlaggedComment->id,
        'reason' => ForumFlagReason::Spam,
        'resolved_at' => now(),
    ]);

    $cleanActiveComment = ForumComment::factory()->create([
        'post_id' => $activePost->id,
        'status' => ForumPostStatus::Active,
    ]);

    $query = app(GetPendingModerationQueueQuery::class);
    $page1 = $query(perPage: 2, page: 1);

    expect($page1)->toBeInstanceOf(LengthAwarePaginator::class)
        ->and($page1->total())->toBe(3)
        ->and($page1->lastPage())->toBe(2)
        ->and($page1->count())->toBe(2)
        ->and($fake->batchCalls)->toBe(1);

    $items = $page1->items();
    expect($items[0])->toBeInstanceOf(ForumModerationItemData::class)
        ->and($items[0]->content_type)->toBe('comment')
        ->and($items[0]->content_id)->toBe($activeFlaggedComment->id)
        ->and($items[0]->thread_id)->toBe($thread->id)
        ->and($items[0]->thread_title)->toBe('Unified Moderation Thread')
        ->and($items[0]->thread_slug)->toBe('unified-moderation-thread')
        ->and($items[0]->unresolved_flags_count)->toBe(1)
        ->and($items[0]->flags)->toHaveCount(1)
        ->and($items[0]->flags[0]->notes)->toBe('Needs review')
        ->and($items[0]->body_html)->toContain('<strong>comment</strong>')->not()->toContain('<p>')
        ->and($items[0]->author?->name)->toBe('Name u-comment')
        ->and($items[1]->content_type)->toBe('answer')
        ->and($items[1]->content_id)->toBe($flaggedAnswer->id)
        ->and($items[1]->body_html)->toContain('<p>Flagged <strong>answer</strong></p>');

    $allIds = array_map(static fn (ForumModerationItemData $item): int => $item->content_id, [...$items, ...$query(perPage: 2, page: 2)->items()]);
    expect($allIds)->toContain($pendingPost->id, $flaggedAnswer->id, $activeFlaggedComment->id)
        ->not()->toContain($cleanActiveComment->id, $activePost->id);

    $answersOnly = $query(type: 'answer');
    expect($answersOnly->total())->toBe(1)
        ->and($answersOnly->items()[0]->content_id)->toBe($flaggedAnswer->id);

    $postsOnly = $query(type: 'post');
    expect($postsOnly->total())->toBe(1)
        ->and($postsOnly->items()[0]->content_id)->toBe($pendingPost->id)
        ->and($postsOnly->items()[0]->body_html)->not->toContain('<script');
});
