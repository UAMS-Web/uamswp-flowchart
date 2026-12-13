<?php

/**
 * UAMSWeb\Flowchart\Sanitizer (docs/SPEC.md, section 7, case 8).
 *
 * @see includes/Sanitizer.php
 */

declare(strict_types=1);

use UAMSWeb\Flowchart\Fingerprint;
use UAMSWeb\Flowchart\Model\Choice;
use UAMSWeb\Flowchart\Model\Step;
use UAMSWeb\Flowchart\Model\Warning;
use UAMSWeb\Flowchart\Sanitizer;
use UAMSWeb\Flowchart\Tests\Support\Fixtures;

/**
 * A step as stored, with every field set.
 *
 * @param  array<mixed>  $choices  As stored, so a test can plant entries that are not choices, or key them.
 * @return array<string, mixed>
 */
function storedStep(string $id, string $title, string $type = 'next', string $next = '', array $choices = [], string $details = ''): array
{
    return ['id' => $id, 'title' => $title, 'details' => $details, 'type' => $type, 'next' => $next, 'choices' => $choices];
}

/**
 * The warning codes, in order.
 *
 * @param  list<Warning>  $warnings
 * @return list<string>
 */
function warningCodes(array $warnings): array
{
    return array_map(static fn (Warning $warning): string => $warning->code, $warnings);
}

it('holds the limits the spec sets', function (): void {
    expect([Sanitizer::MAX_STEPS, Sanitizer::MAX_CHOICES, Sanitizer::MAX_TITLE, Sanitizer::MAX_DETAILS, Sanitizer::MAX_LABEL])
        ->toBe([20, 4, 80, 300, 40]);
});

it('keeps 20 steps and 4 choices of the limits fixture, with a warning per drop (case 8)', function (): void {
    $result = Sanitizer::sanitize(Fixtures::attributes('limits'));
    $steps = $result['flowchart']->steps;

    expect($steps)->toHaveCount(20)
        ->and($steps[19]->id)->toBe('m20')
        ->and($steps[1]->choices)->toHaveCount(4)
        ->and($steps[1]->choices[3]->label)->toBe('Jonesboro')
        ->and(warningCodes($result['warnings']))->toBe([Warning::TOO_MANY_CHOICES, Warning::TOO_MANY_STEPS, Warning::TOO_MANY_STEPS])
        ->and($result['warnings'][0]->args)->toBe([2, 'Which campus are you visiting?', 5, 'Fort Smith', 4])
        ->and($result['warnings'][1]->args)->toBe([21, 'Step number 21', 20])
        ->and($result['warnings'][2]->args)->toBe([22, 'Step number 22', 20]);
});

it('keeps every valid fixture whole, with no warning', function (string $name): void {
    $attributes = Fixtures::attributes($name);
    $result = Sanitizer::sanitize($attributes);

    expect($result['warnings'])->toBe([])
        ->and($result['flowchart']->steps)->toHaveCount(count($attributes['steps']))
        ->and($result['flowchart']->title)->toBe($attributes['title']);
})->with(['simple', 'decision', 'referral', 'loop', 'long-text', 'hostile']);

it('reads every field of a step', function (): void {
    $result = Sanitizer::sanitize(['steps' => [
        storedStep('a', 'Ask', 'decision', 'ignored', [['label' => 'Yes', 'target' => 'b'], ['label' => 'No', 'target' => 'c']], 'Some details'),
        storedStep('b', 'Go on', 'next', 'end', [['label' => 'Ignored', 'target' => 'a']]),
    ]]);
    [$ask, $go] = $result['flowchart']->steps;

    expect([$ask->id, $ask->title, $ask->details, $ask->type, $ask->next])->toBe(['a', 'Ask', 'Some details', Step::TYPE_DECISION, ''])
        ->and(array_map(static fn (Choice $choice): array => [$choice->label, $choice->target], $ask->choices))->toBe([['Yes', 'b'], ['No', 'c']])
        ->and([$go->type, $go->next, $go->choices])->toBe([Step::TYPE_NEXT, 'end', []]);
});

it('makes any type other than decision a next step', function (mixed $type): void {
    $step = Sanitizer::sanitize(['steps' => [['title' => 'x', 'type' => $type, 'choices' => [['label' => 'a', 'target' => 'b']]]]])['flowchart']->steps[0];

    expect([$step->type, $step->choices])->toBe([Step::TYPE_NEXT, []]);
})->with(['next', 'Decision', 'other', null, 1]);

it('keeps text as typed, apart from control characters and runs of whitespace', function (): void {
    $title = "  Call <b>\"the\"</b>\tclinic\n\x07now  ";
    $step = Sanitizer::sanitize(['steps' => [['title' => $title, 'details' => "a\r\n\r\nb"]]])['flowchart']->steps[0];

    expect($step->title)->toBe('Call <b>"the"</b> clinic now')
        ->and($step->details)->toBe('a b');
});

it('makes a value that is not a string, or not UTF-8, empty text', function (mixed $value): void {
    $flowchart = Sanitizer::sanitize(['title' => $value, 'intro' => $value, 'steps' => [['id' => $value, 'title' => $value, 'next' => $value]]])['flowchart'];
    $step = $flowchart->steps[0];

    expect([$flowchart->title, $flowchart->intro, $step->id, $step->title, $step->next])->toBe(['', '', '', '', '']);
})->with(['a number' => [42], 'an array' => [['x']], 'null' => [null], 'not UTF-8' => ["\xC3\x28"]]);

it('cuts a long title, details or label to its limit from the start, with a warning', function (): void {
    $result = Sanitizer::sanitize(['steps' => [
        storedStep('a', 'T'.str_repeat('t', 80), 'decision', '', [['label' => 'L'.str_repeat('l', 40), 'target' => 'a'], ['label' => str_repeat('k', 40), 'target' => 'a']], 'D'.str_repeat('d', 300)),
    ]]);
    $step = $result['flowchart']->steps[0];
    $title = 'T'.str_repeat('t', 79);

    expect([$step->title, $step->details, $step->choices[0]->label, $step->choices[1]->label])
        ->toBe([$title, 'D'.str_repeat('d', 299), 'L'.str_repeat('l', 39), str_repeat('k', 40)])
        ->and(warningCodes($result['warnings']))->toBe([Warning::TITLE_TOO_LONG, Warning::DETAILS_TOO_LONG, Warning::LABEL_TOO_LONG])
        ->and($result['warnings'][0]->args)->toBe([1, 80])
        ->and($result['warnings'][1]->args)->toBe([1, $title, 300])
        ->and($result['warnings'][2]->args)->toBe([1, $title, 1, 40]);
});

it('reads steps and choices stored under keys rather than as a list', function (): void {
    $result = Sanitizer::sanitize(['steps' => [
        'first' => storedStep('a', 'Pick', 'decision', '', ['yes' => ['label' => 'Yes', 'target' => 'b'], 'no' => 'not a choice']),
        'second' => 'not a step',
        'third' => storedStep('b', 'Done'),
    ]]);

    expect(array_map(static fn (Step $step): string => $step->id, $result['flowchart']->steps))->toBe(['a', 'b'])
        ->and(array_map(static fn (Warning $warning): array => $warning->args, $result['warnings']))->toBe([[1, 'Pick', 2], [2]]);
});

it('counts characters, not bytes, against a limit', function (): void {
    $result = Sanitizer::sanitize(['steps' => [storedStep('a', str_repeat('é', 80))]]);

    expect($result['warnings'])->toBe([])
        ->and($result['flowchart']->steps[0]->title)->toBe(str_repeat('é', 80));
});

it('drops a step or choice that is not an object, with a warning, before applying the limits', function (): void {
    $steps = [
        'not a step',
        storedStep('a', 'Pick', 'decision', '', [['label' => 'x', 'target' => 'a'], ['not', 'a', 'choice'], 7, ['label' => 'y', 'target' => 'a']]),
        ['a', 'list'],
    ];

    foreach (range(1, 19) as $n) {
        $steps[] = storedStep('s'.$n, 'Step '.$n);
    }

    $result = Sanitizer::sanitize(['steps' => $steps]);
    $kept = $result['flowchart']->steps;

    expect($kept)->toHaveCount(20)
        ->and($kept[0]->id)->toBe('a')
        ->and(array_map(static fn (Choice $choice): string => $choice->label, $kept[0]->choices))->toBe(['x', 'y'])
        ->and(warningCodes($result['warnings']))->toBe([Warning::STEP_INVALID, Warning::CHOICE_INVALID, Warning::CHOICE_INVALID, Warning::STEP_INVALID])
        ->and(array_map(static fn (Warning $warning): array => $warning->args, $result['warnings']))->toBe([[1], [1, 'Pick', 2], [1, 'Pick', 3], [3]]);
});

it('reads no steps from a value that is not an array', function (mixed $steps): void {
    $result = Sanitizer::sanitize(['steps' => $steps]);

    expect([$result['flowchart']->steps, $result['warnings']])->toBe([[], []]);
})->with(['missing' => [null], 'a string' => ['steps'], 'a number' => [3]]);

it('reads the heading level from 2 to 5, else 2', function (mixed $level, int $expected): void {
    expect(Sanitizer::sanitize(['headingLevel' => $level])['flowchart']->level)->toBe($expected);
})->with([
    [3, 3], [4, 4], [5, 5], ['4', 4], [2, 2], [1, 2], [6, 2], ['four', 2], ['', 2], [null, 2], [4.0, 2], [' 4', 2], ['4a', 2],
]);

it('keeps the background and width the Module offers', function (): void {
    $flowchart = Sanitizer::sanitize(['backgroundColor' => 'bg-gray', 'contentWidth' => 'content'])['flowchart'];
    $fallback = Sanitizer::sanitize(['backgroundColor' => 'bg-red', 'contentWidth' => 'full'])['flowchart'];

    expect([$flowchart->background, $flowchart->width, $fallback->background, $fallback->width])->toBe(['bg-gray', 'content', 'bg-auto', 'wide']);
});

it('keeps the chart when its fingerprint matches and nothing was dropped or cut', function (): void {
    $attributes = Fixtures::attributes('referral');
    $attributes['chart'] = base64_encode((string) file_get_contents(__DIR__.'/../Fixtures/referral.svg'));
    $attributes['chartFingerprint'] = Fingerprint::of($attributes['steps']);

    expect(Sanitizer::sanitize($attributes)['flowchart']->chart?->width)->toBeGreaterThan(0);

    // The same chart, beside a title the Sanitizer cuts: the chart still shows the whole title, so it is dropped.
    $attributes['steps'][0]['title'] = str_repeat('x', 81);
    $attributes['chartFingerprint'] = Fingerprint::of($attributes['steps']);

    expect(Sanitizer::sanitize($attributes)['flowchart']->chart)->toBeNull();
});

it('shows no chart for the stale fixture (case 6)', function (): void {
    expect(Sanitizer::sanitize(Fixtures::attributes('stale'))['flowchart']->chart)->toBeNull();
});
