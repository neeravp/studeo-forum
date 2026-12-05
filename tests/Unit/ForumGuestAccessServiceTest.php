<?php

declare(strict_types=1);

use Studeo\Forum\Services\ForumGuestAccessService;

it('reflects allow_reading config while unconditionally forbidding guest interactions', function (): void {
    config()->set('forum.guest_access.allow_reading', true);
    config()->set('forum.guest_access.allow_voting', true);
    config()->set('forum.guest_access.allow_posting', true);

    $service = app(ForumGuestAccessService::class);

    expect($service->allowsGuestReading())->toBeTrue()
        ->and($service->allowsGuestVoting())->toBeFalse()
        ->and($service->allowsGuestPosting())->toBeFalse()
        ->and($service->canRead(null))->toBeTrue()
        ->and($service->canRead(''))->toBeTrue()
        ->and($service->canRead('user-1'))->toBeTrue()
        ->and($service->canVote(null))->toBeFalse()
        ->and($service->canVote(''))->toBeFalse()
        ->and($service->canVote('   '))->toBeFalse()
        ->and($service->canBookmark(null))->toBeFalse()
        ->and($service->canBookmark('   '))->toBeFalse()
        ->and($service->canPost(null))->toBeFalse()
        ->and($service->canPost(''))->toBeFalse()
        ->and($service->canInteract(null))->toBeFalse()
        ->and($service->canInteract('   '))->toBeFalse()
        ->and($service->canVote('user-1'))->toBeTrue()
        ->and($service->canBookmark('user-1'))->toBeTrue()
        ->and($service->canPost('user-1'))->toBeTrue()
        ->and($service->canInteract('user-1'))->toBeTrue();
});

it('blocks guest reading when forum.guest_access.allow_reading is false while allowing authenticated readers', function (): void {
    config()->set('forum.guest_access.allow_reading', false);

    $service = app(ForumGuestAccessService::class);

    expect($service->allowsGuestReading())->toBeFalse()
        ->and($service->canRead(null))->toBeFalse()
        ->and($service->canRead(''))->toBeFalse()
        ->and($service->canRead('   '))->toBeFalse()
        ->and($service->canRead('user-1'))->toBeTrue();
});
