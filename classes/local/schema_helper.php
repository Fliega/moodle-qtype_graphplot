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

declare(strict_types=1);

namespace qtype_graphplot\local;

/**
 * Brings the database in line with install.xml when an earlier or different build was installed.
 *
 * A site may already hold a qtype_graphplot with another schema under a lower
 * version, in which case install.xml never runs. Tables whose columns differ
 * are renamed (keeping their data) and created again; missing tables are
 * created. Renamed tables are dropped on uninstall.
 *
 * @package    qtype_graphplot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class schema_helper {
    /** @var string Prefix of renamed tables. */
    public const OLD_PREFIX = 'qtype_graphplot_old_';

    /**
     * Path of the plugin's install.xml.
     *
     * @return string
     */
    public static function install_file(): string {
        global $CFG;
        return $CFG->dirroot . '/question/type/graphplot/db/install.xml';
    }

    /**
     * Load the table definitions of install.xml.
     *
     * @return \xmldb_table[]
     */
    public static function expected_tables(): array {
        global $CFG;
        // The XMLDB classes are not autoloaded; upgrade pages load them, tests and CLI may not.
        require_once($CFG->libdir . '/ddllib.php');
        $file = new \xmldb_file(self::install_file());
        if (!$file->fileExists() || !$file->loadXMLStructure()) {
            throw new \coding_exception('Cannot read ' . self::install_file());
        }
        return $file->getStructure()->getTables();
    }

    /**
     * Compare and repair every table.
     *
     * @return string[] names of the tables that were renamed out of the way
     */
    public static function reconcile(): array {
        global $DB;
        $dbman = $DB->get_manager();
        $renamed = [];
        foreach (self::expected_tables() as $table) {
            $name = $table->getName();
            if ($dbman->table_exists($name)) {
                $expected = array_map(fn(\xmldb_field $f) => $f->getName(), $table->getFields());
                $actual = array_keys($DB->get_columns($name, false));
                sort($expected);
                sort($actual);
                if ($expected === $actual) {
                    continue;
                }
                $newname = self::free_old_name($name);
                $dbman->rename_table(new \xmldb_table($name), $newname);
                $renamed[] = $newname;
            }
            $dbman->install_one_table_from_xmldb_file(self::install_file(), $name);
        }
        return $renamed;
    }

    /**
     * Find an unused name for a renamed table, within the length limit.
     *
     * @param string $name current table name
     * @return string
     */
    private static function free_old_name(string $name): string {
        global $DB;
        $dbman = $DB->get_manager();
        $base = self::OLD_PREFIX . substr($name, strlen('qtype_graphplot_'));
        $base = substr($base, 0, \xmldb_table::NAME_MAX_LENGTH - 3);
        $candidate = $base;
        for ($i = 2; $dbman->table_exists($candidate); $i++) {
            $candidate = $base . '_' . $i;
        }
        return $candidate;
    }

    /**
     * Drop all tables renamed by reconcile().
     */
    public static function drop_old_tables(): void {
        global $DB;
        $dbman = $DB->get_manager();
        foreach ($DB->get_tables(false) as $table) {
            if (str_starts_with($table, self::OLD_PREFIX)) {
                $dbman->drop_table(new \xmldb_table($table));
            }
        }
    }
}
