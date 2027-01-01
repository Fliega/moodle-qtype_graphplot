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
require_once($CFG->dirroot . '/question/engine/tests/helpers.php');
require_once($CFG->dirroot . '/question/format/xml/format.php');
require_once($CFG->dirroot . '/question/type/graphplot/questiontype.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\qtype_graphplot::class)]
/**
 * Tests for the graph plot question type: saving, loading, deleting and XML.
 *
 * @package    qtype_graphplot
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qtype_graphplot
 */
final class questiontype_test extends \advanced_testcase {
    /**
     * Create a test question in a new category.
     *
     * @param string $which test question name
     * @return \stdClass the question as returned by the generator
     */
    protected function create(string $which): \stdClass {
        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $generator->create_question_category();
        return $generator->create_question('graphplot', $which, ['category' => $category->id]);
    }

    /**
     * Rows stored for a question, without the ids that differ between copies.
     *
     * @param int $questionid question id
     * @return array[]
     */
    protected function stored_data(int $questionid): array {
        global $DB;
        $data = [];
        foreach (['options', 'targets', 'vars'] as $table) {
            $data[$table] = [];
            foreach ($DB->get_records('qtype_graphplot_' . $table, ['questionid' => $questionid], 'id ASC') as $row) {
                unset($row->id, $row->questionid);
                $data[$table][] = (array)$row;
            }
        }
        return $data;
    }

    /**
     * Test questions of every mode.
     *
     * @return array[]
     */
    public static function modes_provider(): array {
        return [['points'], ['curve'], ['rules'], ['sketch'], ['bars'], ['region'], ['lines'], ['boxplot'], ['pie']];
    }

    /**
     * Saved questions load into the same question as the test helper builds.
     *
     * @dataProvider modes_provider
     * @param string $which test question name
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('modes_provider')]
    public function test_save_and_load(string $which): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $created = $this->create($which);
        $loaded = \question_bank::load_question((int)$created->id);
        $expected = \test_question_maker::make_question('graphplot', $which);

        $this->assertInstanceOf(\qtype_graphplot_question::class, $loaded);
        foreach (['plotmode', 'gradingmethod', 'axisconfig', 'initialstate', 'gradingconfig', 'targets'] as $field) {
            $this->assertEquals($expected->$field, $loaded->$field, $field);
        }
        $this->assertEquals(array_column($expected->vars, 'varname'), array_column($loaded->vars, 'varname'));
        $this->assertSame('Well done.', $loaded->correctfeedback);
        $this->assertFalse($loaded->missingoptions);
        $this->assertCount(1, $loaded->hints);

        // The editing form shows the stored values again.
        $data = \question_bank::load_question_data((int)$created->id);
        $form = \qtype_graphplot\local\form_mapper::unpack($data->options);
        $this->assertSame($expected->plotmode, $form['plotmode']);
        $this->assertCount(count($expected->targets), $form['targetdef']);
    }

    /**
     * Exporting to Moodle XML and importing again gives the same stored data.
     *
     * @dataProvider modes_provider
     * @param string $which test question name
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('modes_provider')]
    public function test_xml_round_trip(string $which): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $created = $this->create($which);
        $data = \question_bank::load_question_data((int)$created->id);

        $exporter = new \qformat_xml();
        $xml = $exporter->writequestion($data);
        $this->assertStringContainsString('<question type="graphplot">', $xml);
        $this->assertStringContainsString('<plotmode>' . $data->options->plotmode . '</plotmode>', $xml);

        $importer = new \qformat_xml();
        $questions = $importer->readquestions(explode("\n", '<quiz>' . $xml . '</quiz>'));
        $this->assertCount(1, $questions);
        $imported = $questions[0];
        $this->assertSame('graphplot', $imported->qtype);
        $this->assertFalse((new \qtype_graphplot())->import_from_xml(['@' => ['type' => 'shortanswer']], null, $importer));

        // Store the import against a new question record, as the import format does.
        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $DB->get_record('question_categories', ['id' => $data->category]);
        $copy = $generator->create_question('description', null, ['category' => $category->id]);
        $DB->set_field('question', 'qtype', 'graphplot', ['id' => $copy->id]);
        $imported->id = $copy->id;
        $imported->context = \context::instance_by_id($category->contextid);
        (new \qtype_graphplot())->save_question_options($imported);

        $this->assertEquals($this->stored_data((int)$created->id), $this->stored_data((int)$copy->id));
    }

    /**
     * Texts with signs, an emoji and a control character survive export and import.
     */
    public function test_xml_with_unusual_text(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $generator->create_question_category();
        $question = $generator->create_question('graphplot', 'bars', [
            'category' => $category->id, 'barlabels' => "p<0.05, A & B, \u{1F600} ]]>", 'xlabel' => "n<30 \x1B",
            'targettype' => ['bar', 'bar'], 'targetdef' => ['#1 = 1', 'A & B = 3'], 'targettol' => ['', ''],
            'targetouter' => ['', ''], 'targetweight' => ['', ''], 'targetfeedback' => ["A & B ]]> <3 \x1B[1m", ''],
        ]);
        $imported = $this->reimport((int)$question->id, $xml);
        $this->assertSame($this->stored_data((int)$question->id), $this->stored_data((int)$imported));
        $loaded = \question_bank::load_question((int)$imported);
        $this->assertSame(['p<0.05', 'A & B', "\u{1F600} ]]>"], $loaded->get_graph()->bar_labels());
        $this->assertSame('A & B ]]> <3 [1m', $loaded->targets[0]->feedback);
    }

    /**
     * A file that was edited by hand cannot break the import with values the database refuses.
     */
    public function test_edited_xml(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $created = $this->create('points');
        $this->reimport((int)$created->id, $xml);
        $edited = preg_replace(
            ['~<plotmode>.*?<~', '~<gradingmethod>.*?<~', '~<tolerance>.*?<~', '~<weight>.*?<~', '~<maxval>.*?<~'],
            ['<plotmode>' . str_repeat('points', 9) . '<', '<gradingmethod>region<', '<tolerance>1e999<', '<weight>1e30<',
                '<maxval>1e30<'],
            $xml
        );
        $variable = '<variable><varname>' . str_repeat('v', 99) . '</varname></variable>';
        $edited = str_replace('</question>', $variable . '</question>', $edited);
        $copy = \question_bank::load_question($this->import((int)$created->id, $edited));
        $this->assertSame(['points', 'coordinate'], [$copy->plotmode, $copy->gradingmethod]);
        $this->assertSame([0.0, 99999.0], [$copy->targets[0]->tolerance, $copy->targets[0]->weight]);
        $this->assertCount(1, $copy->vars);
        $this->assertSame(100, $copy->get_num_variants());
    }

    /**
     * Export a question and import it again.
     *
     * @param int $questionid question id
     * @param string|null $xml receives the exported text
     * @return int id of the copy
     */
    private function reimport(int $questionid, ?string &$xml): int {
        $xml = (new \qformat_xml())->writequestion(\question_bank::load_question_data($questionid));
        return $this->import($questionid, $xml);
    }

    /**
     * Import one question into the category of another one.
     *
     * @param int $questionid id of a question in the category
     * @param string $xml exported text
     * @return int id of the new question
     */
    private function import(int $questionid, string $xml): int {
        $data = \question_bank::load_question_data($questionid);
        [$imported] = (new \qformat_xml())->readquestions(['<?xml version="1.0" encoding="UTF-8"?>' . "\n", "<quiz>$xml</quiz>"]);
        $imported->category = $data->category . ',' . $data->contextid;
        $imported->context = \context::instance_by_id($data->contextid);
        $imported->status = \core_question\local\bank\question_version_status::QUESTION_STATUS_READY;
        $new = \question_bank::get_qtype('graphplot')->save_question((object)['category' => $data->category,
            'qtype' => 'graphplot', 'createdby' => 2], $imported);
        $this->assertNotEquals($questionid, $new->id);
        return (int)$new->id;
    }

    /**
     * Deleting a question removes its rows.
     */
    public function test_delete(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $created = $this->create('points');
        $this->assertTrue($DB->record_exists('qtype_graphplot_vars', ['questionid' => $created->id]));
        question_delete_question($created->id);
        foreach (['options', 'targets', 'vars'] as $table) {
            $this->assertFalse($DB->record_exists('qtype_graphplot_' . $table, ['questionid' => $created->id]), $table);
        }
    }

    /**
     * A question without its options row loads with safe defaults.
     */
    public function test_missing_options(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $created = $this->create('bars');
        $DB->delete_records('qtype_graphplot_options', ['questionid' => $created->id]);
        \question_bank::notify_question_edited($created->id);
        $loaded = \question_bank::load_question((int)$created->id);
        $this->assertTrue($loaded->missingoptions);
        $this->assertSame('points', $loaded->plotmode);
    }

    /**
     * Response analysis and other question type settings.
     */
    public function test_settings(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $qtype = new \qtype_graphplot();
        $this->assertSame('graphplot', $qtype->name());
        $data = \question_bank::load_question_data((int)$this->create('points')->id);
        $this->assertSame(0, $qtype->get_random_guess_score($data));
        $this->assertTrue($qtype->break_down_stats_and_response_analysis_by_variant($data));
        $responses = $qtype->get_possible_responses($data)[$data->id];
        $this->assertSame(['correct', 'partial', 'incorrect', ''], array_keys($responses));
        $this->assertEquals(0.5, $responses['partial']->fraction);

        $data = \question_bank::load_question_data((int)$this->create('curve')->id);
        $this->assertFalse($qtype->break_down_stats_and_response_analysis_by_variant($data));
    }
}
