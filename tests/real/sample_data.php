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
 * Questions and answers for the trial with realistic data.
 *
 * @package    qtype_graphplot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/question/engine/tests/helpers.php');
require_once($CFG->dirroot . '/question/type/graphplot/tests/helper.php');

/**
 * Questions and answers for the trial with realistic data.
 *
 * @package    qtype_graphplot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class qtype_graphplot_sample_data extends qtype_graphplot_test_helper {
    /**
     * A question with its own axes.
     *
     * @param string[] $texts Name and task.
     * @param string[] $kind Plot mode and grading method.
     * @param array $settings Other fields of the editing form.
     * @param array $targets Answer key, each with type, definition, tolerance, limit and feedback.
     * @return stdClass
     */
    protected function own(array $texts, array $kind, array $settings, array $targets): stdClass {
        $form = $this->base_form_data($texts[0], '<p>' . $texts[1] . '</p>', $kind[0], $kind[1]);
        foreach ($settings as $field => $value) {
            $form->$field = $value;
        }
        foreach ($targets as $target) {
            $this->add_target($form, ...$target);
        }
        return $form;
    }

    /**
     * Form data of the questions: the nine test questions and seven more with other axes, signs and regions.
     *
     * @return stdClass[]
     */
    public function forms(): array {
        $forms = [];
        foreach ($this->get_test_questions() as $name) {
            $forms[] = $this->{'get_graphplot_question_form_data_' . $name}();
        }
        $log = ['xscale' => 'log', 'xmin' => '1', 'xmax' => '10000', 'xstep' => '1000', 'yscale' => 'log', 'ymin' => '0.1',
            'ymax' => '1000', 'ystep' => '10', 'snapmode' => 'free', 'xlabel' => 'Dose in µg', 'ylabel' => 'Response'];
        $forms[] = $this->own(
            ['Dose and response', 'Sketch \\(y = 1000/x\\) on both logarithmic axes.'],
            ['sketch', 'curve_sample'],
            $log,
            [['equation', '1000/x', '10', '50', 'Look at the decades.']]
        );
        $forms[] = $this->own(
            ['Parabola that leaves the graph', 'Sketch \\(y = x^2 - 4\\).'],
            ['sketch', 'curve_sample'],
            ['xmin' => '-10', 'xmax' => '10', 'ymin' => '-10', 'ymax' => '10'],
            [['equation', 'x^2 - 4', '0.5', '2', 'Start with the zeros.']]
        );
        $forms[] = $this->own(
            ['Falling line', 'Sketch a line that falls from 3 to 0.'],
            ['sketch', 'qualitative'],
            ['xmin' => '0', 'xmax' => '10', 'ymin' => '-1'],
            [['rule', 'yintercept = 3', '0.25', '0.25', 'It starts at 3.'],
                ['rule', 'decreasing on [0, 6]', '0', '0.1', 'It falls all the time.'],
                ['rule', 'root at 6', '0.25', '0.25', 'It reaches 0 at 6.']]
        );
        $forms[] = $this->own(
            ['Ages A & B: p<0.05', 'Set the number of people of each age.'],
            ['bars', 'stats'],
            ['ymin' => '0', 'ymax' => '10', 'barlabels' => '<18, 18-30, >30', 'barvalues' => '0, 0, 0',
                'xlabel' => 'Age (n<30, p<0.05)', 'ylabel' => 'Number'],
            [['bar', '<18 = 2', '0', '1', 'Too many if n<3.'], ['bar', '#2 = 7', '0', '1', 'Count again.'],
                ['bar', '>30 = 4', '0', '1', 'A & B are older.']]
        );
        $forms[] = $this->own(
            ['Strip between two lines', 'Shade \\(x \\le y \\le x + 1\\).'],
            ['region', 'region'],
            ['maxboundaries' => 4],
            [['region', 'y >= x and y <= x + 1', '0.9', '0.5', 'Shade between the lines.']]
        );
        $forms[] = $this->own(
            ['Two quarters', 'Shade where \\(xy > 0\\).'],
            ['region', 'region'],
            ['maxboundaries' => 4],
            [['region', 'x > 0 and y > 0', '0.9', '0.5', 'The upper right quarter.'],
                ['region', 'x < 0 and y < 0', '0.9', '0.5', 'The lower left quarter.']]
        );
        $forms[] = $this->own(
            ['Exact place', 'Mark \\((\\pi/3, \\sqrt{2})\\).'],
            ['points', 'coordinate'],
            ['snapmode' => 'free'],
            [['point', '(pi/3, sqrt(2))', '0.1', '0.5', 'Use a calculator.']]
        );
        return $forms;
    }

    /**
     * Answer of one kind to a question.
     *
     * @param qtype_graphplot_question $question Question of an attempt.
     * @param string $kind One of right, partly, wrong and empty.
     * @return string[]
     */
    public function answer(qtype_graphplot_question $question, string $kind): array {
        if ($kind === 'empty') {
            return [];
        }
        $right = $question->get_correct_response();
        if (!$right && $question->plotmode === 'sketch') {
            $right = ['answer' => json_encode(['strokes' => [[[0.04, 2.98], [3, 1.5], [6, 0], [8, -1]]]])];
        }
        if ($kind === 'right') {
            return $right;
        }
        $state = json_decode($right['answer'], true);
        $shift = $kind === 'partly' ? 0.6 : 3;
        foreach ($state as $key => $elements) {
            if ($key === 'params') {
                $state[$key] = array_map(fn($value) => $value - $shift, $elements);
            } else if ($key === 'bars') {
                $state[$key] = array_reverse($elements);
                $state[$key] = $kind === 'partly' ? $elements : $state[$key];
                $state[$key][0] += $shift;
            } else if ($key === 'boundaries' && $kind === 'partly') {
                // The right lines in the other style.
                $state[$key] = array_map(fn($line) => array_replace($line, [4 => $line[4] ? 0 : 1]), $elements);
            } else if ($key === 'strokes') {
                $state[$key] = array_map(fn($stroke) => array_map(fn($p) => [$p[0], $p[1] + $shift], $stroke), $elements);
            } else if ($key !== 'shaded' || $kind === 'wrong') {
                $state[$key] = array_map(fn($element) => array_replace($element, [1 => $element[1] - $shift]), $elements);
            }
        }
        return ['answer' => json_encode($state)];
    }
}
