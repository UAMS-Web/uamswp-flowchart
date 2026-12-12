<?php

declare(strict_types=1);

namespace UAMSWeb\Flowchart\Model;

defined('ABSPATH') || exit;

/**
 * One step of a flowchart.
 *
 * A `next` step leads to the step below when `next` is '', to the end when it
 * is `end`, and otherwise to the step with that id. A `decision` leads
 * wherever its choices point, and its `next` is not read.
 */
final readonly class Step
{
    public const TYPE_NEXT = 'next';

    public const TYPE_DECISION = 'decision';

    /** The `next` value that ends the flowchart. */
    public const END = 'end';

    /**
     * @param  string  $id  The editor's id for the step, never shown.
     * @param  string  $title  Plain text, at most Sanitizer::MAX_TITLE characters.
     * @param  string  $details  Plain text, at most Sanitizer::MAX_DETAILS characters.
     * @param  string  $type  TYPE_NEXT or TYPE_DECISION.
     * @param  string  $next  '', END or a step id.
     * @param  list<Choice>  $choices  Empty unless the step is a decision.
     */
    public function __construct(
        public string $id,
        public string $title,
        public string $details,
        public string $type,
        public string $next,
        public array $choices,
    ) {}

    /**
     * Whether the step is a decision.
     */
    public function isDecision(): bool
    {
        return $this->type === self::TYPE_DECISION;
    }
}
