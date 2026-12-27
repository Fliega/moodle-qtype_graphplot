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

use qtype_graphplot\local\graph;
use qtype_graphplot\math\expression_exception;

/**
 * Strategy E: shaded regions by intersection over union, plus boundary checks.
 *
 * The target region is the union of all region targets, each being the
 * intersection of its inequalities. Both regions are sampled on a grid over
 * the viewport. Every linear inequality also needs a student boundary along
 * its line, drawn dashed for a strict inequality (< or >) and solid otherwise.
 *
 * @package    qtype_graphplot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class region_grader extends grader_base {
    #[\Override]
    public function grade(graph $graph, array $state, array $targets): grading_result {
        $result = new grading_result();
        $regions = [];
        $first = null;
        foreach ($targets as $target) {
            if ($target->type !== 'region') {
                continue;
            }
            try {
                $regions[] = [$target, $graph->parser->region($target->definition)];
                $first = $first ?? $target;
            } catch (expression_exception $e) {
                $result->add(0, $target->weight, $target->index, $target->feedback);
            }
        }
        if (!$regions) {
            return $result;
        }

        $iou = $this->iou($graph, $state, array_column($regions, 1));
        $iouweight = max(0.0, min(1.0, $graph->grading('iouweight', 0.7)));

        // Boundary checks for every distinct linear inequality.
        $lines = [];
        foreach ($regions as [$target, $inequalities]) {
            foreach ($inequalities as $ineq) {
                if ($ineq['linear'] === null) {
                    continue;
                }
                // Regions that touch share a boundary, and nobody draws the same line twice.
                $line = self::line_key($ineq['linear']);
                if (!isset($lines[$line])) {
                    $lines[$line] = [$target, $ineq];
                } else if ($lines[$line][1]['strict'] !== $ineq['strict']) {
                    $lines[$line][1]['anystyle'] = true;
                }
            }
        }
        $boundaryweight = $lines ? 1 - $iouweight : 0.0;
        $scoreweight = $lines ? $iouweight : 1.0;
        $result->add(
            self::linear_score(1 - $iou, 1 - $first->tolerance, 1 - $first->outer),
            $scoreweight,
            $first->index,
            $first->feedback,
            ['kind' => 'region', 'iou' => round($iou, 4)]
        );

        $tolerance = $graph->grading('boundarytol', 0.25 * $graph->unit());
        $used = [];
        foreach ($lines as [$target, $ineq]) {
            [$score, $match, $key] = $this->boundary($graph, $state['boundaries'] ?? [], $ineq, $tolerance, $used);
            if ($match !== null) {
                $used[$match] = true;
            }
            $result->add(
                $score,
                $boundaryweight / count($lines),
                $target->index,
                // The inequality is part of the answer key, so the message must not name it.
                $match === null
                    ? get_string('boundarynotfound', 'qtype_graphplot')
                    : get_string($score < 1 ? 'boundarycheckstyle' : 'boundarymatches', 'qtype_graphplot', $match + 1),
                ['kind' => 'boundary', 'student' => $match, 'line' => $ineq['linear'], 'strict' => $ineq['strict'],
                    'keymessage' => get_string($key, 'qtype_graphplot', s($ineq['source']))]
            );
        }
        return $result;
    }

    /**
     * Intersection over union of the student's shading and the target region.
     *
     * @param graph $graph the graph
     * @param array $state normalised state
     * @param array $regions each a list of inequalities
     * @return float between 0 and 1
     */
    public function iou(graph $graph, array $state, array $regions): float {
        $n = (int)max(10, min(200, $graph->grading('resolution', 60)));
        $shaded = $graph->region_function($state);
        $values = $graph->values;
        $inside = static function (float $x, float $y) use ($regions, $values): bool {
            foreach ($regions as $inequalities) {
                $all = true;
                foreach ($inequalities as $ineq) {
                    $g = $ineq['g']->evaluate(['x' => $x, 'y' => $y] + $values);
                    $ok = match ($ineq['op']) {
                        '<' => $g < 0, '<=' => $g <= 0, '>' => $g > 0, '>=' => $g >= 0, default => false,
                    };
                    if (is_nan($g) || !$ok) {
                        $all = false;
                        break;
                    }
                }
                if ($all) {
                    return true;
                }
            }
            return false;
        };
        $target = [];
        foreach ($regions as $inequalities) {
            $target = array_merge($target, array_filter(array_column($inequalities, 'linear')));
        }
        $drawn = graph::boundary_lines($state);
        $on = static function (array $lines, float $x, float $y): bool {
            foreach ($lines as [$a, $b, $c]) {
                if (abs($a * $x + $b * $y + $c) <= 2 * self::ROUNDING * hypot($a, $b)) {
                    return true;
                }
            }
            return false;
        };
        $onedge = static fn(float $x, float $y): bool => $on($target, $x, $y) && $on($drawn, $x, $y);
        $both = 0;
        $either = 0;
        $w = $graph->width() / $n;
        $h = $graph->height() / $n;
        for ($i = 0; $i < $n; $i++) {
            $x = $graph->axis['xmin'] + ($i + 0.5) * $w;
            for ($j = 0; $j < $n; $j++) {
                $y = $graph->axis['ymin'] + ($j + 0.5) * $h;
                $t = $inside($x, $y);
                $s = $shaded($x, $y);
                if ($t !== $s && $onedge($x, $y)) {
                    // Which side of its own line a cell centre falls on is a matter of rounding.
                    continue;
                }
                if ($t && $s) {
                    $both++;
                }
                if ($t || $s) {
                    $either++;
                }
            }
        }
        return $either === 0 ? 1.0 : $both / $either;
    }

    /**
     * A text that is the same for every way of writing one line.
     *
     * @param float[] $line coefficients [a, b, c] of ax + by + c = 0
     * @return string
     */
    private static function line_key(array $line): string {
        [$a, $b, $c] = $line;
        $norm = hypot($a, $b);
        if ($a < -1e-9 * $norm || (abs($a) <= 1e-9 * $norm && $b < 0)) {
            $norm = -$norm;
        }
        // Adding zero turns -0 into 0.
        return implode(' ', array_map(fn($part) => round($part / $norm, 6) + 0.0, [$a, $b, $c]));
    }

    /**
     * Find the student boundary that lies on the line of a linear inequality.
     *
     * The student's line is extended across the viewport; both ends must lie
     * within the tolerance of the target line.
     *
     * @param graph $graph the graph
     * @param array $boundaries student boundaries [x1, y1, x2, y2, dashed]
     * @param array $ineq parsed inequality with linear coefficients
     * @param float $tolerance allowed distance
     * @param array $used boundaries already matched
     * @return array{0: float, 1: ?int, 2: string} score, matched index and message key
     */
    public function boundary(graph $graph, array $boundaries, array $ineq, float $tolerance, array $used): array {
        [$a, $b, $c] = $ineq['linear'];
        $norm = hypot($a, $b);
        $best = null;
        foreach ($boundaries as $i => $line) {
            if (isset($used[$i])) {
                continue;
            }
            $ends = self::clip($graph, $line);
            if ($ends === null) {
                continue;
            }
            $d = 0.0;
            foreach ($ends as [$x, $y]) {
                $d = max($d, abs($a * $x + $b * $y + $c) / $norm);
            }
            if ($d <= $tolerance + self::ROUNDING && ($best === null || $d < $best[1])) {
                $best = [$i, $d];
            }
        }
        if ($best === null) {
            return [0.0, null, 'boundarymissing'];
        }
        $dashed = !empty($boundaries[$best[0]][4]);
        if ($dashed === $ineq['strict'] || !empty($ineq['anystyle'])) {
            return [1.0, $best[0], 'boundaryok'];
        }
        return [0.5, $best[0], $ineq['strict'] ? 'boundaryshouldbedashed' : 'boundaryshouldbesolid'];
    }

    /**
     * Clip the infinite line through a boundary to the viewport.
     *
     * @param graph $graph the graph
     * @param array $line [x1, y1, x2, y2]
     * @return array<int, float[]>|null the two end points, or null when the line misses the viewport
     */
    public static function clip(graph $graph, array $line): ?array {
        [$x1, $y1, $x2, $y2] = $line;
        $dx = $x2 - $x1;
        $dy = $y2 - $y1;
        $tmin = -INF;
        $tmax = INF;
        foreach (
            [[$dx, $x1, $graph->axis['xmin'], $graph->axis['xmax']], [$dy, $y1, $graph->axis['ymin'],
                $graph->axis['ymax']]] as [$d, $p, $lo, $hi]
        ) {
            if (abs($d) < 1e-12) {
                if ($p < $lo || $p > $hi) {
                    return null;
                }
                continue;
            }
            $t1 = ($lo - $p) / $d;
            $t2 = ($hi - $p) / $d;
            $tmin = max($tmin, min($t1, $t2));
            $tmax = min($tmax, max($t1, $t2));
        }
        if ($tmin > $tmax || !is_finite($tmin) || !is_finite($tmax)) {
            return null;
        }
        return [[$x1 + $tmin * $dx, $y1 + $tmin * $dy], [$x1 + $tmax * $dx, $y1 + $tmax * $dy]];
    }
}
