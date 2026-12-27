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

/**
 * Shared helpers for the grading strategies.
 *
 * @package    qtype_graphplot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class grader_base implements grader_interface {
    /** @var float Allowance at the edge of a tolerance: answers are rounded to six decimals. */
    public const ROUNDING = 1e-6;

    /**
     * Linear partial credit: 1 up to the inner tolerance, falling to 0 at the outer tolerance.
     *
     * @param float $error the measured error (distance, RMSE and so on)
     * @param float $inner inner tolerance
     * @param float $outer outer tolerance; when not above inner, credit is all or nothing
     * @return float score between 0 and 1
     */
    public static function linear_score(float $error, float $inner, float $outer): float {
        if (is_nan($error)) {
            return 0.0;
        }
        if ($error <= $inner + self::ROUNDING) {
            return 1.0;
        }
        if ($outer <= $inner || $error >= $outer) {
            return 0.0;
        }
        return 1.0 - ($error - $inner) / ($outer - $inner);
    }

    /**
     * Pair targets with student elements greedily by best score.
     *
     * Greedy matching is optimal for the well separated targets that graph
     * questions use and avoids the cost of a full assignment solver.
     *
     * @param array $scores [target index][student index] => score
     * @return array<int, int|null> target index => student index or null
     */
    public static function match(array $scores): array {
        $pairs = [];
        foreach ($scores as $t => $row) {
            foreach ($row as $s => $score) {
                $pairs[] = [$score, $t, $s];
            }
        }
        usort($pairs, fn($a, $b) => [$b[0], $a[1], $a[2]] <=> [$a[0], $b[1], $b[2]]);
        $result = array_fill_keys(array_keys($scores), null);
        $used = [];
        foreach ($pairs as [$score, $t, $s]) {
            if ($result[$t] === null && !isset($used[$s])) {
                $result[$t] = $s;
                $used[$s] = true;
            }
        }
        return $result;
    }
}
