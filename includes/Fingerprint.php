<?php

declare(strict_types=1);

namespace UAMSWeb\Flowchart;

defined('ABSPATH') || exit;

/**
 * The fingerprint of the steps a chart was drawn from. Pure: no WordPress calls.
 *
 * The same fingerprint as blocks/flowchart/fingerprint.js, which the editor
 * stores in `chartFingerprint` beside the chart it draws. The page recomputes
 * it from the stored `steps` attribute and shows the chart only when the two
 * match, so a chart is never shown beside steps it was not drawn from.
 *
 * The input is the version `1`, then for each step, in order, its id, title,
 * type and next target, then each choice's label and target, read from the
 * stored attribute as it is. Fields are joined with U+001F, a step's choices
 * are each led by U+001D, steps are joined with U+001E, and the version is
 * followed by U+001C. A value that is not a string counts as an empty one.
 * `details` and the intro are left out, because the chart does not show them.
 */
final class Fingerprint
{
    /** The version that leads the input, so a later change to the input cannot match an old chart. */
    public const VERSION = '1';

    /**
     * The fingerprint of a `steps` attribute: SHA-256 of the input, as lowercase hex.
     */
    public static function of(mixed $steps): string
    {
        return hash('sha256', self::input($steps));
    }

    /**
     * The text the fingerprint is the hash of.
     */
    public static function input(mixed $steps): string
    {
        $records = [];

        foreach (self::items($steps) as $value) {
            $step = self::record($value);
            $record = implode("\x1F", [
                self::text($step['id'] ?? null),
                self::text($step['title'] ?? null),
                self::text($step['type'] ?? null),
                self::text($step['next'] ?? null),
            ]);

            foreach (self::items($step['choices'] ?? null) as $item) {
                $choice = self::record($item);
                $record .= "\x1D".self::text($choice['label'] ?? null)."\x1F".self::text($choice['target'] ?? null);
            }

            $records[] = $record;
        }

        return self::VERSION."\x1C".implode("\x1E", $records);
    }

    /**
     * A value as a list of items: a list as it is, anything else empty.
     *
     * An array with string keys is not a list, as a JSON object is not an array in the editor.
     *
     * @return list<mixed>
     */
    private static function items(mixed $value): array
    {
        return is_array($value) && array_is_list($value) ? $value : [];
    }

    /**
     * A value as a step or choice: an array with string keys, or an empty one.
     *
     * A list is not a record, as a JSON array is not an object in the editor.
     *
     * @return array<array-key, mixed>
     */
    private static function record(mixed $value): array
    {
        return is_array($value) && ! array_is_list($value) ? $value : [];
    }

    /**
     * A value as text: a string as it is, anything else empty.
     */
    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }
}
