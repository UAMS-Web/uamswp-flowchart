<?php

/**
 * The plugin inside a real WordPress: what the Unit suite's mocks cannot see.
 *
 * A class-based PHPUnit 9.6 test, run from tests/Integration's own Composer
 * setup, because WordPress' test suite supports PHPUnit 9 only.
 *
 * @see includes/Plugin.php
 */

declare(strict_types=1);

namespace UAMSWeb\Flowchart\Tests\Integration;

use UAMSWeb\Flowchart\Plugin;
use UAMSWeb\Flowchart\Tests\Support\IntegrationTestCase;
use WP_Block_Type_Registry;

final class PluginTest extends IntegrationTestCase
{
    public function test_registers_its_hooks(): void
    {
        $this->assertNotFalse(has_action('init', [Plugin::class, 'load_textdomain']));
        $this->assertNotFalse(has_action('init', [Plugin::class, 'register_block']));
    }

    public function test_the_block_is_registered_with_its_editor_script(): void
    {
        $block = WP_Block_Type_Registry::get_instance()->get_registered(Plugin::BLOCK);

        $this->assertNotNull($block);
        $this->assertSame('Flowchart', $block->title);
        $this->assertSame('widgets', $block->category);
        $this->assertSame(['uamswp-flowchart-editor-script'], $block->editor_script_handles);
        $this->assertTrue(wp_script_is('uamswp-flowchart-editor-script', 'registered'));
    }

    public function test_the_editor_script_declares_its_dependencies(): void
    {
        $script = wp_scripts()->registered['uamswp-flowchart-editor-script'] ?? null;

        $this->assertNotNull($script);
        $this->assertContains('wp-blocks', $script->deps);
        $this->assertContains('wp-block-editor', $script->deps);
    }

    public function test_a_block_with_no_steps_renders_nothing_on_the_front_end(): void
    {
        $this->assertSame('', trim(do_blocks('<!-- wp:uamswp/flowchart {"title":"Untouched"} /-->')));
    }

    public function test_activation_records_the_version_and_uninstall_is_the_only_remover(): void
    {
        delete_option('uamswp_flowchart_version');

        Plugin::activate();
        Plugin::deactivate();

        $this->assertSame(UAMSWP_FLOWCHART_VERSION, get_option('uamswp_flowchart_version'));
    }

    public function test_uninstall_removes_the_option_from_every_site(): void
    {
        $siteIds = [get_current_blog_id()];

        if (is_multisite()) {
            $created = self::factory()->blog->create();
            $this->assertIsInt($created);
            $siteIds[] = $created;
        }

        foreach ($siteIds as $siteId) {
            $this->onSite($siteId, static function (): void {
                update_option('uamswp_flowchart_version', '0.1.0');
            });
        }

        define('WP_UNINSTALL_PLUGIN', 'uamswp-flowchart/uamswp-flowchart.php');
        require dirname(__DIR__, 2).'/uninstall.php';

        foreach ($siteIds as $siteId) {
            $this->onSite($siteId, function (): void {
                $this->assertFalse(get_option('uamswp_flowchart_version'));
            });
        }
    }

    /**
     * Run a callback on a site: switch_to_blog() exists only on a multisite.
     */
    private function onSite(int $siteId, callable $callback): void
    {
        if (! is_multisite()) {
            $callback();

            return;
        }

        switch_to_blog($siteId);

        try {
            $callback();
        } finally {
            restore_current_blog();
        }
    }
}
