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
 * Graph plot question definition class.
 *
 * @package    qtype_graphplot
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/questionlib.php');
require_once($CFG->dirroot . '/question/type/questionbase.php');

use qtype_graphplot\grading\grader_factory;
use qtype_graphplot\grading\grading_result;
use qtype_graphplot\local\definition_parser;
use qtype_graphplot\local\graph;
use qtype_graphplot\local\target;
use qtype_graphplot\local\variables;
use qtype_graphplot\math\expression_exception;

/**
 * A graph plot question: the runtime state of one question in an attempt.
 *
 * Random variable values are chosen in start_attempt() from the variant and
 * stored in the first step, so reviewing and regrading always use the same
 * graph. Grading runs entirely on the server on the normalised response.
 *
 * @package    qtype_graphplot
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class qtype_graphplot_question extends question_graded_automatically {
    /** @var string Interaction mode. */
    public $plotmode = 'points';

    /** @var string Grading method. */
    public $gradingmethod = 'coordinate';

    /** @var array Axis settings and reference layers. */
    public $axisconfig = [];

    /** @var array Mode settings and starting graph. */
    public $initialstate = [];

    /** @var array Grading settings. */
    public $gradingconfig = [];

    /** @var target[] Answer key. */
    public $targets = [];

    /** @var stdClass[] Random variable definitions. */
    public $vars = [];

    /** @var bool True when the options record was missing (question from another build). */
    public $missingoptions = false;

    /** @var array<string, float> Random variable values of this attempt. */
    public $values = [];

    /** @var string Feedback for any correct response. */
    public $correctfeedback;

    /** @var int Format of $correctfeedback. */
    public $correctfeedbackformat;

    /** @var string Feedback for any partially correct response. */
    public $partiallycorrectfeedback;

    /** @var int Format of $partiallycorrectfeedback. */
    public $partiallycorrectfeedbackformat;

    /** @var string Feedback for any incorrect response. */
    public $incorrectfeedback;

    /** @var int Format of $incorrectfeedback. */
    public $incorrectfeedbackformat;

    /** @var graph|null Cached graph. */
    private ?graph $graph = null;

    /** @var array<string, grading_result> Cached grading results by response. */
    private array $results = [];

    #[\Override]
    public function get_num_variants() {
        return variables::num_variants($this->vars);
    }

    #[\Override]
    public function start_attempt(question_attempt_step $step, $variant) {
        // Only step data is written here; core also starts questions in usages that are never saved.
        $this->values = variables::pick($this->vars, (int)$variant);
        $this->graph = null;
        $this->results = [];
        $step->set_qt_var('_variant', (string)(int)$variant);
        $step->set_qt_var('_vars', json_encode($this->values));
    }

    #[\Override]
    public function apply_attempt_state(question_attempt_step $step) {
        $variant = (int)($step->get_qt_var('_variant') ?? 1);
        $stored = json_decode((string)$step->get_qt_var('_vars'), true);
        // Start from the variant so that variables added in a later version get a value,
        // then keep every value that the attempt was started with.
        $values = variables::pick($this->vars, max(1, $variant));
        if (is_array($stored)) {
            foreach ($stored as $name => $value) {
                if (array_key_exists($name, $values) && is_numeric($value)) {
                    $values[$name] = (float)$value;
                }
            }
        }
        $this->values = $values;
        $this->graph = null;
        $this->results = [];
    }

    #[\Override]
    public function validate_can_regrade_with_other_version(question_definition $otherversion): ?string {
        $message = parent::validate_can_regrade_with_other_version($otherversion);
        if ($message !== null) {
            return $message;
        }
        // The answers only make sense for the same kind of graph.
        if ($this->plotmode !== $otherversion->plotmode) {
            return get_string('cannotregrademode', 'qtype_graphplot');
        }
        // This is the version that was answered, the other one is the version to mark with.
        $old = $this->get_graph();
        $new = $otherversion->get_graph();
        if ($this->plotmode === 'points' && array_diff($old->point_tools(), $new->point_tools())) {
            return get_string('cannotregradetools', 'qtype_graphplot');
        }
        if ($this->plotmode === 'curve' && array_diff($old->param_names(), $new->param_names())) {
            return get_string('cannotregradeparams', 'qtype_graphplot');
        }
        if ($this->plotmode === 'bars' && !$this->same_bars($old, $new)) {
            return get_string('cannotregradebars', 'qtype_graphplot');
        }
        return null;
    }

    #[\Override]
    public function update_attempt_state_data_for_new_version(
        question_attempt_step $oldstep,
        question_definition $oldquestion
    ) {
        // The parent asks the new version about the old one. Here it matters which of them was answered.
        $message = $oldquestion->validate_can_regrade_with_other_version($this);
        if ($message !== null) {
            throw new coding_exception($message);
        }
        return $oldstep->get_qt_data();
    }

    /**
     * Whether the bars of another version are still at their places.
     *
     * Heights are stored by position. A label may be corrected and bars may be added at the end.
     *
     * @param graph $old graph of the version that was answered
     * @param graph $new graph of the version to mark with
     * @return bool
     */
    private function same_bars(graph $old, graph $new): bool {
        $before = $old->bar_labels();
        $after = $new->bar_labels();
        if ($old->chart() !== $new->chart() || count($after) < count($before)) {
            return false;
        }
        foreach ($before as $i => $label) {
            if ($after[$i] !== $label && in_array($label, $after, true)) {
                return false;
            }
        }
        // A share of a pie depends on all slices.
        return $new->chart() !== 'pie' || count($after) === count($before);
    }

    /**
     * The graph of this attempt.
     *
     * @return graph
     */
    public function get_graph(): graph {
        if ($this->graph === null) {
            $this->graph = new graph(
                $this->plotmode,
                $this->axisconfig,
                $this->initialstate,
                $this->gradingconfig,
                $this->values
            );
        }
        return $this->graph;
    }

    #[\Override]
    public function format_questiontext($qa) {
        return $this->format_text(
            variables::substitute($this->questiontext, $this->values),
            $this->questiontextformat,
            $qa,
            'question',
            'questiontext',
            $this->id
        );
    }

    #[\Override]
    public function format_generalfeedback($qa) {
        return $this->format_text(
            variables::substitute($this->generalfeedback, $this->values),
            $this->generalfeedbackformat,
            $qa,
            'question',
            'generalfeedback',
            $this->id
        );
    }

    #[\Override]
    public function get_question_summary() {
        return $this->html_to_text(variables::substitute($this->questiontext, $this->values), $this->questiontextformat);
    }

    #[\Override]
    public function get_expected_data() {
        // The response is a small JSON document; it is size-checked and normalised before any use.
        return ['answer' => PARAM_RAW];
    }

    /**
     * What a student has drawn so far, also when it cannot be graded yet.
     *
     * A boundary without a shaded area is such a drawing, and so is a graph from which
     * the student removed all points that the teacher had placed. Use this method to store
     * and to show a response, and get_state() to grade it.
     *
     * @param array $response response data
     * @return array|null normalised state, null when the graph is as it was at the start
     */
    public function get_drawing(array $response): ?array {
        $data = graph::decode($response['answer'] ?? null);
        if ($data === null) {
            return null;
        }
        $graph = $this->get_graph();
        $state = $graph->normalise_state($data);
        // A complete answer may look like the starting graph, for example untouched bars that were set on purpose.
        if ($graph->has_content($state)) {
            return $state;
        }
        return $state == $graph->normalise_state($graph->initial_state()) ? null : $state;
    }

    /**
     * Normalised state of a response that can be graded, or null when there is none.
     *
     * @param array $response response data
     * @return array|null
     */
    public function get_state(array $response): ?array {
        $state = $this->get_drawing($response);
        return $state !== null && $this->get_graph()->has_content($state) ? $state : null;
    }

    #[\Override]
    public function is_complete_response(array $response) {
        return $this->get_state($response) !== null;
    }

    #[\Override]
    public function is_gradable_response(array $response) {
        return $this->is_complete_response($response);
    }

    #[\Override]
    public function get_validation_error(array $response) {
        if ($this->is_complete_response($response)) {
            return '';
        }
        return get_string('pleaseplot', 'qtype_graphplot');
    }

    #[\Override]
    public function is_same_response(array $prevresponse, array $newresponse) {
        // Moodle stores nothing when this is true, so unfinished drawings have to count as different.
        return json_encode($this->get_drawing($prevresponse)) === json_encode($this->get_drawing($newresponse));
    }

    /**
     * Grade a response and keep the detailed result.
     *
     * @param array $response response data
     * @return grading_result
     */
    public function grade(array $response): grading_result {
        $state = $this->get_state($response);
        $key = json_encode($state);
        if (!isset($this->results[$key])) {
            if ($state === null || $this->missingoptions) {
                $this->results[$key] = new grading_result();
            } else {
                $method = in_array($this->gradingmethod, graph::MODE_METHODS[$this->plotmode] ?? [], true)
                    ? $this->gradingmethod : (graph::MODE_METHODS[$this->plotmode][0] ?? 'coordinate');
                $allowed = graph::METHOD_TARGETS[$method];
                $targets = array_filter($this->targets, fn(target $t) => in_array($t->type, $allowed, true));
                $this->results[$key] = grader_factory::create($method)->grade($this->get_graph(), $state, $targets);
            }
        }
        return $this->results[$key];
    }

    #[\Override]
    public function grade_response(array $response) {
        $fraction = $this->grade($response)->get_fraction();
        return [$fraction, question_state::graded_state_for_fraction($fraction)];
    }

    #[\Override]
    public function get_num_parts_right(array $response) {
        $result = $this->grade($response);
        return [$result->count_correct(), count($result->get_items())];
    }

    #[\Override]
    public function classify_response(array $response) {
        if (!$this->is_gradable_response($response)) {
            return [$this->id => question_classified_response::no_response()];
        }
        $fraction = $this->grade($response)->get_fraction();
        $class = grading_result::status($fraction);
        return [$this->id => new question_classified_response($class, $this->summarise_response($response), $fraction)];
    }

    #[\Override]
    public function summarise_response(array $response) {
        $state = $this->get_drawing($response);
        if ($state === null) {
            // The history of the attempt prints an unfilled placeholder when a saved step has no summary at all.
            return array_key_exists('answer', $response) ? '' : null;
        }
        // Empty for a graph from which everything was removed.
        return $this->summarise_state($state);
    }

    /**
     * Plain text description of a state.
     *
     * @param array $state normalised state
     * @return string
     */
    public function summarise_state(array $state): string {
        $f = [variables::class, 'format'];
        $pair = fn(array $p) => '(' . $f($p[0]) . ', ' . $f($p[1]) . ')';
        $parts = [];
        switch ($this->plotmode) {
            case 'points':
                if (!empty($state['points'])) {
                    $parts[] = get_string('summarypoints', 'qtype_graphplot', implode(' ', array_map($pair, $state['points'])));
                }
                foreach (['vectors' => ' -> ', 'segments' => ' -- ', 'rays' => ' -> '] as $key => $joiner) {
                    foreach ($state[$key] ?? [] as $v) {
                        $parts[] = get_string(
                            'summary' . rtrim($key, 's'),
                            'qtype_graphplot',
                            $pair([$v[0], $v[1]]) . $joiner . $pair([$v[2], $v[3]])
                        );
                    }
                }
                break;
            case 'curve':
                $list = [];
                foreach ($state['params'] as $name => $value) {
                    $list[] = $name . ' = ' . $f($value);
                }
                $parts[] = get_string('summaryparams', 'qtype_graphplot', implode(', ', $list));
                break;
            case 'sketch':
                $count = array_sum(array_map('count', $state['strokes']));
                $parts[] = get_string(
                    'summarysketch',
                    'qtype_graphplot',
                    ['strokes' => count($state['strokes']), 'points' => $count]
                );
                break;
            case 'bars':
                $list = [];
                $unit = $this->get_graph()->chart() === 'pie' ? ' %' : '';
                foreach ($this->get_graph()->bar_labels() as $i => $label) {
                    $list[] = $label . ' = ' . $f($state['bars'][$i] ?? 0) . $unit;
                }
                $parts[] = get_string('summarybars', 'qtype_graphplot', implode(', ', $list));
                break;
            case 'region':
                $lines = [];
                foreach ($state['boundaries'] as $b) {
                    $lines[] = $pair([$b[0], $b[1]]) . '-' . $pair([$b[2], $b[3]]) . ' ' .
                        get_string($b[4] ? 'dashed' : 'solid', 'qtype_graphplot');
                }
                if (!$state['shaded']) {
                    if ($lines) {
                        $parts[] = get_string('summaryregionunshaded', 'qtype_graphplot', implode('; ', $lines));
                    }
                    break;
                }
                $parts[] = get_string(
                    'summaryregion',
                    'qtype_graphplot',
                    ['boundaries' => implode('; ', $lines), 'shaded' => implode(' ', array_map($pair, $state['shaded']))]
                );
                break;
        }
        return implode('; ', $parts);
    }

    #[\Override]
    public function get_correct_response() {
        $state = $this->get_model_state();
        return $state === null ? [] : ['answer' => json_encode($state)];
    }

    /**
     * Build a state that satisfies the answer key, where one can be derived.
     *
     * @return array|null
     */
    public function get_model_state(): ?array {
        $graph = $this->get_graph();
        $parser = $graph->parser;
        $state = null;
        try {
            switch ($this->plotmode) {
                case 'points':
                    $state = ['points' => [], 'vectors' => [], 'segments' => [], 'rays' => []];
                    foreach ($this->targets as $t) {
                        if ($t->type === 'point') {
                            $p = $parser->point($t->definition);
                            $state['points'][] = [$p['x'], $p['y']];
                        } else if ($t->type === 'vector') {
                            $v = $parser->vector($t->definition);
                            $state['vectors'][] = [$v['x1'], $v['y1'], $v['x2'], $v['y2']];
                        } else if ($t->type === 'segment') {
                            $state['segments'][] = $parser->segment($t->definition);
                        } else if ($t->type === 'ray') {
                            $state['rays'][] = $parser->ray($t->definition);
                        }
                    }
                    break;
                case 'curve':
                    // Without any correct values the starting curve is not a model answer.
                    $params = [];
                    $hasanswer = false;
                    foreach ($graph->params() as $p) {
                        $params[$p['name']] = $p['answer'] ?? $p['value'];
                        $hasanswer = $hasanswer || $p['answer'] !== null;
                    }
                    $state = $hasanswer ? ['params' => $params] : null;
                    break;
                case 'sketch':
                    $state = ['strokes' => $this->model_strokes($graph)];
                    break;
                case 'bars':
                    $bars = $graph->bar_initial();
                    $found = false;
                    foreach ($this->targets as $t) {
                        if ($t->type === 'bar') {
                            $b = $parser->bar($t->definition, $graph->bar_labels());
                            $bars[$b['index']] = $b['value'];
                            $found = true;
                        }
                    }
                    $state = $found ? ['bars' => $bars] : null;
                    break;
                case 'region':
                    $state = $this->model_region($graph);
                    break;
            }
        } catch (expression_exception $e) {
            return null;
        }
        if ($state === null) {
            return null;
        }
        $state = $graph->normalise_state($state);
        return $graph->has_content($state) ? $state : null;
    }

    /**
     * Sample the equation targets into sketch strokes.
     *
     * @param graph $graph the graph
     * @return array<int, array<int, float[]>>
     */
    private function model_strokes(graph $graph): array {
        $strokes = [];
        foreach ($this->targets as $t) {
            if ($t->type !== 'equation') {
                continue;
            }
            $eq = $graph->parser->equation($t->definition);
            $from = max($graph->axis['xmin'], $eq['from'] ?? $graph->axis['xmin']);
            $to = min($graph->axis['xmax'], $eq['to'] ?? $graph->axis['xmax']);
            $current = [];
            foreach ($graph->sample_xs($from, $to, 120) as $x) {
                $y = $eq['expr']->at($x, $graph->values);
                if (is_nan($y) || $y < $graph->axis['ymin'] || $y > $graph->axis['ymax']) {
                    if (count($current) >= 2) {
                        $strokes[] = $current;
                    }
                    $current = [];
                    continue;
                }
                $current[] = [$x, $y];
            }
            if (count($current) >= 2) {
                $strokes[] = $current;
            }
        }
        return array_slice($strokes, 0, graph::LIMIT_STROKES);
    }

    /**
     * Boundaries and shaded points for the region targets.
     *
     * @param graph $graph the graph
     * @return array|null null when the region is empty or has a curved boundary, which students cannot draw
     */
    private function model_region(graph $graph): ?array {
        $regions = [];
        $boundaries = [];
        foreach ($this->targets as $t) {
            if ($t->type !== 'region') {
                continue;
            }
            $inequalities = $graph->parser->region($t->definition);
            $regions[] = $inequalities;
            foreach ($inequalities as $ineq) {
                if ($ineq['linear'] === null) {
                    return null;
                }
                $boundary = $this->model_boundary($graph, $ineq);
                if ($boundary !== null) {
                    // Regions that touch share a boundary.
                    $place = implode(' ', array_map(fn($value) => round($value, 6) + 0.0, array_slice($boundary, 0, 4)));
                    $boundaries[$place] ??= $boundary;
                }
            }
        }
        // One shaded point, away from every line, in each part of the region that the boundaries cut out.
        $boundaries = array_values($boundaries);
        $lines = graph::boundary_lines(['boundaries' => $boundaries]);
        $shaded = [];
        $n = 40;
        for ($i = 1; $i < $n; $i++) {
            for ($j = 1; $j < $n; $j++) {
                $x = $graph->axis['xmin'] + $graph->width() * $i / $n;
                $y = $graph->axis['ymin'] + $graph->height() * $j / $n;
                if (!$this->in_region($graph, $regions, $x, $y)) {
                    continue;
                }
                $sides = implode(array_map(fn($line) => $line[0] * $x + $line[1] * $y + $line[2] >= 0 ? '+' : '-', $lines));
                $shaded[$sides] ??= [$x, $y];
            }
        }
        return $shaded ? ['boundaries' => $boundaries, 'shaded' => array_values($shaded)] : null;
    }

    /**
     * The boundary of a linear inequality across the graph.
     *
     * @param graph $graph the graph
     * @param array $ineq parsed inequality with linear coefficients
     * @return array|null [x1, y1, x2, y2, dashed], or null when the line misses the graph
     */
    private function model_boundary(graph $graph, array $ineq): ?array {
        [$a, $b, $c] = $ineq['linear'];
        // Two points on ax + by + c = 0.
        if (abs($b) > abs($a)) {
            $line = [0.0, -$c / $b, 1.0, -($c + $a) / $b];
        } else {
            $line = [-$c / $a, 0.0, -($c + $b) / $a, 1.0];
        }
        $ends = \qtype_graphplot\grading\region_grader::clip($graph, $line);
        return $ends === null ? null : [$ends[0][0], $ends[0][1], $ends[1][0], $ends[1][1], $ineq['strict'] ? 1 : 0];
    }

    /**
     * Whether a point lies in one of the regions and not on a boundary.
     *
     * @param graph $graph the graph
     * @param array $regions each a list of inequalities
     * @param float $x x coordinate
     * @param float $y y coordinate
     * @return bool
     */
    private function in_region(graph $graph, array $regions, float $x, float $y): bool {
        $found = false;
        foreach ($regions as $inequalities) {
            $inside = true;
            foreach ($inequalities as $ineq) {
                $g = $ineq['g']->evaluate(['x' => $x, 'y' => $y] + $graph->values);
                if (abs($g) < 1e-9) {
                    return false;
                }
                $inside = $inside && definition_parser::compare($g, $ineq['op'], 0, 0);
            }
            $found = $found || $inside;
        }
        return $found;
    }

    #[\Override]
    public function check_file_access($qa, $options, $component, $filearea, $args, $forcedownload) {
        if (
            $component === 'question' && in_array(
                $filearea,
                ['correctfeedback', 'partiallycorrectfeedback', 'incorrectfeedback'],
                true
            )
        ) {
            return $this->check_combined_feedback_file_access($qa, $options, $filearea, $args);
        }
        if ($component === 'question' && $filearea === 'hint') {
            return $this->check_hint_file_access($qa, $options, $args);
        }
        return parent::check_file_access($qa, $options, $component, $filearea, $args, $forcedownload);
    }
}
