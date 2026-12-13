<?php

/**
 * The editor's checks and the server's agree (docs/SPEC.md, section 7, case 12).
 *
 * tests/Fixtures/checks/expected.json records what the Sanitizer and Checker
 * return for every fixture and for edge cases. This file holds PHP to it, and
 * tests/js/checks.test.js holds blocks/flowchart/checks.js to it, so the
 * editor locks saving on exactly the problems the page would report.
 *
 * @see includes/Checker.php
 * @see blocks/flowchart/checks.js
 */

declare(strict_types=1);

use UAMSWeb\Flowchart\Checker;
use UAMSWeb\Flowchart\Model\Problem;
use UAMSWeb\Flowchart\Sanitizer;
use UAMSWeb\Flowchart\Tests\Support\Fixtures;

/**
 * The shared record of expected problems.
 *
 * @return array{fixtures: array<string, array<string, mixed>>, cases: array<string, array<string, mixed>>}
 */
function checksRecord(): array
{
    $decoded = json_decode((string) file_get_contents(__DIR__.'/../Fixtures/checks/expected.json'), true);

    expect($decoded)->toBeArray();

    /** @var array{fixtures: array<string, array<string, mixed>>, cases: array<string, array<string, mixed>>} $decoded */
    return $decoded;
}

/**
 * What the Sanitizer and Checker return for a set of attributes, in the record's shape.
 *
 * @param  array<array-key, mixed>  $attributes
 * @return array{warnings: int, problems: list<array{code: string, step: int, title: string, choice: int}>}
 */
function checksFor(array $attributes): array
{
    $result = Sanitizer::sanitize($attributes);

    return [
        'warnings' => count($result['warnings']),
        'problems' => array_map(
            static fn (Problem $problem): array => ['code' => $problem->code, 'step' => $problem->step, 'title' => $problem->title, 'choice' => $problem->choice],
            Checker::check($result['flowchart']),
        ),
    ];
}

it('records every fixture, and only the fixtures', function (): void {
    $names = Fixtures::names();
    sort($names);
    $recorded = array_keys(checksRecord()['fixtures']);
    sort($recorded);

    expect($recorded)->toBe($names)
        ->and(count($names))->toBeGreaterThanOrEqual(11);
});

it('returns the recorded problems and warnings for each fixture', function (string $name): void {
    expect(checksFor(Fixtures::attributes($name)))->toBe(checksRecord()['fixtures'][$name]);
})->with(fn (): array => Fixtures::names());

it('returns the recorded problems and warnings for each edge case', function (): void {
    $cases = checksRecord()['cases'];

    expect(count($cases))->toBeGreaterThanOrEqual(14);

    foreach ($cases as $name => $case) {
        /** @var array<array-key, mixed> $attributes */
        $attributes = is_array($case['attributes']) ? $case['attributes'] : [];

        expect(checksFor($attributes))->toBe(['warnings' => $case['warnings'], 'problems' => $case['problems']], 'case '.$name);
    }
});
