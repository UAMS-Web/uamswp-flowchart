<?php

declare(strict_types=1);

namespace UAMSWeb\Flowchart;

use UAMSWeb\Flowchart\Model\Flowchart;
use UAMSWeb\Flowchart\Model\Problem;
use UAMSWeb\Flowchart\Model\Step;

defined('ABSPATH') || exit;

/**
 * The five checks a flowchart must pass before the post can save (docs/SPEC.md, section 3). Pure: no WordPress calls.
 *
 * 1. The block has a title and at least one step, and every step has a title.
 * 2. Every choice has a label and a target. A target that names no step in the
 *    flowchart counts as none, and so does a `next` step's.
 * 3. A decision has at least two choices.
 * 4. Every step can be reached from the first step.
 * 5. At least one path from the first step ends.
 *
 * The editor runs the same checks to lock saving; here they feed the
 * warnings in the editor's preview. Each problem is reported once.
 */
final class Checker
{
    /**
     * Every problem in a flowchart, in step order, then the unreachable steps, then the missing end.
     *
     * @return list<Problem>
     */
    public static function check(Flowchart $flowchart): array
    {
        $problems = [];

        if ($flowchart->title === '') {
            $problems[] = new Problem(Problem::NO_TITLE);
        }

        if ($flowchart->steps === []) {
            $problems[] = new Problem(Problem::NO_STEPS);

            return $problems;
        }

        $positions = self::positions($flowchart->steps);

        foreach ($flowchart->steps as $index => $step) {
            array_push($problems, ...self::stepProblems($step, $index + 1, $positions));
        }

        [$reached, $ends] = self::walk($flowchart->steps, $positions);

        foreach ($flowchart->steps as $index => $step) {
            if (! in_array($index, $reached, true)) {
                $problems[] = new Problem(Problem::UNREACHABLE, $index + 1, $step->title);
            }
        }

        if (! $ends) {
            $problems[] = new Problem(Problem::NO_END);
        }

        return $problems;
    }

    /**
     * The problems of one step that can be seen without following the arrows.
     *
     * @param  int  $position  The step's number in the list.
     * @param  array<string, int>  $positions  Step id => index.
     * @return list<Problem>
     */
    private static function stepProblems(Step $step, int $position, array $positions): array
    {
        $problems = [];

        if ($step->title === '') {
            $problems[] = new Problem(Problem::STEP_NO_TITLE, $position);
        }

        if (! $step->isDecision()) {
            if (! in_array($step->next, ['', Step::END], true) && ! isset($positions[$step->next])) {
                $problems[] = new Problem(Problem::NEXT_NO_TARGET, $position, $step->title);
            }

            return $problems;
        }

        if (count($step->choices) < 2) {
            $problems[] = new Problem(Problem::TOO_FEW_CHOICES, $position, $step->title);
        }

        foreach ($step->choices as $index => $choice) {
            if ($choice->label === '') {
                $problems[] = new Problem(Problem::CHOICE_NO_LABEL, $position, $step->title, $index + 1);
            }

            if (! isset($positions[$choice->target])) {
                $problems[] = new Problem(Problem::CHOICE_NO_TARGET, $position, $step->title, $index + 1);
            }
        }

        return $problems;
    }

    /**
     * Each step id's index. When two steps share an id, the first one is the one a target names.
     *
     * @param  list<Step>  $steps
     * @return array<string, int>
     */
    public static function positions(array $steps): array
    {
        $positions = [];

        foreach ($steps as $index => $step) {
            if ($step->id !== '' && ! isset($positions[$step->id])) {
                $positions[$step->id] = $index;
            }
        }

        return $positions;
    }

    /**
     * The index a step leads to, Step::END, or null when it leads nowhere (a target that names no step).
     *
     * Only for a `next` step: a decision leads where its choices point.
     *
     * @param  list<Step>  $steps
     * @param  array<string, int>  $positions
     */
    public static function nextOf(array $steps, int $index, array $positions): int|string|null
    {
        $next = $steps[$index]->next;

        if ($next === Step::END || ($next === '' && $index === count($steps) - 1)) {
            return Step::END;
        }

        if ($next === '') {
            return $index + 1;
        }

        return $positions[$next] ?? null;
    }

    /**
     * Follow every arrow from the first step.
     *
     * @param  list<Step>  $steps
     * @param  array<string, int>  $positions
     * @return array{list<int>, bool} The indexes reached, and whether any path ends.
     */
    private static function walk(array $steps, array $positions): array
    {
        $reached = [0];
        $queue = [0];
        $ends = false;

        while ($queue !== []) {
            // Only the set of steps reached is used, and every visiting order reaches the same set.
            // @pest-mutate-ignore: ArrayShiftToArrayPop
            $index = array_shift($queue);
            $step = $steps[$index];
            $targets = [];

            if ($step->isDecision()) {
                foreach ($step->choices as $choice) {
                    $targets[] = $positions[$choice->target] ?? null;
                }
            } else {
                $targets[] = self::nextOf($steps, $index, $positions);
            }

            foreach ($targets as $target) {
                if ($target === Step::END) {
                    $ends = true;
                } elseif (is_int($target) && ! in_array($target, $reached, true)) {
                    $reached[] = $target;
                    $queue[] = $target;
                }
            }
        }

        return [$reached, $ends];
    }
}
