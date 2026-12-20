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
 * Restore support for the graph plot question type.
 *
 * @package    qtype_graphplot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Restores the graph settings, answer key and random variables of graph plot questions.
 *
 * Rows are only written when the restore creates the question. When the question
 * already exists in the target bank it is reused as it is.
 *
 * @package    qtype_graphplot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_qtype_graphplot_plugin extends restore_qtype_plugin {
    /**
     * Returns the question type name.
     *
     * @return string
     */
    protected static function qtype_name(): string {
        return 'graphplot';
    }

    /**
     * Returns the paths handled at question level.
     *
     * @return restore_path_element[]
     */
    protected function define_question_plugin_structure() {
        return [
            new restore_path_element('graphplot', $this->get_pathfor('/graphplot')),
            new restore_path_element('graphplot_target', $this->get_pathfor('/targets/target')),
            new restore_path_element('graphplot_var', $this->get_pathfor('/vars/var')),
        ];
    }

    /**
     * Processes the graph settings element.
     *
     * @param array|object $data the backed up row
     */
    public function process_graphplot($data): void {
        $this->insert_for_created_question('qtype_graphplot_options', $data);
    }

    /**
     * Processes one answer key element.
     *
     * @param array|object $data the backed up row
     */
    public function process_graphplot_target($data): void {
        $this->insert_for_created_question('qtype_graphplot_targets', $data);
    }

    /**
     * Processes one random variable.
     *
     * @param array|object $data the backed up row
     */
    public function process_graphplot_var($data): void {
        $this->insert_for_created_question('qtype_graphplot_vars', $data);
    }

    /**
     * Inserts a row for the question being restored, when the restore created that question.
     *
     * @param string $table the table to insert into
     * @param array|object $data the backed up row
     */
    protected function insert_for_created_question(string $table, $data): void {
        global $DB;

        $data = (object)$data;
        $oldid = $data->id;
        $oldquestionid = $this->get_old_parentid('question');
        if (!$this->get_mappingid('question_created', $oldquestionid)) {
            return;
        }
        unset($data->id);
        $data->questionid = $this->get_new_parentid('question');
        $newid = $DB->insert_record($table, $data);
        $this->set_mapping($table, $oldid, $newid);
    }

    /**
     * Returns the contents that may hold links to decode.
     *
     * @return restore_decode_content[]
     */
    public static function define_decode_contents() {
        return [
            new restore_decode_content(
                'qtype_graphplot_options',
                ['correctfeedback', 'partiallycorrectfeedback', 'incorrectfeedback'],
                'qtype_graphplot_options'
            ),
        ];
    }

    #[\Override]
    public static function convert_backup_to_questiondata(array $backupdata): \stdClass {
        $questiondata = parent::convert_backup_to_questiondata($backupdata);
        $plugindata = $backupdata['plugin_qtype_graphplot_question'] ?? [];
        $questiondata->options->targets = array_map(
            fn($target) => (object)$target,
            $plugindata['targets']['target'] ?? []
        );
        $questiondata->options->vars = array_map(
            fn($var) => (object)$var,
            $plugindata['vars']['var'] ?? []
        );
        return $questiondata;
    }

    #[\Override]
    protected function define_excluded_identity_hash_fields(): array {
        return [
            '/options/targets/id',
            '/options/targets/questionid',
            '/options/vars/id',
            '/options/vars/questionid',
        ];
    }
}
