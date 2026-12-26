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
 * Strategy B: sampled curve comparison by root mean square error.
 *
 * The target function and the student's curve are evaluated at N evenly
 * spaced x values (log-spaced on a logarithmic axis) over the target's domain.
 * Values are clamped to a band around the viewport so that asymptotes do not
 * swamp the error. A sketch that covers too little of the domain loses
 * credit in proportion to the missing part.
 *
 * @package    qtype_graphplot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class curve_grader extends grader_base {
    #[\Override]
    public function grade(graph $graph, array $state, array $targets): grading_result {
        $result = new grading_result();
        $student = $graph->student_function($state);
        $samples = (int)max(10, min(1000, $graph->grading('samples', 100)));
        $mincoverage = max(0.0, min(1.0, $graph->grading('mincoverage', 0.9)));
        $margin = $graph->height() * 0.1;
        $lo = $graph->axis['ymin'] - $margin;
        $hi = $graph->axis['ymax'] + $margin;
        $clamp = static fn(float $y): float => max($lo, min($hi, $y));

        foreach ($targets as $target) {
            if ($target->type !== 'equation') {
                continue;
            }
            try {
                $eq = $graph->parser->equation($target->definition);
            } catch (expression_exception $e) {
                $result->add(0, $target->weight, $target->index, $target->feedback);
                continue;
            }
            $from = max($graph->axis['xmin'], $eq['from'] ?? $graph->axis['xmin']);
            $to = min($graph->axis['xmax'], $eq['to'] ?? $graph->axis['xmax']);
            $overlay = ['kind' => 'equation', 'expr' => $eq['expr']->source, 'from' => $from, 'to' => $to,
                'band' => $target->tolerance];
            if ($student === null || $to <= $from) {
                $result->add(0, $target->weight, $target->index, $target->feedback, $overlay);
                continue;
            }
            $valid = 0;
            $covered = 0;
            $sum = 0.0;
            $worst = 0.0;
            $worstat = null;
            foreach ($graph->sample_xs($from, $to, $samples) as $x) {
                $t = $eq['expr']->at($x, $graph->values);
                if (is_nan($t)) {
                    continue;
                }
                $s = $student($x);
                if (is_nan($s) && $graph->mode === 'sketch' && ($t < $graph->axis['ymin'] || $t > $graph->axis['ymax'])) {
                    // Nobody can sketch the part of a curve that lies above or below the graph.
                    continue;
                }
                $valid++;
                if (is_nan($s)) {
                    continue;
                }
                $covered++;
                $err = $clamp($s) - $clamp($t);
                $sum += $err * $err;
                if (abs($err) > $worst) {
                    $worst = abs($err);
                    $worstat = [$x, $s];
                }
            }
            if ($valid === 0 || $covered === 0) {
                $result->add(0, $target->weight, $target->index, $target->feedback, $overlay);
                if ($valid > 0) {
                    $result->note('notenocoverage');
                }
                continue;
            }
            $rmse = sqrt($sum / $covered);
            $coverage = $covered / $valid;
            $score = self::linear_score($rmse, $target->tolerance, $target->outer);
            if ($coverage < $mincoverage) {
                $score *= $mincoverage > 0 ? $coverage / $mincoverage : 1;
                $result->note('notecoverage', round($coverage * 100));
            }
            $overlay['rmse'] = round($rmse, 6);
            $overlay['coverage'] = round($coverage, 4);
            $overlay['marker'] = $score < 0.9999 ? $worstat : null;
            $result->add($score, $target->weight, $target->index, $target->feedback, $overlay);
        }
        return $result;
    }
}
