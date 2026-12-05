<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Rules\Unique;
use Illuminate\Validation\ValidationException;
use Studeo\Forum\Enums\ForumFlagReason;
use Studeo\Forum\Enums\ForumPostStatus;
use Studeo\Forum\Enums\ForumReactionType;
use Studeo\Forum\Rules\AnswerRules;
use Studeo\Forum\Rules\ChannelRules;
use Studeo\Forum\Rules\CommentRules;
use Studeo\Forum\Rules\CustomAbilityRules;
use Studeo\Forum\Rules\FlagRules;
use Studeo\Forum\Rules\ImageRules;
use Studeo\Forum\Rules\ReactionRules;
use Studeo\Forum\Rules\ReputationPointRules;
use Studeo\Forum\Rules\SuspensionRules;
use Studeo\Forum\Rules\TagRules;
use Studeo\Forum\Rules\ThreadRules;
use Studeo\Forum\Services\CustomForumAbilityService;
use Studeo\Forum\Tests\Support\PackageInspector;

it('validates format rules and rejects invalid payloads across all rule classes', function (): void {
    $cases = [
        [
            ChannelRules::class,
            ['name' => 'General', 'slug' => 'general', 'description' => null, 'order' => 1],
            ['name' => '', 'order' => -1],
        ],
        [
            TagRules::class,
            ['name' => 'Laravel', 'slug' => 'laravel'],
            ['name' => ''],
        ],
        [
            ThreadRules::class,
            [
                'channel_id' => 1,
                'author_id' => 'user-1',
                'title' => 'Question title',
                'body' => 'Question body',
                'tags' => ['php', 'laravel'],
                'is_pinned' => false,
                'is_locked' => false,
            ],
            ['channel_id' => 0, 'title' => ''],
        ],
        [
            AnswerRules::class,
            ['thread_id' => 1, 'author_id' => 'user-1', 'body' => 'Answer body'],
            ['thread_id' => 0, 'body' => ''],
        ],
        [
            CommentRules::class,
            ['post_id' => 1, 'author_id' => 'user-1', 'body' => 'Comment body', 'status' => ForumPostStatus::Active->value],
            ['post_id' => null, 'answer_id' => null],
        ],
        [
            ReactionRules::class,
            ['user_id' => 'user-1', 'reactable_type' => 'answer', 'reactable_id' => 1, 'type' => ForumReactionType::Like->value],
            ['reactable_type' => 'thread', 'type' => 'unknown'],
        ],
        [
            FlagRules::class,
            ['user_id' => 'user-1', 'flaggable_type' => 'comment', 'flaggable_id' => 2, 'reason' => ForumFlagReason::Spam->value, 'notes' => 'Looks like spam'],
            ['flaggable_type' => 'thread', 'reason' => 'invalid'],
        ],
        [
            ReputationPointRules::class,
            ['user_id' => 'user-1', 'points' => 10, 'action' => 'accepted_answer', 'actor_id' => 'actor-1', 'is_reversal' => false],
            ['points' => 'not-an-int', 'reference_id' => 0],
        ],
        [
            SuspensionRules::class,
            ['user_id' => 'user-1', 'reason' => 'Repeated spam', 'suspended_until' => '2026-12-01 00:00:00'],
            ['user_id' => '', 'reason' => '', 'suspended_until' => 'not-a-date'],
        ],
        [
            CustomAbilityRules::class,
            ['key' => 'app.forum.moderate_queue', 'label' => 'Moderate Queue', 'description' => null, 'enabled' => true],
            ['key' => 'forum.core.override', 'label' => ''],
        ],
        [
            ImageRules::class,
            ['image' => UploadedFile::fake()->create('photo.png', 10)],
            ['image' => 'not-a-file'],
        ],
    ];

    $expectedClasses = array_map(static fn (array $case): string => $case[0], $cases);
    sort($expectedClasses);

    $discovered = array_map(
        static fn (string $file): string => 'Studeo\\Forum\\Rules\\'.basename($file, '.php'),
        PackageInspector::sourceFiles(['Rules']),
    );
    sort($discovered);

    expect($discovered)->toBe($expectedClasses);

    foreach ($cases as [$ruleClass, $valid, $invalid]) {
        $reflection = new ReflectionClass($ruleClass);

        expect($reflection->isFinal())->toBeTrue();

        /** @var array<string, mixed> $rules */
        $rules = $ruleClass::rules();

        expect(Validator::make($valid, $rules)->passes())->toBeTrue()
            ->and(Validator::make(array_merge($valid, $invalid), $rules)->passes())->toBeFalse();
    }
});

it('contains strictly format-only rules without database exists or unique lookups', function (): void {
    $ruleClasses = [
        ChannelRules::class,
        TagRules::class,
        ThreadRules::class,
        AnswerRules::class,
        CommentRules::class,
        ReactionRules::class,
        FlagRules::class,
        ReputationPointRules::class,
        SuspensionRules::class,
        CustomAbilityRules::class,
        ImageRules::class,
    ];

    foreach ($ruleClasses as $ruleClass) {
        /** @var array<string, mixed> $rules */
        $rules = $ruleClass::rules();
        $stack = [$rules];

        while ($stack !== []) {
            $current = array_pop($stack);

            if (is_array($current)) {
                foreach ($current as $item) {
                    $stack[] = $item;
                }

                continue;
            }

            expect($current)->not->toBeInstanceOf(Exists::class)
                ->and($current)->not->toBeInstanceOf(Unique::class);

            if (is_string($current)) {
                expect($current)->not->toStartWith('exists:')
                    ->and($current)->not->toStartWith('unique:');
            }
        }
    }
});

it('delegates CustomForumAbilityService format validation to CustomAbilityRules without duplicating rules', function (): void {
    $reflection = new ReflectionClass(CustomForumAbilityService::class);
    $service = app(CustomForumAbilityService::class);

    expect($reflection->hasMethod('validationRules'))->toBeFalse();

    expect(fn () => $service->validatedAttributes([
        'key' => 'invalid.namespace.key',
        'label' => 'Invalid',
    ]))->toThrow(ValidationException::class);

    $validated = $service->validatedAttributes([
        'key' => 'app.forum.export',
        'label' => 'Export Forum',
        'description' => 'Allows export.',
    ]);

    expect($validated)->toBe([
        'key' => 'app.forum.export',
        'label' => 'Export Forum',
        'description' => 'Allows export.',
        'enabled' => true,
    ])
        ->and(DB::table('forum_custom_abilities')->count())->toBe(0);
});

it('rejects unsafe or malformed slugs and accepts valid lowercase hyphenated slugs across ChannelRules, TagRules, and ThreadRules', function (): void {
    $validChannel = ['name' => 'General'];
    $validTag = ['name' => 'PHP'];
    $validThread = ['channel_id' => 1, 'author_id' => 'user-1', 'title' => 'Title', 'body' => 'Body'];

    foreach (['general', 'api-v2', 'a', '123', 'q-and-a-2026'] as $goodSlug) {
        expect(Validator::make([...$validChannel, 'slug' => $goodSlug], ChannelRules::rules())->passes())->toBeTrue()
            ->and(Validator::make([...$validTag, 'slug' => $goodSlug], TagRules::rules())->passes())->toBeTrue()
            ->and(Validator::make([...$validThread, 'slug' => $goodSlug], ThreadRules::rules())->passes())->toBeTrue();
    }

    foreach ([
        '../admin',
        'foo/bar',
        'https://evil.com',
        'foo?a=1',
        'foo#x',
        'Bad Slug',
        'UPPER',
        '-leading',
        'trailing-',
        'double--dash',
        "foo\r\nbar",
    ] as $badSlug) {
        expect(Validator::make([...$validChannel, 'slug' => $badSlug], ChannelRules::rules())->fails())->toBeTrue()
            ->and(Validator::make([...$validTag, 'slug' => $badSlug], TagRules::rules())->fails())->toBeTrue()
            ->and(Validator::make([...$validThread, 'slug' => $badSlug], ThreadRules::rules())->fails())->toBeTrue();
    }
});

it('accepts lowercase app.forum.* ability keys and rejects uppercase or empty-suffix variants in CustomAbilityRules', function (): void {
    $base = ['label' => 'Custom ability', 'description' => null, 'enabled' => true];

    foreach (['app.forum.a', 'app.forum.moderate_queue', 'app.forum.export-v2.csv'] as $validKey) {
        expect(Validator::make([...$base, 'key' => $validKey], CustomAbilityRules::rules())->passes())->toBeTrue();
    }

    foreach ([
        'App.forum.moderate',
        'APP.forum.moderate',
        'app.Forum.moderate',
        'app.forum.Moderate',
        'app.forum.',
        'forum.moderate',
    ] as $invalidKey) {
        expect(Validator::make([...$base, 'key' => $invalidKey], CustomAbilityRules::rules())->fails())->toBeTrue();
    }
});
