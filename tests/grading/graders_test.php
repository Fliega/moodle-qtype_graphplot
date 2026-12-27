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

#[\PHPUnit\Framework\Attributes\CoversClass(coordinate_grader::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(curve_grader::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(stats_grader::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(region_grader::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(grader_base::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(grader_factory::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(grading_result::class)]
/**
 * Tests for the coordinate, curve, statistics and region graders and their shared parts.
 *
 * @package    qtype_graphplot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qtype_graphplot\grading\coordinate_grader
 * @covers     \qtype_graphplot\grading\curve_grader
 * @covers     \qtype_graphplot\grading\stats_grader
 * @covers     \qtype_graphplot\grading\region_grader
 * @covers     \qtype_graphplot\grading\grader_base
 * @covers     \qtype_graphplot\grading\grader_factory
 * @covers     \qtype_graphplot\grading\grading_result
 */
final class graders_test extends \advanced_testcase {
    /** @var array Axis settings used by the tests. */
    private const AXIS = ['xmin' => '-5', 'xmax' => '5', 'ymin' => '-5', 'ymax' => '5'];

    /**
     * Build a target.
     *
     * @param int $index position
     * @param string $type element type
     * @param string $def definition
     * @param float $tol inner tolerance
     * @param float $outer outer tolerance
     * @param float $weight weight
     * @return target
     */
    protected static function target(int $index, string $type, string $def, float $tol, float $outer, float $weight = 1): target {
        return new target($index, $type, $def, $tol, $outer, $weight, 'Feedback ' . $index);
    }

    /**
     * Linear partial credit, greedy matching and the factory.
     */
    public function test_shared_parts(): void {
        $this->assertSame(1.0, grader_base::linear_score(0.2, 0.25, 1));
        $this->assertEqualsWithDelta(0.5, grader_base::linear_score(0.625, 0.25, 1), 1e-12);
        $this->assertSame(0.0, grader_base::linear_score(1, 0.25, 1));
        $this->assertSame(0.0, grader_base::linear_score(0.3, 0.25, 0.25));
        $this->assertSame(0.0, grader_base::linear_score(NAN, 0.25, 1));
        $this->assertSame([0 => 1, 1 => 0, 2 => null], grader_base::match([[0.9, 1.0], [0.8, 0.2], []]));

        foreach (grader_factory::GRADERS as $method => $class) {
            $this->assertInstanceOf($class, grader_factory::create($method));
        }
        $this->expectException(\coding_exception::class);
        grader_factory::create('nonsense');
    }

    /**
     * The result adds weights, penalties and statuses.
     */
    public function test_grading_result(): void {
        $result = new grading_result();
        $this->assertSame(0.0, $result->get_fraction());
        $result->add(1.0, 3, 0);
        $result->add(0.5, 1, 1, 'Half');
        $result->add(-2, -1, null);
        $result->add_penalty(0.1);
        $result->add_penalty(-5);
        $result->note('notenocoverage');
        $this->assertEqualsWithDelta(0.775, $result->get_fraction(), 1e-7);
        $this->assertSame(1, $result->count_correct());
        $this->assertSame(['correct', 'partial', 'incorrect'], array_column($result->get_items(), 'status'));
        $this->assertSame(0.0, $result->get_items()[2]['weight']);
        $this->assertSame([['notenocoverage', null]], $result->get_notes());
        $this->assertSame(0.1, $result->get_penalty());
    }

    /**
     * Points and vectors: matching, partial credit and the penalty for extra elements.
     */
    public function test_coordinate(): void {
        $graph = new graph('points', self::AXIS, ['pointtools' => 'both'], ['extrapenalty' => '0.1']);
        $targets = [
            self::target(0, 'point', '(1, 2)', 0.25, 1),
            self::target(1, 'point', '(-3, -3)', 0.25, 1),
            self::target(2, 'vector', '(0, 0) -> (2, 0)', 0.25, 1),
            self::target(3, 'vector', 'free (0, 0) -> (0, 2)', 0.25, 1),
        ];
        $grader = new coordinate_grader();

        $right = ['points' => [[-3, -3], [1, 2]], 'vectors' => [[3, 3, 3, 5], [0, 0, 2, 0]]];
        $result = $grader->grade($graph, $right, $targets);
        $this->assertSame(1.0, $result->get_fraction());
        $this->assertSame(4, $result->count_correct());

        // One point half way to the outer radius, an extra point, a vector pointing 10 degrees off.
        $angle = deg2rad(10);
        $partial = ['points' => [[1.625, 2], [-3, -3], [4, 4]], 'vectors' => [[0, 0, 2 * cos($angle), 2 * sin($angle)]]];
        $result = $grader->grade($graph, $partial, $targets);
        $scores = array_column($result->get_items(), 'score');
        $this->assertEqualsWithDelta([0.5, 1.0, 0.5, 0.0], $scores, 1e-6);
        $this->assertEqualsWithDelta(0.5 - 0.1, $result->get_fraction(), 1e-6);
        $this->assertSame([['noteextraelements', 1]], $result->get_notes());

        // A definition that cannot be parsed scores nothing but still counts.
        $result = $grader->grade($graph, ['points' => [[1, 2]]], [self::target(0, 'point', '(1, 2)', 0.25, 1),
            self::target(1, 'point', '(1,', 0.25, 1)]);
        $this->assertSame(0.5, $result->get_fraction());
    }

    /**
     * Segments in either direction, rays by start and direction, distances along x and y.
     */
    public function test_segments_and_rays(): void {
        $graph = new graph('points', self::AXIS, ['pointtools' => 'segment,ray'], ['extrapenalty' => '0']);
        $targets = [
            self::target(0, 'segment', '(-2, 1) -- (2, 1)', 0.25, 1),
            self::target(1, 'ray', '(0, 0) -> (2, 2)', 0.25, 1),
        ];
        $grader = new coordinate_grader();
        $result = $grader->grade($graph, ['segments' => [[2, 1, -2, 1]], 'rays' => [[0, 0, 4, 4]]], $targets);
        $this->assertSame(1.0, $result->get_fraction(), 'Ends swapped and a farther through point are still right');
        $this->assertSame('segment', $result->get_items()[0]['overlay']['kind']);
        $this->assertEquals([0, 1], $result->get_items()[0]['overlay']['marker']);

        // One end half way to the limit; a ray 10 degrees off; a ray from the wrong start.
        $angle = deg2rad(55);
        $state = ['segments' => [[-2, 1, 2.625, 1]], 'rays' => [[0, 0, cos($angle), sin($angle)]]];
        $result = $grader->grade($graph, $state, $targets);
        $this->assertEqualsWithDelta([0.5, 0.5], array_column($result->get_items(), 'score'), 1e-6);
        $result = $grader->grade($graph, ['rays' => [[1, 1, 2, 2]]], $targets);
        $this->assertEqualsWithDelta([0.0, 0.0], array_column($result->get_items(), 'score'), 1e-6);

        // Along x and y, a tolerance counts grid steps: 0.5 x units or 5 y units here.
        $axes = new graph('points', self::AXIS + ['xstep' => '1', 'ystep' => '10'], [], ['pointdistance' => 'axes']);
        $point = [self::target(0, 'point', '(1, 1)', 0.5, 1)];
        $this->assertSame(1.0, $grader->grade($axes, ['points' => [[1.4, 5.5]]], $point)->get_fraction());
        $this->assertSame(0.0, $grader->grade($axes, ['points' => [[2, 1]]], $point)->get_fraction());
        $this->assertSame(0.0, $grader->grade($graph, ['points' => [[1.4, 5.5]]], $point)->get_fraction(), 'Euclidean');
    }

    /**
     * Sampled curves: RMSE credit, coverage and domains.
     */
    public function test_curve(): void {
        $grader = new curve_grader();
        $graph = new graph('curve', self::AXIS, ['template' => 'm*x + c', 'params' => [
            ['name' => 'm', 'min' => -5, 'max' => 5], ['name' => 'c', 'min' => -5, 'max' => 5]]], ['samples' => 50]);
        $target = [self::target(0, 'equation', '2x + 1 on [-2, 2]', 0.25, 1)];
        $this->assertSame(1.0, $grader->grade($graph, ['params' => ['m' => 2, 'c' => 1]], $target)->get_fraction());
        $result = $grader->grade($graph, ['params' => ['m' => 2, 'c' => 1.625]], $target);
        $this->assertEqualsWithDelta(0.5, $result->get_fraction(), 1e-6);
        $this->assertNotNull($result->get_items()[0]['overlay']['marker']);
        $this->assertSame(0.0, $grader->grade($graph, ['params' => ['m' => -2, 'c' => 0]], $target)->get_fraction());

        // A sketch that covers half of the domain loses credit for coverage.
        $sketch = new graph('sketch', self::AXIS, [], ['mincoverage' => '0.9']);
        $half = ['strokes' => [[[0, 1], [2, 5]]]];
        $result = $grader->grade($sketch, $half, [self::target(0, 'equation', '2x + 1 on [-2, 2]', 0.25, 1)]);
        $this->assertEqualsWithDelta(0.5 / 0.9, $result->get_fraction(), 0.05);
        $this->assertSame('notecoverage', $result->get_notes()[0][0]);
        $outside = ['strokes' => [[[3, 0], [4, 0]]]];
        $result = $grader->grade($sketch, $outside, [self::target(0, 'equation', '2x on [-2, 2]', 0.25, 1)]);
        $this->assertSame(0.0, $result->get_fraction());
        $this->assertSame([['notenocoverage', null]], $result->get_notes());
    }

    /**
     * Bar heights and statistics.
     */
    public function test_stats(): void {
        $stats = stats_grader::statistics([1, 2, 3, 4], [1, 2, 3, 2]);
        $this->assertEqualsWithDelta(2.75, $stats['mean'], 1e-12);
        $this->assertEquals(3.0, $stats['median']);
        $this->assertEquals(3.0, $stats['mode']);
        $this->assertEquals(8.0, $stats['total']);
        $this->assertEquals(3.0, $stats['range']);
        $this->assertEqualsWithDelta(sqrt($stats['variance']), $stats['stddev'], 1e-12);
        $this->assertLessThan(0, $stats['skewness']);
        $this->assertEquals(2.5, stats_grader::statistics([1, 2, 3, 4], [1, 1, 1, 1])['median']);
        $this->assertNan(stats_grader::statistics([1, 2], [0, 0])['mean']);

        $graph = new graph('bars', ['ymin' => '0', 'ymax' => '10'], ['labels' => 'A, B, C, D'], []);
        $targets = [
            self::target(0, 'bar', 'B = 2', 0.25, 1),
            self::target(1, 'stat', 'mean = 2.75', 0.01, 0.5),
            self::target(2, 'stat', 'skewness < 0', 0, 0),
            self::target(3, 'stat', 'total > 10', 0, 0),
        ];
        $result = (new stats_grader())->grade($graph, ['bars' => [1, 2, 3, 2]], $targets);
        $this->assertSame([1.0, 1.0, 1.0, 0.0], array_column($result->get_items(), 'score'));
        $this->assertSame(0.75, $result->get_fraction());

        // Quartiles of a frequency distribution, with the midpoint rule of the median.
        $stats = stats_grader::statistics([1, 2, 3, 4, 5, 6, 7, 8], [1, 1, 1, 1, 1, 1, 1, 1]);
        $this->assertEquals([2.5, 4.5, 6.5, 4.0], [$stats['q1'], $stats['median'], $stats['q3'], $stats['iqr']]);
        $this->assertEquals(2.0, stats_grader::statistics([1, 2, 3], [1, 5, 1])['q1']);
        $this->assertSame([], stats_grader::box_statistics([1, 2]));

        $box = new graph('bars', ['ymin' => '0', 'ymax' => '10'], ['chart' => 'boxplot'], []);
        $targets = [
            self::target(0, 'bar', 'Q1 = 4', 0.25, 1),
            self::target(1, 'stat', 'iqr = 3', 0.25, 1),
            self::target(2, 'stat', 'range >= 8', 0, 0),
            self::target(3, 'stat', 'mean = 5', 0, 0),
        ];
        $result = (new stats_grader())->grade($box, ['bars' => [1, 4, 5, 7, 9]], $targets);
        $this->assertSame([1.0, 1.0, 1.0, 0.0], array_column($result->get_items(), 'score'), 'A box plot has no mean');

        $pie = new graph('bars', self::AXIS, ['chart' => 'pie', 'labels' => 'Rent, Food'], []);
        $targets = [self::target(0, 'bar', 'Rent = 60', 1, 5), self::target(1, 'stat', 'total = 100', 0, 0)];
        $result = (new stats_grader())->grade($pie, ['bars' => [62.5, 37.5]], $targets);
        $this->assertEqualsWithDelta([0.625, 0.0], array_column($result->get_items(), 'score'), 1e-9);
    }

    /**
     * Region overlap and boundary styles.
     */
    public function test_region(): void {
        $graph = new graph('region', self::AXIS, [], ['iouweight' => '0.5', 'resolution' => '40']);
        $targets = [self::target(0, 'region', 'y < 2 and x >= -1', 0.9, 0.5)];
        $grader = new region_grader();

        $right = ['boundaries' => [[-5, 2, 5, 2, 1], [-1, -5, -1, 5, 0]], 'shaded' => [[0, 0]]];
        $result = $grader->grade($graph, $right, $targets);
        $this->assertSame(1.0, $result->get_fraction());
        $this->assertSame(1.0, $result->get_items()[0]['overlay']['iou']);
        $this->assertSame('Boundary 1 is correct.', $result->get_items()[1]['message']);
        $this->assertSame('Boundary of y &lt; 2 is correct.', $result->get_items()[1]['overlay']['keymessage']);

        // Same shading, but the strict boundary drawn solid and the other one missing.
        $styles = ['boundaries' => [[-5, 2, 5, 2, 0], [-1, -5, -1, 5, 0]], 'shaded' => [[0, 0]]];
        $result = $grader->grade($graph, $styles, $targets);
        $this->assertSame([1.0, 0.5, 1.0], array_column($result->get_items(), 'score'));
        $this->assertSame('Check the line style of boundary 1.', $result->get_items()[1]['message']);
        $this->assertStringContainsString('should be dashed', $result->get_items()[1]['overlay']['keymessage']);

        $wrong = ['boundaries' => [[-5, 2, 5, 2, 1]], 'shaded' => [[0, 4]]];
        $result = $grader->grade($graph, $wrong, $targets);
        $this->assertSame(0.0, $result->get_items()[0]['score']);
        $this->assertSame('A boundary line is missing or not in the right place.', $result->get_items()[2]['message']);
        $this->assertSame('No boundary drawn along x &gt;= -1.', $result->get_items()[2]['overlay']['keymessage']);

        $this->assertNull(region_grader::clip($graph, [10, 10, 10, 11]));
        $this->assertEquals([[-5.0, 0.0], [5.0, 0.0]], region_grader::clip($graph, [0, 0, 1, 0]));
    }

    /**
     * Values exactly on the edge of a tolerance count as inside, also when the computer is a little off.
     */
    public function test_edges_of_tolerances(): void {
        $this->assertSame(1.0, grader_base::linear_score(abs(0.4 - 0.3), 0.1, 0.1));
        $this->assertSame(1.0, grader_base::linear_score(abs(round(M_PI / 3, 6) - M_PI / 3), 0, 0));
        $this->assertSame(0.0, grader_base::linear_score(0.101, 0.1, 0.1));

        $graph = new graph('points', self::AXIS, [], []);
        $state = $graph->normalise_state(['points' => [[M_PI / 3, sqrt(2)]]]);
        $targets = [self::target(0, 'point', '(pi/3, sqrt(2))', 0, 0)];
        $this->assertSame(1.0, (new coordinate_grader())->grade($graph, $state, $targets)->get_fraction());

        $graph = new graph('bars', ['ymin' => '0', 'ymax' => '5'], ['labels' => 'A, B'], []);
        $state = $graph->normalise_state(['bars' => [0.1, 0.2]]);
        $targets = [
            self::target(0, 'stat', 'total <= 0.3', 0, 0),
            self::target(1, 'stat', 'total > 0.3', 0, 0),
            self::target(2, 'stat', 'total = 0.3', 0, 0),
        ];
        $result = (new stats_grader())->grade($graph, $state, $targets);
        $this->assertSame([1.0, 0.0, 1.0], array_column($result->get_items(), 'score'));
    }

    /**
     * Nobody can sketch the part of a curve that lies outside of the graph.
     */
    public function test_curve_leaves_the_graph(): void {
        $graph = new graph('sketch', ['xmin' => '-10', 'xmax' => '10', 'ymin' => '-10', 'ymax' => '10'], [], []);
        $targets = [self::target(0, 'equation', 'x^2 - 4', 0.5, 2)];
        $stroke = array_map(fn($x) => [$x, $x ** 2 - 4], range(-3.7, 3.7, 0.1));
        $grader = new curve_grader();
        $right = $graph->normalise_state(['strokes' => [$stroke]]);
        $this->assertSame(1.0, $grader->grade($graph, $right, $targets)->get_fraction());
        // Half of the visible part is still not enough.
        $half = $graph->normalise_state(['strokes' => [array_slice($stroke, 37)]]);
        $this->assertEqualsWithDelta(0.5263, $grader->grade($graph, $half, $targets)->get_fraction(), 0.001);
    }

    /**
     * A stroke is straight on the screen, also on logarithmic axes.
     */
    public function test_sketch_on_logarithmic_axes(): void {
        $grader = new curve_grader();
        $log = ['xmin' => '1', 'xmax' => '10000', 'ymin' => '0.1', 'ymax' => '1000', 'xscale' => 'log', 'yscale' => 'log'];
        $graph = new graph('sketch', $log, [], []);
        $state = $graph->normalise_state(['strokes' => [[[1, 1000], [10000, 0.1]]]]);
        $this->assertEqualsWithDelta(10, $graph->student_function($state)(100), 1e-9);
        $result = $grader->grade($graph, $state, [self::target(0, 'equation', '1000/x', 0.5, 2)]);
        $this->assertSame(1.0, $result->get_fraction());

        // Growth over time: only the y axis is logarithmic, then only the x axis.
        $growth = new graph('sketch', ['xmin' => '0', 'xmax' => '10', 'ymin' => '1', 'ymax' => '2000', 'yscale' => 'log'], [], []);
        $state = $growth->normalise_state(['strokes' => [[[0, 1], [10, 1024]]]]);
        $result = $grader->grade($growth, $state, [self::target(0, 'equation', '2^x', 0.5, 2)]);
        $this->assertSame(1.0, $result->get_fraction());
        $slow = new graph('sketch', ['xmin' => '1', 'xmax' => '1000', 'ymin' => '-1', 'ymax' => '5', 'xscale' => 'log'], [], []);
        $state = $slow->normalise_state(['strokes' => [[[1, 0], [1000, 3]]]]);
        $result = $grader->grade($slow, $state, [self::target(0, 'equation', 'log10(x)', 0.05, 0.2)]);
        $this->assertSame(1.0, $result->get_fraction());
    }

    /**
     * Regions whose boundaries run through the centres of the grid cells, and regions that share boundaries.
     */
    public function test_region_on_the_grid(): void {
        $graph = new graph('region', self::AXIS, [], []);
        $grader = new region_grader();
        $strip = [self::target(0, 'region', 'y >= x and y <= x + 1', 0.9, 0.5)];
        $lines = [[-5, -5, 5, 5, 0], [-5, -4, 4, 5, 0]];
        $result = $grader->grade($graph, ['boundaries' => $lines, 'shaded' => [[0, 0.5]]], $strip);
        $this->assertSame(1.0, $result->get_fraction());
        $result = $grader->grade($graph, ['boundaries' => $lines, 'shaded' => [[0, 3]]], $strip);
        $this->assertSame(0.0, $result->get_items()[0]['score']);

        $quarters = [
            self::target(0, 'region', 'x > 0 and y > 0', 0.9, 0.5),
            self::target(1, 'region', '-x > 0 and y <= 0', 0.9, 0.5),
        ];
        $cross = ['boundaries' => [[0, -5, 0, 5, 1], [-5, 0, 5, 0, 1]], 'shaded' => [[2, 2], [-2, -2]]];
        $result = $grader->grade($graph, $cross, $quarters);
        $this->assertCount(3, $result->get_items());
        $this->assertSame(1.0, $result->get_fraction());
        // The horizontal line is dashed for one region and solid for the other, the vertical one is always dashed.
        $cross['boundaries'][0][4] = 0;
        $cross['boundaries'][1][4] = 0;
        $this->assertSame([1.0, 0.5, 1.0], array_column($grader->grade($graph, $cross, $quarters)->get_items(), 'score'));
    }
}
