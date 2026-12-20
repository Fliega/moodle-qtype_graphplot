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

namespace qtype_graphplot\local;

use qtype_graphplot\math\expression_exception;
use qtype_graphplot\math\expression_parser;

/**
 * Random variables: choosing values per attempt and putting them into text.
 *
 * Values are chosen from the question variant rather than from a random number
 * generator, so a quiz that hands out variants deterministically (and the
 * response statistics broken down by variant) work as with core question types.
 *
 * @package    qtype_graphplot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class variables {
    /** @var int Upper limit of variants reported to the question engine. */
    public const MAX_VARIANTS = 100;

    /** @var int Upper limit of values one variable may take. */
    public const MAX_VALUES = 10000;

    /**
     * Number of values a definition can take.
     *
     * @param \stdClass $var definition with minval, maxval and step
     * @return int
     */
    public static function count_values(\stdClass $var): int {
        $min = (float)$var->minval;
        $max = (float)$var->maxval;
        $step = (float)$var->step;
        if ($step <= 0 || $max < $min) {
            return 1;
        }
        return (int)min(self::MAX_VALUES, floor(($max - $min) / $step + 1e-9) + 1);
    }

    /**
     * Number of distinct variants for a set of definitions.
     *
     * @param \stdClass[] $vars definitions
     * @return int
     */
    public static function num_variants(array $vars): int {
        $total = 1;
        foreach ($vars as $var) {
            $total *= self::count_values($var);
            if ($total >= self::MAX_VARIANTS) {
                return self::MAX_VARIANTS;
            }
        }
        return max(1, $total);
    }

    /**
     * Choose the values for a variant.
     *
     * When all combinations fit in MAX_VARIANTS, each variant is a distinct
     * combination; otherwise each variable is chosen independently from a hash
     * of the variant number and its name.
     *
     * @param \stdClass[] $vars definitions with varname, minval, maxval and step
     * @param int $variant the variant number, from 1
     * @return array<string, float> name => value
     */
    public static function pick(array $vars, int $variant): array {
        $values = [];
        $combinations = 1;
        foreach ($vars as $var) {
            $combinations *= self::count_values($var);
        }
        $index = max(0, $variant - 1);
        foreach ($vars as $var) {
            $count = self::count_values($var);
            if ($combinations <= self::MAX_VARIANTS) {
                $i = $index % $count;
                $index = intdiv($index, $count);
            } else {
                $i = (int)(hexdec(substr(sha1($variant . '|' . $var->varname), 0, 7)) % $count);
            }
            $values[$var->varname] = self::round((float)$var->minval + $i * (float)$var->step);
        }
        return $values;
    }

    /**
     * Remove floating point noise such as 0.30000000000000004.
     *
     * @param float $value the value
     * @return float
     */
    public static function round(float $value): float {
        return (float)sprintf('%.12g', $value);
    }

    /**
     * Format a number for display without trailing zeros.
     *
     * @param float $value the value
     * @return string
     */
    public static function format(float $value): string {
        if (is_nan($value)) {
            return '?';
        }
        $text = sprintf('%.10g', $value);
        if (str_contains($text, 'e')) {
            return $text;
        }
        if (str_contains($text, '.')) {
            $text = rtrim(rtrim($text, '0'), '.');
        }
        return $text === '-0' ? '0' : $text;
    }

    /**
     * Replace {name} and {=expression} placeholders in a text.
     *
     * Unknown names and invalid expressions are left as they are, so text that
     * happens to contain braces (TeX, for example) is not damaged.
     *
     * @param string $text the text
     * @param array $values variable values
     * @return string
     */
    public static function substitute(string $text, array $values): string {
        if (!$values || !str_contains($text, '{')) {
            return $text;
        }
        $names = array_keys($values);
        return preg_replace_callback('/\{(=?)([^{}]+)\}/', function (array $m) use ($values, $names): string {
            $inner = trim($m[2]);
            if ($m[1] === '' && array_key_exists($inner, $values)) {
                return self::format($values[$inner]);
            }
            if ($m[1] === '=') {
                try {
                    return self::format(expression_parser::parse($inner, $names)->evaluate($values));
                } catch (expression_exception $e) {
                    return $m[0];
                }
            }
            return $m[0];
        }, $text);
    }

    /**
     * Mid-range values, used to check definitions when the form is saved.
     *
     * @param \stdClass[] $vars definitions
     * @return array<string, float>
     */
    public static function sample_values(array $vars): array {
        $values = [];
        foreach ($vars as $var) {
            $count = self::count_values($var);
            $values[$var->varname] = self::round((float)$var->minval + intdiv($count, 2) * (float)$var->step);
        }
        return $values;
    }
}
