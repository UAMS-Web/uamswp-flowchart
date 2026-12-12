<?php

declare(strict_types=1);

use Rector\CodeQuality\Rector\Expression\InlineIfToExplicitIfRector;
use Rector\Config\RectorConfig;
use Rector\DeadCode\Rector\If_\UnwrapFutureCompatibleIfPhpVersionRector;
use Rector\Php81\Rector\Array_\ArrayToFirstClassCallableRector;
use Rector\ValueObject\PhpVersion;

// Every runtime file opens with `defined('ABSPATH') || exit;`. Rector loads a
// class through the autoloader when a rule reflects on it at runtime, and the
// guard then ends the whole run with exit status 0 and no report, so a run that
// processed a handful of files reads as a clean pass. Defining the constant
// here, in the configuration every Rector process loads, keeps the guard from
// firing. WordPress never loads this file.
defined('ABSPATH') || define('ABSPATH', __DIR__.'/');

return RectorConfig::configure()
    ->withPaths([
        __DIR__.'/includes',
        __DIR__.'/tests',
        __DIR__.'/scripts',
        __DIR__.'/uamswp-flowchart.php',
        __DIR__.'/uninstall.php',
    ])
    ->withSkip([
        __DIR__.'/tests/Integration/vendor',
        // The floor guard in the main file is deliberate: it protects a site
        // downgraded underneath an active plugin.
        UnwrapFutureCompatibleIfPhpVersionRector::class => [__DIR__.'/uamswp-flowchart.php'],
        // Rector 2.9.3 rewrites the `defined('ABSPATH') || exit;` direct-access
        // guard that opens every runtime file into a block `if`. The two forms
        // behave the same, so the rule is a style preference the WordPress idiom
        // keeps out of (UAMS-Web/uams-claude-skills#1088).
        InlineIfToExplicitIfRector::class,
        // WordPress hooks take `[Class::class, 'method']` callables: remove_action()
        // finds a hook by the callable it was added with, and a first-class
        // callable is a new Closure on every call, so it could never be removed.
        ArrayToFirstClassCallableRector::class,
    ])
    ->withPreparedSets(
        deadCode: true,
        codeQuality: true,
        typeDeclarations: true,
        earlyReturn: true,
    )
    // The supported floor, not the development PHP.
    ->withPhpVersion(PhpVersion::PHP_82)
    ->withPhpSets(php82: true);
