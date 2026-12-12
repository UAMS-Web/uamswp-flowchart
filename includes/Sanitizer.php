<?php

declare(strict_types=1);

namespace UAMSWeb\Flowchart;

use UAMSWeb\Flowchart\Model\Choice;
use UAMSWeb\Flowchart\Model\Flowchart;
use UAMSWeb\Flowchart\Model\Step;
use UAMSWeb\Flowchart\Model\Warning;

defined('ABSPATH') || exit;

/**
 * Block attributes to a Flowchart, plus a warning for everything dropped or shortened. Pure: no WordPress calls.
 *
 * Attributes arrive from post content, so any of them can be missing, of the
 * wrong type or hostile. Text is kept as typed, apart from control characters
 * and runs of whitespace, and the template escapes it: a `<` in a title is
 * shown as a `<`, the way the chart draws it.
 *
 * The chart is kept only when nothing was dropped or shortened. The chart
 * was drawn from the steps as stored, so it would show a step or a title
 * the list no longer has.
 */
final class Sanitizer
{
    /** The most steps a flowchart shows. */
    // A constant is evaluated at compile time, before coverage starts; SanitizerTest asserts its value.
    // @pest-mutate-ignore: IncrementInteger,DecrementInteger
    public const MAX_STEPS = 20;

    /** The most choices a decision shows. */
    // A constant is evaluated at compile time, before coverage starts; SanitizerTest asserts its value.
    // @pest-mutate-ignore: IncrementInteger,DecrementInteger
    public const MAX_CHOICES = 4;

    /** The longest step title, in characters. */
    // A constant is evaluated at compile time, before coverage starts; SanitizerTest asserts its value.
    // @pest-mutate-ignore: IncrementInteger,DecrementInteger
    public const MAX_TITLE = 80;

    /** The longest step details, in characters. */
    // A constant is evaluated at compile time, before coverage starts; SanitizerTest asserts its value.
    // @pest-mutate-ignore: IncrementInteger,DecrementInteger
    public const MAX_DETAILS = 300;

    /** The longest choice label, in characters. */
    // A constant is evaluated at compile time, before coverage starts; SanitizerTest asserts its value.
    // @pest-mutate-ignore: IncrementInteger,DecrementInteger
    public const MAX_LABEL = 40;

    /**
     * Check a block's attributes.
     *
     * @param  array<array-key, mixed>  $attributes
     * @return array{flowchart: Flowchart, warnings: list<Warning>}
     */
    public static function sanitize(array $attributes): array
    {
        $warnings = [];
        $steps = self::steps($attributes['steps'] ?? null, $warnings);

        $flowchart = new Flowchart(
            title: self::text($attributes['title'] ?? null),
            level: self::level($attributes['headingLevel'] ?? null),
            intro: self::text($attributes['intro'] ?? null),
            steps: $steps,
            chart: $warnings === [] ? ChartImage::forBlock($attributes) : null,
            background: Module::background($attributes['backgroundColor'] ?? null),
            width: Module::width($attributes['contentWidth'] ?? null),
        );

        return ['flowchart' => $flowchart, 'warnings' => $warnings];
    }

    /**
     * The steps worth showing, at most MAX_STEPS of them.
     *
     * A step that is not an object is dropped first, so it does not use up
     * one of the places.
     *
     * @param  list<Warning>  $warnings
     * @return list<Step>
     */
    private static function steps(mixed $value, array &$warnings): array
    {
        $steps = [];

        foreach (self::items($value) as $position => $item) {
            if (! is_array($item) || array_is_list($item)) {
                $warnings[] = new Warning(Warning::STEP_INVALID, [$position]);

                continue;
            }

            $steps[] = self::step($item, count($steps) + 1, $warnings);
        }

        foreach (array_slice($steps, self::MAX_STEPS, null, true) as $index => $dropped) {
            $warnings[] = new Warning(Warning::TOO_MANY_STEPS, [$index + 1, $dropped->title, self::MAX_STEPS]);
        }

        return array_slice($steps, 0, self::MAX_STEPS);
    }

    /**
     * One step.
     *
     * @param  array<array-key, mixed>  $item
     * @param  int  $position  The step's number in the list.
     * @param  list<Warning>  $warnings
     */
    private static function step(array $item, int $position, array &$warnings): Step
    {
        $title = self::text($item['title'] ?? null);
        $details = self::text($item['details'] ?? null);

        if (mb_strlen($title) > self::MAX_TITLE) {
            $title = mb_substr($title, 0, self::MAX_TITLE);
            $warnings[] = new Warning(Warning::TITLE_TOO_LONG, [$position, self::MAX_TITLE]);
        }

        if (mb_strlen($details) > self::MAX_DETAILS) {
            $details = mb_substr($details, 0, self::MAX_DETAILS);
            $warnings[] = new Warning(Warning::DETAILS_TOO_LONG, [$position, $title, self::MAX_DETAILS]);
        }

        $decision = ($item['type'] ?? null) === Step::TYPE_DECISION;

        return new Step(
            id: self::text($item['id'] ?? null),
            title: $title,
            details: $details,
            type: $decision ? Step::TYPE_DECISION : Step::TYPE_NEXT,
            next: $decision ? '' : self::text($item['next'] ?? null),
            choices: $decision ? self::choices($item['choices'] ?? null, $position, $title, $warnings) : [],
        );
    }

    /**
     * A decision's choices, at most MAX_CHOICES of them.
     *
     * @param  int  $step  The decision's number in the list.
     * @param  list<Warning>  $warnings
     * @return list<Choice>
     */
    private static function choices(mixed $value, int $step, string $title, array &$warnings): array
    {
        $choices = [];

        foreach (self::items($value) as $position => $item) {
            if (! is_array($item) || array_is_list($item)) {
                $warnings[] = new Warning(Warning::CHOICE_INVALID, [$step, $title, $position]);

                continue;
            }

            $label = self::text($item['label'] ?? null);

            if (mb_strlen($label) > self::MAX_LABEL) {
                $label = mb_substr($label, 0, self::MAX_LABEL);
                $warnings[] = new Warning(Warning::LABEL_TOO_LONG, [$step, $title, count($choices) + 1, self::MAX_LABEL]);
            }

            $choices[] = new Choice($label, self::text($item['target'] ?? null));
        }

        foreach (array_slice($choices, self::MAX_CHOICES, null, true) as $index => $dropped) {
            $warnings[] = new Warning(Warning::TOO_MANY_CHOICES, [$step, $title, $index + 1, $dropped->label, self::MAX_CHOICES]);
        }

        return array_slice($choices, 0, self::MAX_CHOICES);
    }

    /**
     * The entries of a list attribute, keyed by their 1-based position, or none when it is not an array.
     *
     * @return array<int, mixed>
     */
    private static function items(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        $items = [];

        foreach (array_values($value) as $index => $item) {
            $items[$index + 1] = $item;
        }

        return $items;
    }

    /**
     * A heading level from 2 to 5, else 2.
     */
    private static function level(mixed $value): int
    {
        $level = match (true) {
            is_int($value) => $value,
            is_string($value) && ctype_digit($value) => (int) $value,
            default => null,
        };

        // 2 is both the lowest level allowed and the fallback.
        return in_array($level, [3, 4, 5], true) ? $level : 2;
    }

    /**
     * Plain text: a string with control characters and runs of whitespace made one space, and trimmed.
     *
     * Anything that is not a string, and a string that is not valid UTF-8, is ''.
     */
    private static function text(mixed $value): string
    {
        if (! is_string($value)) {
            return '';
        }

        // preg_replace() returns null for text that is not valid UTF-8, which is then dropped.
        return trim(preg_replace('/[\s\p{Cc}]+/u', ' ', $value) ?? '');
    }
}
