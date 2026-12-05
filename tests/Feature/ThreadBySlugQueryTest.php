<?php

declare(strict_types=1);

use Studeo\Forum\Actions\ToggleForumReactionAction;
use Studeo\Forum\Contracts\ForumAuthorContract;
use Studeo\Forum\Data\ForumAnswerData;
use Studeo\Forum\Data\ForumAuthorData;
use Studeo\Forum\Data\ForumCommentData;
use Studeo\Forum\Data\ForumPostData;
use Studeo\Forum\Data\ForumReactionInput;
use Studeo\Forum\Data\ForumThreadDetailData;
use Studeo\Forum\Enums\ForumPostStatus;
use Studeo\Forum\Enums\ForumReactionType;
use Studeo\Forum\Models\ForumAnswer;
use Studeo\Forum\Models\ForumChannel;
use Studeo\Forum\Models\ForumComment;
use Studeo\Forum\Models\ForumTag;
use Studeo\Forum\Models\ForumThread;
use Studeo\Forum\Queries\GetThreadBySlugQuery;

it('returns full ForumThreadDetailData with single-batch authors, rendered markdown, active tree and viewer reactions', function (): void {
    $fake = new class implements ForumAuthorContract
    {
        public int $singleCalls = 0;

        public int $batchCalls = 0;

        /** @var list<list<string>> */
        public array $batches = [];

        public function resolveAuthor(string $authorId): ?ForumAuthorData
        {
            $this->singleCalls++;

            return null;
        }

        public function resolveAuthors(array $authorIds): array
        {
            $this->batchCalls++;
            $this->batches[] = $authorIds;

            $resolved = [];
            foreach ($authorIds as $id) {
                $resolved[$id] = new ForumAuthorData(id: $id, name: "Author {$id}", username: $id);
            }

            return $resolved;
        }
    };
    app()->instance(ForumAuthorContract::class, $fake);

    $channel = ForumChannel::factory()->create(['name' => 'Architecture', 'slug' => 'architecture']);
    $tag = ForumTag::factory()->create(['name' => 'Boundaries']);
    ForumThread::factory()->create(['channel_id' => $channel->id, 'slug' => 'other-thread']);

    $thread = ForumThread::factory()->create([
        'channel_id' => $channel->id,
        'slug' => 'package-boundaries',
        'title' => 'Package boundaries',
    ]);
    $thread->tags()->attach($tag);
    $post = $thread->post()->firstOrFail();
    $post->update([
        'author_id' => 'q-author',
        'body' => 'Question **Markdown** <script>bad</script>',
    ]);

    $qComment = ForumComment::factory()->create([
        'post_id' => $post->id,
        'author_id' => 'qc-author',
        'body' => 'Question **inline** comment',
        'created_at' => now()->subMinutes(5),
    ]);
    ForumComment::factory()->flagged()->create([
        'post_id' => $post->id,
        'author_id' => 'hidden-qc-author',
        'body' => 'Quarantined question comment',
    ]);

    $higherVotedAnswer = ForumAnswer::factory()->create([
        'thread_id' => $thread->id,
        'author_id' => 'a1-author',
        'body' => 'Higher voted **answer**',
        'likes_count' => 10,
        'dislikes_count' => 1,
        'created_at' => now()->subMinutes(20),
    ]);
    $bestAnswer = ForumAnswer::factory()->create([
        'thread_id' => $thread->id,
        'author_id' => 'a2-author',
        'body' => 'Accepted best **answer**',
        'likes_count' => 3,
        'dislikes_count' => 0,
        'created_at' => now()->subMinutes(10),
    ]);
    ForumAnswer::factory()->pending()->create([
        'thread_id' => $thread->id,
        'author_id' => 'hidden-a-author',
        'body' => 'Pending answer',
    ]);
    $aComment = ForumComment::factory()->forAnswer($bestAnswer)->create([
        'post_id' => $post->id,
        'author_id' => 'ac-author',
        'body' => '@a2-author *Helpful*',
    ]);
    ForumComment::factory()->forAnswer($bestAnswer)->pending()->create([
        'post_id' => $post->id,
        'author_id' => 'hidden-ac-author',
        'body' => 'Pending answer comment',
    ]);

    $thread->update(['best_answer_id' => $bestAnswer->id, 'answers_count' => 2]);

    $react = app(ToggleForumReactionAction::class);
    $react(ForumReactionInput::fromValidated(['user_id' => 'viewer-1', 'reactable_type' => 'post', 'reactable_id' => $post->id, 'type' => ForumReactionType::Like]));
    $react(ForumReactionInput::fromValidated(['user_id' => 'viewer-1', 'reactable_type' => 'post', 'reactable_id' => $post->id, 'type' => ForumReactionType::Bookmark]));
    $react(ForumReactionInput::fromValidated(['user_id' => 'viewer-1', 'reactable_type' => 'answer', 'reactable_id' => $bestAnswer->id, 'type' => ForumReactionType::Bookmark]));
    $react(ForumReactionInput::fromValidated(['user_id' => 'viewer-1', 'reactable_type' => 'comment', 'reactable_id' => $aComment->id, 'type' => ForumReactionType::Like]));

    $result = app(GetThreadBySlugQuery::class)('package-boundaries', viewerId: 'viewer-1');

    expect($result)->toBeInstanceOf(ForumThreadDetailData::class);
    if (! $result instanceof ForumThreadDetailData) {
        throw new RuntimeException('Expected ForumThreadDetailData.');
    }

    $authorsBatch = $fake->batches[0] ?? [];
    sort($authorsBatch);

    expect($fake->batchCalls)->toBe(1)
        ->and($fake->singleCalls)->toBe(0)
        ->and($authorsBatch)->toBe(['a1-author', 'a2-author', 'ac-author', 'q-author', 'qc-author'])
        ->and($result->id)->toBe($thread->id)
        ->and($result->slug)->toBe('package-boundaries')
        ->and($result->channel_name)->toBe('Architecture')
        ->and($result->channel_slug)->toBe('architecture')
        ->and($result->tags)->toBe(['Boundaries'])
        ->and($result->best_answer_id)->toBe($bestAnswer->id)
        ->and($result->question)->toBeInstanceOf(ForumPostData::class)
        ->and($result->question->body_html)->toContain('<p>Question <strong>Markdown</strong> &lt;script&gt;bad&lt;/script&gt;</p>')
        ->and($result->question->author?->name)->toBe('Author q-author')
        ->and($result->question->viewer_vote)->toBe(ForumReactionType::Like)
        ->and($result->question->viewer_bookmarked)->toBeTrue()
        ->and($result->question->comments)->toHaveCount(1)
        ->and($result->question->comments[0])->toBeInstanceOf(ForumCommentData::class)
        ->and($result->question->comments[0]->id)->toBe($qComment->id)
        ->and($result->question->comments[0]->body_html)->toContain('Question <strong>inline</strong> comment')->not()->toContain('<p>')
        ->and($result->question->comments[0]->author?->name)->toBe('Author qc-author')
        ->and($result->answers)->toHaveCount(2)
        ->and($result->answers[0])->toBeInstanceOf(ForumAnswerData::class)
        ->and($result->answers[0]->id)->toBe($bestAnswer->id)
        ->and($result->answers[0]->is_best_answer)->toBeTrue()
        ->and($result->answers[0]->viewer_bookmarked)->toBeTrue()
        ->and($result->answers[0]->viewer_vote)->toBeNull()
        ->and($result->answers[0]->body_html)->toContain('<p>Accepted best <strong>answer</strong></p>')
        ->and($result->answers[0]->comments)->toHaveCount(1)
        ->and($result->answers[0]->comments[0]->id)->toBe($aComment->id)
        ->and($result->answers[0]->comments[0]->viewer_vote)->toBe(ForumReactionType::Like)
        ->and($result->answers[0]->comments[0]->body_html)->toContain('<em>Helpful</em>')->not()->toContain('<p>')
        ->and($result->answers[1]->id)->toBe($higherVotedAnswer->id)
        ->and($result->answers[1]->is_best_answer)->toBeFalse();
});

it('sorts answers with best answer first followed by votes, newest or oldest', function (): void {
    $thread = ForumThread::factory()->create();
    $oldLowVote = ForumAnswer::factory()->create([
        'thread_id' => $thread->id,
        'likes_count' => 1,
        'created_at' => now()->subDays(3),
    ]);
    $midHighVote = ForumAnswer::factory()->create([
        'thread_id' => $thread->id,
        'likes_count' => 25,
        'created_at' => now()->subDays(2),
    ]);
    $newBest = ForumAnswer::factory()->create([
        'thread_id' => $thread->id,
        'likes_count' => 2,
        'created_at' => now()->subHour(),
    ]);
    $newestPlain = ForumAnswer::factory()->create([
        'thread_id' => $thread->id,
        'likes_count' => 0,
        'created_at' => now()->subMinute(),
    ]);
    $thread->update(['best_answer_id' => $newBest->id]);

    $query = app(GetThreadBySlugQuery::class);

    expect(array_map(static fn (ForumAnswerData $a): ?int => $a->id, $query($thread->slug, answerSort: 'votes')->answers ?? []))
        ->toBe([$newBest->id, $midHighVote->id, $oldLowVote->id, $newestPlain->id])
        ->and(array_map(static fn (ForumAnswerData $a): ?int => $a->id, $query($thread->slug, answerSort: 'newest')->answers ?? []))
        ->toBe([$newBest->id, $newestPlain->id, $midHighVote->id, $oldLowVote->id])
        ->and(array_map(static fn (ForumAnswerData $a): ?int => $a->id, $query($thread->slug, answerSort: 'oldest')->answers ?? []))
        ->toBe([$newBest->id, $oldLowVote->id, $midHighVote->id, $newestPlain->id]);
});

it('returns null when no thread has the requested slug or when disabled or pending', function (): void {
    $disabled = ForumThread::factory()->disabled()->create(['slug' => 'disabled-slug']);
    $pending = ForumThread::factory()->create(['slug' => 'pending-slug']);
    $pending->post()->update(['status' => ForumPostStatus::PendingModeration->value]);

    $query = app(GetThreadBySlugQuery::class);

    expect($query('does-not-exist'))->toBeNull()
        ->and($query($disabled->slug))->toBeNull()
        ->and($query($pending->slug))->toBeNull();
});
