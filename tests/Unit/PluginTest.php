<?php

/**
 * UAMSWeb\Flowchart\Plugin, with WordPress mocked.
 *
 * @see includes/Plugin.php
 */

declare(strict_types=1);

use Brain\Monkey\Functions;
use UAMSWeb\Flowchart\Plugin;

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

it('registers the block from its block.json folder', function (): void {
    Functions\expect('register_block_type')
        ->once()
        ->with('/plugins/uamswp-flowchart/blocks/flowchart');

    Plugin::register_block();
});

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
