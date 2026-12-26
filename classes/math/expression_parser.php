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

namespace qtype_graphplot\math;

/**
 * Safe recursive-descent parser for real-valued maths expressions.
 *
 * Nothing is ever passed to eval(). The parser builds a tree of closures that
 * only call the whitelisted functions below. The grammar is mirrored exactly by
 * amd/src/expression.js so the authoring preview and the server agree.
 *
 * Grammar (highest binding last):
 *   expr    := term (('+' | '-') term)*
 *   term    := unary (('*' | '/') unary | <implicit> unary)*
 *   unary   := ('+' | '-') unary | power
 *   power   := primary ('^' unary)?
 *   primary := number | name | name '(' args ')' | '(' expr ')'
 *
 * Implicit multiplication is accepted after a number, a variable or a closing
 * bracket when the next token starts an operand, so "2x", "3(x-1)" and
 * "a(x-h)^2" work as teachers expect. "-x^2" is -(x^2).
 *
 * @package    qtype_graphplot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class expression_parser {
    /** @var int Longest accepted expression in characters. */
    public const MAX_LENGTH = 1000;

    /** @var int Deepest accepted nesting, protects the PHP stack. */
    public const MAX_DEPTH = 40;

    /** @var array<string, array{0: int, 1: int}> Function name => [min args, max args]; -1 means unlimited. */
    public const FUNCTIONS = [
        'abs' => [1, 1], 'acos' => [1, 1], 'asin' => [1, 1], 'atan' => [1, 1], 'atan2' => [2, 2],
        'ceil' => [1, 1], 'cos' => [1, 1], 'cosh' => [1, 1], 'cot' => [1, 1], 'csc' => [1, 1],
        'exp' => [1, 1], 'floor' => [1, 1], 'ln' => [1, 1], 'log' => [1, 2], 'log10' => [1, 1],
        'log2' => [1, 1], 'max' => [1, -1], 'min' => [1, -1], 'pow' => [2, 2], 'round' => [1, 1],
        'sec' => [1, 1], 'sign' => [1, 1], 'sin' => [1, 1], 'sinh' => [1, 1], 'sqrt' => [1, 1],
        'tan' => [1, 1], 'tanh' => [1, 1],
    ];

    /** @var array<string, float> Named constants. */
    public const CONSTANTS = ['pi' => M_PI, 'e' => M_E];

    /** @var array<int, array{0: string, 1: string|float}> Token list of the expression being parsed. */
    private array $tokens = [];

    /** @var int Current token position. */
    private int $pos = 0;

    /** @var int Current nesting depth. */
    private int $depth = 0;

    /** @var array<string, bool> Variable names the caller allows. */
    private array $allowed = [];

    /** @var array<string, bool> Variable names actually used. */
    private array $used = [];

    /**
     * Parse an expression.
     *
     * @param string $source the expression text
     * @param string[] $variables names that may appear as variables (for example x, a, h)
     * @return expression the compiled expression
     * @throws expression_exception when the text is not a valid expression
     */
    public static function parse(string $source, array $variables = ['x']): expression {
        $parser = new self();
        return $parser->run($source, $variables);
    }

    /**
     * Check an expression and return a human readable problem, or null when it is valid.
     *
     * @param string $source the expression text
     * @param string[] $variables allowed variable names
     * @return string|null the error message
     */
    public static function validate(string $source, array $variables = ['x']): ?string {
        try {
            self::parse($source, $variables);
            return null;
        } catch (expression_exception $e) {
            return $e->getMessage();
        }
    }

    /**
     * Whether a name is reserved for a function or constant.
     *
     * @param string $name the name
     * @return bool
     */
    public static function is_reserved(string $name): bool {
        $name = strtolower($name);
        return isset(self::FUNCTIONS[$name]) || isset(self::CONSTANTS[$name]);
    }

    /**
     * Parse and compile.
     *
     * @param string $source expression text
     * @param string[] $variables allowed variables
     * @return expression
     */
    private function run(string $source, array $variables): expression {
        $source = trim($source);
        if ($source === '') {
            throw new expression_exception('errorexprempty');
        }
        if (\core_text::strlen($source) > self::MAX_LENGTH) {
            throw new expression_exception('errorexprtoolong', self::MAX_LENGTH);
        }
        $this->allowed = array_fill_keys($variables, true);
        $this->tokens = self::tokenise($source);
        $this->pos = 0;
        $this->depth = 0;
        $this->used = [];
        $fn = $this->parse_expr();
        if ($this->pos < count($this->tokens)) {
            throw new expression_exception('errorexprunexpected', (string)$this->tokens[$this->pos][1]);
        }
        return new expression($source, $fn, array_keys($this->used));
    }

    /**
     * Split the text into tokens.
     *
     * Typographic symbols that teachers paste from documents are mapped to
     * their ASCII equivalents first.
     *
     * @param string $source expression text
     * @return array<int, array{0: string, 1: string|float}> list of [type, value]
     */
    public static function tokenise(string $source): array {
        $source = str_replace(['−', '–', '×', '·', '÷', 'π', '**'], ['-', '-', '*', '*', '/', 'pi', '^'], $source);
        // Text copied from a web page or a document often holds spaces of other widths.
        $source = preg_replace('/\p{Zs}/u', ' ', $source) ?? $source;
        $tokens = [];
        $len = strlen($source);
        $i = 0;
        while ($i < $len) {
            $ch = $source[$i];
            if (ctype_space($ch)) {
                $i++;
                continue;
            }
            if (preg_match('/\G(?:\d+\.?\d*|\.\d+)(?:[eE][+-]?\d+)?/', $source, $m, 0, $i)) {
                $tokens[] = ['num', (float)$m[0]];
                $i += strlen($m[0]);
                continue;
            }
            if (preg_match('/\G[A-Za-z_][A-Za-z0-9_]*/', $source, $m, 0, $i)) {
                $tokens[] = ['name', $m[0]];
                $i += strlen($m[0]);
                continue;
            }
            if (strpos('+-*/^(),', $ch) !== false) {
                $tokens[] = ['op', $ch];
                $i++;
                continue;
            }
            // Report the whole character, which may take several bytes.
            preg_match('/\G./su', $source, $m, 0, $i);
            throw new expression_exception('errorexprchar', $m[0] ?? $ch);
        }
        return $tokens;
    }

    /**
     * Peek at the current token.
     *
     * @return array{0: string, 1: string|float}|null
     */
    private function peek(): ?array {
        return $this->tokens[$this->pos] ?? null;
    }

    /**
     * Whether the current token is the given operator.
     *
     * @param string $op operator character
     * @return bool
     */
    private function is_op(string $op): bool {
        $t = $this->peek();
        return $t !== null && $t[0] === 'op' && $t[1] === $op;
    }

    /**
     * Consume an expected operator.
     *
     * @param string $op operator character
     */
    private function expect(string $op): void {
        if (!$this->is_op($op)) {
            $t = $this->peek();
            if ($t === null) {
                throw new expression_exception('errorexprend', $op);
            }
            throw new expression_exception('errorexprunexpected', (string)$t[1]);
        }
        $this->pos++;
    }

    /**
     * Guard against runaway nesting.
     */
    private function enter(): void {
        if (++$this->depth > self::MAX_DEPTH) {
            throw new expression_exception('errorexprdepth');
        }
    }

    /**
     * Parse a sum.
     *
     * @return \Closure
     */
    private function parse_expr(): \Closure {
        $this->enter();
        $left = $this->parse_term();
        while ($this->is_op('+') || $this->is_op('-')) {
            $op = $this->tokens[$this->pos++][1];
            $right = $this->parse_term();
            $l = $left;
            $left = $op === '+'
                ? static fn(array $v): float => $l($v) + $right($v)
                : static fn(array $v): float => $l($v) - $right($v);
        }
        $this->depth--;
        return $left;
    }

    /**
     * Whether the current token can start an operand (for implicit multiplication).
     *
     * @return bool
     */
    private function starts_operand(): bool {
        $t = $this->peek();
        if ($t === null) {
            return false;
        }
        return $t[0] === 'num' || $t[0] === 'name' || ($t[0] === 'op' && $t[1] === '(');
    }

    /**
     * Parse a product.
     *
     * @return \Closure
     */
    private function parse_term(): \Closure {
        $left = $this->parse_unary();
        while (true) {
            if ($this->is_op('*') || $this->is_op('/')) {
                $op = $this->tokens[$this->pos++][1];
            } else if ($this->starts_operand()) {
                $op = '*';
            } else {
                break;
            }
            $right = $this->parse_unary();
            $l = $left;
            $left = $op === '*'
                ? static fn(array $v): float => $l($v) * $right($v)
                : static fn(array $v): float => fdiv($l($v), $right($v));
        }
        return $left;
    }

    /**
     * Parse a signed operand.
     *
     * @return \Closure
     */
    private function parse_unary(): \Closure {
        if ($this->is_op('-')) {
            $this->pos++;
            $this->enter();
            $inner = $this->parse_unary();
            $this->depth--;
            return static fn(array $v): float => -$inner($v);
        }
        if ($this->is_op('+')) {
            $this->pos++;
            $this->enter();
            $inner = $this->parse_unary();
            $this->depth--;
            return $inner;
        }
        return $this->parse_power();
    }

    /**
     * Parse a power, right associative.
     *
     * @return \Closure
     */
    private function parse_power(): \Closure {
        $base = $this->parse_primary();
        if ($this->is_op('^')) {
            $this->pos++;
            $this->enter();
            $exp = $this->parse_unary();
            $this->depth--;
            return static fn(array $v): float => self::power($base($v), $exp($v));
        }
        return $base;
    }

    /**
     * Real power that returns NAN instead of a complex result, except for odd
     * roots of negative numbers written as fractions such as x^(1/3).
     *
     * @param float $b base
     * @param float $e exponent
     * @return float
     */
    public static function power(float $b, float $e): float {
        if ($b < 0 && floor($e) != $e) {
            // Accept odd roots: x^(1/3) is real for negative x.
            $inv = 1 / $e;
            if (abs($inv - round($inv)) < 1e-9 && ((int)round($inv)) % 2 !== 0) {
                return -((-$b) ** $e);
            }
            return NAN;
        }
        if ($b == 0 && $e < 0) {
            // PHP 8.4 and later report this as deprecated.
            return INF;
        }
        return $b ** $e;
    }

    /**
     * Parse a number, name, call or bracketed expression.
     *
     * @return \Closure
     */
    private function parse_primary(): \Closure {
        $t = $this->peek();
        if ($t === null) {
            throw new expression_exception('errorexprincomplete');
        }
        if ($t[0] === 'num') {
            $this->pos++;
            $value = (float)$t[1];
            return static fn(array $v): float => $value;
        }
        if ($t[0] === 'op' && $t[1] === '(') {
            $this->pos++;
            $inner = $this->parse_expr();
            $this->expect(')');
            return $inner;
        }
        if ($t[0] === 'name') {
            $this->pos++;
            $name = (string)$t[1];
            $lower = strtolower($name);
            if (isset(self::FUNCTIONS[$lower]) && $this->is_op('(')) {
                return $this->parse_call($lower);
            }
            if (isset(self::FUNCTIONS[$lower])) {
                throw new expression_exception('errorexprneedsbracket', $name);
            }
            if (isset($this->allowed[$name])) {
                $this->used[$name] = true;
                return static fn(array $v): float => isset($v[$name]) ? (float)$v[$name] : NAN;
            }
            if (isset(self::CONSTANTS[$lower])) {
                $value = self::CONSTANTS[$lower];
                return static fn(array $v): float => $value;
            }
            throw new expression_exception('errorexprunknown', $name);
        }
        throw new expression_exception('errorexprunexpected', (string)$t[1]);
    }

    /**
     * Parse the arguments of a function call.
     *
     * @param string $name function name (lower case)
     * @return \Closure
     */
    private function parse_call(string $name): \Closure {
        $this->expect('(');
        $args = [];
        if (!$this->is_op(')')) {
            $args[] = $this->parse_expr();
            while ($this->is_op(',')) {
                $this->pos++;
                $args[] = $this->parse_expr();
            }
        }
        $this->expect(')');
        [$min, $max] = self::FUNCTIONS[$name];
        $n = count($args);
        if ($n < $min || ($max >= 0 && $n > $max)) {
            throw new expression_exception('errorexprargs', $name);
        }
        return static function (array $v) use ($name, $args): float {
            $vals = [];
            foreach ($args as $a) {
                $vals[] = $a($v);
            }
            return self::call($name, $vals);
        };
    }

    /**
     * Evaluate a whitelisted function.
     *
     * @param string $name function name
     * @param float[] $a arguments
     * @return float
     */
    public static function call(string $name, array $a): float {
        $x = $a[0] ?? NAN;
        return match ($name) {
            'abs' => abs($x),
            'acos' => acos($x),
            'asin' => asin($x),
            'atan' => atan($x),
            'atan2' => atan2($a[0], $a[1]),
            'ceil' => ceil($x),
            'cos' => cos($x),
            'cosh' => cosh($x),
            'cot' => fdiv(cos($x), sin($x)),
            'csc' => fdiv(1.0, sin($x)),
            'exp' => exp($x),
            'floor' => floor($x),
            'ln' => $x > 0 ? log($x) : NAN,
            'log' => count($a) === 2
                ? (($x > 0 && $a[1] > 0 && $a[1] != 1) ? log($x) / log($a[1]) : NAN)
                : ($x > 0 ? log10($x) : NAN),
            'log10' => $x > 0 ? log10($x) : NAN,
            'log2' => $x > 0 ? log($x, 2) : NAN,
            'max' => max($a),
            'min' => min($a),
            'pow' => self::power($a[0], $a[1]),
            'round' => round($x),
            'sec' => fdiv(1.0, cos($x)),
            'sign' => $x <=> 0,
            'sin' => sin($x),
            'sinh' => sinh($x),
            'sqrt' => $x >= 0 ? sqrt($x) : NAN,
            'tan' => tan($x),
            'tanh' => tanh($x),
        };
    }
}
