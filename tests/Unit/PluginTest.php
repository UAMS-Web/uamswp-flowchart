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
    expectAdded('enqueue_block_editor_assets')->once()->with([Plugin::class, 'editor_data']);

    Plugin::boot();
});

it('loads the translations from the languages folder', function (): void {
    Functions\when('plugin_basename')->justReturn('uamswp-flowchart/uamswp-flowchart.php');
    Functions\expect('load_plugin_textdomain')
        ->once()
        ->with('uamswp-flowchart', false, 'uamswp-flowchart/languages');

    Plugin::load_textdomain();
});

it('registers the helper scripts, then the block with a render callback, then versions its stylesheets', function (): void {
    $calls = [];
    Functions\when('plugins_url')->alias(static fn (string $path, string $file): string => 'https://example.test/wp-content/plugins/uamswp-flowchart/'.$path);
    Functions\when('wp_register_script')->alias(static function (string $handle, string $src, array $deps, string $ver, bool $in_footer) use (&$calls): bool {
        $calls[] = ['script', $handle, $src, $deps, $ver, $in_footer];

        return true;
    });
    Functions\when('register_block_type')->alias(static function (string $dir, array $args) use (&$calls): bool {
        $calls[] = ['block', $dir, $args];

        return true;
    });
    Functions\when('wp_styles')->alias(static function () use (&$calls): object {
        $calls[] = ['styles'];

        return (object) ['registered' => []];
    });

    Plugin::register_block();

    $base = 'https://example.test/wp-content/plugins/uamswp-flowchart/blocks/flowchart/';
    expect(array_slice($calls, 0, 4))->toBe([
        ['script', 'uamswp-flowchart-mermaid-source', $base.'mermaid-source.js', [], '0.1.0', false],
        ['script', 'uamswp-flowchart-fingerprint', $base.'fingerprint.js', [], '0.1.0', false],
        ['script', 'uamswp-flowchart-checks', $base.'checks.js', [], '0.1.0', false],
        ['block', '/plugins/uamswp-flowchart/blocks/flowchart', ['render_callback' => [Plugin::class, 'render_block']]],
    ])->and(array_slice($calls, 4))->not->toBe([])
        ->and(array_unique(array_column(array_slice($calls, 4), 0)))->toBe(['styles']);
});

it('versions each helper script by its file, and Mermaid\'s address by its file', function (): void {
    $root = sys_get_temp_dir().'/uamswp-fc-plugin-'.getmypid();
    @mkdir($root.'/blocks/flowchart', 0777, true);
    @mkdir($root.'/assets/vendor/mermaid', 0777, true);
    // Each file gets its own past time, so a version read from the folder, or
    // from another file, cannot match the one read from the right file.
    $stamp = 1_000_000_000;
    foreach (Plugin::helper_scripts() as $file) {
        file_put_contents($root.'/blocks/flowchart/'.$file, '');
        touch($root.'/blocks/flowchart/'.$file, $stamp += 1000);
    }
    file_put_contents($root.'/assets/vendor/mermaid/mermaid.min.js', '');
    touch($root.'/assets/vendor/mermaid/mermaid.min.js', $stamp + 1000);
    clearstatcache();
    expect(filemtime($root.'/assets/vendor/mermaid/mermaid.min.js'))->not->toBe(filemtime($root.'/assets/vendor/mermaid'))
        ->and(filemtime($root.'/blocks/flowchart/checks.js'))->not->toBe(filemtime($root.'/blocks/flowchart'));
    $versions = [];
    $inline = [];
    Functions\stubTranslationFunctions();
    Functions\when('plugins_url')->alias(static fn (string $path, string $file): string => 'https://example.test/'.basename(dirname($file)).'/'.$path);
    Functions\when('wp_register_script')->alias(static function (string $handle, string $src, array $deps, string $ver) use (&$versions): bool {
        $versions[$handle] = [$src, $ver];

        return true;
    });
    Functions\when('register_block_type')->justReturn(true);
    Functions\when('wp_styles')->justReturn((object) ['registered' => []]);
    Functions\when('add_query_arg')->alias(static fn (string $key, string $value, string $url): string => $url.'?'.$key.'='.$value);
    Functions\when('wp_json_encode')->alias(static fn (mixed $value): string|false => json_encode($value));
    Functions\when('wp_add_inline_script')->alias(static function (string $handle, string $data) use (&$inline): bool {
        $inline[] = $data;

        return true;
    });
    Functions\expect('wp_set_script_translations')->once()->with('uamswp-flowchart-editor-script', 'uamswp-flowchart', $root.'/languages');

    Plugin::register_block_from($root.'/uamswp-flowchart.php');
    Plugin::editor_data_for($root.'/uamswp-flowchart.php');

    $folder = basename($root);
    foreach (Plugin::helper_scripts() as $handle => $file) {
        expect($versions[$handle])->toBe(['https://example.test/'.$folder.'/blocks/flowchart/'.$file, (string) filemtime($root.'/blocks/flowchart/'.$file)])
            ->and($versions[$handle][1])->not->toBe('0.1.0');
    }
    $data = json_decode(substr($inline[0], strlen('window.uamswpFlowchartEditor = '), -1), true);
    expect($data['mermaidUrl'])->toBe('https://example.test/'.$folder.'/assets/vendor/mermaid/mermaid.min.js?ver='.filemtime($root.'/assets/vendor/mermaid/mermaid.min.js'));

    foreach (Plugin::helper_scripts() as $file) {
        unlink($root.'/blocks/flowchart/'.$file);
    }
    unlink($root.'/assets/vendor/mermaid/mermaid.min.js');
    rmdir($root.'/assets/vendor/mermaid');
    rmdir($root.'/assets/vendor');
    rmdir($root.'/assets');
    rmdir($root.'/blocks/flowchart');
    rmdir($root.'/blocks');
    rmdir($root);
});

it('versions a file by its modification time, or by the plugin version when it cannot be read', function (): void {
    $file = sys_get_temp_dir().'/uamswp-fc-version-'.getmypid().'.js';
    file_put_contents($file, '');
    clearstatcache();

    expect(Plugin::file_version($file))->toBe((string) filemtime($file))
        ->and(Plugin::file_version($file))->not->toBe('0.1.0')
        ->and(Plugin::file_version($file.'.missing'))->toBe('0.1.0');

    unlink($file);
});

it('versions each stylesheet by its file\'s modification time', function (): void {
    $dir = sys_get_temp_dir().'/uamswp-fc-styles-'.getmypid();
    @mkdir($dir);
    file_put_contents($dir.'/style.css', '');
    file_put_contents($dir.'/editor.css', '');
    clearstatcache();
    $styles = (object) ['registered' => [
        'uamswp-flowchart-style' => (object) ['ver' => 'old'],
        'uamswp-flowchart-editor-style' => (object) ['ver' => 'old'],
    ]];
    Functions\when('wp_styles')->justReturn($styles);

    Plugin::version_stylesheets($dir);

    expect($styles->registered['uamswp-flowchart-style']->ver)->toBe((string) filemtime($dir.'/style.css'))
        ->and($styles->registered['uamswp-flowchart-editor-style']->ver)->toBe((string) filemtime($dir.'/editor.css'));

    unlink($dir.'/style.css');
    unlink($dir.'/editor.css');
    rmdir($dir);
});

it('leaves a version alone when its stylesheet is missing or not registered', function (): void {
    $dir = sys_get_temp_dir().'/uamswp-fc-styles-missing-'.getmypid();
    @mkdir($dir);
    $styles = (object) ['registered' => [
        'uamswp-flowchart-style' => (object) ['ver' => 'old'],
        'uamswp-flowchart-editor-style' => (object) ['ver' => 'old'],
    ]];
    Functions\when('wp_styles')->justReturn($styles);

    Plugin::version_stylesheets($dir);
    file_put_contents($dir.'/style.css', '');
    file_put_contents($dir.'/editor.css', '');
    $unregistered = (object) ['registered' => []];
    Functions\when('wp_styles')->justReturn($unregistered);
    Plugin::version_stylesheets($dir);

    expect($styles->registered['uamswp-flowchart-style']->ver)->toBe('old')
        ->and($styles->registered['uamswp-flowchart-editor-style']->ver)->toBe('old')
        ->and($unregistered->registered)->toBe([]);

    unlink($dir.'/style.css');
    unlink($dir.'/editor.css');
    rmdir($dir);
});

it('hands the editor script its choices, limits and Mermaid\'s address before it runs, and its translations', function (): void {
    $inline = [];
    Functions\stubTranslationFunctions();
    Functions\when('plugins_url')->alias(static fn (string $path, string $file): string => 'https://example.test/wp-content/plugins/uamswp-flowchart/'.$path);
    Functions\when('add_query_arg')->alias(static fn (string $key, string $value, string $url): string => $url.'?'.$key.'='.$value);
    Functions\when('wp_json_encode')->alias(static fn (mixed $value): string|false => json_encode($value));
    Functions\when('wp_add_inline_script')->alias(static function (string $handle, string $data, string $position) use (&$inline): bool {
        $inline[] = [$handle, $data, $position];

        return true;
    });
    Functions\expect('wp_set_script_translations')
        ->once()
        ->with('uamswp-flowchart-editor-script', 'uamswp-flowchart', '/plugins/uamswp-flowchart/languages');

    Plugin::editor_data();

    expect($inline)->toHaveCount(1)
        ->and($inline[0][0])->toBe('uamswp-flowchart-editor-script')
        ->and($inline[0][2])->toBe('before')
        ->and($inline[0][1])->toStartWith('window.uamswpFlowchartEditor = ')
        ->and($inline[0][1])->toEndWith(';');

    $data = json_decode(substr($inline[0][1], strlen('window.uamswpFlowchartEditor = '), -1), true);

    expect($data)->toBe([
        'backgrounds' => [
            ['value' => 'bg-white', 'label' => 'White'],
            ['value' => 'bg-gray', 'label' => 'Gray'],
            ['value' => 'bg-auto', 'label' => 'Auto'],
        ],
        'widths' => [
            ['value' => 'wide', 'label' => 'Wide (1020px)'],
            ['value' => 'content', 'label' => 'Content (630px)'],
        ],
        'limits' => ['steps' => 20, 'choices' => 4, 'title' => 80, 'details' => 300, 'label' => 40, 'chartBytes' => 204_800],
        'mermaidUrl' => 'https://example.test/wp-content/plugins/uamswp-flowchart/assets/vendor/mermaid/mermaid.min.js?ver=0.1.0',
    ]);
});

it('lists the helper scripts as the editor script\'s dependencies, and ships each one', function (): void {
    $dir = dirname(__DIR__, 2).'/blocks/flowchart';
    $asset = require $dir.'/index.asset.php';

    foreach (Plugin::helper_scripts() as $handle => $file) {
        expect($asset['dependencies'])->toContain($handle)
            ->and(is_file($dir.'/'.$file))->toBeTrue();
    }
});

it('declares the attributes the spec lists, with their defaults, and its stylesheets', function (): void {
    $metadata = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/blocks/flowchart/block.json'), true);

    expect($metadata['style'] ?? null)->toBe('file:./style.css')
        ->and($metadata['editorStyle'] ?? null)->toBe('file:./editor.css')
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
