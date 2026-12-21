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

/**
 * Test helper for the graph plot question type.
 *
 * @package    qtype_graphplot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/question/engine/tests/helpers.php');
require_once($CFG->dirroot . '/question/type/graphplot/question.php');

use qtype_graphplot\local\form_mapper;
use qtype_graphplot\local\target;

/**
 * Builds graph plot test questions, one for each interaction mode.
 *
 * Each question exists as editing form data (used by the question generator,
 * Behat and the save tests) and as a ready question object built from that
 * same data, so both paths describe the same question.
 *
 * @package    qtype_graphplot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class qtype_graphplot_test_helper extends question_test_helper {
    #[\Override]
    public function get_test_questions() {
        return ['points', 'curve', 'sketch', 'bars', 'region', 'rules', 'lines', 'boxplot', 'pie'];
    }

    /**
     * Form data shared by all test questions.
     *
     * @param string $name question name
     * @param string $text question text
     * @param string $mode plot mode
     * @param string $method grading method
     * @return stdClass
     */
    protected function base_form_data(string $name, string $text, string $mode, string $method): stdClass {
        $form = (object)form_mapper::defaults();
        $form->name = $name;
        $form->questiontext = ['text' => $text, 'format' => FORMAT_HTML];
        $form->generalfeedback = ['text' => 'General feedback.', 'format' => FORMAT_HTML];
        $form->defaultmark = 1;
        $form->penalty = 0.3333333;
        $form->status = \core_question\local\bank\question_version_status::QUESTION_STATUS_READY;
        $form->plotmode = $mode;
        $form->gradingmethod = $method;
        $form->xmin = '-5';
        $form->xmax = '5';
        $form->ymin = '-5';
        $form->ymax = '5';
        $form->snapmode = 'half';
        $form->showtable = 1;
        $form->correctfeedback = ['text' => 'Well done.', 'format' => FORMAT_HTML];
        $form->partiallycorrectfeedback = ['text' => 'Parts are right.', 'format' => FORMAT_HTML];
        $form->incorrectfeedback = ['text' => 'Not right.', 'format' => FORMAT_HTML];
        $form->shownumcorrect = 1;
        $form->hint = [['text' => 'Look at the axes.', 'format' => FORMAT_HTML]];
        $form->hintshownumcorrect = [1];
        $form->hintclearwrong = [0];
        $form->targettype = [];
        $form->targetdef = [];
        $form->targettol = [];
        $form->targetouter = [];
        $form->targetweight = [];
        $form->targetfeedback = [];
        $form->varname = [];
        $form->varmin = [];
        $form->varmax = [];
        $form->varstep = [];
        return $form;
    }

    /**
     * Add an answer key element to form data.
     *
     * @param stdClass $form form data
     * @param string $type element type
     * @param string $def definition
     * @param string $tol inner tolerance, '' for the default
     * @param string $outer outer tolerance, '' for the default
     * @param string $feedback feedback when not right
     * @param string $weight weight
     */
    protected function add_target(
        stdClass $form,
        string $type,
        string $def,
        string $tol = '',
        string $outer = '',
        string $feedback = '',
        string $weight = '1'
    ): void {
        $form->targettype[] = $type;
        $form->targetdef[] = $def;
        $form->targettol[] = $tol;
        $form->targetouter[] = $outer;
        $form->targetweight[] = $weight;
        $form->targetfeedback[] = $feedback;
    }

    /**
     * Turn form data into a question object, as the question bank would load it.
     *
     * @param stdClass $form form data
     * @return qtype_graphplot_question
     */
    protected function make_from_form(stdClass $form): qtype_graphplot_question {
        question_bank::load_question_definition_classes('graphplot');
        $q = new qtype_graphplot_question();
        test_question_maker::initialise_a_question($q);
        $q->qtype = question_bank::get_qtype('graphplot');
        $q->name = $form->name;
        $q->questiontext = $form->questiontext['text'];
        $q->questiontextformat = FORMAT_HTML;
        $q->generalfeedback = $form->generalfeedback['text'];
        $q->generalfeedbackformat = FORMAT_HTML;
        $packed = form_mapper::pack($form);
        $q->plotmode = $packed['plotmode'];
        $q->gradingmethod = $packed['gradingmethod'];
        $q->axisconfig = $packed['axisconfig'];
        $q->initialstate = $packed['initialstate'];
        $q->gradingconfig = $packed['gradingconfig'];
        $q->targets = [];
        foreach ($packed['targets'] as $i => $record) {
            $q->targets[] = target::from_record($i, $record);
        }
        $q->vars = $packed['vars'];
        test_question_maker::set_standard_combined_feedback_fields($q);
        $q->hints = [new question_hint_with_parts(1, 'Look at the axes.', FORMAT_HTML, true, false)];
        return $q;
    }

    /**
     * Points mode: one point and one vector, with a random variable.
     *
     * @return stdClass
     */
    public function get_graphplot_question_form_data_points(): stdClass {
        $form = $this->base_form_data(
            'Plot a point and a vector',
            '<p>Plot the point (1, {a}) and the vector from the origin to (2, 3).</p>',
            'points',
            'coordinate'
        );
        $form->pointtools = 'both';
        $form->maxpoints = 5;
        $this->add_target($form, 'point', '(1, a)', '0.25', '1', 'Check the point.');
        $this->add_target($form, 'vector', '(0, 0) -> (2, 3)', '0.25', '1', 'Check the vector.');
        $form->varname = ['a'];
        $form->varmin = ['2'];
        $form->varmax = ['3'];
        $form->varstep = ['1'];
        return $form;
    }

    /**
     * Points mode question object.
     *
     * @return qtype_graphplot_question
     */
    public function make_graphplot_question_points(): qtype_graphplot_question {
        return $this->make_from_form($this->get_graphplot_question_form_data_points());
    }

    /**
     * Curve mode: move a parabola, graded by sampled curve comparison.
     *
     * @return stdClass
     */
    public function get_graphplot_question_form_data_curve(): stdClass {
        $form = $this->base_form_data(
            'Move the parabola',
            '<p>Move the parabola so that its vertex is at (2, -1).</p>',
            'curve',
            'curve_sample'
        );
        $form->ymax = '10';
        $form->curvetemplate = '(x - h)^2 + k';
        $form->hparam = 'h';
        $form->vparam = 'k';
        $form->paramname = ['h', 'k'];
        $form->parammin = ['-4', '-4'];
        $form->parammax = ['4', '4'];
        $form->paramstep = ['0.5', '0.5'];
        $form->paramvalue = ['0', '0'];
        $form->paramanswer = ['2', '-1'];
        $form->paramlocked = [0, 0];
        $this->add_target($form, 'equation', '(x - 2)^2 - 1', '0.25', '1', 'The vertex is not in the right place.');
        return $form;
    }

    /**
     * Curve mode question object.
     *
     * @return qtype_graphplot_question
     */
    public function make_graphplot_question_curve(): qtype_graphplot_question {
        return $this->make_from_form($this->get_graphplot_question_form_data_curve());
    }

    /**
     * Curve mode graded by qualitative rules.
     *
     * @return stdClass
     */
    public function get_graphplot_question_form_data_rules(): stdClass {
        $form = $this->get_graphplot_question_form_data_curve();
        $form->name = 'Shift the parabola';
        $form->questiontext = ['text' => '<p>Shift the parabola to the right and down.</p>', 'format' => FORMAT_HTML];
        $form->gradingmethod = 'qualitative';
        $form->targettype = [];
        $form->targetdef = [];
        $form->targettol = [];
        $form->targetouter = [];
        $form->targetweight = [];
        $form->targetfeedback = [];
        $this->add_target($form, 'rule', 'shift right', '0.1', '0.2', 'The curve should move right.');
        $this->add_target($form, 'rule', 'minimum at 2', '0.25', '0.2', 'The minimum should be at x = 2.');
        $this->add_target($form, 'rule', 'param k < 0', '0', '0', 'The curve should move down.');
        return $form;
    }

    /**
     * Qualitative curve question object.
     *
     * @return qtype_graphplot_question
     */
    public function make_graphplot_question_rules(): qtype_graphplot_question {
        return $this->make_from_form($this->get_graphplot_question_form_data_rules());
    }

    /**
     * Sketch mode: sketch a straight line.
     *
     * @return stdClass
     */
    public function get_graphplot_question_form_data_sketch(): stdClass {
        $form = $this->base_form_data(
            'Sketch the derivative',
            '<p>Sketch the derivative of x^2 + x.</p>',
            'sketch',
            'curve_sample'
        );
        $form->layers = 'x^2 + x | dashed | f';
        $this->add_target($form, 'equation', '2*x + 1 on [-2, 2]', '0.25', '1', 'Compare the slope.');
        return $form;
    }

    /**
     * Sketch mode question object.
     *
     * @return qtype_graphplot_question
     */
    public function make_graphplot_question_sketch(): qtype_graphplot_question {
        return $this->make_from_form($this->get_graphplot_question_form_data_sketch());
    }

    /**
     * Bars mode: set three bars and the total.
     *
     * @return stdClass
     */
    public function get_graphplot_question_form_data_bars(): stdClass {
        $form = $this->base_form_data('Shape the distribution', '<p>Set A to 1, B to 3 and C to 2.</p>', 'bars', 'stats');
        $form->ymin = '0';
        $form->ymax = '5';
        $form->barlabels = 'A, B, C';
        $form->barxvalues = '1, 2, 3';
        $form->barvalues = '0, 0, 0';
        $this->add_target($form, 'bar', 'A = 1', '0.25', '1', 'Check bar A.');
        $this->add_target($form, 'bar', 'B = 3', '0.25', '1', 'Check bar B.');
        $this->add_target($form, 'bar', 'C = 2', '0.25', '1', 'Check bar C.');
        $this->add_target($form, 'stat', 'total = 6', '0', '0', 'The bars should add up to 6.');
        return $form;
    }

    /**
     * Bars mode question object.
     *
     * @return qtype_graphplot_question
     */
    public function make_graphplot_question_bars(): qtype_graphplot_question {
        return $this->make_from_form($this->get_graphplot_question_form_data_bars());
    }

    /**
     * Points mode with a segment and a ray on a polar grid, distances measured along x and y.
     *
     * @return stdClass
     */
    public function get_graphplot_question_form_data_lines(): stdClass {
        $form = $this->base_form_data(
            'Draw a segment and a ray',
            '<p>Draw the segment from (-2, 1) to (2, 1) and the ray from the origin through (2, 2).</p>',
            'points',
            'coordinate'
        );
        $form->pointtools = 'segment,ray';
        $form->gridtype = 'polar';
        $form->pointdistance = 'axes';
        $form->initialpoints = 'segment (0, -2) -- (1, -2)';
        $this->add_target($form, 'segment', '(-2, 1) -- (2, 1)', '0.25', '1', 'Check both ends of the segment.');
        $this->add_target($form, 'ray', '(0, 0) -> (2, 2)', '0.25', '1', 'The ray starts at the origin and rises at 45 degrees.');
        return $form;
    }

    /**
     * Segment and ray question object.
     *
     * @return qtype_graphplot_question
     */
    public function make_graphplot_question_lines(): qtype_graphplot_question {
        return $this->make_from_form($this->get_graphplot_question_form_data_lines());
    }

    /**
     * Bars mode with a box plot.
     *
     * @return stdClass
     */
    public function get_graphplot_question_form_data_boxplot(): stdClass {
        $form = $this->base_form_data('Draw the box plot', '<p>Draw the box plot of 2, 4, 5, 7, 9.</p>', 'bars', 'stats');
        $form->ymin = '0';
        $form->ymax = '10';
        $form->barchart = 'boxplot';
        $form->barvalues = '1, 3, 5, 7, 9';
        $this->add_target($form, 'bar', 'Min = 2', '0.25', '1', 'The smallest value is 2.');
        $this->add_target($form, 'bar', 'Q1 = 4', '0.25', '1');
        $this->add_target($form, 'bar', 'Median = 5', '0.25', '1');
        $this->add_target($form, 'bar', 'Q3 = 7', '0.25', '1');
        $this->add_target($form, 'bar', 'Max = 9', '0.25', '1');
        $this->add_target($form, 'stat', 'iqr = 3', '0.25', '1', 'The box should be 3 wide.');
        return $form;
    }

    /**
     * Box plot question object.
     *
     * @return qtype_graphplot_question
     */
    public function make_graphplot_question_boxplot(): qtype_graphplot_question {
        return $this->make_from_form($this->get_graphplot_question_form_data_boxplot());
    }

    /**
     * Bars mode with a pie chart.
     *
     * @return stdClass
     */
    public function get_graphplot_question_form_data_pie(): stdClass {
        $text = '<p>Rent takes half, food 30 % and the rest is savings.</p>';
        $form = $this->base_form_data('Split the budget', $text, 'bars', 'stats');
        $form->barchart = 'pie';
        $form->barlabels = 'Rent, Food, Savings';
        $this->add_target($form, 'bar', 'Rent = 50', '1', '5', 'Rent is half of the budget.');
        $this->add_target($form, 'bar', 'Food = 30', '1', '5');
        $this->add_target($form, 'bar', 'Savings = 20', '1', '5');
        return $form;
    }

    /**
     * Pie chart question object.
     *
     * @return qtype_graphplot_question
     */
    public function make_graphplot_question_pie(): qtype_graphplot_question {
        return $this->make_from_form($this->get_graphplot_question_form_data_pie());
    }

    /**
     * Region mode: shade the solution of two inequalities.
     *
     * @return stdClass
     */
    public function get_graphplot_question_form_data_region(): stdClass {
        $form = $this->base_form_data('Shade the region', '<p>Shade y &lt; 2 and x &gt;= -1.</p>', 'region', 'region');
        $form->maxboundaries = 4;
        $this->add_target($form, 'region', 'y < 2 and x >= -1', '0.9', '0.5', 'Check the shaded region.');
        return $form;
    }

    /**
     * Region mode question object.
     *
     * @return qtype_graphplot_question
     */
    public function make_graphplot_question_region(): qtype_graphplot_question {
        return $this->make_from_form($this->get_graphplot_question_form_data_region());
    }
}
