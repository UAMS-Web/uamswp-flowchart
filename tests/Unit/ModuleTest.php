<?php

/**
 * UAMSWeb\Flowchart\Module.
 *
 * @see includes/Module.php
 */

declare(strict_types=1);

use Brain\Monkey\Functions;
use UAMSWeb\Flowchart\Module;

it('offers the theme\'s three light backgrounds and two widths, as the Infographic does', function (): void {
    Functions\stubTranslationFunctions();

    expect(Module::backgrounds())->toBe(['bg-white' => 'White', 'bg-gray' => 'Gray', 'bg-auto' => 'Auto'])
        ->and(Module::widths())->toBe(['wide' => 'Wide (1020px)', 'content' => 'Content (630px)']);
});

it('falls back to Auto and Wide for a value it does not offer', function (mixed $value): void {
    expect(Module::background($value))->toBe('bg-auto')
        ->and(Module::width($value))->toBe('wide');
})->with(['bg-vivid', 'huge', '', null, 3, [['bg-gray']]]);

it('keeps every offered value', function (): void {
    expect(array_map([Module::class, 'background'], ['bg-white', 'bg-gray', 'bg-auto']))->toBe(['bg-white', 'bg-gray', 'bg-auto'])
        ->and(array_map([Module::class, 'width'], ['wide', 'content']))->toBe(['wide', 'content']);
});
