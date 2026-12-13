<?php

declare(strict_types=1);

namespace UAMSWeb\Flowchart\Model;

defined('ABSPATH') || exit;

/**
 * Something the Sanitizer dropped or shortened, shown to editors in the preview and never to visitors.
 *
 * The Sanitizer makes no WordPress calls, so it records a code and its
 * values; the Renderer turns them into a translated sentence.
 */
final readonly class Warning
{
    public const TOO_MANY_STEPS = 'too_many_steps';

    public const TOO_MANY_CHOICES = 'too_many_choices';

    public const STEP_INVALID = 'step_invalid';

    public const CHOICE_INVALID = 'choice_invalid';

    public const TITLE_TOO_LONG = 'title_too_long';

    public const DETAILS_TOO_LONG = 'details_too_long';

    public const LABEL_TOO_LONG = 'label_too_long';

    /**
     * @param  string  $code  One of this class's constants.
     * @param  list<int|string>  $args  The values the message names: positions, titles and limits.
     */
    public function __construct(
        public string $code,
        public array $args = [],
    ) {}
}
