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
 * Strategy A: points and vectors graded by distance, length and direction.
 *
 * Each point target is paired with the nearest unused student point. Inside
 * the inner tolerance radius it earns full credit, falling linearly to zero at
 * the outer radius. Vectors are graded on length and angle separately, and on
 * the position of the tail unless the target is marked "free". Extra student
 * elements cost the configured penalty each.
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
        $points = $state['points'] ?? [];
        $vectors = $state['vectors'] ?? [];
        $pointtargets = [];
        $vectortargets = [];
        foreach ($targets as $target) {
            try {
                if ($target->type === 'point') {
                    $pointtargets[] = [$target, $graph->parser->point($target->definition)];
                } else if ($target->type === 'vector') {
                    $vectortargets[] = [$target, $graph->parser->vector($target->definition)];
                }
            } catch (expression_exception $e) {
                // A broken definition cannot be earned; it still counts in the total.
                $result->add(0, $target->weight, $target->index, $target->feedback);
            }
        }

        // Points.
        $scores = [];
        foreach ($pointtargets as $t => [$target, $p]) {
            foreach ($points as $s => $sp) {
                $d = hypot($sp[0] - $p['x'], $sp[1] - $p['y']);
                // The tiny distance term breaks ties so that zero-score pairs still go to the nearest point.
                $scores[$t][$s] = self::linear_score($d, $target->tolerance, $target->outer) + 1e-9 / (1 + $d);
            }
            $scores[$t] = $scores[$t] ?? [];
        }
        $matched = self::match($scores);
        foreach ($pointtargets as $t => [$target, $p]) {
            $s = $matched[$t];
            $score = $s === null ? 0.0 : self::linear_score(
                hypot($points[$s][0] - $p['x'], $points[$s][1] - $p['y']),
                $target->tolerance,
                $target->outer
            );
            $result->add($score, $target->weight, $target->index, $target->feedback, [
                'kind' => 'point',
                'target' => [$p['x'], $p['y']],
                'student' => $s === null ? null : $s,
                'marker' => $s === null ? null : $points[$s],
            ]);
        }
        $extra = max(0, count($points) - count(array_filter($matched, fn($m) => $m !== null)));

        // Vectors.
        $scores = [];
        foreach ($vectortargets as $t => [$target, $v]) {
            foreach ($vectors as $s => $sv) {
                $scores[$t][$s] = $this->vector_score($graph, $target->tolerance, $target->outer, $v, $sv)
                    + 1e-9 / (1 + hypot($sv[0] - $v['x1'], $sv[1] - $v['y1']));
            }
            $scores[$t] = $scores[$t] ?? [];
        }
        $matched = self::match($scores);
        foreach ($vectortargets as $t => [$target, $v]) {
            $s = $matched[$t];
            $score = $s === null ? 0.0 : $this->vector_score($graph, $target->tolerance, $target->outer, $v, $vectors[$s]);
            $result->add($score, $target->weight, $target->index, $target->feedback, [
                'kind' => 'vector',
                'target' => [$v['x1'], $v['y1'], $v['x2'], $v['y2']],
                'student' => $s,
                'marker' => $s === null ? null : [$vectors[$s][2], $vectors[$s][3]],
            ]);
        }
        $extra += max(0, count($vectors) - count(array_filter($matched, fn($m) => $m !== null)));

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
        $angle = abs(rad2deg(atan2($sdy, $sdx) - atan2($tdy, $tdx)));
        $angle = fmod($angle, 360.0);
        if ($angle > 180) {
            $angle = 360 - $angle;
        }
        $angletol = $graph->grading('angletol', 5);
        $angletolmax = max($angletol, $graph->grading('angletolmax', 15));
        $anglescore = self::linear_score($angle, $angletol, $angletolmax);
        $score = min($lengthscore, $anglescore);
        if (empty($target['free'])) {
            $score = min($score, self::linear_score(hypot($v[0] - $target['x1'], $v[1] - $target['y1']), $inner, $outer));
        }
        return $score;
    }
}
