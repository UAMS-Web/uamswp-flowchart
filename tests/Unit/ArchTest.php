<?php

/**
 * Structural rules for the shipped code in `includes/`.
 *
 * Pest finds the code under a namespace through Composer's PSR-4 map, and the
 * plugin loads its classes with its own autoloader, so `composer.json` maps
 * `UAMSWeb\PluginTemplate\` to `includes/` under `autoload-dev` for these rules to
 * see it. Without that line a rule passes over no code at all.
 */

declare(strict_types=1);

// Keep leftover debugging and code evaluation out of the shipped code
arch('shipped code leaves no debugging or evaluating call behind', function (): void {
    expect(['die', 'eval', 'var_dump', 'print_r', 'dd', 'dump'])->not->toBeUsed();
});

// Keep strict scalar types on in every shipped file, as the main file and the autoloader already have
arch('every shipped class file declares strict types', function (): void {
    expect('UAMSWeb\PluginTemplate')->toUseStrictTypes();
});
