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

namespace qtype_graphplot\math;

#[\PHPUnit\Framework\Attributes\CoversClass(expression_parser::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(expression::class)]
/**
 * Tests for the safe expression parser.
 *
 * @package    qtype_graphplot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qtype_graphplot\math\expression_parser
 * @covers     \qtype_graphplot\math\expression
 */
final class expression_parser_test extends \basic_testcase {
    /**
     * Valid expressions and their value at x = 2, y = 3.
     *
     * @return array[]
     */
    public static function values_provider(): array {
        return [
            'sum' => ['1 + 2 * 3', 7.0],
            'brackets' => ['(1 + 2) * 3', 9.0],
            'implicit product' => ['2x', 4.0],
            'implicit bracket' => ['2(x + 1)', 6.0],
            'implicit names' => ['x y', 6.0],
            'power is right associative' => ['x^2^3', 256.0],
            'unary minus below power' => ['-x^2', -4.0],
            'double star' => ['x**3', 8.0],
            'pi' => ['2 pi', 2 * M_PI],
            'e' => ['e^0', 1.0],
            'unicode' => ['3 × x − 1', 5.0],
            'log with base' => ['log(8, 2)', 3.0],
            'variadic max' => ['max(1, x, y)', 3.0],
            'atan2' => ['atan2(1, 1)', M_PI / 4],
            'abs' => ['abs(-3)', 3.0],
            'scientific' => ['1.5e2', 150.0],
            'odd root of negative' => ['(-8)^(1/3)', -2.0],
        ];
    }

    /**
     * Expressions evaluate as expected.
     *
     * @dataProvider values_provider
     * @param string $source the expression
     * @param float $expected the value at x = 2, y = 3
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('values_provider')]
    public function test_values(string $source, float $expected): void {
        $value = expression_parser::parse($source, ['x', 'y'])->evaluate(['x' => 2, 'y' => 3]);
        $this->assertEqualsWithDelta($expected, $value, 1e-9);
    }

    /**
     * Results outside the real numbers are NAN rather than errors.
     */
    public function test_undefined_values(): void {
        foreach (['sqrt(-1)', '1/0', 'ln(0)', 'log(-2)'] as $source) {
            $this->assertNan(expression_parser::parse($source)->evaluate(['x' => 1]), $source);
        }
    }

    /**
     * Invalid expressions and the error they report.
     *
     * @return array[]
     */
    public static function errors_provider(): array {
        return [
            'empty' => ['', 'errorexprempty'],
            'bad character' => ['3!', 'errorexprchar'],
            'unknown name' => ['z + 1', 'errorexprunknown'],
            'function without brackets' => ['sin x', 'errorexprneedsbracket'],
            'stray comma' => ['(1, 2)', 'errorexprunexpected'],
            'incomplete' => ['2 +', 'errorexprincomplete'],
            'missing bracket' => ['(1 + 2', 'errorexprend'],
            'wrong argument count' => ['atan2(1)', 'errorexprargs'],
            'too long' => [str_repeat('1+', 600) . '1', 'errorexprtoolong'],
            'too deep' => [str_repeat('(', 50) . '1' . str_repeat(')', 50), 'errorexprdepth'],
        ];
    }

    /**
     * Invalid expressions are rejected with a specific error.
     *
     * @dataProvider errors_provider
     * @param string $source the expression
     * @param string $errorcode the expected error code
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('errors_provider')]
    public function test_errors(string $source, string $errorcode): void {
        try {
            expression_parser::parse($source, ['x']);
            $this->fail('No exception for ' . $source);
        } catch (expression_exception $e) {
            $this->assertSame($errorcode, $e->errorcode);
        }
        $this->assertNotNull(expression_parser::validate($source, ['x']));
    }

    /**
     * Code is never executed: PHP functions that are not on the list are unknown names.
     */
    public function test_no_php_functions(): void {
        foreach (['system(1)', 'exec(1)', 'phpinfo()', 'eval(1)'] as $source) {
            $this->assertNotNull(expression_parser::validate($source), $source);
        }
    }

    /**
     * Reserved names and the variables an expression uses.
     */
    public function test_reserved_and_uses(): void {
        $this->assertTrue(expression_parser::is_reserved('Sin'));
        $this->assertTrue(expression_parser::is_reserved('pi'));
        $this->assertFalse(expression_parser::is_reserved('a'));
        $expr = expression_parser::parse('a*x + 1', ['x', 'a', 'b']);
        $this->assertTrue($expr->uses('a'));
        $this->assertFalse($expr->uses('b'));
        $this->assertSame('a*x + 1', $expr->source);
        $this->assertEqualsWithDelta(7.0, $expr->at(3, ['a' => 2]), 1e-12);
        $this->assertNull(expression_parser::validate('a*x', ['x', 'a']));
    }

    /**
     * Wide spaces from copied texts, and zero to a negative power.
     */
    public function test_copied_spaces_and_zero(): void {
        $this->assertSame(3.0, expression_parser::parse("x\u{00A0}+\u{2009}1")->evaluate(['x' => 2]));
        $this->assertTrue(is_nan(expression_parser::parse('x^-1')->evaluate(['x' => 0])));
    }
}
