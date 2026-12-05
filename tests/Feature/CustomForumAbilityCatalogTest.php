<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Studeo\Forum\Enums\ForumAbility;
use Studeo\Forum\Services\ForumAbilityCatalog;

it('creates the custom ability registry with the approved schema', function (): void {
    expect(Schema::hasTable('forum_custom_abilities'))->toBeTrue()
        ->and(Schema::hasColumns('forum_custom_abilities', [
            'id',
            'key',
            'label',
            'description',
            'enabled',
            'created_at',
            'updated_at',
        ]))->toBeTrue();
});

it('returns core abilities and enabled custom keys while excluding disabled keys', function (): void {
    DB::table('forum_custom_abilities')->insert([
        [
            'key' => 'app.forum.moderate',
            'label' => 'Moderate Forum',
            'description' => 'Application moderation ability.',
            'enabled' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ],
        [
            'key' => 'app.forum.archive',
            'label' => 'Archive Forum',
            'description' => null,
            'enabled' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ],
    ]);

    $keys = app(ForumAbilityCatalog::class)->keys();

    expect($keys)->toContain(ForumAbility::ThreadLock->value, 'app.forum.moderate')
        ->and($keys)->not->toContain('app.forum.archive');
});

it('requires explicit catalog invalidation after a custom key changes', function (): void {
    $catalog = app(ForumAbilityCatalog::class);

    expect($catalog->keys())->not->toContain('app.forum.review');

    DB::table('forum_custom_abilities')->insert([
        'key' => 'app.forum.review',
        'label' => 'Review Forum',
        'description' => null,
        'enabled' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect($catalog->keys())->not->toContain('app.forum.review');

    $catalog->forget();

    expect($catalog->keys())->toContain('app.forum.review');
});

it('enforces the custom ability namespace constraint', function (): void {
    $ability = [
        'key' => 'app.forum.review',
        'label' => 'Review Forum',
        'description' => null,
        'enabled' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ];

    foreach (['forum.review', 'App.forum.review', 'app.forum.'] as $invalidKey) {
        expect(fn () => DB::transaction(fn () => DB::table('forum_custom_abilities')->insert([
            ...$ability,
            'key' => $invalidKey,
        ])))->toThrow(QueryException::class);
    }
});

it('enforces the custom ability unique key constraint', function (): void {
    $ability = [
        'key' => 'app.forum.review',
        'label' => 'Review Forum',
        'description' => null,
        'enabled' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ];

    DB::table('forum_custom_abilities')->insert($ability);

    expect(fn () => DB::transaction(fn () => DB::table('forum_custom_abilities')->insert($ability)))
        ->toThrow(QueryException::class);
});

it('falls back to core abilities and fails closed when the optional custom table is absent', function (): void {
    config()->set('forum.tables.custom_abilities', 'missing_custom_abilities');

    $catalog = app(ForumAbilityCatalog::class);
    $catalog->forget();

    $keys = $catalog->keys();

    expect($keys)->toContain(ForumAbility::ThreadCreate->value)
        ->and($keys)->toHaveCount(count(ForumAbility::cases()))
        ->and($catalog->has(ForumAbility::ThreadCreate->value))->toBeTrue()
        ->and($catalog->has('app.forum.missing'))->toBeFalse();
});

it('reports known core and enabled custom keys via has() and fails closed for disabled or unknown keys', function (): void {
    DB::table('forum_custom_abilities')->insert([
        [
            'key' => 'app.forum.moderate',
            'label' => 'Moderate Forum',
            'description' => null,
            'enabled' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ],
        [
            'key' => 'app.forum.archive',
            'label' => 'Archive Forum',
            'description' => null,
            'enabled' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ],
    ]);

    $catalog = app(ForumAbilityCatalog::class);
    $catalog->forget();

    expect($catalog->has(ForumAbility::ThreadLock->value))->toBeTrue()
        ->and($catalog->has('app.forum.moderate'))->toBeTrue()
        ->and($catalog->has('app.forum.archive'))->toBeFalse()
        ->and($catalog->has('app.forum.unknown'))->toBeFalse();
});
