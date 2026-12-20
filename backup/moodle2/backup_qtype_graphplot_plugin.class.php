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
 * Backup support for the graph plot question type.
 *
 * @package    qtype_graphplot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Adds the graph settings, answer key and random variables to question backups.
 *
 * @package    qtype_graphplot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_qtype_graphplot_plugin extends backup_qtype_plugin {
    /**
     * Returns the question type name.
     *
     * @return string
     */
    protected static function qtype_name(): string {
        return 'graphplot';
    }

    /**
     * Returns the structure attached to the question element.
     *
     * @return backup_plugin_element
     */
    protected function define_question_plugin_structure() {
        $qtype = self::qtype_name();
        $plugin = $this->get_plugin_element(null, '../../qtype', $qtype);

        $pluginwrapper = new backup_nested_element($this->get_recommended_name());
        $plugin->add_child($pluginwrapper);

        $options = new backup_nested_element($qtype, ['id'], [
            'plotmode', 'gradingmethod', 'axisconfig', 'initialstate', 'gradingconfig',
            'correctfeedback', 'correctfeedbackformat', 'partiallycorrectfeedback',
            'partiallycorrectfeedbackformat', 'incorrectfeedback', 'incorrectfeedbackformat',
            'shownumcorrect',
        ]);
        $targets = new backup_nested_element('targets');
        $target = new backup_nested_element('target', ['id'], [
            'sortorder', 'elementtype', 'targetdata', 'tolerance', 'weight', 'feedback',
        ]);
        $vars = new backup_nested_element('vars');
        $var = new backup_nested_element('var', ['id'], ['varname', 'minval', 'maxval', 'step']);

        $pluginwrapper->add_child($options);
        $pluginwrapper->add_child($targets);
        $targets->add_child($target);
        $pluginwrapper->add_child($vars);
        $vars->add_child($var);

        $options->set_source_table('qtype_graphplot_options', ['questionid' => backup::VAR_PARENTID]);
        $target->set_source_table(
            'qtype_graphplot_targets',
            ['questionid' => backup::VAR_PARENTID],
            'sortorder ASC, id ASC'
        );
        $var->set_source_table('qtype_graphplot_vars', ['questionid' => backup::VAR_PARENTID], 'id ASC');

        return $plugin;
    }

    /**
     * Returns the file areas of this question type, mapped to the restore mapping that owns them.
     *
     * @return array
     */
    public static function get_qtype_fileareas() {
        return [
            'correctfeedback' => 'question_created',
            'partiallycorrectfeedback' => 'question_created',
            'incorrectfeedback' => 'question_created',
        ];
    }
}
