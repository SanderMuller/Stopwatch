<?php declare(strict_types=1);

use Rector\Caching\ValueObject\Storage\FileCacheStorage;
use Rector\CodeQuality\Rector\If_\ExplicitNullableObjectInstanceRector;
use Rector\Config\RectorConfig;
use Rector\DeadCode\Rector\PropertyProperty\RemoveNullPropertyInitializationRector;
use Rector\Php55\Rector\String_\StringClassNameToClassConstantRector;
use Rector\Php74\Rector\Closure\ClosureToArrowFunctionRector;
use Rector\Php80\Rector\Ternary\TernaryToNullsafeCoalesceRector;
use Rector\PHPUnit\CodeQuality\Rector\Class_\AddSeeTestAnnotationRector;

/**
 * @see https://github.com/rectorphp/rector/blob/main/docs/rector_rules_overview.md
 */
return RectorConfig::configure()
    ->withCache(
        cacheDirectory: './.cache/rector',
        cacheClass: FileCacheStorage::class,
        containerCacheDirectory: './.cache/phpstan',
    )
    ->withPaths([
        __DIR__ . '/src',
    ])
    ->withSkip([
        // Ties every src class docblock to a test class name; churns on rename.
        AddSeeTestAnnotationRector::class,
        ClosureToArrowFunctionRector::class,
        RemoveNullPropertyInitializationRector::class,
        // With deadCode, turns nullable guards into instanceof checks that
        // later rules then delete as always true.
        ExplicitNullableObjectInstanceRector::class,
        // Its `$x?->prop ?? $d` output fails PHPStan with nullsafe.neverNull.
        TernaryToNullsafeCoalesceRector::class,
        // Debugbar's class names stay strings on purpose: only one of the two
        // namespaces exists in any given install, so neither may be a hard
        // `::class` reference.
        StringClassNameToClassConstantRector::class => [
            __DIR__ . '/src/Integrations/DebugbarRegistrar.php',
        ],
        __DIR__ . '/.cache',
    ])
    ->withParallel(300, 15, 15)
    // here we can define, what prepared sets of rules will be applied
    ->withPreparedSets(
        deadCode: true,
        codeQuality: true,
        codingStyle: true,
        typeDeclarations: true,
        privatization: true,
        carbon: true,
        rectorPreset: true,
        phpunitCodeQuality: true,
    )
    ->withComposerBased(phpunit: true)
    ->withAttributesSets()
    ->withMemoryLimit('3G')
    ->withPhpSets(php83: true);
