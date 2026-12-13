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

    /** The editor script's handle, as WordPress derives it from block.json's `editorScript`. */
    public const EDITOR_HANDLE = 'uamswp-flowchart-editor-script';

    /**
     * The plain scripts the editor script depends on, handle => file in blocks/flowchart.
     *
     * Each is pure and also loaded by the Node tests, so it is a file of its
     * own rather than part of index.js. index.asset.php lists these handles.
     *
     * @return array<string, string>
     */
    public static function helper_scripts(): array
    {
        return [
            'uamswp-flowchart-mermaid-source' => 'mermaid-source.js',
            'uamswp-flowchart-fingerprint' => 'fingerprint.js',
            'uamswp-flowchart-checks' => 'checks.js',
        ];
    }

    /**
     * Register every hook the plugin uses.
     */
    public static function boot(): void
    {
        add_action('init', [self::class, 'load_textdomain']);
        add_action('init', [self::class, 'register_block']);
        add_action('enqueue_block_editor_assets', [self::class, 'editor_data']);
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
     * block.json. The editor script's helper scripts are registered first,
     * because WordPress checks an editor script's dependencies when it registers it.
     */
    public static function register_block(): void
    {
        self::register_block_from(UAMSWP_FLOWCHART_FILE);
    }

    /**
     * Register the block from the plugin whose main file is given.
     *
     * Separate from the hook, which WordPress calls with an empty string, so the
     * tests can point it at a scratch copy whose files exist.
     */
    public static function register_block_from(string $plugin_file): void
    {
        $dir = dirname($plugin_file).'/blocks/flowchart';

        foreach (self::helper_scripts() as $handle => $file) {
            $path = $dir.'/'.$file;
            wp_register_script(
                $handle,
                plugins_url('blocks/flowchart/'.$file, $plugin_file),
                [],
                self::file_version($path),
                false
            );
        }

        register_block_type($dir, ['render_callback' => [self::class, 'render_block']]);
        self::version_stylesheets($dir);
    }

    /**
     * A file's version for its URL: its modification time, so a changed file is
     * not served stale, or the plugin's version when the file cannot be read.
     */
    public static function file_version(string $path): string
    {
        return is_readable($path) ? (string) filemtime($path) : UAMSWP_FLOWCHART_VERSION;
    }

    /**
     * Version the block's stylesheets by their files' modification times.
     *
     * block.json gives a file stylesheet no version of its own, so WordPress would
     * version it by the WordPress release, and a changed stylesheet could be served stale.
     */
    public static function version_stylesheets(string $dir): void
    {
        foreach (['style' => 'style.css', 'editor-style' => 'editor.css'] as $suffix => $file) {
            $handle = 'uamswp-flowchart-'.$suffix;
            $path = $dir.'/'.$file;

            if (isset(wp_styles()->registered[$handle]) && is_readable($path)) {
                wp_styles()->registered[$handle]->ver = (string) filemtime($path);
            }
        }
    }

    /**
     * Hand the editor script its choices, limits and Mermaid's address, so they are defined once, in PHP.
     *
     * Runs on every block editor screen. Mermaid itself is not loaded here: the
     * editor script loads it from this address the first time a Flowchart
     * block mounts (docs/SPEC.md, section 4).
     */
    public static function editor_data(): void
    {
        self::editor_data_for(UAMSWP_FLOWCHART_FILE);
    }

    /**
     * Hand the editor script its settings for the plugin whose main file is given.
     *
     * Separate from the hook for the same reason as register_block_from().
     */
    public static function editor_data_for(string $plugin_file): void
    {
        $mermaid = dirname($plugin_file).'/assets/vendor/mermaid/mermaid.min.js';
        $data = [
            'backgrounds' => self::options(Module::backgrounds()),
            'widths' => self::options(Module::widths()),
            'limits' => [
                'steps' => Sanitizer::MAX_STEPS,
                'choices' => Sanitizer::MAX_CHOICES,
                'title' => Sanitizer::MAX_TITLE,
                'details' => Sanitizer::MAX_DETAILS,
                'label' => Sanitizer::MAX_LABEL,
                'chartBytes' => ChartImage::MAX_BYTES,
            ],
            'mermaidUrl' => add_query_arg(
                'ver',
                self::file_version($mermaid),
                plugins_url('assets/vendor/mermaid/mermaid.min.js', $plugin_file)
            ),
        ];

        wp_add_inline_script(
            self::EDITOR_HANDLE,
            'window.uamswpFlowchartEditor = '.wp_json_encode($data).';',
            'before'
        );

        wp_set_script_translations(self::EDITOR_HANDLE, 'uamswp-flowchart', dirname($plugin_file).'/languages');
    }

    /**
     * Choices as the editor's select controls take them.
     *
     * @param  array<string, string>  $choices  value => label
     * @return list<array{value: string, label: string}>
     */
    private static function options(array $choices): array
    {
        $options = [];

        foreach ($choices as $value => $label) {
            $options[] = ['value' => $value, 'label' => $label];
        }

        return $options;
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
