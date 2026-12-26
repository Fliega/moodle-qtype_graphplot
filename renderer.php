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
 * Graph plot question renderer class.
 *
 * @package    qtype_graphplot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/question/type/rendererbase.php');

use qtype_graphplot\local\graph;
use qtype_graphplot\local\plain_text;
use qtype_graphplot\local\variables;
use qtype_graphplot\math\expression_exception;

/**
 * Renders the interactive graph, its accessible fallbacks and the review overlay.
 *
 * The browser receives only what the student may see: the answer key is added
 * to the widget configuration only when the display options allow the right
 * answer to be shown.
 *
 * @package    qtype_graphplot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class qtype_graphplot_renderer extends qtype_with_combined_feedback_renderer {
    /** @var bool Whether the feedback being rendered may refer to the answer key. */
    private bool $showkey = false;

    #[\Override]
    public function formulation_and_controls(question_attempt $qa, question_display_options $options) {
        /** @var qtype_graphplot_question $question */
        $question = $qa->get_question();
        $graph = $question->get_graph();
        $fieldname = $qa->get_qt_field_name('answer');
        $response = $qa->get_last_qt_var('answer', '');
        $state = $question->get_state(['answer' => $response]);
        $id = 'qtype_graphplot_' . preg_replace('/[^A-Za-z0-9_]/', '_', $qa->get_qt_field_name(''));

        $output = html_writer::tag('div', $question->format_questiontext($qa), ['class' => 'qtext']);
        if ($question->missingoptions) {
            $output .= $this->output->notification(get_string('missingoptions', 'qtype_graphplot'), 'warning', false);
        }

        $config = $this->widget_config($question, $graph, $state, $options, $qa);
        $context = [
            'id' => $id,
            'config' => json_encode($config),
            'fieldname' => $fieldname,
            'value' => $state === null ? '' : json_encode($state),
            'summary' => $state === null ? get_string('noanswer', 'qtype_graphplot') : $question->summarise_state($state),
            'readonly' => !empty($options->readonly),
            'mode' => $graph->mode,
        ];
        $output .= $this->render_from_template('qtype_graphplot/widget', $context);
        $this->page->requires->js_call_amd('qtype_graphplot/student_plot', 'init', [$id]);

        if ($qa->get_state() == question_state::$invalid) {
            $output .= html_writer::nonempty_tag(
                'div',
                $question->get_validation_error(['answer' => $response]),
                ['class' => 'validationerror']
            );
        }
        return $output;
    }

    /**
     * Build the configuration that the JavaScript widget reads.
     *
     * @param qtype_graphplot_question $question the question
     * @param graph $graph the graph of the attempt
     * @param array|null $state current normalised state
     * @param question_display_options $options display options
     * @param question_attempt $qa the attempt
     * @return array
     */
    public function widget_config(
        qtype_graphplot_question $question,
        graph $graph,
        ?array $state,
        question_display_options $options,
        question_attempt $qa
    ): array {
        $layers = [];
        foreach ($graph->layers() as $layer) {
            $out = ['type' => $layer['type'], 'style' => $layer['style'], 'label' => plain_text::format($layer['label'])];
            if ($layer['type'] === 'function') {
                $out['expr'] = $layer['expr']->source;
            } else if ($layer['type'] === 'vline') {
                $out['x'] = $layer['x'];
            } else {
                $out['points'] = $layer['points'];
            }
            $layers[] = $out;
        }
        $axis = $graph->axis;
        $axis['xlabel'] = plain_text::format($axis['xlabel']);
        $axis['ylabel'] = plain_text::format($axis['ylabel']);
        $config = [
            'mode' => $graph->mode,
            'axis' => $axis,
            'vars' => (object)$this->visible_values($graph, !empty($options->readonly) && $options->rightanswer),
            'layers' => $layers,
            'initial' => $graph->initial_state(),
            'state' => $state ?? $graph->initial_state(),
            'answered' => $state !== null,
            'readonly' => !empty($options->readonly),
            'maxelements' => $graph->max_elements(),
            'pointtools' => $graph->point_tools(),
            'maxboundaries' => $graph->max_boundaries(),
        ];
        if ($graph->mode === 'curve') {
            $config['template'] = (string)($graph->initialstate['template'] ?? '');
            $config['hparam'] = (string)($graph->initialstate['hparam'] ?? '');
            $config['vparam'] = (string)($graph->initialstate['vparam'] ?? '');
            // The answer values stay on the server.
            $config['params'] = array_map(fn($p) => array_diff_key($p, ['answer' => 1]), $graph->params());
        }
        if ($graph->mode === 'bars') {
            $chart = $graph->chart();
            $labels = $chart === 'boxplot'
                ? array_map(fn($l) => get_string('box_' . strtolower($l), 'qtype_graphplot'), graph::BOX_LABELS)
                : array_map(fn($label) => plain_text::format($label), $graph->bar_labels());
            $config['bars'] = ['labels' => $labels, 'xvalues' => $graph->bar_xvalues(), 'chart' => $chart];
        }
        if (!empty($options->readonly) && ($options->correctness || $options->rightanswer || $options->feedback)) {
            $config['review'] = $this->review_overlay($question, $graph, $state, $options);
        }
        return $config;
    }

    /**
     * The random variable values that the widget needs.
     *
     * Values that occur only in the answer key would tell students a part of it.
     *
     * @param graph $graph the graph
     * @param bool $showkey whether the answer key is sent as well
     * @return array<string, float>
     */
    protected function visible_values(graph $graph, bool $showkey): array {
        if ($showkey) {
            return $graph->values;
        }
        $used = $graph->template()?->variables ?? [];
        foreach ($graph->layers() as $layer) {
            if ($layer['type'] === 'function') {
                $used = array_merge($used, $layer['expr']->variables);
            }
        }
        return array_intersect_key($graph->values, array_flip($used));
    }

    /**
     * Whether a graded item gets a numbered marker on the graph.
     *
     * Markers of rules sit at the position that the rule names, for example at
     * the right place of a maximum, so they belong to the answer key.
     *
     * @param array $item item of the grading result
     * @param bool $showkey whether the answer key may be seen
     * @return bool
     */
    protected function has_marker(array $item, bool $showkey): bool {
        return $item['status'] !== 'correct' && !empty($item['overlay']['marker'])
            && ($showkey || ($item['overlay']['kind'] ?? '') !== 'rule');
    }

    /**
     * Review overlay: item status, markers and, when allowed, the answer key.
     *
     * @param qtype_graphplot_question $question the question
     * @param graph $graph the graph
     * @param array|null $state current state
     * @param question_display_options $options display options
     * @return array
     */
    protected function review_overlay(
        qtype_graphplot_question $question,
        graph $graph,
        ?array $state,
        question_display_options $options
    ): array {
        $review = ['items' => [], 'targets' => [], 'model' => null];
        if ($state !== null && ($options->correctness || $options->feedback)) {
            $result = $question->grade(['answer' => json_encode($state)]);
            $number = 0;
            foreach ($result->get_items() as $item) {
                $overlay = $item['overlay'];
                $entry = ['status' => $options->correctness ? $item['status'] : 'neutral', 'kind' => $overlay['kind'] ?? ''];
                foreach (['student', 'bar'] as $key) {
                    if (isset($overlay[$key])) {
                        $entry[$key] = $overlay[$key];
                    }
                }
                if ($options->feedback && $this->has_marker($item, (bool)$options->rightanswer)) {
                    $entry['marker'] = $overlay['marker'];
                    $entry['number'] = ++$number;
                }
                $review['items'][] = $entry;
            }
        }
        if ($options->rightanswer) {
            $review['targets'] = $this->target_overlay($question, $graph);
            if ($graph->mode === 'curve') {
                $model = $question->get_model_state();
                $review['model'] = $model['params'] ?? null;
            } else if ($graph->mode === 'bars' && $graph->chart() === 'pie') {
                // A pie slice cannot be drawn on its own, so the whole model chart is shown.
                $model = $question->get_model_state();
                $review['model'] = $model['bars'] ?? null;
            }
        }
        return $review;
    }

    /**
     * Drawable form of the answer key.
     *
     * @param qtype_graphplot_question $question the question
     * @param graph $graph the graph
     * @return array<int, array>
     */
    protected function target_overlay(qtype_graphplot_question $question, graph $graph): array {
        $targets = [];
        $parser = $graph->parser;
        foreach ($question->targets as $t) {
            try {
                switch ($t->type) {
                    case 'point':
                        $p = $parser->point($t->definition);
                        $ratio = $graph->separate_axes() ? $graph->axis['ystep'] / $graph->axis['xstep'] : null;
                        $targets[] = ['type' => 'point', 'x' => $p['x'], 'y' => $p['y'], 'tolerance' => $t->tolerance,
                            'tolerancey' => $ratio === null ? null : $t->tolerance * $ratio];
                        break;
                    case 'vector':
                        $v = $parser->vector($t->definition);
                        $targets[] = ['type' => 'vector', 'coords' => [$v['x1'], $v['y1'], $v['x2'], $v['y2']]];
                        break;
                    case 'segment':
                    case 'ray':
                        $method = $t->type;
                        $targets[] = ['type' => $t->type, 'coords' => $parser->$method($t->definition)];
                        break;
                    case 'equation':
                        $eq = $parser->equation($t->definition);
                        $targets[] = ['type' => 'equation', 'expr' => $eq['expr']->source, 'from' => $eq['from'],
                            'to' => $eq['to'], 'band' => $t->tolerance];
                        break;
                    case 'bar':
                        $b = $parser->bar($t->definition, $graph->bar_labels());
                        $targets[] = ['type' => 'bar', 'index' => $b['index'], 'value' => $b['value']];
                        break;
                    case 'region':
                        $ineqs = [];
                        foreach ($parser->region($t->definition) as $ineq) {
                            $ineqs[] = ['source' => $ineq['source'], 'linear' => $ineq['linear'], 'op' => $ineq['op']];
                        }
                        $targets[] = ['type' => 'region', 'inequalities' => $ineqs];
                        break;
                }
            } catch (expression_exception $e) {
                // Skip broken definitions; they are rejected when the question is saved.
                continue;
            }
        }
        return $targets;
    }

    #[\Override]
    public function feedback(question_attempt $qa, question_display_options $options) {
        $this->showkey = (bool)$options->rightanswer;
        return parent::feedback($qa, $options);
    }

    #[\Override]
    protected function specific_feedback(question_attempt $qa) {
        /** @var qtype_graphplot_question $question */
        $question = $qa->get_question();
        $response = $qa->get_last_qt_data();
        $output = '';
        if ($question->is_gradable_response($response)) {
            $result = $question->grade($response);
            $callouts = [];
            $number = 0;
            foreach ($result->get_items() as $item) {
                $hasmarker = $this->has_marker($item, $this->showkey);
                if ($hasmarker) {
                    $number++;
                }
                $message = $this->showkey ? $item['overlay']['keymessage'] ?? $item['message'] : $item['message'];
                if ($item['status'] === 'correct' || trim($message) === '') {
                    continue;
                }
                $callouts[] = [
                    'number' => $hasmarker ? $number : null,
                    'status' => $item['status'],
                    'statuslabel' => get_string('status' . $item['status'], 'qtype_graphplot'),
                    'message' => plain_text::format(
                        variables::substitute($message, $question->values),
                        ['context' => $question->contextid ? context::instance_by_id($question->contextid) : null]
                    ),
                ];
            }
            foreach ($result->get_notes() as [$key, $a]) {
                $callouts[] = ['number' => null, 'status' => 'note', 'statuslabel' => get_string('statusnote', 'qtype_graphplot'),
                    'message' => s(get_string($key, 'qtype_graphplot', $a))];
            }
            if ($callouts) {
                $output .= $this->render_from_template('qtype_graphplot/callouts', ['callouts' => $callouts]);
            }
        }
        return $output . $this->combined_feedback($qa);
    }

    #[\Override]
    protected function correct_response(question_attempt $qa) {
        /** @var qtype_graphplot_question $question */
        $question = $qa->get_question();
        $model = $question->get_model_state();
        if ($model !== null) {
            return get_string('correctansweris', 'qtype_graphplot', s($question->summarise_state($model)));
        }
        $lines = [];
        foreach ($question->targets as $t) {
            $lines[] = html_writer::tag('li', s(variables::substitute($t->definition, $question->values)));
        }
        if (!$lines) {
            return '';
        }
        return get_string('correctanswerrules', 'qtype_graphplot') . html_writer::tag('ul', implode('', $lines));
    }
}
