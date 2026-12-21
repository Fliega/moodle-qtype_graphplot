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
require_once($CFG->dirroot . '/mod/quiz/locallib.php');
require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
require_once($CFG->dirroot . '/backup/moodle2/restore_qtype_plugin.class.php');
require_once($CFG->dirroot . '/question/type/graphplot/backup/moodle2/restore_qtype_graphplot_plugin.class.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\restore_qtype_graphplot_plugin::class)]
/**
 * Tests for the backup and restore of graph plot questions.
 *
 * @package    qtype_graphplot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \restore_qtype_graphplot_plugin
 */
final class backup_restore_test extends \advanced_testcase {
    /**
     * Restoring a quiz copies the settings, answer key and variables of its questions.
     */
    public function test_restored_quiz_copies_question_data(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $course->id, 'sumgrades' => 1]);
        $context = \context_module::instance($quiz->cmid);
        $original = $this->create_question($context);
        quiz_add_quiz_question($original, $quiz);

        $newcourse = $this->getDataGenerator()->create_course();
        $this->copy_activity((int)$quiz->cmid, (int)$newcourse->id);
        $newcms = get_fast_modinfo($newcourse->id)->get_instances_of('quiz');
        $newcm = reset($newcms);

        $sql = "SELECT q.id
                  FROM {question} q
                  JOIN {question_versions} qv ON qv.questionid = q.id
                  JOIN {question_bank_entries} qbe ON qbe.id = qv.questionbankentryid
                  JOIN {question_categories} qc ON qc.id = qbe.questioncategoryid
                 WHERE qc.contextid = ? AND q.qtype = 'graphplot'";
        $copy = (int)$DB->get_field_sql($sql, [\context_module::instance($newcm->id)->id], MUST_EXIST);

        $this->assertNotEquals($original, $copy);
        $expected = $this->stored_data($original);
        $this->assertCount(1, $expected['options']);
        $this->assertCount(2, $expected['targets']);
        $this->assertCount(1, $expected['vars']);
        $this->assertEquals($expected, $this->stored_data($copy));
    }

    /**
     * Backs up an activity and restores it into another course.
     *
     * @param int $cmid the course module id of the activity
     * @param int $courseid the course to restore into
     */
    protected function copy_activity(int $cmid, int $courseid): void {
        $userid = (int)get_admin()->id;
        $bc = new \backup_controller(
            \backup::TYPE_1ACTIVITY,
            $cmid,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_IMPORT,
            $userid
        );
        $backupid = $bc->get_backupid();
        $bc->execute_plan();
        $bc->destroy();

        $rc = new \restore_controller(
            $backupid,
            $courseid,
            \backup::INTERACTIVE_NO,
            \backup::MODE_IMPORT,
            $userid,
            \backup::TARGET_CURRENT_ADDING
        );
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();
    }

    /**
     * Creates a graph plot question with two answer key elements and one variable.
     *
     * @param \context $context the context of the question bank
     * @return int the question id
     */
    protected function create_question(\context $context): int {
        global $DB;
        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $generator->create_question_category(['contextid' => $context->id]);
        $id = (int)$generator->create_question('description', null, ['category' => $category->id])->id;
        $DB->set_field('question', 'qtype', 'graphplot', ['id' => $id]);

        \question_bank::get_qtype('graphplot')->save_question_options((object)[
            'id' => $id,
            'context' => $context,
            'plotmode' => 'points',
            'gradingmethod' => 'coordinate',
            'axisconfig' => '{"xmin":-5,"xmax":5}',
            'initialstate' => '{"points":[]}',
            'gradingconfig' => '{"limit":3}',
            'targets' => [
                ['elementtype' => 'point', 'targetdata' => '{"def":"(1, {a})","outer":1}', 'tolerance' => 0.25,
                    'weight' => 2, 'feedback' => 'Check the first point.'],
                ['elementtype' => 'vector', 'targetdata' => '{"def":"(0,0) -> (2,3)","outer":2}', 'tolerance' => 0.5,
                    'weight' => 1, 'feedback' => ''],
            ],
            'vars' => [['varname' => 'a', 'minval' => 2, 'maxval' => 5, 'step' => 0.5]],
            'correctfeedback' => ['text' => 'Well done', 'format' => FORMAT_HTML],
            'partiallycorrectfeedback' => ['text' => 'Nearly', 'format' => FORMAT_HTML],
            'incorrectfeedback' => ['text' => 'Try again', 'format' => FORMAT_HTML],
            'shownumcorrect' => 1,
        ]);
        return $id;
    }

    /**
     * Returns the rows stored for a question, without the ids that differ between copies.
     *
     * @param int $questionid the question id
     * @return array[] rows by table suffix
     */
    protected function stored_data(int $questionid): array {
        global $DB;
        $data = [];
        foreach (['options', 'targets', 'vars'] as $table) {
            $rows = $DB->get_records('qtype_graphplot_' . $table, ['questionid' => $questionid], 'id ASC');
            foreach ($rows as $row) {
                unset($row->id, $row->questionid);
                $data[$table][] = (array)$row;
            }
        }
        return $data;
    }
}
