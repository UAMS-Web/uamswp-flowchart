<?php

/**
 * The fixtures in tests/Fixtures, for both suites.
 */

declare(strict_types=1);

namespace UAMSWeb\Flowchart\Tests\Support;

use RuntimeException;

final class Fixtures
{
    /**
     * A fixture's block attributes.
     *
     * @return array<string, mixed>
     */
    public static function attributes(string $name): array
    {
        return self::read($name.'.json');
    }

    /**
     * The expected fingerprint and Mermaid definition of every fixture, keyed by name.
     *
     * @return array<string, array{fingerprint: string, mermaid: string}>
     */
    public static function expected(): array
    {
        /** @var array<string, array{fingerprint: string, mermaid: string}> */
        return self::read('expected.json');
    }

    /**
     * Every fixture's name.
     *
     * @return list<string>
     */
    public static function names(): array
    {
        return array_keys(self::expected());
    }

    /**
     * A JSON file in tests/Fixtures, decoded.
     *
     * @return array<string, mixed>
     */
    private static function read(string $file): array
    {
        $decoded = json_decode((string) file_get_contents(__DIR__.'/../Fixtures/'.$file), true);

        if (! is_array($decoded)) {
            throw new RuntimeException('Fixture '.$file.' is not a JSON object.');
        }

        return $decoded;
    }
}
