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

namespace qtype_graphplot\local;

#[\PHPUnit\Framework\Attributes\CoversClass(schema_helper::class)]
/**
 * Tests for the repair of tables left by another build of the plugin.
 *
 * @package    qtype_graphplot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qtype_graphplot\local\schema_helper
 */
final class schema_helper_test extends \advanced_testcase {
    /**
     * Matching tables are kept, a table with other columns is renamed with its data and recreated.
     */
    public function test_reconcile(): void {
        global $DB;
        $this->resetAfterTest();
        $dbman = $DB->get_manager();
        $names = array_map(fn(\xmldb_table $t) => $t->getName(), schema_helper::expected_tables());
        $this->assertSame(['qtype_graphplot_options', 'qtype_graphplot_targets', 'qtype_graphplot_vars'], $names);
        $this->assertSame([], schema_helper::reconcile(), 'The installed schema matches');

        // Replace the vars table with one from an imaginary earlier build.
        $dbman->drop_table(new \xmldb_table('qtype_graphplot_vars'));
        $legacy = new \xmldb_table('qtype_graphplot_vars');
        $legacy->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $legacy->add_field('name', XMLDB_TYPE_CHAR, '32', null, XMLDB_NOTNULL);
        $legacy->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $dbman->create_table($legacy);
        $DB->insert_record('qtype_graphplot_vars', (object)['name' => 'kept']);

        $this->assertSame(['qtype_graphplot_old_vars'], schema_helper::reconcile());
        $this->assertSame('kept', $DB->get_field('qtype_graphplot_old_vars', 'name', []));
        $this->assertArrayHasKey('varname', $DB->get_columns('qtype_graphplot_vars', false));
        $this->assertSame(0, $DB->count_records('qtype_graphplot_vars'));

        schema_helper::drop_old_tables();
        $this->assertFalse($dbman->table_exists('qtype_graphplot_old_vars'));
        $this->assertTrue($dbman->table_exists('qtype_graphplot_vars'));
    }
}
