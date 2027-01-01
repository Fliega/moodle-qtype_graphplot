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
 * @copyright  2026 Fliega {@link http://fliega.com}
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
            $this->assertSame($response ? '' : null, $q->summarise_response($response));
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
     * Drawings that cannot be graded yet, with what comes before them.
     *
     * @return array[]
     */
    public static function unfinished_provider(): array {
        $line = '{"boundaries":[[-1.5,1,1,2,0]],"shaded":[]}';
        $twolines = '{"boundaries":[[-1.5,1,1,2,0],[0,0,1,1,1]],"shaded":[]}';
        $points = '{"points":[[1,2]],"vectors":[]}';
        $stroke = '{"strokes":[[[0,0],[1,1]]]}';
        return [
            'first boundary' => ['region', '', $line, 'Boundaries: (-1.5, 1)-(1, 2) solid; nothing shaded'],
            'second boundary' => ['region', $line, $twolines,
                'Boundaries: (-1.5, 1)-(1, 2) solid; (0, 0)-(1, 1) dashed; nothing shaded'],
            'boundary removed' => ['region', $line, '{"boundaries":[],"shaded":[]}', ''],
            'boundary reset' => ['region', $line, '', ''],
            'point removed' => ['points', $points, '{"points":[],"vectors":[]}', ''],
            'point reset' => ['points', $points, '', ''],
            'stroke removed' => ['sketch', $stroke, '{"strokes":[]}', ''],
            'stroke reset' => ['sketch', $stroke, '', ''],
        ];
    }

    /**
     * An unfinished drawing is a change that has to be stored, but no answer that can be graded.
     *
     * @dataProvider unfinished_provider
     * @param string $which test question name
     * @param string $before stored answer
     * @param string $after new answer
     * @param string $summary summary of the new answer
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('unfinished_provider')]
    public function test_unfinished_drawing(string $which, string $before, string $after, string $summary): void {
        $this->resetAfterTest();
        $q = $this->start($which);
        $response = ['answer' => $after];
        $this->assertFalse($q->is_same_response(['answer' => $before], $response));
        $this->assertTrue($q->is_same_response($response, $response));
        $this->assertFalse($q->is_complete_response($response));
        $this->assertFalse($q->is_gradable_response($response));
        $this->assertSame($summary, $q->summarise_response($response));
        $this->assertEquals([$q->id => \question_classified_response::no_response()], $q->classify_response($response));
    }

    /**
     * A page that was opened and left without drawing holds no new answer.
     *
     * @dataProvider modes_provider
     * @param string $which test question name
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('modes_provider')]
    public function test_untouched_graph(string $which): void {
        $this->resetAfterTest();
        $q = $this->start($which);
        $this->assertTrue($q->is_same_response([], ['answer' => '']));
        $this->assertTrue($q->is_same_response([], ['answer' => 'nonsense']));
        $this->assertNull($q->get_drawing(['answer' => '']));
        $correct = $q->get_correct_response();
        $this->assertFalse($q->is_same_response([], $correct));
        $this->assertFalse($q->is_same_response($correct, ['answer' => '']));
        $this->assertSame($q->get_state($correct), $q->get_drawing($correct));
    }

    /**
     * Bars, sliders and starting points that a student leaves or puts back.
     */
    public function test_starting_graph(): void {
        $this->resetAfterTest();
        // Setting a bar or a slider to the value it has is an answer, as before.
        foreach (['bars', 'boxplot', 'pie', 'curve', 'rules'] as $which) {
            $q = $this->start($which);
            $response = ['answer' => json_encode($q->get_graph()->initial_state())];
            $this->assertFalse($q->is_same_response([], $response), $which);
            $this->assertTrue($q->is_complete_response($response), $which);
        }
        // Without points of the teacher, an empty graph is the starting graph.
        $empty = ['answer' => '{"points":[],"vectors":[]}'];
        $q = $this->start('points');
        $this->assertTrue($q->is_same_response([], $empty));
        // With them, it is the graph of a student who removed them.
        $q = \test_question_maker::make_question('graphplot', 'points');
        $q->initialstate['initialpoints'] = '(1, 1)';
        $q->start_attempt(new \question_attempt_step(), 1);
        $this->assertNotEmpty($q->get_graph()->initial_state()['points']);
        $this->assertFalse($q->is_same_response([], $empty));
        $this->assertFalse($q->is_complete_response($empty));
        $this->assertSame([], $q->get_drawing($empty)['points']);
        $this->assertSame('', $q->summarise_response($empty));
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
     * Changes of a question between two versions.
     *
     * @return array[] Question, property of the initial state, its value before and after, and whether regrading is possible.
     */
    public static function versions_provider(): array {
        $same = fn(array $params): array => $params;
        $more = fn(array $params): array => [...$params, ['name' => 'b'] + $params[0]];
        $renamed = fn(array $params): array => [['name' => 'g'] + $params[0], $params[1]];
        return [
            'corrected label' => ['bars', 'labels', 'A, B, C', 'A, B2, C', true],
            'bar added at the end' => ['bars', 'labels', 'A, B, C', 'A, B, C, D', true],
            'last bar removed' => ['bars', 'labels', 'A, B, C, D', 'A, B, C', false],
            'bars moved' => ['bars', 'labels', 'A, B, C', 'B, A, C', false],
            'bar inserted' => ['bars', 'labels', 'A, B, C', 'A, X, B, C', false],
            'slice added' => ['pie', 'labels', 'Rent, Food, Savings', 'Rent, Food, Savings, Other', false],
            'another chart' => ['bars', 'chart', 'bars', 'pie', false],
            'tool added' => ['points', 'pointtools', 'point,vector', 'point,vector,ray', true],
            'tool removed' => ['points', 'pointtools', 'point,vector', 'point', false],
            'parameter added' => ['curve', 'params', $same, $more, true],
            'parameter removed' => ['curve', 'params', $more, $same, false],
            'parameter renamed' => ['curve', 'params', $same, $renamed, false],
        ];
    }

    /**
     * Regrading with another version is refused when the stored answers would mean something else, and works in all other cases.
     *
     * The report asks the usage first and then regrades. Both have to come to the same result.
     *
     * @dataProvider versions_provider
     * @param string $which test question name
     * @param string $field property of the initial state
     * @param string|\Closure $before its value in the version that was answered, or a change of the value
     * @param string|\Closure $after the same for the new version
     * @param bool $possible whether the answer still fits
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('versions_provider')]
    public function test_regrade_with_other_version(string $which, string $field, $before, $after, bool $possible): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $old = \test_question_maker::make_question('graphplot', $which);
        $change = fn($to, $value) => $to instanceof \Closure ? $to($value) : $to;
        $old->initialstate[$field] = $change($before, $old->initialstate[$field] ?? null);
        $new = \test_question_maker::make_question('graphplot', $which);
        $new->initialstate[$field] = $change($after, $new->initialstate[$field] ?? null);

        $quba = \question_engine::make_questions_usage_by_activity('qtype_graphplot', \context_system::instance());
        $quba->set_preferred_behaviour('deferredfeedback');
        $slot = $quba->add_question($old, 1);
        $quba->start_question($slot);
        $response = $old->get_correct_response();
        $quba->process_action($slot, $response);
        $quba->finish_question($slot);

        $message = $quba->validate_can_regrade_with_other_version($slot, $new);
        if ($possible) {
            $this->assertNull($message);
        } else {
            $this->assertNotEmpty($message);
            $this->expectException(\coding_exception::class);
        }
        $quba->regrade_question($slot, true, null, $new);
        $this->assertSame($new, $quba->get_question($slot));
        $this->assertSame($response['answer'], $quba->get_question_attempt($slot)->get_last_qt_var('answer'));
        $this->assertGreaterThan(0, $quba->get_question_fraction($slot));
    }

    /**
     * An answer never fits another kind of graph.
     */
    public function test_regrade_with_other_mode(): void {
        $this->resetAfterTest();
        $new = \test_question_maker::make_question('graphplot', 'sketch');
        $new->plotmode = 'curve';
        $this->assertNotNull($this->start('sketch')->validate_can_regrade_with_other_version($new));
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
