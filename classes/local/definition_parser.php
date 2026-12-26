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

use qtype_graphplot\grading\grader_base;
use qtype_graphplot\math\expression;
use qtype_graphplot\math\expression_exception;
use qtype_graphplot\math\expression_parser;

/**
 * Parses the short text definitions teachers type for targets, reference layers and starting graphs.
 *
 * Every number in a definition may be an expression that uses the question's
 * random variables, for example "(a, 2*a + 1)". Numbers are evaluated straight
 * away with the variable values passed in; curves and inequalities stay
 * compiled so they can be sampled later.
 *
 * @package    qtype_graphplot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class definition_parser {
    /** @var string[] Statistics that stats targets can refer to. */
    public const STATS = ['mean', 'median', 'mode', 'variance', 'stddev', 'skewness', 'total', 'min', 'max', 'range',
        'q1', 'q3', 'iqr'];

    /** @var array<string, string> Other names accepted for statistics. */
    private const STAT_ALIASES = ['sd' => 'stddev', 'average' => 'mean', 'sum' => 'total', 'skew' => 'skewness',
        'lowerquartile' => 'q1', 'upperquartile' => 'q3'];

    /** @var string[] Characters that may join the two ends of a segment or ray. */
    private const JOINERS = ['-', '>', '→', '–', '—'];

    /** @var string[] Comparison operators, longest first so "<=" wins over "<". */
    public const OPERATORS = ['<=', '>=', '!=', '=', '<', '>'];

    /**
     * Constructor.
     *
     * @param array $values random variable values for this attempt
     */
    public function __construct(
        /** @var array<string, float> Variable values. */
        private readonly array $values = [],
    ) {
    }

    /**
     * Names of the random variables known to this parser.
     *
     * @return string[]
     */
    public function variable_names(): array {
        return array_keys($this->values);
    }

    /**
     * Evaluate a constant expression (no x).
     *
     * @param string $text expression text
     * @return float
     */
    public function number(string $text): float {
        $value = expression_parser::parse($text, $this->variable_names())->evaluate($this->values);
        if (is_nan($value)) {
            throw new expression_exception('errorexprundefined', trim($text));
        }
        return $value;
    }

    /**
     * Compile a function of x.
     *
     * @param string $text expression text, with an optional leading "y =" or "f(x) ="
     * @param string[] $extra extra variable names (curve parameters)
     * @return expression
     */
    public function function_of_x(string $text, array $extra = []): expression {
        $text = preg_replace('/^\s*(?:y|f\s*\(\s*x\s*\))\s*=/i', '', $text);
        return expression_parser::parse($text, array_merge(['x'], $extra, $this->variable_names()));
    }

    /**
     * Split text on a separator that is not inside brackets.
     *
     * @param string $text the text
     * @param string $separator one character
     * @return string[]
     */
    public static function split_top_level(string $text, string $separator): array {
        $parts = [];
        $depth = 0;
        $current = '';
        $len = strlen($text);
        for ($i = 0; $i < $len; $i++) {
            $ch = $text[$i];
            if ($ch === '(' || $ch === '[') {
                $depth++;
            } else if ($ch === ')' || $ch === ']') {
                $depth--;
            }
            if ($ch === $separator && $depth === 0) {
                $parts[] = $current;
                $current = '';
                continue;
            }
            $current .= $ch;
        }
        $parts[] = $current;
        return array_map('trim', $parts);
    }

    /**
     * Extract the top-level bracket groups of a text such as "(1, 2) (3, 4)".
     *
     * @param string $text the text
     * @param string $open opening bracket
     * @param string $close closing bracket
     * @return string[] the contents of each group, without brackets
     */
    public static function groups(string $text, string $open = '(', string $close = ')'): array {
        $groups = [];
        $depth = 0;
        $current = '';
        $len = strlen($text);
        for ($i = 0; $i < $len; $i++) {
            $ch = $text[$i];
            if ($ch === $open) {
                if ($depth > 0) {
                    $current .= $ch;
                }
                $depth++;
                continue;
            }
            if ($ch === $close) {
                $depth--;
                if ($depth < 0) {
                    throw new expression_exception('errorbrackets');
                }
                if ($depth === 0) {
                    $groups[] = $current;
                    $current = '';
                } else {
                    $current .= $ch;
                }
                continue;
            }
            if ($depth > 0) {
                $current .= $ch;
            } else if (!ctype_space($ch) && $ch !== ',' && $ch !== ';') {
                throw new expression_exception('errorexprunexpected', $ch);
            }
        }
        if ($depth !== 0) {
            throw new expression_exception('errorbrackets');
        }
        return $groups;
    }

    /**
     * Parse a coordinate pair "(x, y)".
     *
     * @param string $text group contents without the brackets
     * @return float[] [x, y]
     */
    public function pair(string $text): array {
        $parts = self::split_top_level($text, ',');
        if (count($parts) !== 2) {
            throw new expression_exception('errorpoint', '(' . $text . ')');
        }
        return [$this->number($parts[0]), $this->number($parts[1])];
    }

    /**
     * Parse a list of points "(1, 2) (3, 4)".
     *
     * @param string $text the text
     * @return array<int, float[]> list of [x, y]
     */
    public function points(string $text): array {
        $points = [];
        foreach (self::groups($text) as $group) {
            $points[] = $this->pair($group);
        }
        return $points;
    }

    /**
     * Parse a point target "(x, y)".
     *
     * @param string $text definition
     * @return array{x: float, y: float}
     */
    public function point(string $text): array {
        $points = $this->points($text);
        if (count($points) !== 1) {
            throw new expression_exception('errorpoint', $text);
        }
        return ['x' => $points[0][0], 'y' => $points[0][1]];
    }

    /**
     * Parse a vector target "(x1, y1) -> (x2, y2)", optionally starting with "free".
     *
     * A free vector is graded on length and direction only, wherever it starts.
     *
     * @param string $text definition
     * @return array{x1: float, y1: float, x2: float, y2: float, free: bool}
     */
    public function vector(string $text): array {
        $text = trim($text);
        $free = false;
        if (preg_match('/^free\b/i', $text)) {
            $free = true;
            $text = trim(substr($text, 4));
        }
        $ends = explode('->', str_replace(['→', '=>'], '->', $text));
        if (count($ends) !== 2) {
            throw new expression_exception('errorvector', $text);
        }
        $a = $this->points($ends[0]);
        $b = $this->points($ends[1]);
        if (count($a) !== 1 || count($b) !== 1) {
            throw new expression_exception('errorvector', $text);
        }
        return ['x1' => $a[0][0], 'y1' => $a[0][1], 'x2' => $b[0][0], 'y2' => $b[0][1], 'free' => $free];
    }

    /**
     * Parse the two different ends of a segment or ray, joined by "--", "->" or nothing.
     *
     * @param string $text definition
     * @param string $error language string used when the text is not two points
     * @return float[] [x1, y1, x2, y2]
     */
    private function two_points(string $text, string $error): array {
        $plain = '';
        $depth = 0;
        foreach (preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY) as $ch) {
            if ($ch === '(') {
                $depth++;
            } else if ($ch === ')') {
                $depth--;
            }
            $plain .= ($depth === 0 && in_array($ch, self::JOINERS, true)) ? ' ' : $ch;
        }
        $points = $this->points($plain);
        if (count($points) !== 2 || ($points[0][0] == $points[1][0] && $points[0][1] == $points[1][1])) {
            throw new expression_exception($error, trim($text));
        }
        return [$points[0][0], $points[0][1], $points[1][0], $points[1][1]];
    }

    /**
     * Parse a segment target "(x1, y1) -- (x2, y2)". The order of the ends does not matter.
     *
     * @param string $text definition
     * @return float[] [x1, y1, x2, y2]
     */
    public function segment(string $text): array {
        return $this->two_points($text, 'errorsegment');
    }

    /**
     * Parse a ray target "(x1, y1) -> (x2, y2)": it starts at the first point and passes through the second.
     *
     * @param string $text definition
     * @return float[] [x1, y1, x2, y2]
     */
    public function ray(string $text): array {
        return $this->two_points($text, 'errorray');
    }

    /**
     * Parse an interval "[a, b]".
     *
     * @param string $text group text including brackets
     * @return float[] [from, to], sorted
     */
    public function interval(string $text): array {
        $groups = self::groups(trim($text), '[', ']');
        if (count($groups) !== 1) {
            throw new expression_exception('errorinterval', $text);
        }
        $parts = self::split_top_level($groups[0], ',');
        if (count($parts) !== 2) {
            throw new expression_exception('errorinterval', $text);
        }
        $a = $this->number($parts[0]);
        $b = $this->number($parts[1]);
        if ($a == $b) {
            throw new expression_exception('errorinterval', $text);
        }
        return [min($a, $b), max($a, $b)];
    }

    /**
     * Parse an equation target "2*x + 3" with an optional domain "on [a, b]".
     *
     * @param string $text definition
     * @param string[] $extra extra variable names
     * @return array{expr: expression, from: ?float, to: ?float}
     */
    public function equation(string $text, array $extra = []): array {
        $from = $to = null;
        if (preg_match('/^(.*)\bon\s*(\[.*\])\s*$/is', $text, $m)) {
            $text = $m[1];
            [$from, $to] = $this->interval($m[2]);
        }
        return ['expr' => $this->function_of_x($text, $extra), 'from' => $from, 'to' => $to];
    }

    /**
     * Split "lhs op rhs" on the first top-level comparison operator.
     *
     * @param string $text the text
     * @return array{0: string, 1: string, 2: string}|null [lhs, op, rhs] or null when there is none
     */
    public static function split_comparison(string $text): ?array {
        $text = str_replace(['≤', '≥', '≠'], ['<=', '>=', '!='], $text);
        if (!preg_match('/(<=|>=|!=|=<|=>|<|>|=)/', $text, $m, PREG_OFFSET_CAPTURE)) {
            return null;
        }
        $op = ['=<' => '<=', '=>' => '>='][$m[1][0]] ?? $m[1][0];
        $lhs = substr($text, 0, $m[1][1]);
        $rhs = substr($text, $m[1][1] + strlen($m[1][0]));
        return [trim($lhs), $op, trim($rhs)];
    }

    /**
     * Compare two numbers with a tolerance for equality.
     *
     * @param float $value the measured value
     * @param string $op operator
     * @param float $target the reference value
     * @param float $tolerance tolerance used for "=" and "!="
     * @return bool
     */
    public static function compare(float $value, string $op, float $target, float $tolerance): bool {
        if (is_nan($value)) {
            return false;
        }
        // Sums such as 0.1 + 0.2 are a little off, and answers are rounded to six decimals.
        $noise = 1e-9 * max(1.0, abs($target));
        $edge = $tolerance + grader_base::ROUNDING;
        return match ($op) {
            '=' => abs($value - $target) <= $edge,
            '!=' => abs($value - $target) > $edge,
            '<' => $value < $target - $noise,
            '<=' => $value <= $target + $edge,
            '>' => $value > $target + $noise,
            '>=' => $value >= $target - $edge,
            default => false,
        };
    }

    /**
     * Parse an inequality in x and y such as "y >= 2x + 1".
     *
     * @param string $text inequality
     * @return array{g: expression, op: string, strict: bool, linear: ?float[], source: string}
     *         g is lhs - rhs, so the region is g op 0; linear holds [a, b, c] with g = ax + by + c when g is linear
     */
    public function inequality(string $text): array {
        $parts = self::split_comparison($text);
        if ($parts === null || !in_array($parts[1], ['<', '<=', '>', '>='], true) || $parts[0] === '' || $parts[2] === '') {
            throw new expression_exception('errorinequality', $text);
        }
        [$lhs, $op, $rhs] = $parts;
        $g = expression_parser::parse("($lhs) - ($rhs)", array_merge(['x', 'y'], $this->variable_names()));
        $linear = self::linear_coefficients($g, $this->values);
        return ['g' => $g, 'op' => $op, 'strict' => strlen($op) === 1, 'linear' => $linear, 'source' => trim($text)];
    }

    /**
     * Find a, b, c with g(x, y) = ax + by + c, or null when g is not linear.
     *
     * @param expression $g the expression
     * @param array $values other variable values
     * @return float[]|null
     */
    public static function linear_coefficients(expression $g, array $values): ?array {
        $at = static fn(float $x, float $y): float => $g->evaluate(['x' => $x, 'y' => $y] + $values);
        $c = $at(0, 0);
        $a = $at(1, 0) - $c;
        $b = $at(0, 1) - $c;
        if (is_nan($a) || is_nan($b) || is_nan($c) || ($a == 0 && $b == 0)) {
            return null;
        }
        $scale = max(1.0, abs($a), abs($b), abs($c));
        foreach ([[2.5, -1.5], [-3.25, 4.75], [7.0, 3.0]] as [$x, $y]) {
            if (abs($at($x, $y) - ($a * $x + $b * $y + $c)) > 1e-7 * $scale * 10) {
                return null;
            }
        }
        return [$a, $b, $c];
    }

    /**
     * Parse a region target: inequalities joined by "and", "&&" or ";".
     *
     * @param string $text definition
     * @return array<int, array> list of inequalities as returned by inequality()
     */
    public function region(string $text): array {
        $parts = preg_split('/\s+and\s+|&&|;/i', $text);
        $result = [];
        foreach ($parts as $part) {
            if (trim($part) !== '') {
                $result[] = $this->inequality($part);
            }
        }
        if (!$result) {
            throw new expression_exception('errorinequality', $text);
        }
        return $result;
    }

    /**
     * Parse a bar target "Label = value" or "#3 = value".
     *
     * @param string $text definition
     * @param string[] $labels the bar labels of the question
     * @return array{index: int, value: float}
     */
    public function bar(string $text, array $labels): array {
        // The last sign counts, because labels such as "<18" or "p=0.05" hold signs of their own.
        $sign = strrpos($text, '=');
        if ($sign === false) {
            throw new expression_exception('errorbar', $text);
        }
        $label = trim(substr($text, 0, $sign));
        $index = self::bar_index($label, $labels);
        if ($index === null) {
            throw new expression_exception('errorbarlabel', $label);
        }
        return ['index' => $index, 'value' => $this->number(substr($text, $sign + 1))];
    }

    /**
     * Find a bar by label (case-insensitive) or by "#n" (1-based).
     *
     * @param string $ref the reference
     * @param string[] $labels bar labels
     * @return int|null zero-based index
     */
    public static function bar_index(string $ref, array $labels): ?int {
        $ref = trim($ref);
        if (preg_match('/^#\s*(\d+)$/', $ref, $m)) {
            $i = (int)$m[1] - 1;
            return ($i >= 0 && $i < count($labels)) ? $i : null;
        }
        foreach ($labels as $i => $label) {
            if (\core_text::strtolower(trim($label)) === \core_text::strtolower($ref)) {
                return (int)$i;
            }
        }
        return null;
    }

    /**
     * Parse a statistic target "mean = 50".
     *
     * @param string $text definition
     * @return array{stat: string, op: string, value: float}
     */
    public function stat(string $text): array {
        $parts = self::split_comparison($text);
        $stat = $parts ? strtolower($parts[0]) : '';
        $stat = self::STAT_ALIASES[$stat] ?? $stat;
        if ($parts === null || !in_array($stat, self::STATS, true)) {
            throw new expression_exception('errorstat', $text);
        }
        return ['stat' => $stat, 'op' => $parts[1], 'value' => $this->number($parts[2])];
    }

    /**
     * Parse a qualitative rule.
     *
     * Supported forms (case-insensitive):
     * shift right|left|up|down [amount]; increasing|decreasing|constant on [a, b];
     * maximum|minimum at x; root at x; yintercept op v; value at x op v;
     * slope on [a, b] op v; asymptote y = v left|right; param name op v.
     *
     * @param string $text definition
     * @param string[] $params curve parameter names, for "param" rules
     * @return array rule description with a 'kind' key
     */
    public function rule(string $text, array $params = []): array {
        $t = trim(preg_replace('/\s+/', ' ', $text));
        if (preg_match('/^shift (left|right|up|down)(?: (.+))?$/i', $t, $m)) {
            return ['kind' => 'shift', 'direction' => strtolower($m[1]),
                'amount' => isset($m[2]) ? abs($this->number($m[2])) : null];
        }
        if (preg_match('/^(increasing|decreasing|constant) on (\[.+\])$/i', $t, $m)) {
            [$a, $b] = $this->interval($m[2]);
            return ['kind' => strtolower($m[1]), 'from' => $a, 'to' => $b];
        }
        if (preg_match('/^(maximum|minimum|max|min|root|zero) at (.+)$/i', $t, $m)) {
            $kind = ['max' => 'maximum', 'min' => 'minimum', 'zero' => 'root'][strtolower($m[1])] ?? strtolower($m[1]);
            return ['kind' => $kind, 'x' => $this->number($m[2])];
        }
        if (preg_match('/^(?:y-?intercept)\s*(.+)$/i', $t, $m)) {
            [$op, $v] = $this->op_value($m[1], $text);
            return ['kind' => 'value', 'x' => 0.0, 'op' => $op, 'value' => $v];
        }
        if (preg_match('/^value at (.+)$/i', $t, $m)) {
            $parts = self::split_comparison($m[1]);
            if ($parts === null) {
                throw new expression_exception('errorrule', $text);
            }
            return ['kind' => 'value', 'x' => $this->number($parts[0]), 'op' => $parts[1], 'value' => $this->number($parts[2])];
        }
        if (preg_match('/^slope on (\[[^\]]+\])\s*(.+)$/i', $t, $m)) {
            [$a, $b] = $this->interval($m[1]);
            [$op, $v] = $this->op_value($m[2], $text);
            return ['kind' => 'slope', 'from' => $a, 'to' => $b, 'op' => $op, 'value' => $v];
        }
        if (preg_match('/^asymptote y ?= ?(.+?) (left|right)$/i', $t, $m)) {
            return ['kind' => 'asymptote', 'value' => $this->number($m[1]), 'side' => strtolower($m[2])];
        }
        if (preg_match('/^param ([A-Za-z_][A-Za-z0-9_]*)\s*(.+)$/i', $t, $m)) {
            if (!in_array($m[1], $params, true)) {
                throw new expression_exception('errorruleparam', $m[1]);
            }
            [$op, $v] = $this->op_value($m[2], $text);
            return ['kind' => 'param', 'name' => $m[1], 'op' => $op, 'value' => $v];
        }
        throw new expression_exception('errorrule', $text);
    }

    /**
     * Parse "op value" such as "> 0".
     *
     * @param string $text the text
     * @param string $whole the whole rule, for the error message
     * @return array{0: string, 1: float}
     */
    private function op_value(string $text, string $whole): array {
        if (!preg_match('/^\s*(<=|>=|!=|=|<|>)\s*(.+)$/', $text, $m)) {
            throw new expression_exception('errorrule', $whole);
        }
        return [$m[1], $this->number($m[2])];
    }

    /**
     * Parse the reference layer list, one layer per line.
     *
     * Forms: "y = x^2", "x^2", "x = 3", "points (1, 2) (3, 4)". Options after "|":
     * solid, dashed or dotted, and any other text becomes the label.
     *
     * @param string $text all lines
     * @return array<int, array> layers with keys type, style, label and the type specific data
     */
    public function layers(string $text): array {
        $layers = [];
        foreach (preg_split('/\R/', $text) as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            $bits = array_map('trim', explode('|', $line));
            $main = array_shift($bits);
            $style = 'dashed';
            $label = '';
            foreach ($bits as $bit) {
                if (in_array(strtolower($bit), ['solid', 'dashed', 'dotted'], true)) {
                    $style = strtolower($bit);
                } else if ($bit !== '') {
                    $label = $bit;
                }
            }
            $layer = ['style' => $style, 'label' => $label];
            if (preg_match('/^points?\s+(.*)$/i', $main, $m)) {
                $layer['type'] = 'points';
                $layer['points'] = $this->points($m[1]);
            } else if (preg_match('/^x\s*=\s*(.+)$/i', $main, $m)) {
                $layer['type'] = 'vline';
                $layer['x'] = $this->number($m[1]);
            } else {
                $layer['type'] = 'function';
                $layer['expr'] = $this->function_of_x($main);
            }
            $layers[] = $layer;
        }
        return $layers;
    }

    /**
     * Parse the starting elements of a points question.
     *
     * One element per line: a point list "(1, 2) (3, 4)", a vector "(0, 0) -> (2, 1)",
     * "segment (0, 0) (2, 1)" or "ray (0, 0) -> (2, 1)".
     *
     * @param string $text all lines
     * @return array{points: array, vectors: array, segments: array, rays: array}
     */
    public function initial_elements(string $text): array {
        $elements = ['points' => [], 'vectors' => [], 'segments' => [], 'rays' => []];
        foreach (preg_split('/\R/', $text) as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            if (preg_match('/^(segment|ray)s?\b(.*)$/i', $line, $m)) {
                $kind = strtolower($m[1]);
                $elements[$kind . 's'][] = $kind === 'ray' ? $this->ray($m[2]) : $this->segment($m[2]);
            } else if (str_contains($line, '->') || str_contains($line, '→')) {
                $v = $this->vector($line);
                $elements['vectors'][] = [$v['x1'], $v['y1'], $v['x2'], $v['y2']];
            } else {
                $elements['points'] = array_merge($elements['points'], $this->points($line));
            }
        }
        return $elements;
    }

    /**
     * Parse a comma separated list of numbers or expressions.
     *
     * @param string $text the list
     * @return float[]
     */
    public function number_list(string $text): array {
        if (trim($text) === '') {
            return [];
        }
        return array_map(fn(string $p): float => $this->number($p), self::split_top_level($text, ','));
    }
}
