<?php

declare(strict_types=1);

namespace UAMSWeb\Flowchart\Model;

use UAMSWeb\Flowchart\ChartImage;

defined('ABSPATH') || exit;

/**
 * A flowchart as the page shows it, after the Sanitizer.
 */
final readonly class Flowchart
{
    /**
     * @param  int  $level  The title's heading level, 2 to 5.
     * @param  list<Step>  $steps
     * @param  ?ChartImage  $chart  The chart to show, or null when there is none to show.
     * @param  string  $background  A class from Module::backgrounds().
     * @param  string  $width  A value from Module::widths().
     */
    public function __construct(
        public string $title,
        public int $level,
        public string $intro,
        public array $steps,
        public ?ChartImage $chart,
        public string $background,
        public string $width,
    ) {}
}
