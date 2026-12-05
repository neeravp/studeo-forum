<?php

declare(strict_types=1);

use Studeo\Forum\Support\Frontend;
use Studeo\Forum\Support\FrontendCatalogue;
use Studeo\Forum\Support\InstalledPackages;

it('lists the supported optional frontend packages without requiring them in core', function (): void {
    $catalogue = new FrontendCatalogue;
    $all = $catalogue->all();

    expect($all)->toHaveCount(2)
        ->and($catalogue->keys())->toBe(['livewire', 'inertia'])
        ->and($catalogue->find('livewire'))->toBeInstanceOf(Frontend::class)
        ->and($catalogue->find('livewire')?->package)->toBe('studeo/forum-livewire')
        ->and($catalogue->find('livewire')?->installCommand)->toBe('forum-livewire:install')
        ->and($catalogue->find('inertia')?->package)->toBe('studeo/forum-inertia-vue')
        ->and($catalogue->find('inertia')?->installCommand)->toBe('forum-inertia-vue:install')
        ->and($catalogue->find('unknown'))->toBeNull();
});

it('checks installed packages using composer metadata or explicit test overrides', function (): void {
    $real = new InstalledPackages;
    $override = new InstalledPackages(['studeo/forum-livewire']);

    expect($real->has('studeo/forum-livewire'))->toBeFalse()
        ->and($real->has('league/commonmark'))->toBeTrue()
        ->and($override->has('studeo/forum-livewire'))->toBeTrue()
        ->and($override->has('studeo/forum-inertia-vue'))->toBeFalse();
});
