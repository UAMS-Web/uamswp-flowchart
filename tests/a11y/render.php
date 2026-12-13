<?php

/**
 * Render every fixture to a static HTML page, for the accessibility and reflow check
 * (docs/SPEC.md, section 7, cases 10 and 11).
 *
 * Runs with no WordPress: the few WordPress functions the Renderer and the
 * template call are shimmed below, and escaping uses htmlspecialchars(). The
 * real WordPress functions are exercised by the Integration suite.
 *
 * Usage: php tests/a11y/render.php <out-dir> [<theme-stylesheet>]
 *
 * With a theme stylesheet (the UAMS 2020 theme's `assets/css/app.css`), each
 * page loads it before the block's own and sets the block after a white theme
 * module, so the Auto background takes the theme's alternating gray. Each
 * fixture is written once per background. `referral-chart` is the referral
 * fixture with the chart Mermaid drew for it, so the check can see the chart
 * shown at full width and hidden at 320 pixels and under forced colors. Pages
 * already in the output folder are removed first, so the check never reads one
 * left by an earlier run.
 */

declare(strict_types=1);

use UAMSWeb\Flowchart\Fingerprint;
use UAMSWeb\Flowchart\Renderer;
use UAMSWeb\Flowchart\Sanitizer;

$root = dirname(__DIR__, 2);
$out = $argv[1] ?? '';
$theme_css = $argv[2] ?? '';

if ($out === '') {
    fwrite(STDERR, "Usage: php tests/a11y/render.php <out-dir> [<theme-stylesheet>]\n");
    exit(2);
}

if ($theme_css !== '' && ! is_readable($theme_css)) {
    fwrite(STDERR, "The theme stylesheet {$theme_css} cannot be read.\n");
    exit(2);
}

define('ABSPATH', $root.'/');

require $root.'/includes/autoload.php';

/**
 * A file URL for a local path, valid on Windows (`C:\\dir`) as well as macOS and Linux.
 */
function file_url(string $path): string
{
    $path = str_replace('\\', '/', $path);

    $encoded = str_replace('%3A', ':', implode('/', array_map(rawurlencode(...), explode('/', $path))));

    return 'file://'.(str_starts_with($path, '/') ? '' : '/').$encoded;
}

function esc_html(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
}

function esc_attr(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
}

function __(string $text, string $domain = 'default'): string
{
    return $text;
}

function esc_html_e(string $text, string $domain = 'default'): void
{
    echo esc_html($text);
}

if (! is_dir($out) && ! mkdir($out, 0777, true) && ! is_dir($out)) {
    fwrite(STDERR, "Cannot create {$out}.\n");
    exit(2);
}

foreach (glob($out.'/*.html') ?: [] as $stale) {
    unlink($stale);
}

$fixtures = [];

foreach (glob($root.'/tests/Fixtures/*.json') ?: [] as $file) {
    $name = basename($file, '.json');

    if ($name === 'expected') {
        continue;
    }

    $fixtures[$name] = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
}

$referral = $fixtures['referral'] ?? null;

if (! is_array($referral)) {
    fwrite(STDERR, "The referral fixture is missing.\n");
    exit(2);
}

$referral['chart'] = base64_encode(rtrim((string) file_get_contents($root.'/tests/Fixtures/referral.svg'), "\n"));
$referral['chartFingerprint'] = Fingerprint::of($referral['steps']);
$fixtures['referral-chart'] = $referral;

$style = $root.'/blocks/flowchart/style.css';
$theme_link = $theme_css === '' ? '' : '<link rel="stylesheet" href="'.esc_attr(file_url((string) realpath($theme_css))).'">';
$count = 0;

foreach ($fixtures as $name => $attributes) {
    foreach (['bg-white', 'bg-gray', 'bg-auto'] as $background) {
        $attributes['backgroundColor'] = $background;
        $id = 'fc-'.$name;
        $flowchart = Sanitizer::sanitize($attributes)['flowchart'];
        $wrapper = Renderer::wrapper($flowchart, $id);
        $class = 'wp-block-uamswp-flowchart '.$wrapper['class'];

        if (is_string($attributes['className'] ?? null)) {
            $class .= ' '.$attributes['className'];
        }

        $wrapper_attributes = 'class="'.esc_attr($class).'"'.(isset($wrapper['aria-labelledby']) ? ' aria-labelledby="'.esc_attr($wrapper['aria-labelledby']).'"' : '');
        $block = Renderer::render($flowchart, [], $id, $wrapper_attributes);

        // The theme's Auto alternation keys on the module before; a white one makes Auto gray, the harder case.
        $before = $theme_css === '' ? '' : '<section class="uams-module bg-white"><div class="container-fluid"><p>Theme module before the block.</p></div></section>';
        $after = $theme_css === '' ? '' : '<section class="uams-module bg-auto"><div class="container-fluid"><p>Theme module after the block.</p></div></section>';
        // A style no real page carries, so the check can show it reports a contrast failure.
        $planted = '<style>.uamswp-fc-test-low-contrast .uamswp-fc__step-title{color:#c8c8c8}</style>';

        $page = '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
            .'<title>'.esc_html($name.' '.$background).'</title>'.$theme_link
            .'<link rel="stylesheet" href="'.esc_attr(file_url((string) realpath($style))).'">'.$planted.'</head>'
            .'<body><main>'.$before.$block.$after.'</main></body></html>';

        file_put_contents($out.'/'.$name.'--'.$background.'.html', $page);
        $count++;
    }
}

echo "rendered {$count} page(s) to {$out}\n";
exit($count > 0 ? 0 : 1);
