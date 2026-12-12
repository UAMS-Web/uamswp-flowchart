<?php

/**
 * Wires the plugin into WordPress.
 */

declare(strict_types=1);

namespace UAMSWeb\Flowchart;

defined('ABSPATH') || exit;

final class Plugin
{
    /** The block's name, as block.json declares it. */
    public const BLOCK = 'uamswp/flowchart';

    /**
     * Register every hook the plugin uses.
     */
    public static function boot(): void
    {
        add_action('init', [self::class, 'load_textdomain']);
        add_action('init', [self::class, 'register_block']);
    }

    /**
     * Load the plugin's translations.
     *
     * WordPress loads them on demand for plugins on WordPress.org; a plugin
     * that is not hosted there loads them itself.
     */
    public static function load_textdomain(): void
    {
        load_plugin_textdomain(
            'uamswp-flowchart',
            false,
            dirname(plugin_basename(UAMSWP_FLOWCHART_FILE)).'/languages'
        );
    }

    /**
     * Register the Flowchart block from its block.json.
     *
     * WordPress reads the name, the editor script and the text domain from
     * block.json, and loads the editor script's translations from that text domain.
     */
    public static function register_block(): void
    {
        register_block_type(dirname(UAMSWP_FLOWCHART_FILE).'/blocks/flowchart');
    }

    /**
     * Run on activation. Never deletes data.
     *
     * The first activation records the version so a later release can tell
     * which migrations to run. Network activation runs this once for the
     * network; per-site setup belongs in a `wp_initialize_site` callback.
     */
    public static function activate(): void
    {
        add_option('uamswp_flowchart_version', UAMSWP_FLOWCHART_VERSION, '', false);
    }

    /**
     * Run on deactivation. Never deletes data: removal belongs to uninstall.php alone.
     */
    public static function deactivate(): void
    {
        wp_clear_scheduled_hook('uamswp_flowchart_cron');
    }
}
