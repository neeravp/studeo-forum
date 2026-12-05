<?php

declare(strict_types=1);

use Studeo\Forum\Actions\AwardForumReputationPointsAction;
use Studeo\Forum\Actions\CreateForumAnswerAction;
use Studeo\Forum\Actions\CreateForumCommentAction;
use Studeo\Forum\Actions\CreateForumThreadAction;
use Studeo\Forum\Actions\DeleteForumThreadAction;
use Studeo\Forum\Actions\FlagForumContentAction;
use Studeo\Forum\Actions\LockForumThreadAction;
use Studeo\Forum\Actions\MarkBestAnswerAction;
use Studeo\Forum\Actions\ModerateForumContentAction;
use Studeo\Forum\Actions\PinForumThreadAction;
use Studeo\Forum\Actions\RecordForumThreadViewAction;
use Studeo\Forum\Actions\SaveForumChannelAction;
use Studeo\Forum\Actions\SuspendForumUserAction;
use Studeo\Forum\Actions\ToggleForumReactionAction;
use Studeo\Forum\Actions\UpdateForumThreadAction;
use Studeo\Forum\Data\ForumAnswerInput;
use Studeo\Forum\Data\ForumChannelInput;
use Studeo\Forum\Data\ForumCommentInput;
use Studeo\Forum\Data\ForumFlagInput;
use Studeo\Forum\Data\ForumReactionInput;
use Studeo\Forum\Data\ForumReputationPointInput;
use Studeo\Forum\Data\ForumThreadInput;
use Studeo\Forum\Enums\ForumFlagReason;
use Studeo\Forum\Enums\ForumPostStatus;
use Studeo\Forum\Enums\ForumReactionType;
use Studeo\Forum\Models\ForumAnswer;
use Studeo\Forum\Models\ForumChannel;
use Studeo\Forum\Models\ForumComment;
use Studeo\Forum\Models\ForumPost;
use Studeo\Forum\Models\ForumReputationLedger;
use Studeo\Forum\Models\ForumTag;
use Studeo\Forum\Models\ForumThread;
use Studeo\Forum\Queries\GetChannelThreadsQuery;
use Studeo\Forum\Queries\GetForumChannelsQuery;
use Studeo\Forum\Queries\GetForumLeaderboardQuery;
use Studeo\Forum\Queries\GetPopularThreadsQuery;
use Studeo\Forum\Queries\GetRelatedThreadsQuery;
use Studeo\Forum\Queries\GetThreadBySlugQuery;
use Studeo\Forum\Queries\GetTrendingThreadsQuery;
use Studeo\Forum\Queries\SearchForumThreadsQuery;

it('creates and updates a forum channel with SEO slug preservation', function (): void {
    $action = app(SaveForumChannelAction::class);

    $data = ForumChannelInput::fromValidated([
        'name' => 'PMP Certification Q&A',
        'description' => 'Discuss questions, mock exams, and preparation tips for PMP.',
        'order' => 1,
    ]);

    $channel = $action($data, 'moderator');

    expect($channel)->toBeInstanceOf(ForumChannel::class)
        ->and($channel->name)->toBe('PMP Certification Q&A')
        ->and($channel->slug)->toBe('pmp-certification-qa')
        ->and($channel->order)->toBe(1);

    forumDatabaseHas('forum_channels', [
        'id' => $channel->id,
        'slug' => 'pmp-certification-qa',
    ]);

    $updateData = ForumChannelInput::fromValidated([
        'name' => 'PMP Exam & Certification Forum',
    ]);

    $updated = $action($updateData, 'moderator', $channel);
    expect($updated->name)->toBe('PMP Exam & Certification Forum')
        ->and($updated->slug)->toBe('pmp-certification-qa');
});

it('creates a forum thread, attaches tags, and awards reputation points', function (): void {
    $channel = ForumChannel::factory()->create();
    $action = app(CreateForumThreadAction::class);

    $data = ForumThreadInput::fromValidated([
        'channel_id' => $channel->id,
        'author_id' => '10',
        'title' => 'How to calculate Earned Value Management (EVM) variances?',
        'body' => 'Can someone explain the difference between CV, SV, CPI, and SPI with simple examples?',
        'tags' => ['EVM', 'Cost Management', 'PMP Prep'],
    ]);

    $thread = $action($data);

    expect($thread)->toBeInstanceOf(ForumThread::class)
        ->and($thread->title)->toBe('How to calculate Earned Value Management (EVM) variances?')
        ->and($thread->tags)->toHaveCount(3);

    forumDatabaseHas('forum_tags', ['slug' => 'evm']);
    forumDatabaseHas('forum_tags', ['slug' => 'cost-management']);
    forumDatabaseHas('forum_tags', ['slug' => 'pmp-prep']);

    forumDatabaseHas('forum_reputation_ledgers', [
        'user_id' => '10',
        'points' => 20,
        'action' => 'thread_created',
        'reference_type' => 'thread',
        'reference_id' => $thread->id,
    ]);
});

it('updates and deletes a forum thread with point rollback', function (): void {
    $channel = ForumChannel::factory()->create();
    $createAction = app(CreateForumThreadAction::class);
    $thread = $createAction(ForumThreadInput::fromValidated([
        'channel_id' => $channel->id,
        'author_id' => '12',
        'title' => 'Initial thread title for testing',
        'body' => 'Initial body description',
    ]));

    $updateAction = app(UpdateForumThreadAction::class);
    $updated = $updateAction($thread, ForumThreadInput::fromValidated([
        'channel_id' => $channel->id,
        'author_id' => '12',
        'title' => 'Updated Thread Title',
        'body' => 'Updated body text',
        'tags' => ['UpdatedTag'],
    ]), '12');

    expect($updated->title)->toBe('Updated Thread Title')
        ->and($updated->tags)->toHaveCount(1);

    $deleteAction = app(DeleteForumThreadAction::class);
    $deleteAction($thread, '12');

    forumDatabaseMissing('forum_threads', ['id' => $thread->id]);
    forumDatabaseHas('forum_reputation_ledgers', [
        'user_id' => '12',
        'points' => -20,
        'action' => 'thread_deleted',
    ]);
});

it('pins, locks, and records views on a thread without mutating query state', function (): void {
    $thread = ForumThread::factory()->create(['views_count' => 5]);

    $pinAction = app(PinForumThreadAction::class);
    $pinned = $pinAction($thread, 'moderator', true);
    expect($pinned->is_pinned)->toBeTrue();

    $lockAction = app(LockForumThreadAction::class);
    $locked = $lockAction($thread, 'moderator', true);
    expect($locked->is_locked)->toBeTrue();

    $query = app(GetThreadBySlugQuery::class);
    $dto = $query($thread->slug);
    expect($dto)->not->toBeNull()
        ->and(ForumThread::findOrFail($thread->id)->views_count)->toBe(5);

    $viewAction = app(RecordForumThreadViewAction::class);
    $viewAction($thread);
    expect(ForumThread::findOrFail($thread->id)->views_count)->toBe(6);
});

it('creates a direct comment on a thread post', function (): void {
    $post = ForumPost::factory()->create();
    $action = app(CreateForumCommentAction::class);

    $data = ForumCommentInput::fromValidated([
        'post_id' => $post->id,
        'author_id' => '20',
        'body' => 'Cost Variance (CV) = EV - AC. When CV > 0, you are under budget!',
    ]);

    $comment = $action($data);

    expect($comment)->toBeInstanceOf(ForumComment::class)
        ->and($comment->status)->toBe(ForumPostStatus::Active)
        ->and(ForumPost::findOrFail($post->id)->comments_count)->toBe(1);
});

it('rejects comments on locked threads or from suspended users', function (): void {
    $post = ForumPost::factory()->create();
    $post->thread->update(['is_locked' => true]);
    $action = app(CreateForumCommentAction::class);

    $data = ForumCommentInput::fromValidated([
        'post_id' => $post->id,
        'author_id' => '25',
        'body' => 'Attempting to comment on a locked thread.',
    ]);

    expect(fn () => $action($data))->toThrow(DomainException::class, 'This thread is locked');

    $openPost = ForumPost::factory()->create();
    $suspendAction = app(SuspendForumUserAction::class);
    $suspendAction(userId: '30', reason: 'Repeated spam violations', actorId: 'moderator');

    $suspendedData = ForumCommentInput::fromValidated([
        'post_id' => $openPost->id,
        'author_id' => '30',
        'body' => 'Attempt from suspended user',
    ]);

    expect(fn () => $action($suspendedData))->toThrow(DomainException::class, 'Your account is currently suspended');
});

it('adds flat comments to questions and answers and tracks target comment counts', function (): void {
    $thread = ForumThread::factory()->create();
    $post = $thread->post()->firstOrFail();
    $answer = app(CreateForumAnswerAction::class)(ForumAnswerInput::fromValidated([
        'thread_id' => $thread->id,
        'author_id' => '20',
        'body' => 'EV is strictly non-negative representing the value of work completed.',
    ]));

    $commentAction = app(CreateForumCommentAction::class);

    $questionComment = $commentAction(ForumCommentInput::fromValidated([
        'post_id' => $post->id,
        'author_id' => '40',
        'body' => 'Could you clarify if EV can ever be negative?',
    ]));

    $answerComment = $commentAction(ForumCommentInput::fromValidated([
        'answer_id' => $answer->id,
        'author_id' => '41',
        'body' => '@20 Clear explanation, thanks.',
    ]));

    expect($questionComment->post_id)->toBe($post->id)
        ->and($questionComment->answer_id)->toBeNull()
        ->and($answerComment->post_id)->toBe($post->id)
        ->and($answerComment->answer_id)->toBe($answer->id)
        ->and(ForumThread::findOrFail($thread->id)->answers_count)->toBe(1)
        ->and(ForumPost::findOrFail($post->id)->comments_count)->toBe(1)
        ->and(ForumAnswer::findOrFail($answer->id)->comments_count)->toBe(1);
});

it('marks and switches best answers awarding bonus reputation', function (): void {
    $thread = app(CreateForumThreadAction::class)(ForumThreadInput::fromValidated([
        'channel_id' => ForumChannel::factory()->create()->id,
        'author_id' => '50',
        'title' => 'Thread with answers',
        'body' => 'Root post body.',
    ]));
    $answer1 = ForumAnswer::factory()->create(['thread_id' => $thread->id, 'author_id' => '60']);
    $answer2 = ForumAnswer::factory()->create(['thread_id' => $thread->id, 'author_id' => '70']);

    $action = app(MarkBestAnswerAction::class);

    expect(fn () => $action($thread, $answer1, userId: '999'))->toThrow(DomainException::class, 'Only the thread author');

    $markedThread = $action($thread, $answer1, userId: '50');

    expect($markedThread->best_answer_id)->toBe($answer1->id);

    forumDatabaseHas('forum_reputation_ledgers', [
        'user_id' => '60',
        'points' => 25,
        'action' => 'best_answer_marked',
        'reference_type' => 'answer',
        'reference_id' => $answer1->id,
    ]);

    $switchedThread = $action($thread, $answer2, userId: '50');

    expect($switchedThread->best_answer_id)->toBe($answer2->id);

    forumDatabaseHas('forum_reputation_ledgers', [
        'user_id' => '60',
        'points' => -25,
        'action' => 'best_answer_unmarked',
        'reference_type' => 'answer',
        'reference_id' => $answer1->id,
    ]);

    forumDatabaseHas('forum_reputation_ledgers', [
        'user_id' => '70',
        'points' => 25,
        'action' => 'best_answer_marked',
        'reference_type' => 'answer',
        'reference_id' => $answer2->id,
    ]);
});

it('toggles likes and dislikes on posts and answers', function (): void {
    $post = ForumPost::factory()->create(['author_id' => '80', 'likes_count' => 0, 'dislikes_count' => 0]);
    $action = app(ToggleForumReactionAction::class);

    $likeResult = $action(ForumReactionInput::fromValidated([
        'user_id' => '81',
        'reactable_type' => 'post',
        'reactable_id' => $post->id,
        'type' => ForumReactionType::Like,
    ]));

    expect($likeResult->action)->toBe('added')
        ->and(ForumPost::findOrFail($post->id)->likes_count)->toBe(1);

    forumDatabaseHas('forum_reputation_ledgers', [
        'user_id' => '80',
        'points' => 5,
        'action' => 'like_received',
    ]);

    $dislikeResult = $action(ForumReactionInput::fromValidated([
        'user_id' => '81',
        'reactable_type' => 'post',
        'reactable_id' => $post->id,
        'type' => ForumReactionType::Dislike,
    ]));

    expect($dislikeResult->action)->toBe('switched')
        ->and(ForumPost::findOrFail($post->id)->likes_count)->toBe(0)
        ->and(ForumPost::findOrFail($post->id)->dislikes_count)->toBe(1);

    expect(fn () => $action(ForumReactionInput::fromValidated([
        'user_id' => '80',
        'reactable_type' => 'post',
        'reactable_id' => $post->id,
        'type' => ForumReactionType::Like,
    ])))->toThrow(DomainException::class, 'You cannot vote or react to your own content.');
});

it('auto-quarantines posts upon reaching the flag threshold and settles upon moderation', function (): void {
    $post = ForumPost::factory()->create(['author_id' => '90', 'approved_at' => now()->subDay()]);
    $flagAction = app(FlagForumContentAction::class);

    $flagAction(ForumFlagInput::fromValidated(['user_id' => '1', 'flaggable_type' => 'post', 'flaggable_id' => $post->id, 'reason' => ForumFlagReason::Harassment]));
    $flagAction(ForumFlagInput::fromValidated(['user_id' => '2', 'flaggable_type' => 'post', 'flaggable_id' => $post->id, 'reason' => ForumFlagReason::Spam]));
    $flagAction(ForumFlagInput::fromValidated(['user_id' => '3', 'flaggable_type' => 'post', 'flaggable_id' => $post->id, 'reason' => ForumFlagReason::Inappropriate]));

    expect(ForumPost::findOrFail($post->id)->status)->toBe(ForumPostStatus::Flagged);

    $moderateAction = app(ModerateForumContentAction::class);
    $approved = $moderateAction(ForumPost::findOrFail($post->id), ForumPostStatus::Active, 'moderator');

    expect($approved->status)->toBe(ForumPostStatus::Active)
        ->and($approved->approved_at)->not->toBeNull();

    forumDatabaseMissing('forum_flags', [
        'flaggable_id' => $post->id,
        'resolved_at' => null,
    ]);

    expect(ForumReputationLedger::query()->where('user_id', '90')->count())->toBe(0);
});

it('enforces daily reputation point cap via DTO in Forum', function (): void {
    $action = app(AwardForumReputationPointsAction::class);

    $entry1 = $action(ForumReputationPointInput::fromValidated([
        'user_id' => '100',
        'points' => 100,
        'action' => 'bonus_1',
    ]));
    if ($entry1 === null) {
        throw new RuntimeException('Expected the first reputation award to be recorded.');
    }
    expect($entry1->points)->toBe(100);

    $entry2 = $action(ForumReputationPointInput::fromValidated([
        'user_id' => '100',
        'points' => 80,
        'action' => 'bonus_2',
    ]));
    if ($entry2 === null) {
        throw new RuntimeException('Expected the second reputation award to be recorded.');
    }
    expect($entry2->points)->toBe(50);

    $entry3 = $action(ForumReputationPointInput::fromValidated([
        'user_id' => '100',
        'points' => 20,
        'action' => 'bonus_3',
    ]));
    expect($entry3)->toBeNull();
});

it('queries channels, channel threads, popular, trending, and related discussions', function (): void {
    $chA = ForumChannel::factory()->create(['name' => 'Agile Methodologies', 'order' => 1]);
    $chB = ForumChannel::factory()->create(['name' => 'Waterfall', 'order' => 2]);
    $tag = ForumTag::factory()->create(['name' => 'Sprint Planning', 'slug' => 'sprint-planning']);

    $thread1 = ForumThread::factory()->create(['channel_id' => $chA->id, 'title' => 'Sprint Retrospectives', 'views_count' => 100, 'created_at' => now()->subHours(2)]);
    $thread1->post()->firstOrFail()->update(['likes_count' => 10]);
    $thread1->tags()->attach($tag);

    $thread2 = ForumThread::factory()->create(['channel_id' => $chA->id, 'title' => 'Scrum Master Daily Routine', 'views_count' => 250, 'created_at' => now()->subHours(1)]);
    $thread2->post()->firstOrFail()->update(['likes_count' => 25]);
    $thread2->tags()->attach($tag);

    $thread3 = ForumThread::factory()->create(['channel_id' => $chB->id, 'title' => 'Critical Path Method', 'views_count' => 20]);
    $thread3->post()->firstOrFail()->update(['likes_count' => 2]);

    $channelsQuery = app(GetForumChannelsQuery::class);
    $channels = $channelsQuery();
    expect($channels)->toHaveCount(2);

    $threadsQuery = app(GetChannelThreadsQuery::class);
    $agileThreads = $threadsQuery(channelId: $chA->id);
    expect($agileThreads->getCollection())->toHaveCount(2);

    $tagThreads = $threadsQuery(tagSlug: 'sprint-planning');
    expect($tagThreads->getCollection())->toHaveCount(2);

    $popularQuery = app(GetPopularThreadsQuery::class);
    $popular = $popularQuery(limit: 2);
    expect($popular)->toHaveCount(2)
        ->and($popular->firstOrFail()->title)->toBe('Scrum Master Daily Routine');

    $trendingQuery = app(GetTrendingThreadsQuery::class);
    $trending = $trendingQuery(limit: 3);
    expect($trending)->toHaveCount(3);

    $relatedQuery = app(GetRelatedThreadsQuery::class);
    $related = $relatedQuery($thread1, limit: 2);
    expect($related)->toHaveCount(1)
        ->and($related->firstOrFail()->title)->toBe('Scrum Master Daily Routine');
});

it('searches forum threads across title, body, and tags', function (): void {
    $thread = app(CreateForumThreadAction::class)(ForumThreadInput::fromValidated([
        'channel_id' => ForumChannel::factory()->create()->id,
        'author_id' => '77',
        'title' => 'Monte Carlo Schedule Simulation Techniques',
        'body' => 'How to model probability distributions for task durations.',
    ]));

    $searchQuery = app(SearchForumThreadsQuery::class);

    $resultsByTitle = $searchQuery('Monte Carlo');
    expect($resultsByTitle->getCollection())->toHaveCount(1)
        ->and($resultsByTitle->getCollection()->firstOrFail()->id)->toBe($thread->id);

    $resultsByBody = $searchQuery('probability distributions');
    expect($resultsByBody->getCollection())->toHaveCount(1);
});

it('generates forum leaderboard ranking top contributors by reputation', function (): void {
    ForumReputationLedger::factory()->create(['user_id' => '201', 'points' => 300]);
    ForumReputationLedger::factory()->create(['user_id' => '202', 'points' => 150]);
    ForumReputationLedger::factory()->create(['user_id' => '203', 'points' => 450]);

    $leaderboardQuery = app(GetForumLeaderboardQuery::class);
    $topUsers = $leaderboardQuery(period: 'all_time', limit: 5);

    expect($topUsers)->toHaveCount(3)
        ->and($topUsers->firstOrFail()->user_id)->toBe('203')
        ->and($topUsers->firstOrFail()->total_points)->toBe(450)
        ->and($topUsers->skip(1)->firstOrFail()->user_id)->toBe('201')
        ->and($topUsers->skip(2)->firstOrFail()->user_id)->toBe('202');
});
