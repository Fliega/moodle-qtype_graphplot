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

use qtype_graphplot\local\target;
use question_state;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/question/engine/tests/helpers.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\qtype_graphplot_renderer::class)]
/**
 * Attempts at graph plot questions through the question engine, including what is rendered.
 *
 * @package    qtype_graphplot
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qtype_graphplot_renderer
 */
final class walkthrough_test extends \qbehaviour_walkthrough_test_base {
    /**
     * The widget configuration rendered for the current attempt.
     *
     * @return array
     */
    protected function widget_config(): array {
        $html = $this->quba->render_question($this->slot, $this->displayoptions);
        $this->assertMatchesRegularExpression('/data-config="([^"]*)"/', $html);
        preg_match('/data-config="([^"]*)"/', $html, $m);
        return json_decode(html_entity_decode($m[1], ENT_QUOTES), true);
    }

    /**
     * Interactive behaviour: a wrong try, a hint and a right second try.
     */
    public function test_interactive(): void {
        $q = \test_question_maker::make_question('graphplot', 'points');
        $this->start_attempt_at_question($q, 'interactive', 1, 1);
        $prefix = $this->quba->get_field_prefix($this->slot);

        $this->check_current_state(question_state::$todo);
        $this->check_current_output(
            new \question_contains_tag_with_attributes('div', ['data-region' => 'qtype_graphplot-widget']),
            $this->get_contains_hidden_expectation($prefix . 'answer', ''),
            $this->get_contains_submit_button_expectation(true),
            $this->get_does_not_contain_feedback_expectation()
        );
        $config = $this->widget_config();
        $this->assertSame('points', $config['mode']);
        $this->assertSame([], $config['vars'], 'The variable occurs in the answer key only');
        $this->assertArrayNotHasKey('review', $config);

        // Submitting without an answer is invalid.
        $this->process_submission(['answer' => '', '-submit' => 1]);
        $this->check_current_state(question_state::$invalid);
        $this->check_current_output(new \question_pattern_expectation('/' . get_string('pleaseplot', 'qtype_graphplot') . '/'));

        $wrong = json_encode(['points' => [[1, 2]], 'vectors' => [[0, 0, -2, -3]]]);
        $this->process_submission(['answer' => $wrong, '-submit' => 1]);
        $this->check_current_state(question_state::$todo);
        $this->check_current_output(
            $this->get_contains_try_again_button_expectation(true),
            $this->get_contains_hint_expectation('Look at the axes.'),
            new \question_pattern_expectation('/Check the vector\./')
        );
        $config = $this->widget_config();
        $this->assertTrue($config['readonly']);
        // Correctness stays hidden until the question is finished.
        $this->assertSame(['neutral', 'neutral'], array_column($config['review']['items'], 'status'));

        $this->process_submission(['-tryagain' => 1]);
        $right = $q->get_correct_response()['answer'];
        $this->process_submission(['answer' => $right, '-submit' => 1]);
        $this->check_current_state(question_state::$gradedright);
        $this->check_current_mark(0.6666667);
    }

    /**
     * The history names every step, also a graph that was reset or emptied.
     */
    public function test_history(): void {
        $this->start_attempt_at_question(\test_question_maker::make_question('graphplot', 'points'), 'deferredfeedback', 1, 1);
        $this->process_submission(['answer' => '{"points":[[1,2]],"vectors":[]}']);
        $this->process_submission(['answer' => '{"points":[],"vectors":[]}']);
        $this->process_submission(['answer' => '{"points":[[2,2]],"vectors":[]}']);
        $this->process_submission(['answer' => '']);
        $attempt = $this->get_question_attempt();
        $actions = array_map([$attempt, 'summarise_action'], iterator_to_array($attempt->get_step_iterator(), false));
        $this->assertSame('Saved: Points: (1, 2)', $actions[1]);
        $this->assertSame('Saved: Points: (2, 2)', $actions[3]);
        $this->assertStringNotContainsString('{$a}', implode(' ', $actions));
        $this->quba->finish_all_questions();
        $this->check_current_state(question_state::$gaveup);
    }

    /**
     * A boundary without a shaded area is stored and shown again, and is not marked as finished.
     */
    public function test_unfinished_region(): void {
        $q = \test_question_maker::make_question('graphplot', 'region');
        $this->start_attempt_at_question($q, 'deferredfeedback', 1);
        $prefix = $this->quba->get_field_prefix($this->slot);

        // Leaving the page without drawing stores nothing.
        $this->process_submission(['answer' => '']);
        $this->check_step_count(1);

        $half = ['boundaries' => [[-1.5, 1, 1, 2, 0]], 'shaded' => []];
        $this->process_submission(['answer' => json_encode($half)]);
        $this->check_step_count(2);
        $this->check_current_state(question_state::$todo);
        $config = $this->widget_config();
        $this->assertEquals($half, $config['state']);
        $this->assertTrue($config['answered']);

        // Sending the page again is no change, removing the line is one.
        $this->process_submission(['answer' => json_encode($half)]);
        $this->check_step_count(2);
        $this->process_submission(['answer' => '']);
        $this->check_step_count(3);
        $this->check_current_state(question_state::$todo);
        $this->check_current_output($this->get_contains_hidden_expectation($prefix . 'answer', ''));
        $this->assertFalse($this->widget_config()['answered']);

        $this->process_submission(['answer' => json_encode($half)]);
        $this->quba->finish_all_questions();
        $this->check_current_state(question_state::$gaveup);
        $this->check_current_mark(null);
        $config = $this->widget_config();
        $this->assertEquals($half, $config['state']);
        $this->assertSame([], $config['review']['items']);
    }

    /**
     * The drawing stays on the page when "Check" refuses it as unfinished.
     */
    public function test_check_unfinished_region(): void {
        $q = \test_question_maker::make_question('graphplot', 'region');
        $this->start_attempt_at_question($q, 'immediatefeedback', 1);
        $half = ['boundaries' => [[-1.5, 1, 1, 2, 0]], 'shaded' => []];
        $this->process_submission(['answer' => json_encode($half), '-submit' => 1]);
        $this->check_current_state(question_state::$invalid);
        $this->assertEquals($half, $this->widget_config()['state']);
    }

    /**
     * Starting points that a student removed do not come back with the next page.
     */
    public function test_removed_starting_points(): void {
        $q = \test_question_maker::make_question('graphplot', 'points');
        $q->initialstate['initialpoints'] = '(1, 1)';
        $this->start_attempt_at_question($q, 'deferredfeedback', 1);
        $this->assertCount(1, $this->widget_config()['state']['points']);
        $this->process_submission(['answer' => '{"points":[],"vectors":[]}']);
        $this->check_current_state(question_state::$todo);
        $this->assertSame([], $this->widget_config()['state']['points']);
    }

    /**
     * Labels and feedback with comparison signs reach the page in full.
     */
    public function test_texts_with_signs(): void {
        $q = \test_question_maker::make_question('graphplot', 'bars');
        $q->initialstate['labels'] = '<18, 18-30, n>30';
        $q->axisconfig['xlabel'] = 'p<0.05 & more';
        $q->targets = [new local\target(0, 'bar', '<18 = 1', 0.25, 1, 1, 'Too high if n<30.')];
        $this->start_attempt_at_question($q, 'deferredfeedback', 1);
        $this->process_submission(['answer' => json_encode(['bars' => [4, 0, 0]])]);
        $config = $this->widget_config();
        $this->assertSame(['&lt;18', '18-30', 'n&gt;30'], $config['bars']['labels']);
        $this->assertSame('p&lt;0.05 &amp; more', $config['axis']['xlabel']);
        $this->quba->finish_all_questions();
        $this->check_current_output(new \question_pattern_expectation('/Too high if n&lt;30\./'));
    }

    /**
     * Deferred feedback: the review shows the answer key and the callouts.
     */
    public function test_deferred_review(): void {
        $q = \test_question_maker::make_question('graphplot', 'bars');
        $this->start_attempt_at_question($q, 'deferredfeedback', 2);
        $this->process_submission(['answer' => json_encode(['bars' => [1, 4, 2]])]);
        $this->check_current_state(question_state::$complete);
        $this->quba->finish_all_questions();
        $this->check_current_state(question_state::$gradedpartial);
        $this->check_current_mark(1.0);

        $this->displayoptions->rightanswer = \question_display_options::VISIBLE;
        $rightanswer = get_string('correctansweris', 'qtype_graphplot', 'Bars: A = 1, B = 3, C = 2');
        $this->check_current_output(
            new \question_contains_tag_with_attributes('ul', ['class' => 'qtype_graphplot-callouts list-unstyled mb-2']),
            new \question_pattern_expectation('/Check bar B\./'),
            new \question_pattern_expectation('/The bars should add up to 6\./'),
            new \question_pattern_expectation('/' . preg_quote($rightanswer, '/') . '/'),
            new \question_no_pattern_expectation('/Check bar A\./')
        );
        $config = $this->widget_config();
        $this->assertCount(3, $config['review']['targets'], 'Statistics have no target drawing');
        $this->assertSame(['labels' => ['A', 'B', 'C'], 'xvalues' => [1, 2, 3], 'chart' => 'bars'], $config['bars']);
    }

    /**
     * Curve questions never send the answer values to the browser, until the right answer is shown.
     */
    public function test_curve_answer_stays_on_server(): void {
        $q = \test_question_maker::make_question('graphplot', 'curve');
        $this->start_attempt_at_question($q, 'deferredfeedback', 1);
        $config = $this->widget_config();
        foreach ($config['params'] as $param) {
            $this->assertArrayNotHasKey('answer', $param);
        }
        $this->assertSame('(x - h)^2 + k', $config['template']);

        $this->process_submission(['answer' => json_encode(['params' => ['h' => 2, 'k' => -1]])]);
        $this->quba->finish_all_questions();
        $this->check_current_state(question_state::$gradedright);
        $this->displayoptions->rightanswer = \question_display_options::VISIBLE;
        $config = $this->widget_config();
        $this->assertEquals(['h' => 2, 'k' => -1], $config['review']['model']);
    }

    /**
     * Random values that only the answer key uses are sent together with the right answer, not before.
     */
    public function test_key_variables_stay_on_server(): void {
        $q = \test_question_maker::make_question('graphplot', 'curve');
        $q->axisconfig['layers'] = 'b*x | dashed | f';
        $q->initialstate['template'] = 'c*(x - h)^2 + k';
        foreach (['b' => 3, 'c' => 1, 'd' => 2] as $name => $value) {
            $q->vars[] = (object)['varname' => $name, 'minval' => $value, 'maxval' => $value, 'step' => 1];
        }
        $old = $q->targets[0];
        $q->targets[0] = new target(
            $old->index,
            $old->type,
            '(x - d)^2 - 1',
            $old->tolerance,
            $old->outer,
            $old->weight,
            $old->feedback
        );
        $this->start_attempt_at_question($q, 'deferredfeedback', 1);
        $this->assertEquals(['b' => 3, 'c' => 1], $this->widget_config()['vars']);

        $this->process_submission(['answer' => json_encode(['params' => ['h' => 0, 'k' => -1]])]);
        $this->quba->finish_all_questions();
        $this->displayoptions->rightanswer = \question_display_options::HIDDEN;
        $this->assertEquals(['b' => 3, 'c' => 1], $this->widget_config()['vars']);
        $this->displayoptions->rightanswer = \question_display_options::VISIBLE;
        $config = $this->widget_config();
        $this->assertEquals(['b' => 3, 'c' => 1, 'd' => 2], $config['vars']);
        $this->assertCount(1, $config['review']['targets']);
    }

    /**
     * Feedback about boundary lines names the inequality only when the right answer is shown.
     */
    public function test_boundary_feedback_keeps_inequality(): void {
        $q = \test_question_maker::make_question('graphplot', 'region');
        $this->start_attempt_at_question($q, 'deferredfeedback', 1);
        // The line y = 2 has the wrong style and the line x = -1 is missing.
        $this->process_submission(['answer' => json_encode(['boundaries' => [[-5, 2, 5, 2, 0]], 'shaded' => [[0, 0]]])]);
        $this->quba->finish_all_questions();

        $this->displayoptions->rightanswer = \question_display_options::HIDDEN;
        $this->check_current_output(
            new \question_pattern_expectation('/Check the line style of boundary 1\./'),
            new \question_pattern_expectation('/A boundary line is missing or not in the right place\./'),
            new \question_no_pattern_expectation('/should be dashed/'),
            new \question_no_pattern_expectation('/No boundary drawn along/')
        );
        $this->assertStringNotContainsString('-1', json_encode($this->widget_config()['review']));

        $this->displayoptions->rightanswer = \question_display_options::VISIBLE;
        $this->check_current_output(
            new \question_pattern_expectation('/The boundary of y &lt; 2 should be dashed/'),
            new \question_pattern_expectation('/No boundary drawn along x &gt;= -1\./')
        );
    }

    /**
     * Markers of rules point at the right position, so they come with the right answer only.
     */
    public function test_rule_markers_need_right_answer(): void {
        $q = \test_question_maker::make_question('graphplot', 'rules');
        $this->start_attempt_at_question($q, 'deferredfeedback', 1);
        $this->process_submission(['answer' => json_encode(['params' => ['h' => 0, 'k' => 0]])]);
        $this->quba->finish_all_questions();

        $this->displayoptions->rightanswer = \question_display_options::HIDDEN;
        $this->check_current_output(new \question_pattern_expectation('/The minimum should be at x = 2\./'));
        $this->assertSame([], array_column($this->widget_config()['review']['items'], 'marker'));

        $this->displayoptions->rightanswer = \question_display_options::VISIBLE;
        $this->assertEquals([[2, 4]], array_column($this->widget_config()['review']['items'], 'marker'));
    }
}
