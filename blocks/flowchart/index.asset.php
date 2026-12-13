<?php

declare(strict_types=1);

// Dependencies and version for index.js. The plugin has no build step, so this file is written by hand. The version is the file time, so a changed script is never served from a stale cache.
// The last three are the plugin's own pure scripts, which Plugin::register_block() registers first.
return [
    'dependencies' => [
        'wp-block-editor',
        'wp-blocks',
        'wp-components',
        'wp-data',
        'wp-element',
        'wp-i18n',
        'wp-notices',
        'wp-server-side-render',
        'uamswp-flowchart-mermaid-source',
        'uamswp-flowchart-fingerprint',
        'uamswp-flowchart-checks',
    ],
    'version' => (string) filemtime(__DIR__.'/index.js'),
];
