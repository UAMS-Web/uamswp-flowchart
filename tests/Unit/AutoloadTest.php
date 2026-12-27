<?php

/**
 * The plugin's own autoloader, called directly.
 *
 * Composer's autoloader answers first in this suite, so nothing else here proves
 * that a deployed branch, which has no `vendor/`, can load a class. Each test
 * writes a throwaway class under `includes/` and removes it again.
 *
 * @see includes/autoload.php
 */

declare(strict_types=1);

const AUTOLOAD_TEST_PREFIX = 'UAMSWeb\\Flowchart\\';

/**
 * The closure includes/autoload.php registered.
 */
function autoload_test_loader(): Closure
{
    $file = realpath(dirname(__DIR__, 2).'/includes/autoload.php');
    $found = array_values(array_filter(
        spl_autoload_functions(),
        static fn (callable $loader): bool => $loader instanceof Closure
            && realpath((string) (new ReflectionFunction($loader))->getFileName()) === $file
    ));

    expect($found)->toHaveCount(1, 'includes/autoload.php registers exactly one autoloader.');

    return $found[0];
}

/**
 * Write a class under includes/, run the check, and remove the file and its folder.
 *
 * @param  Closure(string): void  $check  Receives the class name relative to the plugin's prefix.
 */
function autoload_test_with_probe(Closure $check): void
{
    $folder = 'Probe'.bin2hex(random_bytes(6));
    $directory = dirname(__DIR__, 2).'/includes/'.$folder;

    mkdir($directory);

    try {
        file_put_contents(
            $directory.'/Probe.php',
            "<?php\n\ndeclare(strict_types=1);\n\nnamespace ".AUTOLOAD_TEST_PREFIX.$folder.";\n\nfinal class Probe {}\n"
        );

        $check($folder.'\\Probe');
    } finally {
        @unlink($directory.'/Probe.php');
        rmdir($directory);
    }
}

it('loads a class under the prefix from the matching file below includes', function (): void {
    $loader = autoload_test_loader();

    autoload_test_with_probe(function (string $relative) use ($loader): void {
        $loader(AUTOLOAD_TEST_PREFIX.$relative);

        expect(class_exists(AUTOLOAD_TEST_PREFIX.$relative, false))->toBeTrue();
    });
});

it('loads nothing for a class outside the prefix', function (): void {
    $loader = autoload_test_loader();

    autoload_test_with_probe(function (string $relative) use ($loader): void {
        // Same length as the plugin's prefix, so only the prefix test keeps the file from loading.
        $loader(str_repeat('x', strlen(AUTOLOAD_TEST_PREFIX)).$relative);

        expect(class_exists(AUTOLOAD_TEST_PREFIX.$relative, false))->toBeFalse();
    });
});

it('ignores a class under the prefix that has no file', function (): void {
    autoload_test_loader()(AUTOLOAD_TEST_PREFIX.'NoSuchClass');

    expect(class_exists(AUTOLOAD_TEST_PREFIX.'NoSuchClass', false))->toBeFalse();
});
