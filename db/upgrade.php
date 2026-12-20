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
 * Upgrade steps for qtype_graphplot.
 *
 * @package    qtype_graphplot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Run the upgrade steps.
 *
 * @param int $oldversion the version being upgraded from
 * @return bool
 */
function xmldb_qtype_graphplot_upgrade($oldversion) {
    if ($oldversion < 2026122000) {
        // A different build of this component may already be installed with another schema.
        // Keep its data in renamed tables and create the tables this release expects.
        \qtype_graphplot\local\schema_helper::reconcile();
        upgrade_plugin_savepoint(true, 2026122000, 'qtype', 'graphplot');
    }
    return true;
}
