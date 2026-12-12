<?php

declare(strict_types=1);

namespace UAMSWeb\Flowchart;

use DOMDocument;
use DOMElement;

defined('ABSPATH') || exit;

/**
 * A stored chart, checked and ready to show as an image. Pure: no WordPress calls.
 *
 * The editor stores the chart Mermaid draws as an SVG, base64-encoded, in the
 * `chart` attribute, so `wp_kses` cannot strip it when a user without
 * `unfiltered_html` saves the post (docs/SPEC.md, section 4). The attribute
 * comes from post content, so it is checked before it is shown: it must
 * decode, be at most 200 KB, parse as XML without a document type, and have an
 * `svg` root. The page shows it only as an `<img>` data URI, never inline,
 * where a browser runs no script and loads nothing from it.
 */
final readonly class ChartImage
{
    /** The largest SVG shown, in bytes. */
    // A constant is evaluated at compile time, before coverage starts; ChartImageTest asserts its value.
    // @pest-mutate-ignore: IncrementInteger,DecrementInteger
    public const MAX_BYTES = 204_800;

    /** The SVG namespace a chart's root element must be in. */
    public const SVG_NAMESPACE = 'http://www.w3.org/2000/svg';

    private function __construct(
        public string $svg,
        public int $width,
        public int $height,
    ) {}

    /**
     * The chart to show for a block, or null when there is none to show.
     *
     * A chart is shown only when it passes the checks and its stored
     * fingerprint matches the one recomputed from the stored steps.
     *
     * @param  array<array-key, mixed>  $attributes
     */
    public static function forBlock(array $attributes): ?self
    {
        $stored = $attributes['chartFingerprint'] ?? null;

        if (! is_string($stored) || ! hash_equals(Fingerprint::of($attributes['steps'] ?? null), strtolower($stored))) {
            return null;
        }

        return self::fromAttribute($attributes['chart'] ?? null);
    }

    /**
     * A stored `chart` value as a chart, or null when it fails a check.
     */
    public static function fromAttribute(mixed $value): ?self
    {
        if (! is_string($value)) {
            return null;
        }

        $svg = base64_decode($value, true);

        if ($svg === false || $svg === '' || strlen($svg) > self::MAX_BYTES) {
            return null;
        }

        $root = self::root($svg);

        if (! $root instanceof DOMElement) {
            return null;
        }

        [$width, $height] = self::size($root);

        return new self($svg, $width, $height);
    }

    /**
     * The chart as a data URI for an `<img>` `src`.
     */
    public function dataUri(): string
    {
        return 'data:image/svg+xml;base64,'.base64_encode($this->svg);
    }

    /**
     * The SVG's root element, or null when the text is not an SVG document.
     *
     * Parsed with network access off and no entity substitution, and a
     * document type is refused, so nothing outside the text is read.
     *
     * @param  non-empty-string  $svg
     */
    private static function root(string $svg): ?DOMElement
    {
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $loaded = $document->loadXML($svg, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (! $loaded || $document->doctype instanceof \DOMDocumentType) {
            return null;
        }

        $root = $document->documentElement;

        // A document that loaded always has a root element; the check is for the type.
        // @pest-mutate-ignore: InstanceOfToTrue
        if (! $root instanceof DOMElement || $root->localName !== 'svg' || $root->namespaceURI !== self::SVG_NAMESPACE) {
            return null;
        }

        return $root;
    }

    /**
     * The chart's width and height in CSS pixels, rounded up.
     *
     * From the root's `width` and `height` when both are plain numbers or
     * pixel lengths, otherwise from the last two numbers of its `viewBox`,
     * otherwise zero, which the template leaves off the image.
     *
     * @return array{int, int}
     */
    private static function size(DOMElement $root): array
    {
        $width = self::length($root->getAttribute('width'));
        $height = self::length($root->getAttribute('height'));

        if ($width > 0 && $height > 0) {
            return [$width, $height];
        }

        $box = preg_split('/[\s,]+/', trim($root->getAttribute('viewBox')));

        if (is_array($box) && count($box) === 4 && is_numeric($box[2]) && is_numeric($box[3])) {
            $width = (int) ceil((float) $box[2]);
            $height = (int) ceil((float) $box[3]);

            if ($width > 0 && $height > 0) {
                return [$width, $height];
            }
        }

        return [0, 0];
    }

    /**
     * A `width` or `height` value in pixels, rounded up, or null when it is not a plain or pixel length.
     *
     * The cast reads the number at the start of the value, past any leading
     * whitespace, so it needs no capture of its own.
     */
    private static function length(string $value): ?int
    {
        if (preg_match('/^\s*\d+(?:\.\d+)?\s*(?:px)?\s*$/', $value) !== 1) {
            return null;
        }

        return (int) ceil((float) $value);
    }
}
