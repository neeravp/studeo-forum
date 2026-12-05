<?php

declare(strict_types=1);

use Studeo\Forum\Actions\CreateForumCommentAction;
use Studeo\Forum\Data\ForumCommentInput;
use Studeo\Forum\Enums\ForumPostStatus;
use Studeo\Forum\Models\ForumComment;
use Studeo\Forum\Models\ForumPost;
use Studeo\Forum\Services\ForumProfanityFilterService;

function forumBannedWordsFile(): string
{
    return dirname(__DIR__, 2).'/resources/banned_words.txt';
}

it('loads configured file keywords and falls back when the file is missing', function (): void {
    $service = app(ForumProfanityFilterService::class);

    config()->set('forum.moderation.banned_words_file', '/path/that/does/not/exist');
    config()->set('forum.moderation.banned_keywords', ['Custom-Term', 'two words']);
    ForumProfanityFilterService::clearCache();

    expect($service->loadBannedKeywords())->toContain('Custom-Term', 'two words')
        ->and($service->containsProfanity('This has CUSTOM-TERM.'))->toBeTrue()
        ->and($service->containsProfanity('This has TWO WORDS.'))->toBeTrue();

    config()->set('forum.moderation.banned_words_file', forumBannedWordsFile());
    ForumProfanityFilterService::clearCache();

    expect($service->containsProfanity('This contains PORN.'))->toBeTrue()
        ->and($service->containsProfanity('This contains custom-term.'))->toBeFalse();
});

it('honors the auto_filter_profanity configuration flag while keeping link checks active', function (): void {
    config()->set('forum.moderation.banned_words_file', forumBannedWordsFile());
    config()->set('forum.moderation.max_links_per_reply', 1);
    config()->set('forum.moderation.auto_filter_profanity', false);
    ForumProfanityFilterService::clearCache();

    $service = app(ForumProfanityFilterService::class);

    expect($service->containsProfanity('This contains PORN and SCAM.'))->toBeFalse()
        ->and($service->exceedsLinkLimit('https://one.test https://two.test'))->toBeTrue();

    config()->set('forum.moderation.auto_filter_profanity', true);

    expect($service->containsProfanity('This contains PORN.'))->toBeTrue();
});

it('normalizes phrases and preserves single-word boundaries', function (): void {
    config()->set('forum.moderation.banned_words_file', forumBannedWordsFile());
    ForumProfanityFilterService::clearCache();
    $service = app(ForumProfanityFilterService::class);

    expect($service->containsProfanity('A FREE-CRYPTO promotion'))->toBeTrue()
        ->and($service->containsProfanity('A harmless scammy example'))->toBeFalse()
        ->and($service->containsProfanity('A harmless SCAM example'))->toBeTrue();
});

it('counts URLs and anchor links against the configured limit', function (): void {
    $service = app(ForumProfanityFilterService::class);

    config()->set('forum.moderation.max_links_per_reply', 2);

    expect($service->countLinks('https://one.test https://two.test'))->toBe(2)
        ->and($service->countLinks('<a href="https://one.test">one</a> <a href="https://two.test">two</a>'))->toBe(2)
        ->and($service->exceedsLinkLimit('https://one.test https://two.test'))->toBeFalse()
        ->and($service->exceedsLinkLimit('https://one.test https://two.test https://three.test'))->toBeTrue();
});

it('keeps comments at the link limit active and moderates excess or banned content', function (): void {
    config()->set('forum.moderation.max_links_per_reply', 2);
    config()->set('forum.moderation.banned_words_file', forumBannedWordsFile());
    ForumProfanityFilterService::clearCache();
    $post = ForumPost::factory()->create(['comments_count' => 0]);
    $action = app(CreateForumCommentAction::class);

    $active = $action(ForumCommentInput::fromValidated([
        'post_id' => $post->id,
        'author_id' => 'link-author',
        'body' => 'https://one.test https://two.test',
    ]));
    $linkPending = $action(ForumCommentInput::fromValidated([
        'post_id' => $post->id,
        'author_id' => 'link-pending-author',
        'body' => 'https://one.test https://two.test https://three.test',
    ]));
    $wordPending = $action(ForumCommentInput::fromValidated([
        'post_id' => $post->id,
        'author_id' => 'word-pending-author',
        'body' => 'This contains PORN.',
    ]));

    expect($active->status)->toBe(ForumPostStatus::Active)
        ->and($linkPending->status)->toBe(ForumPostStatus::PendingModeration)
        ->and($wordPending->status)->toBe(ForumPostStatus::PendingModeration)
        ->and(ForumComment::query()->where('post_id', $post->id)->count())->toBe(3)
        ->and(ForumPost::findOrFail($post->id)->comments_count)->toBe(1);
});
