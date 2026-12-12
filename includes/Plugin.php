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
        $dir = dirname(UAMSWP_FLOWCHART_FILE).'/blocks/flowchart';

        register_block_type($dir, ['render_callback' => [self::class, 'render_block']]);
        self::version_stylesheet($dir);
    }

    /**
     * Version the block's stylesheet by its file's modification time.
     *
     * block.json gives a file stylesheet no version of its own, so WordPress would
     * version it by the WordPress release, and a changed stylesheet could be served stale.
     */
    public static function version_stylesheet(string $dir): void
    {
        $handle = 'uamswp-flowchart-style';
        $path = $dir.'/style.css';

        if (isset(wp_styles()->registered[$handle]) && is_readable($path)) {
            wp_styles()->registered[$handle]->ver = (string) filemtime($path);
        }
    }

    /**
     * Build the block's markup.
     *
     * The block is dynamic: it saves its attributes and PHP builds the markup on
     * every request, so a fix to the text version reaches every page without
     * the pages being edited.
     *
     * @param  array<string, mixed>  $attributes
     */
    public static function render_block(array $attributes): string
    {
        $result = Sanitizer::sanitize($attributes);
        $flowchart = $result['flowchart'];
        $preview = self::is_editor_preview();

        // A block with no steps has nothing for a visitor to read, so the page
        // gets no empty section; the editor preview still shows what is missing.
        if ($flowchart->steps === [] && ! $preview) {
            return '';
        }

        $id = wp_unique_id('uamswp-fc-');
        $wrapper = Renderer::wrapper($flowchart, $id);
        $anchor = is_string($attributes['anchor'] ?? null) ? sanitize_html_class($attributes['anchor']) : '';

        if ($anchor !== '') {
            $wrapper['id'] = $anchor;
        }

        $notes = [];

        if ($preview) {
            $notes = [
                ...array_map([Renderer::class, 'problem'], Checker::check($flowchart)),
                ...array_map([Renderer::class, 'warning'], $result['warnings']),
            ];
        }

        return Renderer::render($flowchart, $notes, $id, get_block_wrapper_attributes($wrapper));
    }

    /**
     * Whether the block is being rendered for the editor's preview, where problems are shown.
     *
     * True for any REST request from someone who can edit posts. The editor's
     * preview is one, through the block renderer endpoint; a post's rendered
     * content read over REST by the same person is another, and shows the same
     * notes the preview does. Visitors never see a note.
     */
    public static function is_editor_preview(): bool
    {
        return wp_is_serving_rest_request() && current_user_can('edit_posts');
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
