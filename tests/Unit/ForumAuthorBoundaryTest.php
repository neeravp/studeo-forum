<?php

declare(strict_types=1);

use Studeo\Forum\Contracts\ForumAuthorContract;
use Studeo\Forum\Data\ForumAuthorData;
use Studeo\Forum\Services\NullForumAuthorResolver;
use Studeo\Forum\Support\OutputData;

it('models typed non-PII author metadata as a final readonly OutputData DTO without email', function (): void {
    $reflection = new ReflectionClass(ForumAuthorData::class);

    $author = new ForumAuthorData(
        id: '01ARZ3NDEKTSV4RRFFQ69G5FAV',
        name: 'Ada Lovelace',
        username: 'ada',
        avatar_url: 'https://example.com/avatars/ada.png',
    );

    $minimal = new ForumAuthorData(
        id: 'user-2',
        name: 'Grace Hopper',
    );

    $json = json_encode($author);

    expect($author)->toBeInstanceOf(OutputData::class)
        ->and($reflection->isFinal())->toBeTrue()
        ->and($reflection->isReadOnly())->toBeTrue()
        ->and($reflection->hasProperty('email'))->toBeFalse()
        ->and($reflection->hasMethod('rules'))->toBeFalse()
        ->and($author->toArray())->toBe([
            'id' => '01ARZ3NDEKTSV4RRFFQ69G5FAV',
            'name' => 'Ada Lovelace',
            'username' => 'ada',
            'avatar_url' => 'https://example.com/avatars/ada.png',
        ])
        ->and($json)->toBeString()
        ->and(json_decode((string) $json, true, flags: JSON_THROW_ON_ERROR))->toBe([
            'id' => '01ARZ3NDEKTSV4RRFFQ69G5FAV',
            'name' => 'Ada Lovelace',
            'username' => 'ada',
            'avatar_url' => 'https://example.com/avatars/ada.png',
        ])
        ->and($minimal->username)->toBeNull()
        ->and($minimal->avatar_url)->toBeNull();
});

it('exposes single and batch resolution on ForumAuthorContract and defaults safely via NullForumAuthorResolver', function (): void {
    $contract = new ReflectionClass(ForumAuthorContract::class);
    $resolver = new NullForumAuthorResolver;

    expect($contract->isInterface())->toBeTrue()
        ->and($contract->hasMethod('resolveAuthor'))->toBeTrue()
        ->and($contract->hasMethod('resolveAuthors'))->toBeTrue()
        ->and($resolver)->toBeInstanceOf(ForumAuthorContract::class)
        ->and($resolver->resolveAuthor('user-1'))->toBeNull()
        ->and($resolver->resolveAuthors(['user-1', 'user-2']))->toBe([]);
});
