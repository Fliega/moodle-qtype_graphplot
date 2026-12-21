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
 * Strategy D: bar heights and statistics of the distribution the bars describe.
 *
 * Bar targets compare one bar, box plot value or pie slice with a value.
 * Statistic targets read bars as a frequency distribution over the bars' x
 * values, and a box plot as its five values. An "=" statistic earns partial
 * credit between the inner and outer tolerance; inequalities are met or not.
 *
 * @package    qtype_graphplot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class stats_grader extends grader_base {
    #[\Override]
    public function grade(graph $graph, array $state, array $targets): grading_result {
        $result = new grading_result();
        $bars = $state['bars'] ?? [];
        $labels = $graph->bar_labels();
        $stats = match ($graph->chart()) {
            'boxplot' => self::box_statistics($bars),
            'pie' => [],
            default => self::statistics($graph->bar_xvalues(), $bars),
        };
        foreach ($targets as $target) {
            try {
                if ($target->type === 'bar') {
                    $def = $graph->parser->bar($target->definition, $labels);
                    $value = $bars[$def['index']] ?? NAN;
                    $score = self::linear_score(abs($value - $def['value']), $target->tolerance, $target->outer);
                    $result->add(
                        $score,
                        $target->weight,
                        $target->index,
                        $target->feedback,
                        ['kind' => 'bar', 'bar' => $def['index'], 'target' => $def['value']]
                    );
                } else if ($target->type === 'stat') {
                    $def = $graph->parser->stat($target->definition);
                    $value = $stats[$def['stat']] ?? NAN;
                    if ($def['op'] === '=') {
                        $score = self::linear_score(abs($value - $def['value']), $target->tolerance, $target->outer);
                    } else {
                        $score = definition_parser::compare($value, $def['op'], $def['value'], $target->tolerance) ? 1.0 : 0.0;
                    }
                    $result->add(
                        $score,
                        $target->weight,
                        $target->index,
                        $target->feedback,
                        ['kind' => 'stat', 'stat' => $def['stat'], 'value' => is_nan($value) ? null : round($value, 6)]
                    );
                }
            } catch (expression_exception $e) {
                $result->add(0, $target->weight, $target->index, $target->feedback);
            }
        }
        return $result;
    }

    /**
     * Statistics of a frequency distribution. Negative heights count as zero.
     *
     * @param float[] $xs value of each bar
     * @param float[] $heights frequency of each bar
     * @return array<string, float> mean, median, mode, variance, stddev, skewness, total, min, max, range,
     *         q1, q3 and iqr (NAN when empty)
     */
    public static function statistics(array $xs, array $heights): array {
        $w = [];
        foreach ($xs as $i => $x) {
            $w[] = [(float)$x, max(0.0, (float)($heights[$i] ?? 0))];
        }
        $total = array_sum(array_column($w, 1));
        $nan = ['mean' => NAN, 'median' => NAN, 'mode' => NAN, 'variance' => NAN, 'stddev' => NAN,
            'skewness' => NAN, 'total' => $total, 'min' => NAN, 'max' => NAN, 'range' => NAN, 'q1' => NAN, 'q3' => NAN,
            'iqr' => NAN];
        if ($total <= 0) {
            return $nan;
        }
        usort($w, fn($a, $b) => $a[0] <=> $b[0]);
        $mean = 0.0;
        foreach ($w as [$x, $h]) {
            $mean += $x * $h;
        }
        $mean /= $total;
        $m2 = 0.0;
        $m3 = 0.0;
        foreach ($w as [$x, $h]) {
            $m2 += $h * ($x - $mean) ** 2;
            $m3 += $h * ($x - $mean) ** 3;
        }
        $variance = $m2 / $total;
        $stddev = sqrt($variance);
        $skewness = $stddev > 0 ? ($m3 / $total) / $stddev ** 3 : 0.0;

        $median = self::quantile($w, $total, 0.5);
        $q1 = self::quantile($w, $total, 0.25);
        $q3 = self::quantile($w, $total, 0.75);
        $mode = NAN;
        $best = -1.0;
        $min = NAN;
        $max = NAN;
        foreach ($w as [$x, $h]) {
            if ($h > $best) {
                $best = $h;
                $mode = $x;
            }
            if ($h > 0) {
                $min = is_nan($min) ? $x : min($min, $x);
                $max = is_nan($max) ? $x : max($max, $x);
            }
        }
        return ['mean' => $mean, 'median' => $median, 'mode' => $mode, 'variance' => $variance, 'stddev' => $stddev,
            'skewness' => $skewness, 'total' => $total, 'min' => $min, 'max' => $max, 'range' => $max - $min,
            'q1' => $q1, 'q3' => $q3, 'iqr' => $q3 - $q1];
    }

    /**
     * A quantile of a frequency distribution: the x value where the cumulative
     * frequency reaches the share p, or the midpoint of two bars when it lands
     * exactly between them.
     *
     * @param array $w [x, frequency] pairs sorted by x
     * @param float $total sum of the frequencies, above zero
     * @param float $p share from 0 to 1
     * @return float
     */
    public static function quantile(array $w, float $total, float $p): float {
        $goal = $total * $p;
        $cum = 0.0;
        $count = count($w);
        for ($i = 0; $i < $count; $i++) {
            $cum += $w[$i][1];
            if (abs($cum - $goal) < 1e-9 * max(1.0, $total)) {
                $next = $i + 1;
                while ($next < $count && $w[$next][1] <= 0) {
                    $next++;
                }
                return $next < $count ? ($w[$i][0] + $w[$next][0]) / 2 : $w[$i][0];
            }
            if ($cum > $goal) {
                return $w[$i][0];
            }
        }
        return NAN;
    }

    /**
     * Statistics that a box plot defines.
     *
     * @param float[] $values min, Q1, median, Q3 and max
     * @return array<string, float>
     */
    public static function box_statistics(array $values): array {
        if (count($values) !== 5) {
            return [];
        }
        [$min, $q1, $median, $q3, $max] = array_map('floatval', $values);
        return ['min' => $min, 'q1' => $q1, 'median' => $median, 'q3' => $q3, 'max' => $max, 'range' => $max - $min,
            'iqr' => $q3 - $q1];
    }
}
