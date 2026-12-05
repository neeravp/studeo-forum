<?php

declare(strict_types=1);

use Studeo\Check\Engine\Rule;
use Studeo\Check\Engine\RuleSet;
use Studeo\Check\Rules\ConditionExtraction;
use Studeo\Check\Rules\FileLength;
use Studeo\Check\Rules\Laravel\ActionAuthorization;
use Studeo\Check\Rules\Laravel\ActionShape;
use Studeo\Check\Rules\Laravel\DtoShape;
use Studeo\Check\Rules\Laravel\Migration;
use Studeo\Check\Rules\Laravel\NoDtoInLivewireState;
use Studeo\Check\Rules\Laravel\SystemActionUsage;
use Studeo\Check\Rules\MethodComplexity;
use Studeo\Check\Rules\MethodNaming;
use Studeo\Check\Rules\NestingDepth;
use Studeo\Check\Rules\StepCount;
use Symfony\Component\Process\Process;

it('passes the package architectural self-check with no baseline', function (): void {
    $root = dirname(__DIR__, 2);
    $process = new Process([PHP_BINARY, "{$root}/vendor/bin/check"], $root);
    $process->setInput('');
    $process->mustRun();

    expect($process->getOutput())->toContain('0 errors, 0 warnings.');
});

it('configures Cap1Rules, ActionShape, SystemActionUsage and LaravelRules without ActionAuthorization in check.php', function (): void {
    $root = dirname(__DIR__, 2);
    $providerClass = require "{$root}/check.php";

    if (! is_string($providerClass) || ! class_exists($providerClass)) {
        throw new RuntimeException('Expected check.php to return a valid rule-set provider class.');
    }

    $provider = new $providerClass;
    $callback = [$provider, 'rules'];

    if (! is_callable($callback)) {
        throw new RuntimeException('Expected rule-set provider to expose rules().');
    }

    $ruleSet = $callback();

    if (! $ruleSet instanceof RuleSet) {
        throw new RuntimeException('Expected rules() to return a RuleSet instance.');
    }

    $ruleClasses = array_map(static fn (Rule $rule): string => $rule::class, $ruleSet->rules());

    expect($ruleClasses)->toContain(
        MethodComplexity::class,
        FileLength::class,
        MethodNaming::class,
        StepCount::class,
        NestingDepth::class,
        ConditionExtraction::class,
        ActionShape::class,
        SystemActionUsage::class,
        DtoShape::class,
        Migration::class,
        NoDtoInLivewireState::class,
    )
        ->and($ruleClasses)->not->toContain(ActionAuthorization::class);
});

it('declares the package quality gates and public documentation', function (): void {
    $root = dirname(__DIR__, 2);
    $composer = json_decode((string) file_get_contents("{$root}/composer.json"), true, flags: JSON_THROW_ON_ERROR);
    $scripts = $composer['scripts'] ?? [];

    expect($scripts)->toHaveKeys(['test', 'pint', 'lint', 'analyse', 'check'])
        ->and($composer['require-dev'])->toHaveKeys(['laravel/pint', 'larastan/larastan', 'studeo/check'])
        ->and(file_exists("{$root}/README.md"))->toBeTrue()
        ->and(file_exists("{$root}/DESIGN.md"))->toBeTrue()
        ->and(file_exists("{$root}/SPEC.md"))->toBeTrue()
        ->and(file_exists("{$root}/API.md"))->toBeTrue()
        ->and(file_exists("{$root}/CHANGELOG.md"))->toBeTrue()
        ->and(file_exists("{$root}/CONTRIBUTING.md"))->toBeTrue()
        ->and(file_exists("{$root}/SECURITY.md"))->toBeTrue()
        ->and(file_exists("{$root}/LICENSE"))->toBeTrue()
        ->and(file_exists("{$root}/phpunit.xml.dist"))->toBeTrue()
        ->and(file_exists("{$root}/phpstan.neon.dist"))->toBeTrue()
        ->and(file_exists("{$root}/check.php"))->toBeTrue();
});
