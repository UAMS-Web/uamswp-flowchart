<?php

declare(strict_types=1);

namespace UAMSWeb\Flowchart;

defined('ABSPATH') || exit;

/**
 * How the block joins the UAMS 2020 theme's block system.
 *
 * The theme's blocks share one frame: a `section.uams-module.alignfull` with
 * a `bg-*` class. The theme's CSS supplies the padding, the spacing between
 * adjacent modules and the white and gray alternation of the Auto
 * background, all keyed to those classes. The choices and their fallback
 * rules are the Infographic plugin's (`UAMS-Web/uamswp-infographic`,
 * `includes/Module.php`), so the blocks offer the same backgrounds and widths.
 */
final class Module
{
    /** The background a block gets when none is set, or when the saved one is not offered. */
    public const DEFAULT_BACKGROUND = 'bg-auto';

    /** The content width a block gets when none is set, or when the saved one is not offered. */
    public const DEFAULT_WIDTH = 'wide';

    /**
     * The background classes offered, in the order the editor lists them.
     *
     * A method rather than a constant: a constant's value is fixed at compile
     * time, so no test can run it, and mutation testing reports it uncovered.
     *
     * @return list<string>
     */
    private static function backgroundClasses(): array
    {
        return ['bg-white', 'bg-gray', 'bg-auto'];
    }

    /**
     * The content widths offered, in the order the editor lists them.
     *
     * @return list<string>
     */
    private static function widthValues(): array
    {
        return ['wide', 'content'];
    }

    /**
     * The background choices, class => label.
     *
     * The classes are the theme's, so Auto alternates with the theme's blocks
     * and White and Gray match theirs. Without the theme they style nothing.
     *
     * @return array<string, string>
     */
    public static function backgrounds(): array
    {
        return array_combine(self::backgroundClasses(), [
            __('White', 'uamswp-flowchart'),
            __('Gray', 'uamswp-flowchart'),
            __('Auto', 'uamswp-flowchart'),
        ]);
    }

    /**
     * The background class to render: the saved one when it is offered, else Auto. Pure.
     */
    public static function background(mixed $value): string
    {
        return is_string($value) && in_array($value, self::backgroundClasses(), true) ? $value : self::DEFAULT_BACKGROUND;
    }

    /**
     * The content width choices, value => label.
     *
     * The background stays full width; the content inside it stops at the
     * theme's wide or content size, with 1020px and 630px as the fallbacks.
     *
     * @return array<string, string>
     */
    public static function widths(): array
    {
        return array_combine(self::widthValues(), [
            __('Wide (1020px)', 'uamswp-flowchart'),
            __('Content (630px)', 'uamswp-flowchart'),
        ]);
    }

    /**
     * The content width to render: the saved one when it is offered, else Wide. Pure.
     */
    public static function width(mixed $value): string
    {
        return is_string($value) && in_array($value, self::widthValues(), true) ? $value : self::DEFAULT_WIDTH;
    }
}
