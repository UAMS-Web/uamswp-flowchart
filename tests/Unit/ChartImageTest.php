<?php

/**
 * UAMSWeb\Flowchart\ChartImage (docs/SPEC.md, section 7, cases 5 and 6).
 *
 * @see includes/ChartImage.php
 */

declare(strict_types=1);

use UAMSWeb\Flowchart\ChartImage;
use UAMSWeb\Flowchart\Fingerprint;
use UAMSWeb\Flowchart\Tests\Support\Fixtures;

const CHART_SVG = '<svg xmlns="http://www.w3.org/2000/svg" width="640.4" height="720" viewBox="0 0 640.4 720"><text x="4" y="24">Step</text></svg>';

it('accepts a base64 SVG and keeps its bytes', function (): void {
    $chart = ChartImage::fromAttribute(base64_encode(CHART_SVG));

    expect($chart)->toBeInstanceOf(ChartImage::class)
        ->and($chart?->svg)->toBe(CHART_SVG)
        ->and($chart?->dataUri())->toBe('data:image/svg+xml;base64,'.base64_encode(CHART_SVG));
});

it('reads the size from width and height, rounded up', function (): void {
    $chart = ChartImage::fromAttribute(base64_encode(CHART_SVG));

    expect([$chart?->width, $chart?->height])->toBe([641, 720]);
});

it('reads the size from pixel lengths', function (): void {
    $chart = ChartImage::fromAttribute(base64_encode('<svg xmlns="http://www.w3.org/2000/svg" width="120px" height=" 40 px"/>'));

    expect([$chart?->width, $chart?->height])->toBe([120, 40]);
});

it('reads a width and height of one pixel without the viewBox', function (): void {
    $chart = ChartImage::fromAttribute(base64_encode('<svg xmlns="http://www.w3.org/2000/svg" width="1" height="1" viewBox="0 0 20 30"/>'));

    expect([$chart?->width, $chart?->height])->toBe([1, 1]);
});

it('falls back to the viewBox when width or height is not a length in pixels', function (string $svg, array $size): void {
    $chart = ChartImage::fromAttribute(base64_encode($svg));

    expect([$chart?->width, $chart?->height])->toBe($size);
})->with([
    'a percentage width' => ['<svg xmlns="http://www.w3.org/2000/svg" width="100%" viewBox="4 4 190.2, 543.4"/>', [191, 544]],
    'lengths in another unit' => ['<svg xmlns="http://www.w3.org/2000/svg" width="10em" height="20em" viewBox="0 0 30 40"/>', [30, 40]],
    'a zero width' => ['<svg xmlns="http://www.w3.org/2000/svg" width="0" height="10" viewBox="0 0 20 30"/>', [20, 30]],
    'a viewBox with spaces around it' => ['<svg xmlns="http://www.w3.org/2000/svg" viewBox=" 4 4 20 30 "/>', [20, 30]],
    'a viewBox of one pixel' => ['<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1 1"/>', [1, 1]],
    'no size at all' => ['<svg xmlns="http://www.w3.org/2000/svg"/>', [0, 0]],
    'a viewBox of three numbers' => ['<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10"/>', [0, 0]],
    'a viewBox with a word' => ['<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 wide 10"/>', [0, 0]],
    'a zero viewBox' => ['<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 0 10"/>', [0, 0]],
    'a zero viewBox height' => ['<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 0"/>', [0, 0]],
    'a viewBox width with a unit' => ['<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20px 30"/>', [0, 0]],
    'a viewBox height with a unit' => ['<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 30px"/>', [0, 0]],
    'a zero height' => ['<svg xmlns="http://www.w3.org/2000/svg" width="10" height="0" viewBox="0 0 20 30"/>', [20, 30]],
]);

it('returns null for a value that is not a chart (case 5)', function (mixed $value): void {
    expect(ChartImage::fromAttribute($value))->toBeNull();
})->with([
    'not a string' => [['x']],
    'empty' => [''],
    'not base64' => ['<svg xmlns="http://www.w3.org/2000/svg"/>'],
    'base64 of nothing' => ['===='],
    'base64 with a character outside the alphabet' => ['!'.base64_encode(CHART_SVG)],
    'not XML' => [base64_encode('<svg xmlns="http://www.w3.org/2000/svg"><g></svg>')],
    'not XML at all' => [base64_encode('just text')],
    'an html root' => [base64_encode('<html xmlns="http://www.w3.org/1999/xhtml"><body/></html>')],
    'an svg root in no namespace' => [base64_encode('<svg width="10" height="10"/>')],
    'an svg root in another namespace' => [base64_encode('<svg xmlns="http://example.com/svg"/>')],
    'another root in the SVG namespace' => [base64_encode('<g xmlns="http://www.w3.org/2000/svg"/>')],
    'a document type' => [base64_encode('<!DOCTYPE svg [<!ENTITY x "y">]><svg xmlns="http://www.w3.org/2000/svg">&x;</svg>')],
    'an external entity' => [base64_encode('<!DOCTYPE svg [<!ENTITY x SYSTEM "file:///etc/passwd">]><svg xmlns="http://www.w3.org/2000/svg">&x;</svg>')],
]);

it('returns null for an SVG over 200 KB, and accepts one at the limit (case 5)', function (): void {
    $open = '<svg xmlns="http://www.w3.org/2000/svg"><!--';
    $close = '--></svg>';
    $fill = ChartImage::MAX_BYTES - strlen($open) - strlen($close);
    $atLimit = $open.str_repeat('a', $fill).$close;

    expect(strlen($atLimit))->toBe(204_800)
        ->and(ChartImage::fromAttribute(base64_encode($atLimit)))->toBeInstanceOf(ChartImage::class)
        ->and(ChartImage::fromAttribute(base64_encode($open.str_repeat('a', $fill + 1).$close)))->toBeNull();
});

it('leaves libxml error handling as it found it', function (bool $before): void {
    $previous = libxml_use_internal_errors($before);
    libxml_clear_errors();
    ChartImage::fromAttribute(base64_encode('<svg'));

    // Read before restoring: turning internal errors off empties the buffer.
    $errors = libxml_get_errors();
    $state = libxml_use_internal_errors($previous);

    expect($state)->toBe($before)
        ->and($errors)->toBe([]);
})->with([true, false]);

it('shows a chart only beside the steps it was drawn from', function (): void {
    $attributes = Fixtures::attributes('referral');
    $attributes['chart'] = base64_encode(CHART_SVG);
    $attributes['chartFingerprint'] = Fingerprint::of($attributes['steps']);

    expect(ChartImage::forBlock($attributes)?->svg)->toBe(CHART_SVG);

    $attributes['chartFingerprint'] = strtoupper($attributes['chartFingerprint']);

    expect(ChartImage::forBlock($attributes)?->svg)->toBe(CHART_SVG);
});

it('shows no chart for the stale fixture (case 6)', function (): void {
    $attributes = Fixtures::attributes('stale');

    // The control: its chart passes on its own, so only the fingerprint can hide it.
    expect(ChartImage::fromAttribute($attributes['chart']))->toBeInstanceOf(ChartImage::class)
        ->and(ChartImage::forBlock($attributes))->toBeNull();
});

it('shows no chart when the fingerprint is missing or not a string', function (mixed $fingerprint): void {
    $attributes = Fixtures::attributes('referral');
    $attributes['chart'] = base64_encode(CHART_SVG);
    $attributes['chartFingerprint'] = $fingerprint;

    expect(ChartImage::forBlock($attributes))->toBeNull();
})->with([
    'empty' => [''],
    'missing' => [null],
    'a number' => [42],
]);

it('shows no chart when the fingerprint matches but the chart fails a check', function (): void {
    $attributes = Fixtures::attributes('referral');
    $attributes['chart'] = base64_encode('<html/>');
    $attributes['chartFingerprint'] = Fingerprint::of($attributes['steps']);

    expect(ChartImage::forBlock($attributes))->toBeNull();
});
