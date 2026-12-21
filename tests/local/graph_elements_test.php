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

#[\PHPUnit\Framework\Attributes\CoversClass(graph::class)]
/**
 * Tests for point tools, lines, polar grids, box plots and pie charts.
 *
 * @package    qtype_graphplot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qtype_graphplot\local\graph
 */
final class graph_elements_test extends \basic_testcase {
    /** @var array Axis settings used by most tests. */
    private const AXIS = ['xmin' => '-5', 'xmax' => '5', 'ymin' => '-5', 'ymax' => '5'];

    /**
     * Tools are read from lists and from the settings of earlier versions; segments and rays need two ends.
     */
    public function test_point_tools_and_lines(): void {
        $this->assertSame(['point', 'vector'], graph::parse_tools('both'));
        $this->assertSame(['vector'], graph::parse_tools('vectors'));
        $this->assertSame(['segment', 'ray'], graph::parse_tools('ray, Segment, circle'));
        $this->assertSame(['point'], graph::parse_tools(''));

        $graph = new graph('points', self::AXIS, ['pointtools' => 'segment,ray',
            'initialpoints' => "segment (0, 0) -- (1, 0)\n(2, 2)"], []);
        $initial = ['points' => [[2.0, 2.0]], 'vectors' => [], 'segments' => [[0.0, 0.0, 1.0, 0.0]], 'rays' => []];
        $this->assertSame($initial, $graph->initial_state());
        $state = $graph->normalise_state(['points' => [[1, 1]], 'segments' => [[0, 0, 1, 1], [2, 2, 2, 2]],
            'rays' => [[0, 0, '1', 0], [1, 1, 1]]]);
        $this->assertSame(['points' => [], 'vectors' => [], 'segments' => [[0.0, 0.0, 1.0, 1.0]],
            'rays' => [[0.0, 0.0, 1.0, 0.0]]], $state);
        $this->assertTrue($graph->has_content($state));
        $this->assertFalse($graph->has_content($graph->normalise_state(['segments' => [[1, 1, 1, 1]]])));
    }

    /**
     * Distances are straight or measured in grid steps along each axis; polar grids need linear axes.
     */
    public function test_distance_and_polar_grid(): void {
        $axis = self::AXIS + ['xstep' => '1', 'ystep' => '10', 'grid' => 'polar'];
        $plain = new graph('points', $axis, [], []);
        $this->assertEqualsWithDelta(5.0, $plain->distance(0, 0, 3, 4), 1e-12);
        $this->assertFalse($plain->separate_axes());
        $this->assertSame('polar', $plain->axis['grid']);

        $axes = new graph('points', $axis, [], ['pointdistance' => 'axes']);
        $this->assertTrue($axes->separate_axes());
        $this->assertEqualsWithDelta(0.5, $axes->distance(0, 0, 0.2, 5), 1e-12, 'Five y units are half a y step');
        $this->assertEqualsWithDelta(0.8, $axes->distance(0, 0, -0.8, 1), 1e-12);

        $this->assertSame('cartesian', (new graph('bars', $axis, [], []))->axis['grid'], 'Only points questions');
        $this->assertSame('cartesian', graph::resolve_axis(['grid' => 'polar', 'xscale' => 'pi'])['grid']);
        $this->assertSame('cartesian', graph::resolve_axis(['grid' => 'spiral'])['grid']);
    }

    /**
     * Box plots keep five ordered values in range, pie slices add up to 100.
     */
    public function test_box_plot_and_pie(): void {
        $box = new graph('bars', ['ymin' => '0', 'ymax' => '12'], ['chart' => 'boxplot', 'labels' => 'ignored'], []);
        $this->assertSame('boxplot', $box->chart());
        $this->assertSame(graph::BOX_LABELS, $box->bar_labels());
        $this->assertEquals([2, 4, 6, 8, 10], $box->bar_initial());
        $this->assertEquals([0, 3, 5, 9, 12], $box->normalise_state(['bars' => [5, 3, -4, 99, 9]])['bars']);
        $this->assertEquals([2, 4, 6, 8, 10], $box->normalise_state(['bars' => ['x']])['bars'], 'Missing values start over');
        $box = new graph('bars', ['ymin' => '0', 'ymax' => '12'], ['chart' => 'boxplot', 'values' => '9, 1, 3, 5, 7'], []);
        $this->assertEquals([1, 3, 5, 7, 9], $box->bar_initial());

        $pie = new graph('bars', self::AXIS, ['chart' => 'pie', 'labels' => 'A, B, C, D'], []);
        $this->assertEquals([25, 25, 25, 25], $pie->bar_initial());
        $this->assertEquals([50, 0, 25, 25], $pie->normalise_state(['bars' => [20, -5, 10, 10]])['bars']);
        $this->assertEquals([25, 25, 25, 25], $pie->normalise_state(['bars' => [0, 0, 0, 0]])['bars']);
        $pie = new graph('bars', self::AXIS, ['chart' => 'pie', 'labels' => 'A, B', 'values' => '1, 3'], []);
        $this->assertEquals([25, 75], $pie->bar_initial());
        $this->assertSame('bars', (new graph('bars', self::AXIS, ['chart' => 'radar'], []))->chart());
    }
}
