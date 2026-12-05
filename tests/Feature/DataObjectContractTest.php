<?php

declare(strict_types=1);

use Studeo\Forum\Data\ForumAnswerData;
use Studeo\Forum\Data\ForumAnswerInput;
use Studeo\Forum\Data\ForumAuthorData;
use Studeo\Forum\Data\ForumBookmarkData;
use Studeo\Forum\Data\ForumChannelData;
use Studeo\Forum\Data\ForumChannelInput;
use Studeo\Forum\Data\ForumCommentData;
use Studeo\Forum\Data\ForumCommentInput;
use Studeo\Forum\Data\ForumFlagInput;
use Studeo\Forum\Data\ForumLeaderboardData;
use Studeo\Forum\Data\ForumModerationFlagData;
use Studeo\Forum\Data\ForumModerationItemData;
use Studeo\Forum\Data\ForumPostData;
use Studeo\Forum\Data\ForumReactionInput;
use Studeo\Forum\Data\ForumReactionResultData;
use Studeo\Forum\Data\ForumReputationEntryData;
use Studeo\Forum\Data\ForumReputationPointInput;
use Studeo\Forum\Data\ForumTagData;
use Studeo\Forum\Data\ForumTagInput;
use Studeo\Forum\Data\ForumThreadData;
use Studeo\Forum\Data\ForumThreadDetailData;
use Studeo\Forum\Data\ForumThreadInput;
use Studeo\Forum\Enums\ForumFlagReason;
use Studeo\Forum\Enums\ForumPostStatus;
use Studeo\Forum\Enums\ForumReactionType;
use Studeo\Forum\Models\ForumAnswer;
use Studeo\Forum\Models\ForumChannel;
use Studeo\Forum\Models\ForumComment;
use Studeo\Forum\Models\ForumFlag;
use Studeo\Forum\Models\ForumPost;
use Studeo\Forum\Models\ForumReputationLedger;
use Studeo\Forum\Models\ForumTag;
use Studeo\Forum\Support\InputData;
use Studeo\Forum\Support\OutputData;

it('serializes nested output data objects and model mappings as snake_case arrays', function (): void {
    $channel = ForumChannel::factory()->create([
        'name' => 'Architecture',
        'slug' => 'architecture',
        'description' => 'System structure discussions',
        'order' => 3,
        'is_pinned' => true,
        'is_enabled' => true,
    ]);

    $channelData = ForumChannelData::fromModel($channel);

    expect($channelData)->toBeInstanceOf(OutputData::class)
        ->and($channelData->toArray())->toBe([
            'name' => 'Architecture',
            'slug' => 'architecture',
            'description' => 'System structure discussions',
            'order' => 3,
            'id' => $channel->id,
            'threads_count' => 0,
            'is_pinned' => true,
            'is_enabled' => true,
        ]);

    $post = ForumPost::factory()->create(['bookmarks_count' => 4, 'author_id' => 'author-post']);
    $questionComment = ForumComment::factory()->create([
        'post_id' => $post->id,
        'author_id' => 'author-q-comment',
        'body' => 'Question comment',
        'bookmarks_count' => 2,
    ]);
    $answer = ForumAnswer::factory()->create(['thread_id' => $post->thread_id, 'author_id' => 'author-answer', 'bookmarks_count' => 3]);
    $answerComment = ForumComment::factory()->forAnswer($answer)->create([
        'post_id' => $post->id,
        'author_id' => 'author-a-comment',
        'body' => 'Answer comment',
        'bookmarks_count' => 1,
    ]);

    $postAuthor = new ForumAuthorData(id: 'author-post', name: 'Post Author', username: 'postuser', avatar_url: 'https://example.com/p.png');
    $answerAuthor = new ForumAuthorData(id: 'author-answer', name: 'Answer Author', username: 'ansuser');
    $commentAuthor = new ForumAuthorData(id: 'author-a-comment', name: 'Comment Author');

    $threadData = ForumThreadData::fromModel(
        $post->thread()->firstOrFail()->load(['post', 'channel', 'tags']),
        bodyHtml: '<p>Thread HTML</p>',
        author: $postAuthor,
    );
    $questionCommentData = ForumCommentData::fromModel($questionComment, bodyHtml: 'Question <strong>comment</strong>', author: $commentAuthor);
    $postData = ForumPostData::fromModel(
        $post->load('comments'),
        bodyHtml: '<p>Post HTML</p>',
        author: $postAuthor,
        comments: [$questionCommentData],
    );
    $answerCommentData = ForumCommentData::fromModel($answerComment, bodyHtml: 'Answer <em>comment</em>', author: $commentAuthor);
    $answerData = ForumAnswerData::fromModel(
        $answer->load('comments'),
        isBestAnswer: true,
        bodyHtml: '<p>Answer HTML</p>',
        author: $answerAuthor,
        comments: [$answerCommentData],
    );
    $leaderboardData = new ForumLeaderboardData(user_id: 'author-post', total_points: 42, activity_count: 3, author: $postAuthor);
    $postArray = $postData->toArray();
    $answerJson = json_encode($answerData);

    if ($answerJson === false) {
        throw new RuntimeException('Expected the output data object to be JSON serializable.');
    }

    $decodedAnswer = json_decode($answerJson, true, flags: JSON_THROW_ON_ERROR);

    expect($postAuthor)->toBeInstanceOf(OutputData::class)
        ->and($threadData)->toBeInstanceOf(OutputData::class)
        ->and($threadData->bookmarks_count)->toBe(4)
        ->and($threadData->body_html)->toBe('<p>Thread HTML</p>')
        ->and($threadData->author)->toBe($postAuthor)
        ->and($threadData->toArray()['author'])->toBe([
            'id' => 'author-post',
            'name' => 'Post Author',
            'username' => 'postuser',
            'avatar_url' => 'https://example.com/p.png',
        ])
        ->and($postData)->toBeInstanceOf(OutputData::class)
        ->and($postData->bookmarks_count)->toBe(4)
        ->and($postData->body_html)->toBe('<p>Post HTML</p>')
        ->and($postData->author)->toBe($postAuthor)
        ->and($postData->comments[0])->toBeInstanceOf(ForumCommentData::class)
        ->and($postData->comments[0]->bookmarks_count)->toBe(2)
        ->and($postData->comments[0]->body_html)->toBe('Question <strong>comment</strong>')
        ->and($postArray['bookmarks_count'])->toBe(4)
        ->and($postArray['body_html'])->toBe('<p>Post HTML</p>')
        ->and($postArray['author']['username'])->toBe('postuser')
        ->and($postArray['comments'][0])->toBeArray()
        ->and($postArray['comments'][0]['bookmarks_count'])->toBe(2)
        ->and($postArray['comments'][0]['author']['name'])->toBe('Comment Author')
        ->and($answerData)->toBeInstanceOf(OutputData::class)
        ->and($answerData->bookmarks_count)->toBe(3)
        ->and($answerData->is_best_answer)->toBeTrue()
        ->and($answerData->body_html)->toBe('<p>Answer HTML</p>')
        ->and($answerData->author)->toBe($answerAuthor)
        ->and($decodedAnswer['bookmarks_count'])->toBe(3)
        ->and($decodedAnswer['is_best_answer'])->toBeTrue()
        ->and($decodedAnswer['body_html'])->toBe('<p>Answer HTML</p>')
        ->and($decodedAnswer['author']['username'])->toBe('ansuser')
        ->and($decodedAnswer['comments'][0]['body'])->toBe('Answer comment')
        ->and($decodedAnswer['comments'][0]['body_html'])->toBe('Answer <em>comment</em>')
        ->and($decodedAnswer['comments'][0]['bookmarks_count'])->toBe(1)
        ->and($decodedAnswer['comments'][0]['author']['name'])->toBe('Comment Author')
        ->and($leaderboardData->toArray()['author']['id'])->toBe('author-post');

    $tag = ForumTag::factory()->create(['name' => 'Laravel', 'slug' => 'laravel']);
    $flag = ForumFlag::factory()->create([
        'user_id' => 'reporter-1',
        'flaggable_type' => 'post',
        'flaggable_id' => $post->id,
        'reason' => ForumFlagReason::Spam,
        'notes' => 'Suspicious link',
    ]);
    $ledger = ForumReputationLedger::factory()->create([
        'user_id' => 'author-post',
        'actor_id' => 'voter-1',
        'points' => 5,
        'action' => 'like_received',
        'reference_type' => 'post',
        'reference_id' => $post->id,
    ]);

    $tagData = ForumTagData::fromModel($tag);
    $detailData = new ForumThreadDetailData(
        id: $post->thread_id,
        channel_id: $channel->id,
        channel_name: 'Architecture',
        channel_slug: 'architecture',
        title: 'Question title',
        slug: 'question-title',
        tags: ['Laravel'],
        is_pinned: false,
        is_locked: false,
        is_enabled: true,
        best_answer_id: $answer->id,
        answers_count: 1,
        views_count: 10,
        created_at: now(),
        question: $postData,
        answers: [$answerData],
    );
    $modFlagData = ForumModerationFlagData::fromModel($flag);
    $modItemData = new ForumModerationItemData(
        content_type: 'post',
        content_id: $post->id,
        thread_id: $post->thread_id,
        author_id: 'author-post',
        body: 'Body',
        body_html: '<p>Body</p>',
        status: ForumPostStatus::Flagged,
        unresolved_flags_count: 1,
        flags: [$modFlagData],
        thread_title: 'Question title',
        thread_slug: 'question-title',
        created_at: now(),
        author: $postAuthor,
    );
    $bookmarkData = new ForumBookmarkData(
        reaction_id: 1,
        reactable_type: 'post',
        reactable_id: $post->id,
        thread_id: $post->thread_id,
        thread_title: 'Question title',
        thread_slug: 'question-title',
        author_id: 'author-post',
        body: 'Body',
        body_html: '<p>Body</p>',
        bookmarked_at: now(),
        author: $postAuthor,
    );
    $reputationEntryData = ForumReputationEntryData::fromModel($ledger, $commentAuthor);

    expect($tagData->toArray()['slug'])->toBe('laravel')
        ->and($detailData->toArray()['question']['body'])->toBe($post->body)
        ->and($detailData->toArray()['answers'][0]['is_best_answer'])->toBeTrue()
        ->and($modItemData->toArray()['flags'][0]['notes'])->toBe('Suspicious link')
        ->and($bookmarkData->toArray()['author']['id'])->toBe('author-post')
        ->and($reputationEntryData->toArray()['actor']['name'])->toBe('Comment Author');
});

it('constructs every input DTO via fromValidated with a protected constructor and omits validation rules', function (): void {
    $cases = [
        [ForumChannelInput::class, ['name' => 'General', 'slug' => 'general', 'description' => null, 'order' => 1]],
        [ForumTagInput::class, ['name' => 'Laravel', 'slug' => 'laravel']],
        [ForumThreadInput::class, ['channel_id' => 1, 'author_id' => 'user-1', 'title' => 'Question', 'body' => 'Details']],
        [ForumAnswerInput::class, ['thread_id' => 1, 'author_id' => 'user-1', 'body' => 'Answer']],
        [ForumCommentInput::class, ['post_id' => 1, 'author_id' => 'user-1', 'body' => 'Comment']],
        [ForumReactionInput::class, ['user_id' => 'user-1', 'reactable_type' => 'answer', 'reactable_id' => 1, 'type' => ForumReactionType::Like->value]],
        [ForumFlagInput::class, ['user_id' => 'user-1', 'flaggable_type' => 'answer', 'flaggable_id' => 1, 'reason' => ForumFlagReason::Spam->value]],
        [ForumReputationPointInput::class, ['user_id' => 'user-1', 'points' => 10, 'action' => 'accepted_answer']],
    ];

    foreach ($cases as [$class, $valid]) {
        $reflection = new ReflectionClass($class);
        $parent = $reflection->getParentClass();
        $parentName = $parent !== false ? $parent->getName() : null;
        $constructor = $reflection->getConstructor();
        $instance = $class::fromValidated($valid);
        $json = json_encode($instance);

        expect($parentName)->toBe(InputData::class)
            ->and($constructor)->not->toBeNull()
            ->and($constructor?->isProtected())->toBeTrue()
            ->and($reflection->hasMethod('rules'))->toBeFalse()
            ->and($instance)->toBeInstanceOf($class)
            ->and($instance->toArray())->toBeArray()
            ->and($json)->toBeString();
    }

    $defaultReputationInput = ForumReputationPointInput::fromValidated([
        'user_id' => 'user-1',
        'points' => 5,
        'action' => 'like_received',
    ]);
    $explicitReputationInput = ForumReputationPointInput::fromValidated([
        'user_id' => 'user-1',
        'points' => 2,
        'action' => 'dislike_removed',
        'reference_type' => 'post',
        'reference_id' => 10,
        'actor_id' => 'voter-1',
        'is_reversal' => true,
    ]);

    expect($defaultReputationInput->actor_id)->toBeNull()
        ->and($defaultReputationInput->is_reversal)->toBeFalse()
        ->and($explicitReputationInput->actor_id)->toBe('voter-1')
        ->and($explicitReputationInput->is_reversal)->toBeTrue();
});

it('extends OutputData and omits validation rules on all output DTOs', function (): void {
    $outputClasses = [
        ForumAuthorData::class,
        ForumBookmarkData::class,
        ForumChannelData::class,
        ForumThreadData::class,
        ForumThreadDetailData::class,
        ForumPostData::class,
        ForumAnswerData::class,
        ForumCommentData::class,
        ForumLeaderboardData::class,
        ForumModerationFlagData::class,
        ForumModerationItemData::class,
        ForumReactionResultData::class,
        ForumReputationEntryData::class,
        ForumTagData::class,
    ];

    foreach ($outputClasses as $class) {
        $reflection = new ReflectionClass($class);
        $parent = $reflection->getParentClass();
        $parentName = $parent !== false ? $parent->getName() : null;

        expect($parentName)->toBe(OutputData::class)
            ->and($reflection->hasMethod('rules'))->toBeFalse();
    }
});
