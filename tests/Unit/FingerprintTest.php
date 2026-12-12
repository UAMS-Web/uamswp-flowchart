<?php

/**
 * UAMSWeb\Flowchart\Fingerprint (docs/SPEC.md, section 7, case 2).
 *
 * The expected fingerprints in tests/Fixtures/expected.json come from a
 * separate implementation of section 4's definition; tests/js checks the
 * editor's copy in blocks/flowchart/fingerprint.js against the same values.
 *
 * @see includes/Fingerprint.php
 */

declare(strict_types=1);

use UAMSWeb\Flowchart\Fingerprint;
use UAMSWeb\Flowchart\Tests\Support\Fixtures;

// The separators section 4 of docs/SPEC.md names: file, group, record and unit.
const FS = "\x1C";
const GS = "\x1D";
const RS = "\x1E";
const US = "\x1F";

dataset('fixture names', fn (): array => Fixtures::names());

it('returns the expected fingerprint for each fixture', function (string $name): void {
    expect(Fingerprint::of(Fixtures::attributes($name)['steps']))->toBe(Fixtures::expected()[$name]['fingerprint']);
})->with('fixture names');

it('gives each fixture its own fingerprint, so a constant cannot pass them', function (): void {
    $values = array_map(fn (array $entry): string => $entry['fingerprint'], Fixtures::expected());

    expect(count($values))->toBeGreaterThanOrEqual(11)
        ->and(array_unique($values))->toHaveCount(count($values));
});

it('changes when one choice target changes', function (): void {
    $steps = Fixtures::attributes('decision')['steps'];
    $changed = $steps;
    $changed[0]['choices'][0]['target'] = 'h7j8';

    expect(Fingerprint::of($changed))->not->toBe(Fingerprint::of($steps));
});

// The intro is not an input at all: the fingerprint is taken from the steps alone.
it('does not change when details change', function (): void {
    $steps = Fixtures::attributes('referral')['steps'];
    $changed = $steps;
    $changed[0]['details'] = 'Something else entirely.';

    expect(Fingerprint::of($changed))->toBe(Fingerprint::of($steps));
});

it('changes with each field the chart shows', function (callable $edit): void {
    $steps = Fixtures::attributes('referral')['steps'];
    $original = Fingerprint::of($steps);

    expect(Fingerprint::of($edit($steps)))->not->toBe($original);
})->with([
    'a step id' => [function (array $steps): array {
        $steps[0]['id'] = 'zzzz';

        return $steps;
    }],
    'a title' => [function (array $steps): array {
        $steps[0]['title'] .= '!';

        return $steps;
    }],
    'a type' => [function (array $steps): array {
        $steps[0]['type'] = 'decision';

        return $steps;
    }],
    'a next target' => [function (array $steps): array {
        $steps[2]['next'] = 'end';

        return $steps;
    }],
    'a choice label' => [function (array $steps): array {
        $steps[1]['choices'][1]['label'] = 'Not yet';

        return $steps;
    }],
    'the order' => [array_reverse(...)],
]);

it('reads values that are not strings as empty, as the editor does', function (): void {
    expect(Fingerprint::input([['id' => 7, 'title' => ['x'], 'type' => null, 'next' => [], 'choices' => [['label' => 1, 'target' => true], 'x']]]))
        ->toBe("1\x1C\x1F\x1F\x1F\x1D\x1F\x1D\x1F");
});

it('reads a steps value that is not a list as no steps', function (mixed $steps): void {
    expect(Fingerprint::input($steps))->toBe("1\x1C");
})->with([
    'an object' => [['0' => ['id' => 'a'], 'x' => ['id' => 'b']]],
    'a string' => ['steps'],
    'null' => [null],
]);

it('reads a step that is a list as an empty step', function (): void {
    expect(Fingerprint::input([['a']]))->toBe("1\x1C\x1F\x1F\x1F");
});

it('joins steps with a record separator and leads choices with a group separator', function (): void {
    expect(Fingerprint::input([
        ['id' => 'a', 'title' => 'A', 'type' => 'decision', 'next' => '', 'choices' => [['label' => 'Y', 'target' => 'b']]],
        ['id' => 'b', 'title' => 'B', 'type' => 'next', 'next' => 'end'],
    ]))->toBe('1'.FS.'a'.US.'A'.US.'decision'.US.GS.'Y'.US.'b'.RS.'b'.US.'B'.US.'next'.US.'end');
});

it('is SHA-256 of the input as lowercase hex', function (): void {
    $steps = Fixtures::attributes('simple')['steps'];

    expect(Fingerprint::of($steps))->toBe(hash('sha256', Fingerprint::input($steps)))
        ->toMatch('/^[0-9a-f]{64}$/');
});
