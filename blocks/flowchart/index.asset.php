<?php

declare(strict_types=1);

// Dependencies and version for index.js. The plugin has no build step, so this file is written by hand. The version is the file time, so a changed script is never served from a stale cache.
return [
    'dependencies' => ['wp-block-editor', 'wp-blocks', 'wp-components', 'wp-element', 'wp-i18n'],
    'version' => (string) filemtime(__DIR__.'/index.js'),
];
