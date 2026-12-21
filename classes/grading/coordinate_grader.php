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
use qtype_graphplot\local\target;
use qtype_graphplot\math\expression_exception;

/**
 * Strategy A: points, vectors, segments and rays graded by distance, length and direction.
 *
 * Each target is paired with the best unused student element of its kind.
 * Positions earn full credit inside the inner tolerance and fall linearly to
 * zero at the outer one, measured as plain distance or separately along x and
 * y (see graph::distance()). Vectors are graded on length and angle, and on the
 * position of the tail unless the target is marked "free". Segments are graded
 * on both ends in either order, rays on their start and direction. Extra
 * student elements cost the configured penalty each.
 *
 * @package    qtype_graphplot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class coordinate_grader extends grader_base {
    #[\Override]
    public function grade(graph $graph, array $state, array $targets): grading_result {
        $result = new grading_result();
        $bykind = [];
        foreach ($targets as $target) {
            try {
                $def = $this->parse($graph, $target);
            } catch (expression_exception $e) {
                // A broken definition cannot be earned; it still counts in the total.
                $result->add(0, $target->weight, $target->index, $target->feedback);
                continue;
            }
            if ($def !== null) {
                $bykind[$target->type][] = [$target, $def];
            }
        }

        $extra = 0;
        foreach (graph::POINT_KINDS as $key => $kind) {
            $elements = $state[$key] ?? [];
            $kindtargets = $bykind[$kind] ?? [];
            $scores = [];
            foreach ($kindtargets as $t => [$target, $def]) {
                $scores[$t] = [];
                foreach ($elements as $s => $element) {
                    // The tiny distance term breaks ties so that zero-score pairs still go to the nearest element.
                    $near = $graph->distance(...array_merge(self::anchor($kind, $element), self::anchor($kind, $def)));
                    $scores[$t][$s] = $this->score($graph, $kind, $target, $def, $element) + 1e-9 / (1 + $near);
                }
            }
            $matched = self::match($scores);
            foreach ($kindtargets as $t => [$target, $def]) {
                $s = $matched[$t];
                $score = $s === null ? 0.0 : $this->score($graph, $kind, $target, $def, $elements[$s]);
                $result->add($score, $target->weight, $target->index, $target->feedback, [
                    'kind' => $kind,
                    'target' => $kind === 'point' ? [$def['x'], $def['y']] : self::coords($kind, $def),
                    'student' => $s,
                    'marker' => $s === null ? null : self::marker($kind, $elements[$s]),
                ]);
            }
            $extra += max(0, count($elements) - count(array_filter($matched, fn($m) => $m !== null)));
        }

        if ($extra > 0) {
            $penalty = $graph->grading('extrapenalty', 0.1);
            if ($penalty > 0) {
                $result->add_penalty($penalty * $extra);
                $result->note('noteextraelements', $extra);
            }
        }
        return $result;
    }

    /**
     * Parse the definition of a target.
     *
     * @param graph $graph the graph
     * @param target $target the target
     * @return array|null null for types this grader does not handle
     */
    private function parse(graph $graph, target $target): ?array {
        $parser = $graph->parser;
        return match ($target->type) {
            'point' => $parser->point($target->definition),
            'vector' => $parser->vector($target->definition),
            'segment' => $parser->segment($target->definition),
            'ray' => $parser->ray($target->definition),
            default => null,
        };
    }

    /**
     * Coordinates [x1, y1, x2, y2] of a parsed vector, segment or ray.
     *
     * @param string $kind element kind
     * @param array $def parsed definition
     * @return float[]
     */
    private static function coords(string $kind, array $def): array {
        return $kind === 'vector' ? [$def['x1'], $def['y1'], $def['x2'], $def['y2']] : $def;
    }

    /**
     * The spot used to break ties between equally scored elements.
     *
     * @param string $kind element kind
     * @param array $e parsed definition or student element
     * @return float[] [x, y]
     */
    private static function anchor(string $kind, array $e): array {
        return match ($kind) {
            'point' => isset($e['x']) ? [$e['x'], $e['y']] : [$e[0], $e[1]],
            'vector' => isset($e['x1']) ? [$e['x1'], $e['y1']] : [$e[0], $e[1]],
            'segment' => [($e[0] + $e[2]) / 2, ($e[1] + $e[3]) / 2],
            default => [$e[0], $e[1]],
        };
    }

    /**
     * Where the feedback marker of a student element goes.
     *
     * @param string $kind element kind
     * @param float[] $e student element
     * @return float[]
     */
    private static function marker(string $kind, array $e): array {
        return match ($kind) {
            'point' => $e,
            'segment' => [($e[0] + $e[2]) / 2, ($e[1] + $e[3]) / 2],
            default => [$e[2], $e[3]],
        };
    }

    /**
     * Score one student element against a target of the same kind.
     *
     * @param graph $graph the graph
     * @param string $kind element kind
     * @param target $target the target, for its tolerances
     * @param array $def parsed target definition
     * @param float[] $e student element
     * @return float
     */
    private function score(graph $graph, string $kind, target $target, array $def, array $e): float {
        $inner = $target->tolerance;
        $outer = $target->outer;
        $at = fn(float $x1, float $y1, float $x2, float $y2): float
            => self::linear_score($graph->distance($x1, $y1, $x2, $y2), $inner, $outer);
        switch ($kind) {
            case 'point':
                return $at($e[0], $e[1], $def['x'], $def['y']);
            case 'vector':
                return $this->vector_score($graph, $inner, $outer, $def, $e);
            case 'segment':
                $same = min($at($e[0], $e[1], $def[0], $def[1]), $at($e[2], $e[3], $def[2], $def[3]));
                $swapped = min($at($e[0], $e[1], $def[2], $def[3]), $at($e[2], $e[3], $def[0], $def[1]));
                return max($same, $swapped);
            default:
                return min(
                    $at($e[0], $e[1], $def[0], $def[1]),
                    $this->angle_score($graph, $e[2] - $e[0], $e[3] - $e[1], $def[2] - $def[0], $def[3] - $def[1])
                );
        }
    }

    /**
     * Score one student vector against a target vector.
     *
     * @param graph $graph the graph, for the angle tolerances
     * @param float $inner inner tolerance for length and tail position
     * @param float $outer outer tolerance for length and tail position
     * @param array $target target vector with x1, y1, x2, y2 and free
     * @param float[] $v student vector [x1, y1, x2, y2]
     * @return float
     */
    public function vector_score(graph $graph, float $inner, float $outer, array $target, array $v): float {
        $tdx = $target['x2'] - $target['x1'];
        $tdy = $target['y2'] - $target['y1'];
        $sdx = $v[2] - $v[0];
        $sdy = $v[3] - $v[1];
        $lengthscore = self::linear_score(abs(hypot($sdx, $sdy) - hypot($tdx, $tdy)), $inner, $outer);
        $score = min($lengthscore, $this->angle_score($graph, $sdx, $sdy, $tdx, $tdy));
        if (empty($target['free'])) {
            $tail = $graph->distance($v[0], $v[1], $target['x1'], $target['y1']);
            $score = min($score, self::linear_score($tail, $inner, $outer));
        }
        return $score;
    }

    /**
     * Score the angle between two directions with the angle tolerances of the question.
     *
     * @param graph $graph the graph
     * @param float $sdx student direction x
     * @param float $sdy student direction y
     * @param float $tdx target direction x
     * @param float $tdy target direction y
     * @return float
     */
    public function angle_score(graph $graph, float $sdx, float $sdy, float $tdx, float $tdy): float {
        $angle = abs(rad2deg(atan2($sdy, $sdx) - atan2($tdy, $tdx)));
        $angle = fmod($angle, 360.0);
        if ($angle > 180) {
            $angle = 360 - $angle;
        }
        $angletol = $graph->grading('angletol', 5);
        $angletolmax = max($angletol, $graph->grading('angletolmax', 15));
        return self::linear_score($angle, $angletol, $angletolmax);
    }
}
