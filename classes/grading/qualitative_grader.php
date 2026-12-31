<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

declare(strict_types=1);

namespace qtype_graphplot\grading;

use qtype_graphplot\local\definition_parser;
use qtype_graphplot\local\graph;
use qtype_graphplot\math\expression_exception;

/**
 * Strategy C: qualitative and structural rules.
 *
 * Each rule is either met (full weight) or not. The rule's tolerance is the
 * allowed error of the position or value it checks; its outer tolerance is the
 * allowed wobble of a hand-drawn curve (and, for shifts, how much the shape may
 * change).
 *
 * @package    qtype_graphplot
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class qualitative_grader extends grader_base {
    /** @var int Samples used to scan the whole domain. */
    private const SCAN = 400;

    /** @var int Steps across the graph, about one pixel each. */
    private const PIXELS = 600;

    /** @var int How many of these steps a stroke may end before the place that a rule looks at. */
    private const REACH = 6;

    #[\Override]
    public function grade(graph $graph, array $state, array $targets): grading_result {
        $result = new grading_result();
        $f = $graph->student_function($state);
        foreach ($targets as $target) {
            if ($target->type !== 'rule') {
                continue;
            }
            try {
                $rule = $graph->parser->rule($target->definition, $graph->param_names());
            } catch (expression_exception $e) {
                $result->add(0, $target->weight, $target->index, $target->feedback);
                continue;
            }
            [$met, $marker] = $f === null ? [false, null] : $this->check(
                $graph,
                $state,
                $f,
                $rule,
                $target->tolerance,
                $target->outer
            );
            $result->add(
                $met ? 1.0 : 0.0,
                $target->weight,
                $target->index,
                $target->feedback,
                ['kind' => 'rule', 'marker' => $met ? null : $marker]
            );
        }
        return $result;
    }

    /**
     * Check one rule.
     *
     * @param graph $graph the graph
     * @param array $state normalised state
     * @param \Closure $f the student's function
     * @param array $rule parsed rule
     * @param float $tol rule tolerance
     * @param float $wobble allowed noise
     * @return array{0: bool, 1: ?float[]} whether the rule is met and where to put a marker
     */
    public function check(graph $graph, array $state, \Closure $f, array $rule, float $tol, float $wobble): array {
        $at = static fn(float $x): ?array => is_nan($f($x)) ? null : [$x, $f($x)];
        $near = $graph->mode === 'sketch' ? self::reaching($graph, $f) : $f;
        switch ($rule['kind']) {
            case 'increasing':
            case 'decreasing':
            case 'constant':
                return [$this->trend($graph, $near, $rule['kind'], $rule['from'], $rule['to'], $wobble),
                    $at(($rule['from'] + $rule['to']) / 2)];
            case 'maximum':
            case 'minimum':
                $found = $this->extremum($graph, $f, $rule['kind'] === 'maximum', $rule['x'], $tol, $wobble);
                return [$found, $at($rule['x'])];
            case 'root':
                return [$this->root($graph, $f, $rule['x'], $tol, $wobble), $at($rule['x'])];
            case 'value':
                $y = $near($rule['x']);
                return [definition_parser::compare($y, $rule['op'], $rule['value'], $tol), $at($rule['x'])];
            case 'slope':
                $slope = ($near($rule['to']) - $near($rule['from'])) / ($rule['to'] - $rule['from']);
                return [definition_parser::compare($slope, $rule['op'], $rule['value'], $tol), $at($rule['from'])];
            case 'asymptote':
                return $this->asymptote($graph, $f, $rule['value'], $rule['side'], $tol);
            case 'param':
                $value = (float)($state['params'][$rule['name']] ?? NAN);
                return [definition_parser::compare($value, $rule['op'], $rule['value'], $tol), null];
            case 'shift':
                return [$this->shift($graph, $f, $rule['direction'], $rule['amount'], $tol, $wobble), null];
        }
        return [false, null];
    }

    /**
     * A sketched function that also has a value just beside the ends of its strokes.
     *
     * Hardly anybody starts a stroke exactly on the axis or on the edge of the graph.
     *
     * @param graph $graph the graph
     * @param \Closure $f student function
     * @return \Closure fn(float $x): float
     */
    private static function reaching(graph $graph, \Closure $f): \Closure {
        return static function (float $x) use ($graph, $f): float {
            $y = $f($x);
            for ($pixel = 1; is_nan($y) && $pixel <= self::REACH; $pixel++) {
                foreach ([1, -1] as $side) {
                    $beside = $graph->beside($x, $side * $pixel / self::PIXELS);
                    $y = is_nan($y) ? $f($beside) : $y;
                }
            }
            return $y;
        };
    }

    /**
     * Monotonic or constant on an interval, allowing some wobble.
     *
     * @param graph $graph the graph
     * @param \Closure $f student function
     * @param string $kind increasing, decreasing or constant
     * @param float $from interval start
     * @param float $to interval end
     * @param float $wobble allowed noise
     * @return bool
     */
    private function trend(graph $graph, \Closure $f, string $kind, float $from, float $to, float $wobble): bool {
        $ys = [];
        foreach ($graph->sample_xs($from, $to, 60) as $x) {
            $y = $f($x);
            if (is_nan($y)) {
                return false;
            }
            $ys[] = $kind === 'decreasing' ? -$y : $y;
        }
        if ($kind === 'constant') {
            return max($ys) - min($ys) <= 2 * $wobble;
        }
        $best = $ys[0];
        foreach ($ys as $y) {
            if ($y < $best - $wobble) {
                return false;
            }
            $best = max($best, $y);
        }
        return end($ys) - $ys[0] > $wobble;
    }

    /**
     * Local maximum or minimum near a position.
     *
     * The curve has to stand out from its surroundings by half of the wobble. A narrow turn does so
     * within a few pixels. A wide one, such as a parabola, needs more room and is followed on both
     * sides until the curve comes back to the height of the turning point.
     *
     * @param graph $graph the graph
     * @param \Closure $f student function
     * @param bool $max true for a maximum
     * @param float $x0 expected position
     * @param float $tol allowed distance in x
     * @param float $wobble required prominence
     * @return bool
     */
    private function extremum(graph $graph, \Closure $f, bool $max, float $x0, float $tol, float $wobble): bool {
        $xs = $graph->sample_xs($graph->axis['xmin'], $graph->axis['xmax'], self::SCAN);
        $ys = array_map(fn($x) => $max ? $f($x) : -$f($x), $xs);
        $window = max(2, (int)round(self::SCAN * 0.05));
        $n = count($xs);
        for ($i = 1; $i < $n - 1; $i++) {
            // The samples can be further apart than the tolerance, most of all on a logarithmic axis.
            if (is_nan($ys[$i]) || abs($xs[$i] - $x0) > max($tol, ($xs[$i + 1] - $xs[$i - 1]) / 2)) {
                continue;
            }
            $lowest = $ys[$i];
            $peak = true;
            $left = false;
            $right = false;
            for ($j = max(0, $i - $window); $j <= min($n - 1, $i + $window); $j++) {
                if ($j === $i || is_nan($ys[$j])) {
                    continue;
                }
                if ($ys[$j] > $ys[$i]) {
                    $peak = false;
                    break;
                }
                $lowest = min($lowest, $ys[$j]);
                $left = $left || $j < $i;
                $right = $right || $j > $i;
            }
            // A true turning point has the curve on both sides and stands out from it.
            if (!$peak || !$left || !$right) {
                continue;
            }
            $needed = $wobble * 0.5;
            if ($ys[$i] - $lowest >= $needed || min(self::drop($ys, $i, -1), self::drop($ys, $i, 1)) >= $needed) {
                return true;
            }
        }
        return false;
    }

    /**
     * How far a curve goes down on one side of a point before it rises above that point again.
     *
     * @param float[] $ys heights, NAN where nothing is drawn
     * @param int $i position of the point
     * @param int $step 1 to the right, -1 to the left
     * @return float
     */
    private static function drop(array $ys, int $i, int $step): float {
        $lowest = $ys[$i];
        for ($j = $i + $step; isset($ys[$j]) && !($ys[$j] > $ys[$i]); $j += $step) {
            $lowest = is_nan($ys[$j]) ? $lowest : min($lowest, $ys[$j]);
        }
        return $ys[$i] - $lowest;
    }

    /**
     * A zero near a position.
     *
     * @param graph $graph the graph
     * @param \Closure $f student function
     * @param float $x0 expected position
     * @param float $tol allowed distance in x
     * @param float $wobble how close to zero counts
     * @return bool
     */
    private function root(graph $graph, \Closure $f, float $x0, float $tol, float $wobble): bool {
        $prev = null;
        foreach ($graph->sample_xs($x0 - $tol, $x0 + $tol, 41) as $x) {
            $y = $f($x);
            if (is_nan($y)) {
                $prev = null;
                continue;
            }
            if (abs($y) <= $wobble * 0.5 || ($prev !== null && ($prev < 0) !== ($y < 0))) {
                return true;
            }
            $prev = $y;
        }
        return false;
    }

    /**
     * Horizontal asymptote at one end of the viewport.
     *
     * @param graph $graph the graph
     * @param \Closure $f student function
     * @param float $value asymptote value
     * @param string $side left or right
     * @param float $tol allowed distance at the edge
     * @return array{0: bool, 1: ?float[]}
     */
    private function asymptote(graph $graph, \Closure $f, float $value, string $side, float $tol): array {
        $xmin = $graph->axis['xmin'];
        $xmax = $graph->axis['xmax'];
        $xs = $graph->sample_xs($xmin, $xmax, 100);
        if ($side === 'left') {
            $xs = array_reverse($xs);
        }
        // Use the outermost defined point within the last 15 % of the range.
        $edge = null;
        for ($i = count($xs) - 1; $i >= 85; $i--) {
            if (!is_nan($f($xs[$i]))) {
                $edge = $xs[$i];
                break;
            }
        }
        if ($edge === null) {
            return [false, null];
        }
        $inner = $xs[70];
        $dedge = abs($f($edge) - $value);
        $dinner = abs($f($inner) - $value);
        $met = $dedge <= $tol && (is_nan($dinner) || $dedge <= $dinner + $tol * 0.1);
        return [$met, [$edge, $f($edge)]];
    }

    /**
     * Shift compared with the reference curve.
     *
     * Some curves can be explained by more than one translation: a straight
     * line moved right is the same line moved down, and an unmoved line is
     * the same line moved along itself. So a horizontal rule first looks for
     * a purely horizontal translation and a vertical rule for a purely
     * vertical one. Only when that does not explain the student's curve
     * (within the allowed wobble) is the best combined translation used.
     * The rule is met when the movement goes the required way, by the
     * required amount when one is given.
     *
     * @param graph $graph the graph
     * @param \Closure $f student function
     * @param string $direction left, right, up or down
     * @param float|null $amount required shift, or null for any
     * @param float $tol tolerance of the amount, and the dead zone without one
     * @param float $wobble allowed shape change (RMSE)
     * @return bool
     */
    private function shift(graph $graph, \Closure $f, string $direction, ?float $amount, float $tol, float $wobble): bool {
        $ref = $graph->reference_function();
        if ($ref === null) {
            return false;
        }
        $horizontal = $direction === 'left' || $direction === 'right';
        $move = null;
        $pure = $this->best_translation($graph, $f, $ref, $horizontal ? 'x' : 'y');
        if ($pure !== null && $pure[2] <= $wobble) {
            $move = $horizontal ? $pure[0] : $pure[1];
        } else {
            $general = $this->best_translation($graph, $f, $ref, 'xy');
            if ($general !== null && $general[2] <= $wobble) {
                $move = $horizontal ? $general[0] : $general[1];
            }
        }
        if ($move === null) {
            return false;
        }
        if ($direction === 'left' || $direction === 'down') {
            $move = -$move;
        }
        return $amount === null ? $move > $tol : abs($move - $amount) <= $tol;
    }

    /**
     * Find the translation (dx, dy) of the reference that best matches the student's curve.
     *
     * @param graph $graph the graph
     * @param \Closure $f student function
     * @param \Closure $ref reference function
     * @param string $mode 'x' (dy = 0), 'y' (dx = 0) or 'xy'
     * @return float[]|null [dx, dy, rmse], or null when the curves hardly overlap
     */
    private function best_translation(graph $graph, \Closure $f, \Closure $ref, string $mode): ?array {
        $xs = $graph->sample_xs($graph->axis['xmin'], $graph->axis['xmax'], 60);
        $fs = array_map($f, $xs);
        $range = $graph->width();
        $steps = $mode === 'y' ? 0 : 240;
        $margin = $graph->height() * 0.02;
        $lo = $graph->axis['ymin'] - $margin;
        $hi = $graph->axis['ymax'] + $margin;
        $best = null;
        for ($k = 0; $k <= 2 * $steps; $k++) {
            // Walk outwards from zero so that ties go to the smallest movement.
            $j = intdiv($k + 1, 2) * ($k % 2 === 1 ? 1 : -1);
            $dx = $steps === 0 ? 0.0 : $range * $j / $steps;
            $diffs = [];
            $visible = 0;
            foreach ($xs as $i => $x) {
                $r = $ref($x - $dx);
                // Students cannot draw outside the viewport, so only compare where the moved reference is visible.
                if (is_nan($r) || $r < $lo || $r > $hi) {
                    continue;
                }
                $visible++;
                if (!is_nan($fs[$i])) {
                    $diffs[] = $fs[$i] - $r;
                }
            }
            // The student's curve must cover at least half of the visible reference, which also
            // rules out trivial matches where only a sliver of the curves overlaps.
            if (count($diffs) < max(8, $visible / 2)) {
                continue;
            }
            $dy = $mode === 'x' ? 0.0 : array_sum($diffs) / count($diffs);
            $cost = 0.0;
            foreach ($diffs as $d) {
                $cost += ($d - $dy) ** 2;
            }
            $rmse = sqrt($cost / count($diffs));
            if ($best === null || $rmse < $best[2] - 1e-9) {
                $best = [$dx, $dy, $rmse];
            }
        }
        return $best;
    }
}
