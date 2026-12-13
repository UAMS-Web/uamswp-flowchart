<?php

/**
 * UAMSWeb\Flowchart\Checker (docs/SPEC.md, section 7, case 8).
 *
 * @see includes/Checker.php
 */

declare(strict_types=1);

use UAMSWeb\Flowchart\Checker;
use UAMSWeb\Flowchart\Model\Problem;
use UAMSWeb\Flowchart\Sanitizer;
use UAMSWeb\Flowchart\Tests\Support\Fixtures;

/**
 * The problems the Checker reports for a set of attributes, as code, step, title and choice.
 *
 * @param  array<string, mixed>  $attributes
 * @return list<array{string, int, string, int}>
 */
function problemsFor(array $attributes): array
{
    $problems = Checker::check(Sanitizer::sanitize($attributes)['flowchart']);

    return array_map(static fn (Problem $problem): array => [$problem->code, $problem->step, $problem->title, $problem->choice], $problems);
}

/**
 * A flowchart of the given steps, with a title.
 *
 * @param  list<array<string, mixed>>  $steps
 * @return array<string, mixed>
 */
function titled(array $steps): array
{
    return ['title' => 'A flowchart', 'steps' => $steps];
}

/**
 * A step with every field set.
 *
 * @param  list<array{label: string, target: string}>  $choices
 * @return array<string, mixed>
 */
function checkStep(string $id, string $title = 'Step', string $type = 'next', string $next = '', array $choices = []): array
{
    return ['id' => $id, 'title' => $title, 'details' => '', 'type' => $type, 'next' => $next, 'choices' => $choices];
}

it('reports each problem in invalid.json once, naming the step (case 8)', function (): void {
    expect(problemsFor(Fixtures::attributes('invalid')))->toBe([
        [Problem::CHOICE_NO_TARGET, 2, 'Choose a path', 2],
        [Problem::TOO_FEW_CHOICES, 3, 'One choice only', 0],
        [Problem::STEP_NO_TITLE, 4, '', 0],
        [Problem::UNREACHABLE, 5, 'Nobody points here', 0],
    ]);
});

it('reports a flowchart that only loops once (case 8)', function (): void {
    expect(problemsFor(Fixtures::attributes('only-loop')))->toBe([[Problem::NO_END, 0, '', 0]]);
});

it('reports nothing for a valid fixture', function (string $name): void {
    expect(problemsFor(Fixtures::attributes($name)))->toBe([]);
})->with(['simple', 'decision', 'referral', 'loop', 'long-text', 'hostile', 'stale', 'limits', 'low-contrast']);

it('reports a missing title and no steps, and stops there', function (): void {
    expect(problemsFor([]))->toBe([[Problem::NO_TITLE, 0, '', 0], [Problem::NO_STEPS, 0, '', 0]])
        ->and(problemsFor(['title' => 'x']))->toBe([[Problem::NO_STEPS, 0, '', 0]])
        ->and(problemsFor(['steps' => [checkStep('a')]]))->toBe([[Problem::NO_TITLE, 0, '', 0]]);
});

it('reports a choice with no label, and one whose target is not a step', function (): void {
    expect(problemsFor(titled([
        checkStep('a', 'Pick', 'decision', '', [['label' => '', 'target' => 'b'], ['label' => 'Other', 'target' => 'gone']]),
        checkStep('b', 'Done', 'next', 'end'),
    ])))->toBe([
        [Problem::CHOICE_NO_LABEL, 1, 'Pick', 1],
        [Problem::CHOICE_NO_TARGET, 1, 'Pick', 2],
    ]);
});

it('treats a choice pointing at end as a choice with no step', function (): void {
    expect(problemsFor(titled([
        checkStep('a', 'Pick', 'decision', '', [['label' => 'Yes', 'target' => 'end'], ['label' => 'No', 'target' => 'b']]),
        checkStep('b', 'Done'),
    ])))->toBe([[Problem::CHOICE_NO_TARGET, 1, 'Pick', 1]]);
});

it('reports a next target that is not a step, and leaves the step after it unreached', function (): void {
    expect(problemsFor(titled([
        checkStep('a', 'First', 'next', 'gone'),
        checkStep('b', 'Second'),
    ])))->toBe([
        [Problem::NEXT_NO_TARGET, 1, 'First', 0],
        [Problem::UNREACHABLE, 2, 'Second', 0],
        [Problem::NO_END, 0, '', 0],
    ]);
});

it('counts a decision with no choices as too few', function (): void {
    expect(problemsFor(titled([checkStep('a', 'Pick', 'decision'), checkStep('b', 'Done')])))->toBe([
        [Problem::TOO_FEW_CHOICES, 1, 'Pick', 0],
        [Problem::UNREACHABLE, 2, 'Done', 0],
        [Problem::NO_END, 0, '', 0],
    ]);
});

it('reaches a step only through a jump, a choice, or the step above', function (): void {
    expect(problemsFor(titled([
        checkStep('a', 'Start', 'next', 'c'),
        checkStep('b', 'Skipped'),
        checkStep('c', 'Pick', 'decision', '', [['label' => 'Yes', 'target' => 'd'], ['label' => 'No', 'target' => 'a']]),
        checkStep('d', 'Done', 'next', 'end'),
    ])))->toBe([[Problem::UNREACHABLE, 2, 'Skipped', 0]]);
});

it('finds an end through a loop that has a way out', function (): void {
    expect(problemsFor(Fixtures::attributes('loop')))->toBe([]);
});

it('reads the first of two steps that share an id, and none with an empty id', function (): void {
    $steps = Sanitizer::sanitize(titled([checkStep(''), checkStep('a'), checkStep('a'), checkStep('b')]))['flowchart']->steps;

    expect(Checker::positions($steps))->toBe(['a' => 1, 'b' => 3]);
});

it('works out where a next step goes', function (string $next, int $index, int|string|null $expected): void {
    $steps = Sanitizer::sanitize(titled([checkStep('a'), checkStep('b', 'Step', 'next', $next), checkStep('c')]))['flowchart']->steps;

    expect(Checker::nextOf($steps, $index, Checker::positions($steps)))->toBe($expected);
})->with([
    'the step below' => ['', 1, 2],
    // Literals, not Step::END: a class named in a dataset loads before coverage starts.
    'the end, named' => ['end', 1, 'end'],
    'the end, from the last step' => ['', 2, 'end'],
    'a step above' => ['a', 1, 0],
    'a step that is not there' => ['gone', 1, null],
]);

it('names no step, title or choice unless given one', function (): void {
    $problem = new Problem(Problem::NO_END);

    expect([$problem->step, $problem->title, $problem->choice])->toBe([0, '', 0]);
});
