<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Studeo\Forum\Services\CustomForumAbilityService;
use Studeo\Forum\Services\ForumAbilityCatalog;

it('validates and creates a custom ability through the service', function (): void {
    $id = app(CustomForumAbilityService::class)->create([
        'key' => 'app.forum.moderate',
        'label' => 'Moderate Forum',
        'description' => 'Application moderation ability.',
        'enabled' => true,
    ]);

    $row = DB::table('forum_custom_abilities')->where('id', $id)->first();

    if (! $row instanceof stdClass) {
        throw new RuntimeException('Expected custom ability row.');
    }

    expect($row->key)->toBe('app.forum.moderate')
        ->and($row->label)->toBe('Moderate Forum')
        ->and((bool) $row->enabled)->toBeTrue();
});

it('rejects invalid custom ability metadata before writing', function (): void {
    expect(fn () => app(CustomForumAbilityService::class)->create([
        'key' => 'forum.moderate',
        'label' => '',
        'description' => null,
        'enabled' => 'yes',
    ]))->toThrow(ValidationException::class);

    expect(DB::table('forum_custom_abilities')->count())->toBe(0);
});

it('rejects uppercase and empty-suffix app.forum.* keys before writing', function (): void {
    $service = app(CustomForumAbilityService::class);

    foreach (['App.forum.moderate', 'app.forum.'] as $invalidKey) {
        $thrown = null;

        try {
            $service->create([
                'key' => $invalidKey,
                'label' => 'Invalid Key',
                'description' => null,
                'enabled' => true,
            ]);
        } catch (ValidationException $exception) {
            $thrown = $exception;
        }

        expect($thrown)->toBeInstanceOf(ValidationException::class)
            ->and($thrown?->errors())->toHaveKey('key');
    }

    expect(DB::table('forum_custom_abilities')->count())->toBe(0);
});

it('validates and updates an existing custom ability through the service', function (): void {
    $id = app(CustomForumAbilityService::class)->create([
        'key' => 'app.forum.moderate',
        'label' => 'Moderate Forum',
        'description' => null,
        'enabled' => true,
    ]);

    expect(app(CustomForumAbilityService::class)->update($id, [
        'key' => 'app.forum.moderate',
        'label' => 'Moderate the Forum',
        'description' => 'Updated description.',
        'enabled' => false,
    ]))->toBeTrue()
        ->and(DB::table('forum_custom_abilities')->where('id', $id)->value('label'))
        ->toBe('Moderate the Forum')
        ->and((bool) DB::table('forum_custom_abilities')->where('id', $id)->value('enabled'))
        ->toBeFalse();
});

it('rejects duplicate custom ability keys with a validation error before writing', function (): void {
    $service = app(CustomForumAbilityService::class);
    $service->create([
        'key' => 'app.forum.moderate',
        'label' => 'Moderate Forum',
        'description' => null,
        'enabled' => true,
    ]);

    $thrown = null;

    try {
        $service->create([
            'key' => 'app.forum.moderate',
            'label' => 'Duplicate Moderate Forum',
            'description' => null,
            'enabled' => true,
        ]);
    } catch (ValidationException $exception) {
        $thrown = $exception;
    }

    expect($thrown)->toBeInstanceOf(ValidationException::class)
        ->and($thrown?->errors())->toHaveKey('key')
        ->and(DB::table('forum_custom_abilities')->count())->toBe(1);
});

it('refuses changing a custom ability key on update and allows updating metadata without resending key', function (): void {
    $service = app(CustomForumAbilityService::class);
    $id = $service->create([
        'key' => 'app.forum.moderate',
        'label' => 'Moderate Forum',
        'description' => null,
        'enabled' => true,
    ]);

    $thrown = null;

    try {
        $service->update($id, [
            'key' => 'app.forum.renamed',
            'label' => 'Renamed',
            'description' => null,
            'enabled' => true,
        ]);
    } catch (ValidationException $exception) {
        $thrown = $exception;
    }

    expect($thrown)->toBeInstanceOf(ValidationException::class)
        ->and($thrown?->errors())->toHaveKey('key')
        ->and(DB::table('forum_custom_abilities')->where('id', $id)->value('key'))->toBe('app.forum.moderate')
        ->and(DB::table('forum_custom_abilities')->where('id', $id)->value('label'))->toBe('Moderate Forum');

    expect($service->update($id, [
        'label' => 'Metadata Only',
        'description' => 'Updated',
        'enabled' => false,
    ]))->toBeTrue()
        ->and(DB::table('forum_custom_abilities')->where('id', $id)->value('key'))->toBe('app.forum.moderate')
        ->and(DB::table('forum_custom_abilities')->where('id', $id)->value('label'))->toBe('Metadata Only')
        ->and(DB::table('forum_custom_abilities')->where('id', $id)->value('description'))->toBe('Updated')
        ->and((bool) DB::table('forum_custom_abilities')->where('id', $id)->value('enabled'))->toBeFalse();

    expect($service->update(999999, [
        'label' => 'Missing',
        'description' => null,
        'enabled' => true,
    ]))->toBeFalse();
});

it('invalidates the ability catalog cache after creating and updating custom abilities', function (): void {
    $catalog = app(ForumAbilityCatalog::class);
    $service = app(CustomForumAbilityService::class);

    $catalog->forget();
    expect($catalog->keys())->not->toContain('app.forum.export');

    $id = $service->create([
        'key' => 'app.forum.export',
        'label' => 'Export Forum',
        'description' => null,
        'enabled' => true,
    ]);

    expect($catalog->keys())->toContain('app.forum.export');

    $service->update($id, [
        'label' => 'Export Forum',
        'description' => null,
        'enabled' => false,
    ]);

    expect($catalog->keys())->not->toContain('app.forum.export');
});
