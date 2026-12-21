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

namespace qtype_graphplot\local;

use qtype_graphplot\math\expression_exception;

#[\PHPUnit\Framework\Attributes\CoversClass(definition_parser::class)]
/**
 * Tests for the answer key definition parser.
 *
 * @package    qtype_graphplot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qtype_graphplot\local\definition_parser
 */
final class definition_parser_test extends \basic_testcase {
    /**
     * Points, vectors and lists use the variable values.
     */
    public function test_points_and_vectors(): void {
        $parser = new definition_parser(['a' => 2.0]);
        $this->assertSame(['a'], $parser->variable_names());
        $this->assertEquals(['x' => 1.0, 'y' => 4.0], $parser->point('(1, 2a)'));
        $this->assertEquals([[1.0, 2.0], [3.0, 4.0]], $parser->points('(1, 2) (3, 4)'));
        $this->assertEquals(
            ['x1' => 0.0, 'y1' => 0.0, 'x2' => 2.0, 'y2' => 3.0, 'free' => false],
            $parser->vector('(0, 0) -> (a, 3)')
        );
        $this->assertEquals(
            ['x1' => 1.0, 'y1' => 1.0, 'x2' => 2.0, 'y2' => 2.0, 'free' => true],
            $parser->vector('free (1, 1) → (2, 2)')
        );
        $this->assertEquals([-1.0, 3.0], $parser->interval('[3, -1]'));
        $this->assertEquals([1.0, 2.0, 3.0], $parser->number_list('1, a, a + 1'));
        $this->assertSame([], $parser->number_list(' '));
        $this->assertEquals(['a', 'max(1, 2)'], definition_parser::split_top_level('a, max(1, 2)', ','));
    }

    /**
     * Equations accept a "y =" prefix and an optional domain.
     */
    public function test_equation(): void {
        $parser = new definition_parser();
        $eq = $parser->equation('y = 2*x + 1 on [-2, 2]');
        $this->assertEquals(-2.0, $eq['from']);
        $this->assertEquals(2.0, $eq['to']);
        $this->assertEqualsWithDelta(5.0, $eq['expr']->at(2), 1e-12);
        $eq = $parser->equation('f(x) = x^2');
        $this->assertNull($eq['from']);
        $this->assertEqualsWithDelta(9.0, $eq['expr']->at(3), 1e-12);
    }

    /**
     * Comparisons and inequalities.
     */
    public function test_inequalities(): void {
        $this->assertSame(['y', '<=', '2x'], definition_parser::split_comparison('y ≤ 2x'));
        $this->assertSame(['a', '>=', 'b'], definition_parser::split_comparison('a => b'));
        $this->assertNull(definition_parser::split_comparison('x + 1'));
        $this->assertTrue(definition_parser::compare(1.05, '=', 1, 0.1));
        $this->assertFalse(definition_parser::compare(1.2, '=', 1, 0.1));
        $this->assertTrue(definition_parser::compare(0.95, '>=', 1, 0.1));
        $this->assertFalse(definition_parser::compare(1.0, '<', 1, 0.1));
        $this->assertFalse(definition_parser::compare(NAN, '!=', 1, 0.1));

        $parser = new definition_parser();
        $ineq = $parser->inequality('y >= 2x + 1');
        $this->assertSame('>=', $ineq['op']);
        $this->assertFalse($ineq['strict']);
        $this->assertEqualsWithDelta([-2.0, 1.0, -1.0], $ineq['linear'], 1e-9);
        $this->assertNull($parser->inequality('y < x^2')['linear']);
        $this->assertCount(2, $parser->region('y < 2 and x >= -1'));
        $this->assertCount(3, $parser->region('x > 0; y > 0 && x + y < 4'));
    }

    /**
     * Bars by label or number, and statistics with their aliases.
     */
    public function test_bars_and_stats(): void {
        $parser = new definition_parser();
        $labels = ['Red', 'Green', 'Blue'];
        $this->assertEquals(['index' => 1, 'value' => 4.0], $parser->bar('green = 4', $labels));
        $this->assertEquals(['index' => 2, 'value' => 1.5], $parser->bar('#3 = 1.5', $labels));
        $this->assertNull(definition_parser::bar_index('#4', $labels));
        $this->assertEquals(['stat' => 'stddev', 'op' => '<', 'value' => 2.0], $parser->stat('sd < 2'));
        $this->assertEquals(['stat' => 'mean', 'op' => '=', 'value' => 50.0], $parser->stat('average = 50'));
    }

    /**
     * Every qualitative rule form.
     */
    public function test_rules(): void {
        $parser = new definition_parser();
        $this->assertEquals(['kind' => 'shift', 'direction' => 'right', 'amount' => 2.0], $parser->rule('Shift right 2'));
        $this->assertEquals(['kind' => 'shift', 'direction' => 'up', 'amount' => null], $parser->rule('shift up'));
        $this->assertEquals(['kind' => 'increasing', 'from' => 0.0, 'to' => 5.0], $parser->rule('increasing on [0, 5]'));
        $this->assertEquals(['kind' => 'maximum', 'x' => 3.0], $parser->rule('max at 3'));
        $this->assertEquals(['kind' => 'root', 'x' => -1.0], $parser->rule('zero at -1'));
        $this->assertEquals(['kind' => 'value', 'x' => 0.0, 'op' => '>', 'value' => 0.0], $parser->rule('y-intercept > 0'));
        $this->assertEquals(['kind' => 'value', 'x' => 2.0, 'op' => '=', 'value' => 1.0], $parser->rule('value at 2 = 1'));
        $this->assertEquals(
            ['kind' => 'slope', 'from' => 0.0, 'to' => 1.0, 'op' => '<', 'value' => 0.0],
            $parser->rule('slope on [0, 1] < 0')
        );
        $this->assertEquals(['kind' => 'asymptote', 'value' => 0.0, 'side' => 'right'], $parser->rule('asymptote y = 0 right'));
        $this->assertEquals(['kind' => 'param', 'name' => 'k', 'op' => '<', 'value' => 0.0], $parser->rule('param k < 0', ['k']));
    }

    /**
     * Reference layers and starting elements.
     */
    public function test_layers_and_initial_elements(): void {
        $parser = new definition_parser();
        $layers = $parser->layers("y = x^2 | solid | parabola\n# comment\nx = 3\npoints (1, 2) (2, 3) | dotted");
        $this->assertCount(3, $layers);
        $this->assertSame('function', $layers[0]['type']);
        $this->assertSame('solid', $layers[0]['style']);
        $this->assertSame('parabola', $layers[0]['label']);
        $this->assertSame('vline', $layers[1]['type']);
        $this->assertSame('dashed', $layers[1]['style']);
        $this->assertEquals(3.0, $layers[1]['x']);
        $this->assertSame('points', $layers[2]['type']);
        $this->assertSame('dotted', $layers[2]['style']);

        $elements = $parser->initial_elements("(1, 1) (2, 2)\n(0, 0) -> (1, 0)\nsegment (0, 1) -- (1, 1)\nRay (0, 0) -> (0, 1)");
        $this->assertEquals([[1.0, 1.0], [2.0, 2.0]], $elements['points']);
        $this->assertEquals([[0.0, 0.0, 1.0, 0.0]], $elements['vectors']);
        $this->assertEquals([[0.0, 1.0, 1.0, 1.0]], $elements['segments']);
        $this->assertEquals([[0.0, 0.0, 0.0, 1.0]], $elements['rays']);
    }

    /**
     * Segments and rays, joined by dashes, arrows or nothing; quartile statistics.
     */
    public function test_segments_rays_and_quartiles(): void {
        $parser = new definition_parser(['a' => 2.0]);
        $this->assertEquals([1.0, -2.0, 3.0, 4.0], $parser->segment('(1, -2) -- (3, 2*a)'));
        $this->assertEquals([1.0, -2.0, 3.0, 4.0], $parser->segment('(1, -1--1-2) — (3, 4)'));
        $this->assertEquals([0.0, 0.0, 1.0, 1.0], $parser->segment('(0, 0) (1, 1)'));
        $this->assertEquals([0.0, 0.0, 2.0, 1.0], $parser->ray('(0, 0) -> (a, 1)'));
        $this->assertEquals([0.0, 0.0, 2.0, 1.0], $parser->ray('(0, 0) → (a, 1)'));
        $this->assertSame('q1', $parser->stat('lowerquartile = 3')['stat']);
        $this->assertSame('iqr', $parser->stat('IQR > 2')['stat']);
    }

    /**
     * Malformed definitions and the error they report.
     *
     * @return array[]
     */
    public static function errors_provider(): array {
        return [
            'point with three parts' => ['point', '(1, 2, 3)', 'errorpoint'],
            'two points' => ['point', '(1, 2) (3, 4)', 'errorpoint'],
            'vector without arrow' => ['vector', '(1, 2) (3, 4)', 'errorvector'],
            'unbalanced' => ['points', '(1, 2', 'errorbrackets'],
            'empty interval' => ['interval', '[1, 1]', 'errorinterval'],
            'equality region' => ['inequality', 'y = x', 'errorinequality'],
            'bar without value' => ['stat', 'kurtosis = 1', 'errorstat'],
            'unknown rule' => ['rule', 'wiggly on [0, 1]', 'errorrule'],
            'undefined number' => ['number', 'sqrt(-1)', 'errorexprundefined'],
            'segment with one end' => ['segment', '(1, 2)', 'errorsegment'],
            'segment of length zero' => ['segment', '(1, 2) -- (1, 2)', 'errorsegment'],
            'ray with three points' => ['ray', '(0, 0) -> (1, 1) -> (2, 2)', 'errorray'],
            'starting segment broken' => ['initial_elements', 'segment (0, 0)', 'errorsegment'],
        ];
    }

    /**
     * Malformed definitions are rejected.
     *
     * @dataProvider errors_provider
     * @param string $method parser method
     * @param string $text definition
     * @param string $errorcode expected error
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('errors_provider')]
    public function test_errors(string $method, string $text, string $errorcode): void {
        $parser = new definition_parser();
        try {
            $parser->$method($text);
            $this->fail('No exception for ' . $text);
        } catch (expression_exception $e) {
            $this->assertSame($errorcode, $e->errorcode);
        }
    }

    /**
     * Bars need a known label, parameter rules a known parameter.
     */
    public function test_reference_errors(): void {
        $parser = new definition_parser();
        try {
            $parser->bar('Purple = 1', ['Red']);
            $this->fail('Unknown label accepted');
        } catch (expression_exception $e) {
            $this->assertSame('errorbarlabel', $e->errorcode);
        }
        try {
            $parser->rule('param q > 1', ['k']);
            $this->fail('Unknown parameter accepted');
        } catch (expression_exception $e) {
            $this->assertSame('errorruleparam', $e->errorcode);
        }
    }
}
