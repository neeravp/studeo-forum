<?php

declare(strict_types=1);

use Studeo\Forum\Models\ForumTag;
use Studeo\Forum\Models\ForumThread;

it('resolves tags dynamically creating if missing', function () {
    $existing = ForumTag::factory()->create(['name' => 'Architecture', 'slug' => 'architecture']);

    $resolvedBySlug = ForumTag::resolve('architecture');
    $resolvedByName = ForumTag::resolve('Architecture');

    if ($resolvedBySlug === null || $resolvedByName === null) {
        throw new RuntimeException('Expected the existing tag to resolve.');
    }

    expect(ForumTag::resolve($existing))->toBe($existing)
        ->and($resolvedBySlug->id)->toBe($existing->id)
        ->and($resolvedByName->id)->toBe($existing->id);

    $created = ForumTag::resolve('Database Optimization');
    if ($created === null) {
        throw new RuntimeException('Expected a missing tag to be created.');
    }
    expect($created->slug)->toBe('database-optimization')
        ->and($created->name)->toBe('Database Optimization');

    expect(ForumTag::resolve('non-existent-tag', createIfMissing: false))->toBeNull();
});

it('uses slug as route key name and attaches to threads', function () {
    $tag = ForumTag::factory()->create(['slug' => 'devops']);
    expect($tag->getRouteKeyName())->toBe('slug');

    $thread = ForumThread::factory()->create();
    $tag->threads()->attach($thread->id);

    expect($tag->threads)->toHaveCount(1)
        ->and($tag->threads->firstOrFail()->id)->toBe($thread->id);
});
