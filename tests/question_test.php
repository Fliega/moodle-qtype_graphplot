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

namespace qtype_graphplot;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/question/engine/tests/helpers.php');
require_once($CFG->dirroot . '/question/type/graphplot/question.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\qtype_graphplot_question::class)]
/**
 * Tests for the graph plot question definition.
 *
 * @package    qtype_graphplot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qtype_graphplot_question
 */
final class question_test extends \advanced_testcase {
    /**
     * Make a test question and start it.
     *
     * @param string $which test question name
     * @param int $variant the variant
     * @return \qtype_graphplot_question
     */
    protected function start(string $which, int $variant = 1): \qtype_graphplot_question {
        $q = \test_question_maker::make_question('graphplot', $which);
        $q->start_attempt(new \question_attempt_step(), $variant);
        return $q;
    }

    /**
     * Test questions of every mode.
     *
     * @return array[]
     */
    public static function modes_provider(): array {
        return [['points'], ['curve'], ['rules'], ['sketch'], ['bars'], ['region'], ['lines'], ['boxplot'], ['pie']];
    }

    /**
     * The model answer of every mode is complete and gets full marks.
     *
     * @dataProvider modes_provider
     * @param string $which test question name
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('modes_provider')]
    public function test_correct_response(string $which): void {
        $this->resetAfterTest();
        $q = $this->start($which);
        $correct = $q->get_correct_response();
        $this->assertArrayHasKey('answer', $correct);
        $this->assertTrue($q->is_complete_response($correct));
        $this->assertSame('', $q->get_validation_error($correct));
        [$fraction, $state] = $q->grade_response($correct);
        $this->assertEqualsWithDelta(1.0, $fraction, 1e-6, $which);
        $this->assertSame(\question_state::$gradedright, $state);
        $this->assertNotEmpty($q->summarise_response($correct));
        $this->assertSame('correct', $q->classify_response($correct)[$q->id]->responseclassid);
    }

    /**
     * Empty, malformed and untouched responses are not gradable.
     */
    public function test_incomplete_responses(): void {
        $this->resetAfterTest();
        $q = $this->start('points');
        foreach ([[], ['answer' => ''], ['answer' => 'nonsense'], ['answer' => '{"points":[],"vectors":[]}']] as $response) {
            $this->assertFalse($q->is_complete_response($response));
            $this->assertFalse($q->is_gradable_response($response));
            $this->assertSame(get_string('pleaseplot', 'qtype_graphplot'), $q->get_validation_error($response));
            $this->assertNull($q->summarise_response($response));
        }
        $this->assertEquals([$q->id => \question_classified_response::no_response()], $q->classify_response([]));
        $this->assertSame(['answer' => PARAM_RAW], $q->get_expected_data());
    }

    /**
     * Partial answers, the number of parts right and equal responses.
     */
    public function test_partial_response(): void {
        $this->resetAfterTest();
        $q = $this->start('points', 2);
        $this->assertSame(3.0, $q->values['a']);
        $response = ['answer' => json_encode(['points' => [[1, 3]], 'vectors' => []])];
        [$fraction, $state] = $q->grade_response($response);
        $this->assertEqualsWithDelta(0.5, $fraction, 1e-9);
        $this->assertSame(\question_state::$gradedpartial, $state);
        $this->assertSame([1, 2], $q->get_num_parts_right($response));
        $this->assertSame('Points: (1, 3)', $q->summarise_response($response));
        $this->assertSame('partial', $q->classify_response($response)[$q->id]->responseclassid);
        $this->assertTrue($q->is_same_response($response, ['answer' => '{"points":[[1.0,3.0]],"vectors":[]}']));
        $this->assertFalse($q->is_same_response($response, ['answer' => '{"points":[[1,2]]}']));
    }

    /**
     * Variables are picked from the variant, kept in the step and put into the text.
     */
    public function test_variables(): void {
        $this->resetAfterTest();
        $q = \test_question_maker::make_question('graphplot', 'points');
        $this->assertSame(2, $q->get_num_variants());
        $step = new \question_attempt_step();
        $q->start_attempt($step, 2);
        $this->assertSame('2', $step->get_qt_var('_variant'));
        $this->assertSame('{"a":3}', $step->get_qt_var('_vars'));
        $this->assertStringContainsString('(1, 3)', $q->get_question_summary());

        // Reloading the attempt keeps the stored value even if the variant would give another.
        $other = \test_question_maker::make_question('graphplot', 'points');
        $stored = new \question_attempt_step(['_variant' => '1', '_vars' => '{"a":3,"gone":1}']);
        $other->apply_attempt_state($stored);
        $this->assertSame(['a' => 3.0], $other->values);
        $this->assertSame(1.0, $other->grade_response(['answer' => $q->get_correct_response()['answer']])[0]);
    }

    /**
     * Summaries of each mode.
     */
    public function test_summaries(): void {
        $this->resetAfterTest();
        $q = $this->start('curve');
        $this->assertSame('Parameters: h = 2, k = -1', $q->summarise_state(['params' => ['h' => 2, 'k' => -1]]));
        $q = $this->start('sketch');
        $this->assertSame('Sketch with 1 stroke(s) and 2 points', $q->summarise_state(['strokes' => [[[0, 0], [1, 1]]]]));
        $q = $this->start('bars');
        $this->assertSame('Bars: A = 1, B = 3, C = 0', $q->summarise_state(['bars' => [1, 3]]));
        $q = $this->start('region');
        $this->assertSame(
            'Boundaries: (0, 0)-(1, 1) dashed; shaded at (2, 0)',
            $q->summarise_state(['boundaries' => [[0, 0, 1, 1, 1]], 'shaded' => [[2, 0]]])
        );
        $q = $this->start('points');
        $this->assertSame('Points: (1, 2); Vector (0, 0) -> (2, 3)', $q->summarise_state(['points' => [[1, 2]],
            'vectors' => [[0, 0, 2, 3]]]));
        $this->assertSame('Segment (0, 0) -- (1, 1); Ray (0, 0) -> (2, 0)', $q->summarise_state(['points' => [],
            'segments' => [[0, 0, 1, 1]], 'rays' => [[0, 0, 2, 0]]]));
        $pie = $this->start('pie');
        $this->assertSame('Bars: Rent = 60 %, Food = 40 %, Savings = 0 %', $pie->summarise_state(['bars' => [60, 40, 0]]));
    }

    /**
     * A question whose options are missing grades nothing, a curve without answers has no model state.
     */
    public function test_missing_options_and_no_model(): void {
        $this->resetAfterTest();
        $q = $this->start('points');
        $q->missingoptions = true;
        $this->assertSame(0.0, $q->grade_response($q->get_correct_response())[0]);

        $q = \test_question_maker::make_question('graphplot', 'curve');
        foreach (array_keys($q->initialstate['params']) as $i) {
            $q->initialstate['params'][$i]['answer'] = null;
        }
        $q->start_attempt(new \question_attempt_step(), 1);
        $this->assertNull($q->get_model_state());
        $this->assertSame([], $q->get_correct_response());
    }

    /**
     * Regrading with another version is refused when the stored answers would mean something else.
     */
    public function test_regrade_with_other_version(): void {
        $this->resetAfterTest();
        $check = function (string $which, \Closure $change): bool {
            $old = $this->start($which);
            $new = \test_question_maker::make_question('graphplot', $which);
            $change($new);
            return $new->validate_can_regrade_with_other_version($old) === null;
        };
        $labels = fn(string $text) => function ($q) use ($text): void {
            $q->initialstate['labels'] = $text;
        };
        // Harmless: another answer key, a corrected label, a new bar at the end, one more tool.
        $this->assertTrue($check('bars', function ($q): void {
            $q->targets = array_slice($q->targets, 1);
        }));
        $this->assertTrue($check('bars', $labels('A, B2, C')));
        $this->assertTrue($check('bars', $labels('A, B, C, D')));
        $this->assertTrue($check('points', fn($q) => $q->initialstate['pointtools'] = 'point,vector,ray'));
        // Bars moved, inserted or removed.
        $this->assertFalse($check('bars', $labels('B, A, C')));
        $this->assertFalse($check('bars', $labels('A, X, B, C')));
        $this->assertFalse($check('bars', $labels('A, B')));
        $this->assertFalse($check('pie', $labels('Rent, Food, Savings, Other')));
        $this->assertFalse($check('bars', fn($q) => $q->initialstate['chart'] = 'pie'));
        $this->assertFalse($check('points', fn($q) => $q->initialstate['pointtools'] = 'point'));
        $this->assertFalse($check('curve', fn($q) => $q->initialstate['params'][0]['name'] = 'g'));
        $this->assertFalse($check('sketch', fn($q) => $q->plotmode = 'curve'));
    }

    /**
     * The model answer of a region: every part of it is shaded, and there is none for curved boundaries.
     */
    public function test_model_of_regions(): void {
        $this->resetAfterTest();
        $q = $this->start('region');
        $target = fn(int $i, string $def) => new local\target($i, 'region', $def, 0.9, 0.5, 1);
        $q->targets = [$target(0, 'x > 0 and y > 0'), $target(1, 'x < 0 and y < 0')];
        $correct = $q->get_correct_response();
        $state = json_decode($correct['answer'], true);
        $this->assertCount(2, $state['boundaries']);
        $this->assertCount(2, $state['shaded']);
        $this->assertEqualsWithDelta(1.0, $q->grade_response($correct)[0], 1e-9);

        $q = $this->start('region');
        $q->targets = [$target(0, 'y >= x^2')];
        $this->assertSame([], $q->get_correct_response());
    }
}
