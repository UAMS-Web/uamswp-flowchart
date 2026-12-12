<?php

/**
 * UAMSWeb\Flowchart\Plugin, with WordPress mocked.
 *
 * @see includes/Plugin.php
 */

declare(strict_types=1);

use Brain\Monkey\Functions;
use UAMSWeb\Flowchart\Plugin;
use UAMSWeb\Flowchart\Tests\Support\Fixtures;

use function Brain\Monkey\Actions\expectAdded;

beforeEach(function (): void {
    if (! defined('UAMSWP_FLOWCHART_FILE')) {
        define('UAMSWP_FLOWCHART_FILE', '/plugins/uamswp-flowchart/uamswp-flowchart.php');
        define('UAMSWP_FLOWCHART_VERSION', '0.1.0');
    }
});

it('registers its hooks on boot', function (): void {
    expectAdded('init')->once()->with([Plugin::class, 'load_textdomain']);
    expectAdded('init')->once()->with([Plugin::class, 'register_block']);

    Plugin::boot();
});

it('loads the translations from the languages folder', function (): void {
    Functions\when('plugin_basename')->justReturn('uamswp-flowchart/uamswp-flowchart.php');
    Functions\expect('load_plugin_textdomain')
        ->once()
        ->with('uamswp-flowchart', false, 'uamswp-flowchart/languages');

    Plugin::load_textdomain();
});

it('registers the block from its block.json folder with a render callback, then versions its stylesheet', function (): void {
    Functions\expect('wp_styles')->atLeast()->once()->andReturn((object) ['registered' => []]);
    Functions\expect('register_block_type')
        ->once()
        ->with('/plugins/uamswp-flowchart/blocks/flowchart', ['render_callback' => [Plugin::class, 'render_block']]);

    Plugin::register_block();
});

it('versions the stylesheet by its file\'s modification time', function (): void {
    $dir = sys_get_temp_dir().'/uamswp-fc-styles-'.getmypid();
    @mkdir($dir);
    file_put_contents($dir.'/style.css', '');
    clearstatcache();
    $styles = (object) ['registered' => ['uamswp-flowchart-style' => (object) ['ver' => 'old']]];
    Functions\when('wp_styles')->justReturn($styles);

    Plugin::version_stylesheet($dir);

    expect($styles->registered['uamswp-flowchart-style']->ver)->toBe((string) filemtime($dir.'/style.css'))
        ->and($styles->registered['uamswp-flowchart-style']->ver)->not->toBe('old');

    unlink($dir.'/style.css');
    rmdir($dir);
});

it('leaves the version alone when the stylesheet is missing or not registered', function (): void {
    $dir = sys_get_temp_dir().'/uamswp-fc-styles-missing-'.getmypid();
    @mkdir($dir);
    $styles = (object) ['registered' => ['uamswp-flowchart-style' => (object) ['ver' => 'old']]];
    Functions\when('wp_styles')->justReturn($styles);

    Plugin::version_stylesheet($dir);
    file_put_contents($dir.'/style.css', '');
    $unregistered = (object) ['registered' => []];
    Functions\when('wp_styles')->justReturn($unregistered);
    Plugin::version_stylesheet($dir);

    expect($styles->registered['uamswp-flowchart-style']->ver)->toBe('old')
        ->and($unregistered->registered)->toBe([]);

    unlink($dir.'/style.css');
    rmdir($dir);
});

it('declares the attributes the spec lists, with their defaults, and its stylesheet', function (): void {
    $metadata = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/blocks/flowchart/block.json'), true);

    expect($metadata['style'] ?? null)->toBe('file:./style.css')
        ->and(array_map(static fn (array $attribute): array => [$attribute['type'], $attribute['default']], $metadata['attributes'] ?? []))->toBe([
            'title' => ['string', ''],
            'headingLevel' => ['integer', 2],
            'intro' => ['string', ''],
            'steps' => ['array', []],
            'chart' => ['string', ''],
            'chartFingerprint' => ['string', ''],
            'backgroundColor' => ['string', 'bg-auto'],
            'contentWidth' => ['string', 'wide'],
        ]);
});

it('renders the block with a unique id, the anchor, and no notes for a visitor', function (): void {
    Functions\stubTranslationFunctions();
    Functions\stubEscapeFunctions();
    Functions\expect('wp_unique_id')->once()->with('uamswp-fc-')->andReturn('uamswp-fc-7');
    Functions\when('sanitize_html_class')->returnArg();
    Functions\when('wp_is_serving_rest_request')->justReturn(false);
    Functions\when('current_user_can')->justReturn(true);
    Functions\expect('get_block_wrapper_attributes')
        ->once()
        ->with([
            'class' => 'uamswp-fc uams-module alignfull bg-auto uamswp-fc--wide',
            'aria-labelledby' => 'uamswp-fc-7-h',
            'id' => 'my-anchor',
        ])
        ->andReturn('class="wrapped"');

    $html = Plugin::render_block([...Fixtures::attributes('invalid'), 'anchor' => 'my-anchor']);

    expect($html)->toContain('<section class="wrapped">')
        ->and($html)->toContain('id="uamswp-fc-7-s1"')
        ->and($html)->not->toContain('uamswp-fc__notes');
});

it('shows the problems and then the warnings in the editor preview', function (): void {
    Functions\stubTranslationFunctions();
    Functions\stubEscapeFunctions();
    Functions\when('wp_unique_id')->justReturn('uamswp-fc-8');
    Functions\when('sanitize_html_class')->justReturn('');
    Functions\when('wp_is_serving_rest_request')->justReturn(true);
    Functions\when('current_user_can')->justReturn(true);
    Functions\expect('get_block_wrapper_attributes')
        ->once()
        ->with(Mockery::on(static fn (array $wrapper): bool => ! isset($wrapper['id'])))
        ->andReturn('');

    $attributes = Fixtures::attributes('invalid');
    $attributes['steps'][] = 'not a step';
    $html = Plugin::render_block([...$attributes, 'anchor' => '"><x']);

    expect($html)->toContain('uamswp-fc__notes')
        ->and(substr_count($html, 'does not go to a step'))->toBe(1)
        ->and(substr_count($html, 'fewer than two choices'))->toBe(1)
        ->and(substr_count($html, 'has no title'))->toBe(1)
        ->and(substr_count($html, 'cannot be reached'))->toBe(1)
        ->and(substr_count($html, 'Entry 6 in the steps is not a step'))->toBe(1)
        ->and($html)->toMatch('/cannot be reached.*Entry 6 in the steps/s');
});

it('ignores an anchor that is not a string', function (): void {
    Functions\stubTranslationFunctions();
    Functions\stubEscapeFunctions();
    Functions\when('wp_unique_id')->justReturn('uamswp-fc-3');
    Functions\expect('sanitize_html_class')->never();
    Functions\when('wp_is_serving_rest_request')->justReturn(false);
    Functions\expect('get_block_wrapper_attributes')
        ->once()
        ->with(Mockery::on(static fn (array $wrapper): bool => ! array_key_exists('id', $wrapper)))
        ->andReturn('');

    expect(Plugin::render_block([...Fixtures::attributes('simple'), 'anchor' => 42]))->toContain('uamswp-fc-3-s1');
});

it('renders nothing on the page for a block with no steps, and its notes in the preview', function (): void {
    Functions\stubTranslationFunctions();
    Functions\stubEscapeFunctions();
    Functions\when('wp_unique_id')->justReturn('uamswp-fc-9');
    Functions\when('get_block_wrapper_attributes')->justReturn('');
    Functions\when('current_user_can')->justReturn(true);
    Functions\when('wp_is_serving_rest_request')->justReturn(false);

    expect(Plugin::render_block(['title' => 'Untouched']))->toBe('');

    Functions\when('wp_is_serving_rest_request')->justReturn(true);
    $preview = Plugin::render_block([]);

    expect($preview)->toContain('Add a title.')
        ->and($preview)->toContain('Add a step.');
});

it('shows notes only to someone who can edit posts, through the block renderer', function (bool $rest, bool $can_edit, bool $shown): void {
    Functions\when('wp_is_serving_rest_request')->justReturn($rest);
    Functions\when('current_user_can')->justReturn($can_edit);

    expect(Plugin::is_editor_preview())->toBe($shown);
})->with([
    'an editor in the preview' => [true, true, true],
    'a visitor through the REST API' => [true, false, false],
    'an editor on the page' => [false, true, false],
]);

it('names the block as its block.json does', function (): void {
    $metadata = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/blocks/flowchart/block.json'), true);

    expect($metadata)->toBeArray()
        ->and($metadata['name'] ?? null)->toBe(Plugin::BLOCK)
        ->and($metadata['textdomain'] ?? null)->toBe('uamswp-flowchart');
});

it('records the version on activation and deletes nothing', function (): void {
    Functions\expect('add_option')->once()->with('uamswp_flowchart_version', '0.1.0', '', false);
    Functions\expect('delete_option')->never();

    Plugin::activate();
});

it('deletes nothing on deactivation', function (): void {
    Functions\expect('wp_clear_scheduled_hook')->once()->with('uamswp_flowchart_cron');
    Functions\expect('delete_option')->never();

    Plugin::deactivate();
});
