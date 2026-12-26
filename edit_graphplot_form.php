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
 * Editing form for the graph plot question type.
 *
 * @package    qtype_graphplot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/question/type/edit_question_form.php');

use qtype_graphplot\local\form_mapper;
use qtype_graphplot\local\graph;
use qtype_graphplot\local\target;
use qtype_graphplot\local\validator;

/**
 * Graph plot editing form.
 *
 * Sections follow the authoring flow: the graph (axes and reference layers,
 * with a live preview), what the student does (mode settings), the answer key,
 * random variables and finally the grading thresholds. Settings that do not
 * apply to the chosen mode or grading method are hidden.
 *
 * @package    qtype_graphplot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class qtype_graphplot_edit_form extends question_edit_form {
    /** @var int Blank target rows offered. */
    private const TARGET_ROWS = 3;

    /** @var int Blank rows offered for parameters and variables. */
    private const SMALL_ROWS = 1;

    #[\Override]
    public function qtype() {
        return 'graphplot';
    }

    #[\Override]
    protected function definition_inner($mform) {
        $str = fn(string $key) => get_string($key, 'qtype_graphplot');

        // The graph.
        $mform->addElement('header', 'graphhdr', $str('graphheader'));
        $mform->setExpanded('graphhdr', true);

        $modes = [];
        foreach (graph::MODES as $mode) {
            $modes[$mode] = $str('mode_' . $mode);
        }
        $mform->addElement('select', 'plotmode', $str('plotmode'), $modes);
        $mform->addHelpButton('plotmode', 'plotmode', 'qtype_graphplot');

        $methods = [];
        foreach (array_keys(graph::METHOD_TARGETS) as $method) {
            $methods[$method] = $str('method_' . $method);
        }
        $mform->addElement('select', 'gradingmethod', $str('gradingmethod'), $methods);
        $mform->addHelpButton('gradingmethod', 'gradingmethod', 'qtype_graphplot');

        foreach (['xmin', 'xmax', 'ymin', 'ymax', 'xstep', 'ystep'] as $field) {
            $mform->addElement('text', $field, $str($field), ['size' => 8]);
            $mform->setType($field, PARAM_RAW_TRIMMED);
        }
        $mform->addHelpButton('xmin', 'xmin', 'qtype_graphplot');
        $mform->addHelpButton('xstep', 'xstep', 'qtype_graphplot');

        $minor = array_combine(range(0, 10), range(0, 10));
        $mform->addElement('select', 'xminor', $str('xminor'), $minor);
        $mform->addElement('select', 'yminor', $str('yminor'), $minor);
        $mform->addHelpButton('xminor', 'xminor', 'qtype_graphplot');

        $mform->addElement(
            'select',
            'xscale',
            $str('xscale'),
            ['linear' => $str('scale_linear'), 'log' => $str('scale_log'), 'pi' => $str('scale_pi')]
        );
        $mform->addHelpButton('xscale', 'xscale', 'qtype_graphplot');
        $mform->addElement('select', 'yscale', $str('yscale'), ['linear' => $str('scale_linear'), 'log' => $str('scale_log')]);

        $mform->addElement('text', 'xlabel', $str('xlabel'), ['size' => 30]);
        // The mapper cleans the texts: PARAM_TEXT would cut "n<30" at the sign.
        $mform->setType('xlabel', PARAM_RAW_TRIMMED);
        $mform->addElement('text', 'ylabel', $str('ylabel'), ['size' => 30]);
        $mform->setType('ylabel', PARAM_RAW_TRIMMED);
        $mform->addHelpButton('xlabel', 'xlabel', 'qtype_graphplot');

        $mform->addElement(
            'select',
            'snapmode',
            $str('snapmode'),
            ['grid' => $str('snap_grid'), 'half' => $str('snap_half'), 'free' => $str('snap_free')]
        );
        $mform->addHelpButton('snapmode', 'snapmode', 'qtype_graphplot');

        $mform->addElement('select', 'gridtype', $str('gridtype'), ['cartesian' => $str('grid_cartesian'),
            'polar' => $str('grid_polar')]);
        $mform->addHelpButton('gridtype', 'gridtype', 'qtype_graphplot');
        $mform->hideIf('gridtype', 'plotmode', 'neq', 'points');

        $mform->addElement('advcheckbox', 'showtable', $str('showtable'));
        $mform->addHelpButton('showtable', 'showtable', 'qtype_graphplot');

        $mform->addElement('textarea', 'layers', $str('layers'), ['rows' => 3, 'cols' => 60, 'class' => 'text-monospace']);
        $mform->setType('layers', PARAM_RAW_TRIMMED);
        $mform->addHelpButton('layers', 'layers', 'qtype_graphplot');

        $mform->addElement(
            'static',
            'authorpreview',
            $str('preview'),
            html_writer::div('', 'qtype_graphplot-author', ['data-region' => 'qtype_graphplot-author'])
        );
        $mform->addHelpButton('authorpreview', 'preview', 'qtype_graphplot');

        // What the student does.
        $mform->addElement('header', 'modehdr', $str('modeheader'));
        $mform->setExpanded('modehdr', true);

        $tools = [];
        foreach (graph::POINT_KINDS as $kind) {
            $tools[] = $mform->createElement('advcheckbox', 'pointtool_' . $kind, '', $str('tool_' . $kind));
        }
        $mform->addGroup($tools, 'pointtoolgroup', $str('pointtools'), ' ', false);
        $mform->setDefault('pointtool_point', 1);
        $mform->addHelpButton('pointtoolgroup', 'pointtools', 'qtype_graphplot');
        $mform->addElement('text', 'maxpoints', $str('maxpoints'), ['size' => 4]);
        $mform->setType('maxpoints', PARAM_INT);
        $mform->addHelpButton('maxpoints', 'maxpoints', 'qtype_graphplot');
        $mform->addElement('textarea', 'initialpoints', $str('initialpoints'), ['rows' => 2, 'cols' => 60]);
        $mform->setType('initialpoints', PARAM_RAW_TRIMMED);
        $mform->addHelpButton('initialpoints', 'initialpoints', 'qtype_graphplot');
        foreach (['pointtoolgroup', 'maxpoints', 'initialpoints'] as $field) {
            $mform->hideIf($field, 'plotmode', 'neq', 'points');
        }

        $mform->addElement('text', 'curvetemplate', $str('curvetemplate'), ['size' => 40]);
        $mform->setType('curvetemplate', PARAM_RAW_TRIMMED);
        $mform->addHelpButton('curvetemplate', 'curvetemplate', 'qtype_graphplot');
        $mform->hideIf('curvetemplate', 'plotmode', 'neq', 'curve');

        $paramrow = [
            $mform->createElement('text', 'paramname', $str('paramname'), ['size' => 4]),
            $mform->createElement('text', 'parammin', $str('parammin'), ['size' => 4]),
            $mform->createElement('text', 'parammax', $str('parammax'), ['size' => 4]),
            $mform->createElement('text', 'paramstep', $str('paramstep'), ['size' => 4]),
            $mform->createElement('text', 'paramvalue', $str('paramvalue'), ['size' => 4]),
            $mform->createElement('text', 'paramanswer', $str('paramanswer'), ['size' => 4]),
            $mform->createElement('checkbox', 'paramlocked', '', $str('paramlocked')),
        ];
        $params = $this->question->options->initialstate ?? null;
        $paramcount = is_string($params) ? count(json_decode($params, true)['params'] ?? []) : 0;
        $this->repeat_elements(
            [$mform->createElement('group', 'paramgroup', $str('paramrow'), $paramrow, ' ', false)],
            max(2, $paramcount + self::SMALL_ROWS),
            [
                'paramgroup' => ['helpbutton' => ['paramrow', 'qtype_graphplot'], 'hideif' => ['plotmode', 'neq', 'curve']],
                'paramname' => ['type' => PARAM_ALPHANUMEXT], 'parammin' => ['type' => PARAM_RAW_TRIMMED],
                'parammax' => ['type' => PARAM_RAW_TRIMMED], 'paramstep' => ['type' => PARAM_RAW_TRIMMED],
                'paramvalue' => ['type' => PARAM_RAW_TRIMMED], 'paramanswer' => ['type' => PARAM_RAW_TRIMMED],
            ],
            'paramcount',
            'addparams',
            1,
            $str('addparam'),
            true
        );
        $mform->hideIf('addparams', 'plotmode', 'neq', 'curve');

        foreach (['hparam', 'vparam'] as $field) {
            $mform->addElement('text', $field, $str($field), ['size' => 6]);
            $mform->setType($field, PARAM_ALPHANUMEXT);
            $mform->addHelpButton($field, $field, 'qtype_graphplot');
            $mform->hideIf($field, 'plotmode', 'neq', 'curve');
        }

        $charts = [];
        foreach (graph::CHARTS as $chart) {
            $charts[$chart] = $str('chart_' . $chart);
        }
        $mform->addElement('select', 'barchart', $str('barchart'), $charts);
        $mform->addHelpButton('barchart', 'barchart', 'qtype_graphplot');
        $mform->addElement('text', 'barlabels', $str('barlabels'), ['size' => 60]);
        $mform->setType('barlabels', PARAM_RAW_TRIMMED);
        $mform->addHelpButton('barlabels', 'barlabels', 'qtype_graphplot');
        $mform->addElement('text', 'barxvalues', $str('barxvalues'), ['size' => 60]);
        $mform->setType('barxvalues', PARAM_RAW_TRIMMED);
        $mform->addHelpButton('barxvalues', 'barxvalues', 'qtype_graphplot');
        $mform->addElement('text', 'barvalues', $str('barvalues'), ['size' => 60]);
        $mform->setType('barvalues', PARAM_RAW_TRIMMED);
        $mform->addHelpButton('barvalues', 'barvalues', 'qtype_graphplot');
        foreach (['barchart', 'barlabels', 'barxvalues', 'barvalues'] as $field) {
            $mform->hideIf($field, 'plotmode', 'neq', 'bars');
        }
        $mform->hideIf('barlabels', 'barchart', 'eq', 'boxplot');
        $mform->hideIf('barxvalues', 'barchart', 'neq', 'bars');

        $mform->addElement('text', 'maxboundaries', $str('maxboundaries'), ['size' => 4]);
        $mform->setType('maxboundaries', PARAM_INT);
        $mform->addHelpButton('maxboundaries', 'maxboundaries', 'qtype_graphplot');
        $mform->hideIf('maxboundaries', 'plotmode', 'neq', 'region');

        $mform->addElement('static', 'sketchinfo', '', $str('sketchinfo'));
        $mform->hideIf('sketchinfo', 'plotmode', 'neq', 'sketch');

        // Answer key.
        $mform->addElement('header', 'targethdr', $str('targetheader'));
        $mform->setExpanded('targethdr', true);
        $mform->addElement('static', 'targetsyntax', '', $str('targetsyntax'));
        $types = [];
        foreach (target::TYPES as $type) {
            $types[$type] = $str('type_' . $type);
        }
        $numbers = [
            $mform->createElement('text', 'targettol', $str('targettol'), ['size' => 6, 'placeholder' => $str('auto')]),
            $mform->createElement('text', 'targetouter', $str('targetouter'), ['size' => 6, 'placeholder' => $str('auto')]),
            $mform->createElement('text', 'targetweight', $str('targetweight'), ['size' => 4, 'placeholder' => '1']),
        ];
        $targetcount = count($this->question->options->targets ?? []);
        $this->repeat_elements(
            [
                $mform->createElement('select', 'targettype', $str('targettypeno'), $types),
                $mform->createElement('text', 'targetdef', $str('targetdef'), ['size' => 50, 'class' => 'text-monospace']),
                $mform->createElement('group', 'targetnumbers', $str('targetnumbers'), $numbers, ' ', false),
                $mform->createElement('text', 'targetfeedback', $str('targetfeedback'), ['size' => 50]),
            ],
            max(self::TARGET_ROWS, $targetcount + 1),
            [
                'targettype' => ['helpbutton' => ['targettype', 'qtype_graphplot']],
                'targetdef' => ['type' => PARAM_RAW_TRIMMED, 'helpbutton' => ['targetdef', 'qtype_graphplot']],
                'targetnumbers' => ['helpbutton' => ['targetnumbers', 'qtype_graphplot']],
                'targettol' => ['type' => PARAM_RAW_TRIMMED], 'targetouter' => ['type' => PARAM_RAW_TRIMMED],
                'targetweight' => ['type' => PARAM_RAW_TRIMMED],
                'targetfeedback' => ['type' => PARAM_RAW_TRIMMED, 'helpbutton' => ['targetfeedback', 'qtype_graphplot']],
            ],
            'targetcount',
            'addtargets',
            2,
            $str('addtargets'),
            true
        );

        // Random variables.
        $mform->addElement('header', 'varhdr', $str('varheader'));
        $varcount = count($this->question->options->vars ?? []);
        if ($varcount > 0) {
            $mform->setExpanded('varhdr', true);
        }
        $mform->addElement('static', 'varinfo', '', $str('varinfo'));
        $varrow = [
            $mform->createElement('text', 'varname', $str('varname'), ['size' => 6]),
            $mform->createElement('text', 'varmin', $str('varmin'), ['size' => 6]),
            $mform->createElement('text', 'varmax', $str('varmax'), ['size' => 6]),
            $mform->createElement('text', 'varstep', $str('varstep'), ['size' => 6]),
        ];
        $this->repeat_elements(
            [$mform->createElement('group', 'vargroup', $str('varrow'), $varrow, ' ', false)],
            max(1, $varcount + self::SMALL_ROWS),
            [
                'vargroup' => ['helpbutton' => ['varrow', 'qtype_graphplot']],
                'varname' => ['type' => PARAM_ALPHANUMEXT], 'varmin' => ['type' => PARAM_RAW_TRIMMED],
                'varmax' => ['type' => PARAM_RAW_TRIMMED], 'varstep' => ['type' => PARAM_RAW_TRIMMED],
            ],
            'varcount',
            'addvars',
            1,
            $str('addvar'),
            true
        );

        // Grading thresholds.
        $mform->addElement('header', 'gradinghdr', $str('gradingheader'));
        $fields = [
            'samples' => ['curve_sample'], 'mincoverage' => ['curve_sample'],
            'pointdistance' => ['coordinate'], 'angletol' => ['coordinate'], 'angletolmax' => ['coordinate'],
            'extrapenalty' => ['coordinate'],
            'iouweight' => ['region'], 'resolution' => ['region'], 'boundarytol' => ['region'],
        ];
        foreach ($fields as $field => $methodsused) {
            if ($field === 'pointdistance') {
                $mform->addElement('select', $field, $str($field), ['euclidean' => $str('distance_euclidean'),
                    'axes' => $str('distance_axes')]);
            } else {
                $mform->addElement('text', $field, $str($field), ['size' => 6]);
                $mform->setType($field, PARAM_RAW_TRIMMED);
            }
            $mform->addHelpButton($field, $field, 'qtype_graphplot');
            foreach (array_diff(array_keys(graph::METHOD_TARGETS), $methodsused) as $other) {
                $mform->hideIf($field, 'gradingmethod', 'eq', $other);
            }
        }
        $mform->addElement('static', 'nogradingsettings', '', $str('nogradingsettings'));
        foreach (['coordinate', 'curve_sample', 'region'] as $method) {
            $mform->hideIf('nogradingsettings', 'gradingmethod', 'eq', $method);
        }

        foreach (form_mapper::defaults() as $field => $value) {
            if ($mform->elementExists($field)) {
                $mform->setDefault($field, $value);
            }
        }

        $this->add_combined_feedback_fields(true);
        $this->add_interactive_settings();

        global $PAGE;
        $PAGE->requires->js_call_amd('qtype_graphplot/author_plot', 'init', [graph::MODE_METHODS, graph::METHOD_TARGETS]);
    }

    #[\Override]
    protected function data_preprocessing($question) {
        $question = parent::data_preprocessing($question);
        if (isset($question->options) && isset($question->options->plotmode)) {
            foreach (form_mapper::unpack($question->options) as $field => $value) {
                $question->$field = $value;
            }
        }
        $question = $this->data_preprocessing_combined_feedback($question, true);
        $question = $this->data_preprocessing_hints($question);
        return $question;
    }

    #[\Override]
    public function validation($fromform, $files) {
        $errors = parent::validation($fromform, $files);
        foreach (validator::validate((object)$fromform) as $field => $message) {
            // Elements inside a row group report their error on the group.
            $field = preg_replace(
                ['/^(targettol|targetouter|targetweight)\[/', '/^param\w+\[/', '/^var\w+\[/'],
                ['targetnumbers[', 'paramgroup[', 'vargroup['],
                $field
            );
            if (!isset($errors[$field])) {
                $errors[$field] = $message;
            }
        }
        return $errors;
    }
}
