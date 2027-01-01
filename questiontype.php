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
 * Question type class for the graph plot question type.
 *
 * @package    qtype_graphplot
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/questionlib.php');
require_once($CFG->dirroot . '/question/type/graphplot/question.php');

use qtype_graphplot\local\form_mapper;
use qtype_graphplot\local\graph;
use qtype_graphplot\local\plain_text;
use qtype_graphplot\local\target;
use qtype_graphplot\local\validator;

/**
 * The graph plot question type.
 *
 * Stores the graph settings in qtype_graphplot_options, the answer key in
 * qtype_graphplot_targets and the random variables in qtype_graphplot_vars.
 *
 * @package    qtype_graphplot
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class qtype_graphplot extends question_type {
    /** @var string[] Columns of the options table apart from id and questionid, in table order. */
    public const OPTION_FIELDS = ['plotmode', 'gradingmethod', 'axisconfig', 'initialstate', 'gradingconfig',
        'correctfeedback', 'correctfeedbackformat', 'partiallycorrectfeedback', 'partiallycorrectfeedbackformat',
        'incorrectfeedback', 'incorrectfeedbackformat', 'shownumcorrect'];

    #[\Override]
    public function get_question_options($question) {
        global $DB;
        parent::get_question_options($question);
        $options = $DB->get_record('qtype_graphplot_options', ['questionid' => $question->id]);
        if (!$options) {
            // Questions from an earlier build whose options were renamed away on upgrade:
            // load safe defaults and let the renderer explain the problem.
            $options = (object)array_fill_keys(self::OPTION_FIELDS, null);
            $options->plotmode = 'points';
            $options->gradingmethod = 'coordinate';
            $options->correctfeedbackformat = FORMAT_HTML;
            $options->partiallycorrectfeedbackformat = FORMAT_HTML;
            $options->incorrectfeedbackformat = FORMAT_HTML;
            $options->shownumcorrect = 0;
            $question->options->missing = true;
        }
        foreach ($options as $field => $value) {
            $question->options->$field = $value;
        }
        $question->options->targets = array_values($DB->get_records(
            'qtype_graphplot_targets',
            ['questionid' => $question->id],
            'sortorder ASC, id ASC'
        ));
        $question->options->vars = array_values($DB->get_records(
            'qtype_graphplot_vars',
            ['questionid' => $question->id],
            'id ASC'
        ));
        return true;
    }

    #[\Override]
    public function save_question_options($question) {
        global $DB;
        $context = $question->context;

        if (isset($question->axisconfig) && is_string($question->axisconfig)) {
            // Already packed, from the XML import.
            $packed = [
                'plotmode' => $question->plotmode,
                'gradingmethod' => $question->gradingmethod,
                'axisconfig' => json_decode($question->axisconfig, true) ?: [],
                'initialstate' => json_decode($question->initialstate ?? '', true) ?: [],
                'gradingconfig' => json_decode($question->gradingconfig ?? '', true) ?: [],
                'targets' => $question->targets ?? [],
                'vars' => $question->vars ?? [],
            ];
        } else {
            $packed = form_mapper::pack($question);
        }

        $transaction = $DB->start_delegated_transaction();
        $options = $DB->get_record('qtype_graphplot_options', ['questionid' => $question->id]);
        if (!$options) {
            $options = new stdClass();
            $options->questionid = $question->id;
            $options->correctfeedback = '';
            $options->partiallycorrectfeedback = '';
            $options->incorrectfeedback = '';
            $options->id = $DB->insert_record('qtype_graphplot_options', $options);
        }
        $options->plotmode = $packed['plotmode'];
        $options->gradingmethod = $packed['gradingmethod'];
        $options->axisconfig = json_encode($packed['axisconfig']);
        $options->initialstate = json_encode($packed['initialstate']);
        $options->gradingconfig = json_encode($packed['gradingconfig']);
        $options = $this->save_combined_feedback_helper($options, $question, $context, true);
        $options->shownumcorrect = empty($question->shownumcorrect) ? 0 : 1;
        $DB->update_record('qtype_graphplot_options', $options);

        $DB->delete_records('qtype_graphplot_targets', ['questionid' => $question->id]);
        $records = [];
        foreach (array_values($packed['targets']) as $i => $t) {
            $t = (object)$t;
            $records[] = (object)[
                'questionid' => $question->id,
                'sortorder' => $i,
                'elementtype' => in_array($t->elementtype ?? '', target::TYPES, true) ? $t->elementtype : 'point',
                'targetdata' => (string)($t->targetdata ?? '{}'),
                'tolerance' => (float)($t->tolerance ?? 0),
                'weight' => (float)($t->weight ?? 1),
                'feedback' => (string)($t->feedback ?? ''),
            ];
        }
        $DB->insert_records('qtype_graphplot_targets', $records);

        $DB->delete_records('qtype_graphplot_vars', ['questionid' => $question->id]);
        $records = [];
        foreach ($packed['vars'] as $v) {
            $v = (object)$v;
            $records[] = (object)['questionid' => $question->id, 'varname' => (string)$v->varname,
                'minval' => (float)$v->minval, 'maxval' => (float)$v->maxval, 'step' => (float)$v->step];
        }
        $DB->insert_records('qtype_graphplot_vars', $records);

        $this->save_hints($question);
        $transaction->allow_commit();
    }

    #[\Override]
    protected function initialise_question_instance(question_definition $question, $questiondata) {
        parent::initialise_question_instance($question, $questiondata);
        $options = $questiondata->options;
        $question->plotmode = (string)($options->plotmode ?? 'points');
        $question->gradingmethod = (string)($options->gradingmethod ?? 'coordinate');
        $question->axisconfig = json_decode((string)($options->axisconfig ?? ''), true) ?: [];
        $question->initialstate = json_decode((string)($options->initialstate ?? ''), true) ?: [];
        $question->gradingconfig = json_decode((string)($options->gradingconfig ?? ''), true) ?: [];
        $question->missingoptions = !empty($options->missing);
        $question->targets = [];
        foreach (array_values($options->targets ?? []) as $i => $record) {
            $question->targets[] = target::from_record($i, $record);
        }
        $question->vars = array_values($options->vars ?? []);
        $this->initialise_combined_feedback($question, $questiondata, true);
    }

    #[\Override]
    public function delete_question($questionid, $contextid) {
        global $DB;
        $DB->delete_records('qtype_graphplot_options', ['questionid' => $questionid]);
        $DB->delete_records('qtype_graphplot_targets', ['questionid' => $questionid]);
        $DB->delete_records('qtype_graphplot_vars', ['questionid' => $questionid]);
        parent::delete_question($questionid, $contextid);
    }

    #[\Override]
    public function move_files($questionid, $oldcontextid, $newcontextid) {
        parent::move_files($questionid, $oldcontextid, $newcontextid);
        $this->move_files_in_combined_feedback($questionid, $oldcontextid, $newcontextid);
        $this->move_files_in_hints($questionid, $oldcontextid, $newcontextid);
    }

    #[\Override]
    protected function delete_files($questionid, $contextid) {
        parent::delete_files($questionid, $contextid);
        $this->delete_files_in_combined_feedback($questionid, $contextid);
        $this->delete_files_in_hints($questionid, $contextid);
    }

    #[\Override]
    public function get_random_guess_score($questiondata) {
        // A random click on a graph has no meaningful chance of being right.
        return 0;
    }

    #[\Override]
    public function get_possible_responses($questiondata) {
        return [
            $questiondata->id => [
                'correct' => new question_possible_response(get_string('responseclasscorrect', 'qtype_graphplot'), 1),
                'partial' => new question_possible_response(get_string('responseclasspartial', 'qtype_graphplot'), 0.5),
                'incorrect' => new question_possible_response(get_string('responseclassincorrect', 'qtype_graphplot'), 0),
                null => question_possible_response::no_response(),
            ],
        ];
    }

    #[\Override]
    public function break_down_stats_and_response_analysis_by_variant($questiondata) {
        return !empty($questiondata->options->vars);
    }

    #[\Override]
    public function export_to_xml($question, qformat_xml $format, $extra = null) {
        $o = $question->options;
        $out = '';
        $out .= '    <plotmode>' . s($o->plotmode) . "</plotmode>\n";
        $out .= '    <gradingmethod>' . s($o->gradingmethod) . "</gradingmethod>\n";
        foreach (['axisconfig', 'initialstate', 'gradingconfig'] as $field) {
            $out .= "    <$field>" . $format->writetext((string)$o->$field, 0) . "</$field>\n";
        }
        foreach ($o->targets as $t) {
            $out .= "    <target>\n";
            $out .= '      <elementtype>' . s($t->elementtype) . "</elementtype>\n";
            $out .= '      <targetdata>' . $format->writetext((string)$t->targetdata, 0) . "</targetdata>\n";
            $out .= '      <tolerance>' . form_mapper::trim_number($t->tolerance) . "</tolerance>\n";
            $out .= '      <weight>' . form_mapper::trim_number($t->weight) . "</weight>\n";
            $out .= '      <feedback>' . $format->writetext((string)$t->feedback, 0) . "</feedback>\n";
            $out .= "    </target>\n";
        }
        foreach ($o->vars as $v) {
            $out .= "    <variable>\n";
            $out .= '      <varname>' . s($v->varname) . "</varname>\n";
            $out .= '      <minval>' . form_mapper::trim_number($v->minval) . "</minval>\n";
            $out .= '      <maxval>' . form_mapper::trim_number($v->maxval) . "</maxval>\n";
            $out .= '      <step>' . form_mapper::trim_number($v->step) . "</step>\n";
            $out .= "    </variable>\n";
        }
        $out .= $format->write_combined_feedback($o, $question->id, $question->contextid);
        return $out;
    }

    #[\Override]
    public function import_from_xml($data, $question, qformat_xml $format, $extra = null) {
        if (!isset($data['@']['type']) || $data['@']['type'] !== 'graphplot') {
            return false;
        }
        $q = $format->import_headers($data);
        $q->qtype = 'graphplot';
        // A file may have been edited by hand: nothing in it may be too large or too long for the database.
        $number = function (array $from, string $name, float $default, float $max = 9999999999) use ($format): float {
            $value = form_mapper::optional_number($format->getpath($from, ['#', $name, 0, '#'], null));
            return $value === null ? $default : max(-$max, min($max, $value));
        };
        $q->plotmode = $format->getpath($data, ['#', 'plotmode', 0, '#'], 'points');
        $q->plotmode = in_array($q->plotmode, graph::MODES, true) ? $q->plotmode : 'points';
        $q->gradingmethod = $format->getpath($data, ['#', 'gradingmethod', 0, '#'], '');
        $methods = graph::MODE_METHODS[$q->plotmode];
        $q->gradingmethod = in_array($q->gradingmethod, $methods, true) ? $q->gradingmethod : $methods[0];
        foreach (['axisconfig', 'initialstate', 'gradingconfig'] as $field) {
            $q->$field = $format->getpath($data, ['#', $field, 0, '#', 'text', 0, '#'], '{}', true);
        }
        $q->targets = [];
        foreach ($format->getpath($data, ['#', 'target'], []) as $t) {
            $q->targets[] = (object)[
                'elementtype' => $format->getpath($t, ['#', 'elementtype', 0, '#'], 'point'),
                'targetdata' => $format->getpath($t, ['#', 'targetdata', 0, '#', 'text', 0, '#'], '{}', true),
                'tolerance' => $number($t, 'tolerance', 0),
                'weight' => $number($t, 'weight', 1, 99999),
                'feedback' => plain_text::clean($format->getpath($t, ['#', 'feedback', 0, '#', 'text', 0, '#'], '', true)),
            ];
        }
        $q->vars = [];
        foreach ($format->getpath($data, ['#', 'variable'], []) as $v) {
            $name = trim((string)$format->getpath($v, ['#', 'varname', 0, '#'], ''));
            if (!validator::valid_name($name)) {
                continue;
            }
            $q->vars[] = (object)[
                'varname' => $name,
                'minval' => $number($v, 'minval', 0),
                'maxval' => $number($v, 'maxval', 0),
                'step' => $number($v, 'step', 1),
            ];
        }
        $format->import_combined_feedback($q, $data, true);
        $format->import_hints($q, $data, false, false, $format->get_format($q->questiontextformat));
        return $q;
    }
}
