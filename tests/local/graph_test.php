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
#[\PHPUnit\Framework\Attributes\CoversClass(target::class)]
/**
 * Tests for the resolved graph and the normalisation of responses.
 *
 * @package    qtype_graphplot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qtype_graphplot\local\graph
 * @covers     \qtype_graphplot\local\target
 */
final class graph_test extends \basic_testcase {
    /** @var array Axis settings used by most tests. */
    private const AXIS = ['xmin' => '-5', 'xmax' => '5', 'ymin' => '-5', 'ymax' => '5'];

    /**
     * Axis settings are evaluated and repaired.
     */
    public function test_resolve_axis(): void {
        $axis = graph::resolve_axis(['xmin' => '-pi', 'xmax' => '2pi', 'ymin' => '3', 'ymax' => '1', 'xstep' => '-0.5',
            'xscale' => 'log', 'yscale' => 'bogus', 'snap' => 'free', 'xminor' => 99, 'showtable' => 1]);
        $this->assertEqualsWithDelta(-M_PI, $axis['xmin'], 1e-12);
        $this->assertEqualsWithDelta(2 * M_PI, $axis['xmax'], 1e-12);
        $this->assertEquals(13.0, $axis['ymax']);
        $this->assertEquals(0.5, $axis['xstep']);
        $this->assertSame('linear', $axis['xscale']);
        $this->assertSame('linear', $axis['yscale']);
        $this->assertSame('free', $axis['snap']);
        $this->assertSame(10, $axis['xminor']);
        $this->assertTrue($axis['showtable']);

        $defaults = graph::resolve_axis(['xmin' => 'nonsense']);
        $this->assertEquals(-10.0, $defaults['xmin']);
        $this->assertSame('grid', $defaults['snap']);
        $this->assertSame('log', graph::resolve_axis(['xmin' => '1', 'xmax' => '1000', 'xscale' => 'log'])['xscale']);
    }

    /**
     * Malformed or oversized responses are ignored.
     */
    public function test_decode(): void {
        $this->assertNull(graph::decode(null));
        $this->assertNull(graph::decode(''));
        $this->assertNull(graph::decode('not json'));
        $this->assertNull(graph::decode('"text"'));
        $this->assertNull(graph::decode(str_repeat(' ', graph::MAX_RESPONSE_BYTES) . '{}'));
        $this->assertNull(graph::decode(str_repeat('[', 20) . str_repeat(']', 20)));
        $this->assertSame(['points' => []], graph::decode('{"points":[]}'));
    }

    /**
     * Points are cleaned, clamped near the viewport and limited.
     */
    public function test_normalise_points(): void {
        $graph = new graph('points', self::AXIS, ['maxpoints' => 3, 'pointtools' => 'points'], []);
        $state = $graph->normalise_state(['points' => [[1, 2], ['3', 'x'], [100, -100], [INF, 1], [0.1234567891, 0], [4, 4]],
            'vectors' => [[0, 0, 1, 1]]]);
        $this->assertSame([[1.0, 2.0], [5.5, -5.5]], $state['points']);
        $this->assertSame([], $state['vectors'], 'Vectors are not offered');
        $this->assertTrue($graph->has_content($state));
        $this->assertFalse($graph->has_content($graph->normalise_state(null)));
        $this->assertSame(3, $graph->max_elements());

        $graph = new graph('points', self::AXIS, ['pointtools' => 'vectors', 'maxpoints' => 500], []);
        $state = $graph->normalise_state(['points' => [[1, 2]], 'vectors' => [[0, 0, 1, 1], [0, 0, 1]]]);
        $this->assertSame([], $state['points']);
        $this->assertSame([[0.0, 0.0, 1.0, 1.0]], $state['vectors']);
        $this->assertSame(graph::LIMIT_ELEMENTS, $graph->max_elements());
        $this->assertSame(['point'], (new graph('points', [], ['pointtools' => 'other'], []))->point_tools());
    }

    /**
     * Curve parameters are clamped and locked parameters cannot change.
     */
    public function test_normalise_curve(): void {
        $graph = new graph('curve', self::AXIS, ['template' => 'a*(x - h)^2', 'params' => [
            ['name' => 'a', 'min' => -2, 'max' => 2, 'value' => 1, 'locked' => 1],
            ['name' => 'h', 'min' => -3, 'max' => 3, 'value' => 0, 'answer' => '2'],
            ['name' => ''],
        ]], []);
        $this->assertSame(['a', 'h'], $graph->param_names());
        $this->assertSame(['params' => ['a' => 1.0, 'h' => 0.0]], $graph->initial_state());
        $state = $graph->normalise_state(['params' => ['a' => 2, 'h' => 9]]);
        $this->assertSame(['params' => ['a' => 1.0, 'h' => 3.0]], $state);
        $f = $graph->student_function($state);
        $this->assertEqualsWithDelta(4.0, $f(1.0), 1e-12);
        $ref = $graph->reference_function();
        $this->assertEqualsWithDelta(1.0, $ref(1.0), 1e-12);
        $this->assertNotNull($graph->template());
    }

    /**
     * Sketch strokes become a function where the last stroke wins.
     */
    public function test_normalise_and_read_sketch(): void {
        $graph = new graph('sketch', self::AXIS, [], []);
        $state = $graph->normalise_state(['strokes' => [[[-4, 0], [0, 4]], [[2, 1]], [[-1, -1], [1, -1], 'bad']]]);
        $this->assertCount(2, $state['strokes']);
        $f = $graph->student_function($state);
        $this->assertEqualsWithDelta(1.0, $f(-3.0), 1e-12);
        $this->assertEqualsWithDelta(-1.0, $f(0.0), 1e-12, 'The later stroke wins');
        $this->assertNan($f(3.0));
        $this->assertNull($graph->student_function(['strokes' => []]));
    }

    /**
     * Bars keep their count and fall back to the starting heights.
     */
    public function test_normalise_bars(): void {
        $graph = new graph('bars', ['ymin' => '0', 'ymax' => '10'], ['labels' => 'A, B,, C', 'values' => '1, 2',
            'xvalues' => '10, 20'], []);
        $this->assertSame(['A', 'B', 'C'], $graph->bar_labels());
        $this->assertEquals([1.0, 2.0, 0.0], $graph->bar_initial());
        $this->assertEquals([1.0, 2.0, 3.0], $graph->bar_xvalues(), 'Wrong count of x values falls back to 1, 2, 3');
        $state = $graph->normalise_state(['bars' => [5, 'x', 99, 4]]);
        $this->assertEquals([5.0, 2.0, 10.0], $state['bars']);
    }

    /**
     * Region boundaries and shading.
     */
    public function test_region(): void {
        $graph = new graph('region', self::AXIS, ['maxboundaries' => 1], []);
        $state = $graph->normalise_state(['boundaries' => [[0, -5, 0, 5, 1], [1, 1, 1, 1]], 'shaded' => [[2, 2]]]);
        $this->assertSame([[0.0, -5.0, 0.0, 5.0, 1]], $state['boundaries']);
        $shaded = $graph->region_function($state);
        $this->assertTrue($shaded(3, -4));
        $this->assertFalse($shaded(-3, 0));
        $this->assertFalse($graph->has_content(['boundaries' => [], 'shaded' => []]));
    }

    /**
     * Layers, settings, sampling and default tolerances.
     */
    public function test_helpers(): void {
        $graph = new graph('sketch', self::AXIS + ['layers' => "x^2\nbroken(", 'xstep' => '2'], [], ['samples' => '50',
            'blank' => '']);
        $this->assertSame([], $graph->layers(), 'A broken layer list is skipped');
        $this->assertSame(50.0, $graph->grading('samples', 100));
        $this->assertSame(7.0, $graph->grading('blank', 7));
        $this->assertSame(1.0, $graph->unit());
        $this->assertEquals([-1.0, 0.0, 1.0], $graph->sample_xs(-1, 1, 3));
        $log = new graph('sketch', ['xmin' => '1', 'xmax' => '100', 'xscale' => 'log'], [], []);
        $this->assertEqualsWithDelta([1.0, 10.0, 100.0], $log->sample_xs(1, 100, 3), 1e-9);

        $this->assertEquals([0.25, 1.0], target::default_tolerances('point', $graph));
        $this->assertEquals([0.25, 1.0], target::default_tolerances('equation', $graph));
        $this->assertEquals([0.9, 0.5], target::default_tolerances('region', $graph));
        $t = target::from_record(3, (object)['elementtype' => 'point', 'targetdata' => '{"def":"(1, 2)","outer":2}',
            'tolerance' => '-1', 'weight' => '2', 'feedback' => null]);
        $this->assertSame([3, 'point', '(1, 2)', 0.0, 2.0, 2.0, ''], [$t->index, $t->type, $t->definition, $t->tolerance,
            $t->outer, $t->weight, $t->feedback]);
    }
}
