<?php

declare(strict_types=1);

namespace UAMSWeb\Flowchart\Model;

defined('ABSPATH') || exit;

/**
 * One reason the editor refuses to save a flowchart, found by the Checker.
 *
 * The Checker makes no WordPress calls, so it records a code and the step
 * and choice the message names; the Renderer turns them into a translated sentence.
 */
final readonly class Problem
{
    public const NO_TITLE = 'no_title';

    public const NO_STEPS = 'no_steps';

    public const STEP_NO_TITLE = 'step_no_title';

    public const CHOICE_NO_LABEL = 'choice_no_label';

    public const CHOICE_NO_TARGET = 'choice_no_target';

    public const NEXT_NO_TARGET = 'next_no_target';

    public const TOO_FEW_CHOICES = 'too_few_choices';

    public const UNREACHABLE = 'unreachable';

    public const NO_END = 'no_end';

    /**
     * @param  string  $code  One of this class's constants.
     * @param  int  $step  The step's position, counting from 1; 0 when the problem names no step.
     * @param  string  $title  The step's title, which may be empty.
     * @param  int  $choice  The choice's position, counting from 1; 0 when the problem names no choice.
     */
    public function __construct(
        public string $code,
        public int $step = 0,
        public string $title = '',
        public int $choice = 0,
    ) {}
}
