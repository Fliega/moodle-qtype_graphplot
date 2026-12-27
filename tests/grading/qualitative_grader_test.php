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

namespace qtype_graphplot\grading;

use qtype_graphplot\local\graph;
use qtype_graphplot\local\target;

#[\PHPUnit\Framework\Attributes\CoversClass(qualitative_grader::class)]
/**
 * Tests for the qualitative rule grader.
 *
 * @package    qtype_graphplot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qtype_graphplot\grading\qualitative_grader
 */
final class qualitative_grader_test extends \advanced_testcase {
    /**
     * A curve graph with a moveable parabola a*(x - h)^2 + k, starting at the origin.
     *
     * @return graph
     */
    protected static function parabola(): graph {
        $params = [];
        foreach (['a' => 1, 'h' => 0, 'k' => 0] as $name => $value) {
            $params[] = ['name' => $name, 'min' => -5, 'max' => 5, 'value' => $value];
        }
        $axis = ['xmin' => '-5', 'xmax' => '5', 'ymin' => '-5', 'ymax' => '10'];
        return new graph('curve', $axis, ['template' => 'a*(x - h)^2 + k', 'params' => $params], []);
    }

    /**
     * Rules and whether the parabola with a = 1, h = 2, k = -1 meets them.
     *
     * @return array[]
     */
    public static function rules_provider(): array {
        return [
            'shift right' => ['shift right', 0.1, 0.2, true],
            'shift right by 2' => ['shift right 2', 0.1, 0.2, true],
            'shift left' => ['shift left', 0.1, 0.2, false],
            'shift down' => ['shift down', 0.1, 0.2, true],
            'shift up' => ['shift up', 0.1, 0.2, false],
            'minimum' => ['minimum at 2', 0.25, 0.2, true],
            'minimum elsewhere' => ['minimum at -2', 0.25, 0.2, false],
            'no maximum' => ['maximum at 2', 0.25, 0.2, false],
            'root' => ['root at 1', 0.1, 0.2, true],
            'no root' => ['root at 0', 0.1, 0.2, false],
            'increasing' => ['increasing on [2, 5]', 0, 0.01, true],
            'not decreasing' => ['decreasing on [0, 4]', 0, 0.01, false],
            'y-intercept' => ['y-intercept = 3', 0.01, 0, true],
            'value' => ['value at 3 >= 0', 0, 0, true],
            'slope' => ['slope on [2, 4] = 2', 0.01, 0, true],
            'parameter' => ['param k < 0', 0, 0, true],
            'parameter equal' => ['param h = 1', 0.1, 0, false],
        ];
    }

    /**
     * Each rule is checked against the moved parabola.
     *
     * @dataProvider rules_provider
     * @param string $rule the rule
     * @param float $tol inner tolerance
     * @param float $outer outer tolerance (allowed wobble)
     * @param bool $met whether the rule is met
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('rules_provider')]
    public function test_rules(string $rule, float $tol, float $outer, bool $met): void {
        $graph = self::parabola();
        $state = $graph->normalise_state(['params' => ['a' => 1, 'h' => 2, 'k' => -1]]);
        $result = (new qualitative_grader())->grade($graph, $state, [new target(0, 'rule', $rule, $tol, $outer, 1, 'No')]);
        $this->assertSame($met ? 1.0 : 0.0, $result->get_fraction(), $rule);
    }

    /**
     * Asymptotes of a sketched curve and the shift of a sketch against a reference layer.
     */
    public function test_sketch_rules(): void {
        $graph = new graph('sketch', ['xmin' => '0', 'xmax' => '10', 'ymin' => '-5', 'ymax' => '5', 'layers' => 'x - 5'], [], []);
        $strokes = [];
        foreach (range(0, 100) as $i) {
            $x = $i / 10;
            $strokes[] = [$x, 3 / ($x + 1) + 1];
        }
        $state = $graph->normalise_state(['strokes' => [$strokes]]);
        $grader = new qualitative_grader();
        $targets = [
            new target(0, 'rule', 'asymptote y = 1 right', 0.4, 0.1, 1),
            new target(1, 'rule', 'asymptote y = 2 right', 0.4, 0.1, 1),
            new target(2, 'rule', 'decreasing on [0, 10]', 0, 0.01, 1),
            new target(3, 'rule', 'not a rule', 0, 0, 1),
        ];
        $result = $grader->grade($graph, $state, $targets);
        $this->assertSame([1.0, 0.0, 1.0, 0.0], array_column($result->get_items(), 'score'));

        $line = ['strokes' => [[[0, -2], [7, 5]]]];
        $shift = [new target(0, 'rule', 'shift left 3', 0.2, 0.2, 1)];
        $this->assertSame(1.0, $grader->grade($graph, $graph->normalise_state($line), $shift)->get_fraction());
    }

    /**
     * A turning point is found on a logarithmic axis, where the samples lie further apart than the tolerance.
     */
    public function test_extremum_on_logarithmic_axis(): void {
        $axis = ['xmin' => '1', 'xmax' => '10000', 'xstep' => '1000', 'ymin' => '-10', 'ymax' => '10', 'xscale' => 'log'];
        $params = [['name' => 'h', 'min' => 1, 'max' => 10000, 'step' => 0, 'value' => 1]];
        $graph = new graph('curve', $axis, ['template' => '-10*(ln(x) - ln(h))^2', 'params' => $params], []);
        $targets = [new target(0, 'rule', 'maximum at 5000', 0.5, 0.2, 1)];
        foreach ([[5000, 1.0], [4000, 0.0]] as [$h, $expected]) {
            $state = $graph->normalise_state(['params' => ['h' => $h]]);
            $this->assertSame($expected, (new qualitative_grader())->grade($graph, $state, $targets)->get_fraction());
        }
    }

    /**
     * A stroke that starts a few pixels beside the axis still has a value at the axis.
     */
    public function test_stroke_beside_the_axis(): void {
        $graph = new graph('sketch', ['xmin' => '0', 'xmax' => '10', 'ymin' => '-5', 'ymax' => '5'], [], []);
        $targets = [
            new target(0, 'rule', 'y-intercept = 3', 0.25, 0.25, 1),
            new target(1, 'rule', 'decreasing on [0, 5]', 0, 0.1, 1),
        ];
        foreach ([[0.05, [1.0, 1.0]], [0.5, [0.0, 0.0]]] as [$start, $expected]) {
            $state = $graph->normalise_state(['strokes' => [[[$start, 3 - $start / 2], [9, -1.5]]]]);
            $result = (new qualitative_grader())->grade($graph, $state, $targets);
            $this->assertSame($expected, array_column($result->get_items(), 'score'));
        }
        // The end of a rising stroke is no maximum.
        $state = $graph->normalise_state(['strokes' => [[[0, 0], [5, 4]]]]);
        $targets = [new target(0, 'rule', 'maximum at 5', 0.5, 0.1, 1)];
        $this->assertSame(0.0, (new qualitative_grader())->grade($graph, $state, $targets)->get_fraction());
    }
}
