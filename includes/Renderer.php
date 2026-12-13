<?php

declare(strict_types=1);

namespace UAMSWeb\Flowchart;

use UAMSWeb\Flowchart\Model\Flowchart;
use UAMSWeb\Flowchart\Model\Problem;
use UAMSWeb\Flowchart\Model\Step;
use UAMSWeb\Flowchart\Model\Warning;

defined('ABSPATH') || exit;

/**
 * A Flowchart to HTML, through templates/flowchart.php.
 *
 * Every line the template prints is worked out here: the choice sentences,
 * the "Then go to" lines, the link targets and the element ids. The template
 * only escapes and prints.
 */
final class Renderer
{
    /**
     * The attributes of the block's outer `section`, for `get_block_wrapper_attributes()`.
     *
     * The `uams-module alignfull bg-*` classes are the UAMS 2020 theme's, so the
     * block takes the theme's padding and the Auto background alternates
     * with the theme's blocks. A block with no title is not labeled, and the
     * editor preview says so.
     *
     * @return array<string, string>
     */
    public static function wrapper(Flowchart $flowchart, string $id): array
    {
        $wrapper = [
            'class' => implode(' ', ['uamswp-fc', 'uams-module', 'alignfull', $flowchart->background, 'uamswp-fc--'.$flowchart->width]),
        ];

        if ($flowchart->title !== '') {
            $wrapper['aria-labelledby'] = $id.'-h';
        }

        return $wrapper;
    }

    /**
     * Render the block.
     *
     * @param  list<string>  $notes  Sentences for the editor preview; empty on the page.
     * @param  string  $id  A unique prefix for the block's element ids.
     * @param  string  $wrapper_attributes  The outer `section`'s attributes, already escaped.
     */
    public static function render(Flowchart $flowchart, array $notes, string $id, string $wrapper_attributes): string
    {
        $view = self::view($flowchart, $notes, $id, $wrapper_attributes);

        ob_start();
        require __DIR__.'/../templates/flowchart.php';

        // ob_get_clean() is false only with no buffer open, and one is opened above.
        // @pest-mutate-ignore: RemoveStringCast
        return (string) ob_get_clean();
    }

    /**
     * Everything the template prints.
     *
     * Each sentence is a `before` text, an optional link (`href` and `link`)
     * and an `after` text, so the template can escape each part.
     *
     * @param  list<string>  $notes
     * @return array{wrapper_attributes: string, notes: list<string>, title: string, title_id: string, title_tag: string, intro: string, chart: ?array{src: string, width: int, height: int}, steps: list<array{id: string, title: string, details: string, choices: list<array{before: string, href: string, link: string, after: string}>, then: ?array{before: string, href: string, link: string, after: string}}>}
     */
    public static function view(Flowchart $flowchart, array $notes, string $id, string $wrapper_attributes): array
    {
        $steps = $flowchart->steps;
        $positions = Checker::positions($steps);
        $out = [];

        foreach ($steps as $index => $step) {
            $choices = [];

            foreach ($step->choices as $choice) {
                $choices[] = self::choice($choice->label, $positions[$choice->target] ?? null, $steps, $id);
            }

            $out[] = [
                'id' => self::stepId($id, $index),
                'title' => $step->title,
                'details' => $step->details,
                'choices' => $choices,
                'then' => $step->isDecision() ? null : self::then(Checker::nextOf($steps, $index, $positions), $index, $steps, $id),
            ];
        }

        $chart = $flowchart->chart;

        return [
            'wrapper_attributes' => $wrapper_attributes,
            'notes' => $notes,
            'title' => $flowchart->title,
            'title_id' => $id.'-h',
            'title_tag' => 'h'.$flowchart->level,
            'intro' => $flowchart->intro,
            'chart' => $chart instanceof ChartImage ? ['src' => $chart->dataUri(), 'width' => $chart->width, 'height' => $chart->height] : null,
            'steps' => $out,
        ];
    }

    /**
     * The element id of a step's list item.
     */
    private static function stepId(string $id, int $index): string
    {
        return $id.'-s'.($index + 1);
    }

    /**
     * A choice as a sentence: "If yes, go to step 4: Schedule your visit." or "Insured through Medicaid: go to step 5: ...".
     *
     * "If" and the label in lowercase only when the label is one word;
     * otherwise the label and a colon. A choice with no label, which the
     * Checker reports, reads "Go to step 4: ...".
     *
     * @param  ?int  $target  The index the choice leads to, or null when it names no step.
     * @param  list<Step>  $steps
     * @return array{before: string, href: string, link: string, after: string}
     */
    private static function choice(string $label, ?int $target, array $steps, string $id): array
    {
        if ($label === '') {
            return $target === null
                ? self::sentence(__('No step is chosen yet.', 'uamswp-flowchart'))
                /* translators: The link to the step follows. */
                : self::link(__('Go to', 'uamswp-flowchart').' ', $target, $steps, $id);
        }

        $one_word = preg_match('/\s/u', $label) !== 1;

        if ($target === null) {
            return self::sentence($one_word
                /* translators: %s: a one-word choice label in lowercase, such as "yes". */
                ? sprintf(__('If %s, no step is chosen yet.', 'uamswp-flowchart'), mb_strtolower($label))
                /* translators: %s: a choice label. */
                : sprintf(__('%s: no step is chosen yet.', 'uamswp-flowchart'), $label));
        }

        $before = $one_word
            /* translators: %s: a one-word choice label in lowercase, such as "yes". The link to the step follows. */
            ? sprintf(__('If %s, go to', 'uamswp-flowchart'), mb_strtolower($label))
            /* translators: %s: a choice label. The link to the step follows. */
            : sprintf(__('%s: go to', 'uamswp-flowchart'), $label);

        return self::link($before.' ', $target, $steps, $id);
    }

    /**
     * The line under a `next` step: "Then go to step N: title.", "This is the last step." or none.
     *
     * A step that leads to the step below prints nothing, and so does one
     * whose target names no step, which the Checker reports instead.
     *
     * @param  int|string|null  $next  What Checker::nextOf() gives.
     * @param  list<Step>  $steps
     * @return ?array{before: string, href: string, link: string, after: string}
     */
    private static function then(int|string|null $next, int $index, array $steps, string $id): ?array
    {
        if ($next === Step::END) {
            return self::sentence(__('This is the last step.', 'uamswp-flowchart'));
        }

        if (! is_int($next) || $next === $index + 1) {
            return null;
        }

        /* translators: The link to the step follows. */
        return self::link(__('Then go to', 'uamswp-flowchart').' ', $next, $steps, $id);
    }

    /**
     * A sentence that ends with a link to a step: "step 4: Schedule your visit", then a period unless the title ends a sentence.
     *
     * @param  list<Step>  $steps
     * @return array{before: string, href: string, link: string, after: string}
     */
    private static function link(string $before, int $target, array $steps, string $id): array
    {
        $title = $steps[$target]->title;
        $number = $target + 1;

        $text = $title === ''
            /* translators: %d: a step number. */
            ? sprintf(__('step %d', 'uamswp-flowchart'), $number)
            /* translators: 1: a step number, 2: the step's title. */
            : sprintf(__('step %1$d: %2$s', 'uamswp-flowchart'), $number, $title);

        return [
            'before' => $before,
            'href' => '#'.self::stepId($id, $target),
            'link' => $text,
            'after' => preg_match('/[.?!]$/u', $text) === 1 ? '' : '.',
        ];
    }

    /**
     * A sentence with no link: its text is the link text, printed unlinked.
     *
     * @return array{before: string, href: string, link: string, after: string}
     */
    private static function sentence(string $text): array
    {
        return [
            'before' => '',
            'href' => '',
            'link' => $text,
            'after' => '',
        ];
    }

    /**
     * A step as a message names it: "Step 4, 'Call the clinic'," or, with no title, "Step 4".
     *
     * @param  bool  $start  Whether the name starts the sentence ("Step") or follows a word ("step").
     */
    private static function stepName(int $position, string $title, bool $start = true): string
    {
        if ($title === '') {
            return $start
                /* translators: %d: a step number, starting a sentence. */
                ? sprintf(__('Step %d', 'uamswp-flowchart'), $position)
                /* translators: %d: a step number, inside a sentence. */
                : sprintf(__('step %d', 'uamswp-flowchart'), $position);
        }

        return $start
            /* translators: 1: a step number, 2: the step's title. Starts a sentence. */
            ? sprintf(__('Step %1$d, \'%2$s\',', 'uamswp-flowchart'), $position, $title)
            /* translators: 1: a step number, 2: the step's title. Inside a sentence. */
            : sprintf(__('step %1$d, \'%2$s\',', 'uamswp-flowchart'), $position, $title);
    }

    /**
     * A problem as the sentence editors read in the preview.
     */
    public static function problem(Problem $problem): string
    {
        return match ($problem->code) {
            Problem::NO_TITLE => __('Add a title. Screen reader users find the flowchart by it.', 'uamswp-flowchart'),
            Problem::NO_STEPS => __('Add a step.', 'uamswp-flowchart'),
            /* translators: %d: a step number. */
            Problem::STEP_NO_TITLE => sprintf(__('Step %d has no title. Add one.', 'uamswp-flowchart'), $problem->step),
            /* translators: 1: a choice number, 2: the step, as "step 4, 'Title',". */
            Problem::CHOICE_NO_LABEL => sprintf(__('Choice %1$d of %2$s has no label. Add one.', 'uamswp-flowchart'), $problem->choice, self::stepName($problem->step, $problem->title, false)),
            /* translators: 1: a choice number, 2: the step, as "step 4, 'Title',". */
            Problem::CHOICE_NO_TARGET => sprintf(__('Choice %1$d of %2$s does not go to a step. Choose one.', 'uamswp-flowchart'), $problem->choice, self::stepName($problem->step, $problem->title, false)),
            /* translators: %s: the step, as "Step 4, 'Title',". */
            Problem::NEXT_NO_TARGET => sprintf(__('%s goes to a step that is not in this flowchart. Choose another.', 'uamswp-flowchart'), self::stepName($problem->step, $problem->title)),
            /* translators: %s: the step, as "Step 4, 'Title',". */
            Problem::TOO_FEW_CHOICES => sprintf(__('%s is a decision with fewer than two choices. Add a choice, or make it a step.', 'uamswp-flowchart'), self::stepName($problem->step, $problem->title)),
            /* translators: %s: the step, as "Step 4, 'Title',". */
            Problem::UNREACHABLE => sprintf(__('%s cannot be reached from step 1. Point a choice or a next step to it, or remove it.', 'uamswp-flowchart'), self::stepName($problem->step, $problem->title)),
            Problem::NO_END => __('No path from step 1 ends. Make at least one step the last step.', 'uamswp-flowchart'),
            default => $problem->code,
        };
    }

    /**
     * A warning as the sentence editors read in the preview.
     */
    public static function warning(Warning $warning): string
    {
        $args = $warning->args;

        return match ($warning->code) {
            /* translators: %d: the entry's position. */
            Warning::STEP_INVALID => sprintf(__('Entry %d in the steps is not a step and is not shown.', 'uamswp-flowchart'), ...$args),
            /* translators: 1: a step number, 2: the step's title, 3: the entry's position. */
            Warning::CHOICE_INVALID => sprintf(__('In step %1$d, "%2$s", entry %3$d in the choices is not a choice and is not shown.', 'uamswp-flowchart'), ...$args),
            /* translators: 1: a step number, 2: the step's title, 3: the most steps a flowchart shows. */
            Warning::TOO_MANY_STEPS => sprintf(__('Step %1$d, "%2$s", is not shown: a flowchart shows at most %3$d steps.', 'uamswp-flowchart'), ...$args),
            /* translators: 1: a step number, 2: the step's title, 3: a choice number, 4: the choice's label, 5: the most choices a decision shows. */
            Warning::TOO_MANY_CHOICES => sprintf(__('In step %1$d, "%2$s", choice %3$d, "%4$s", is not shown: a decision shows at most %5$d choices.', 'uamswp-flowchart'), ...$args),
            /* translators: 1: a step number, 2: the most characters a title shows. */
            Warning::TITLE_TOO_LONG => sprintf(__('The title of step %1$d is cut to %2$d characters.', 'uamswp-flowchart'), ...$args),
            /* translators: 1: a step number, 2: the step's title, 3: the most characters details show. */
            Warning::DETAILS_TOO_LONG => sprintf(__('The details of step %1$d, "%2$s", are cut to %3$d characters.', 'uamswp-flowchart'), ...$args),
            /* translators: 1: a step number, 2: the step's title, 3: a choice number, 4: the most characters a label shows. */
            Warning::LABEL_TOO_LONG => sprintf(__('In step %1$d, "%2$s", the label of choice %3$d is cut to %4$d characters.', 'uamswp-flowchart'), ...$args),
            default => $warning->code,
        };
    }
}
