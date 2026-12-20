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
 * Admin settings for qtype_graphplot: defaults for new questions.
 *
 * @package    qtype_graphplot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($ADMIN->fulltree) {
    $settings->add(new admin_setting_configselect(
        'qtype_graphplot/defaultsnap',
        new lang_string('defaultsnap', 'qtype_graphplot'),
        new lang_string('defaultsnap_desc', 'qtype_graphplot'),
        'grid',
        [
            'grid' => new lang_string('snap_grid', 'qtype_graphplot'),
            'half' => new lang_string('snap_half', 'qtype_graphplot'),
            'free' => new lang_string('snap_free', 'qtype_graphplot'),
        ]
    ));
    $settings->add(new admin_setting_configtext(
        'qtype_graphplot/defaultsamples',
        new lang_string('defaultsamples', 'qtype_graphplot'),
        new lang_string('defaultsamples_desc', 'qtype_graphplot'),
        100,
        PARAM_INT,
        6
    ));
    $settings->add(new admin_setting_configtext(
        'qtype_graphplot/regionresolution',
        new lang_string('regionresolution', 'qtype_graphplot'),
        new lang_string('regionresolution_desc', 'qtype_graphplot'),
        60,
        PARAM_INT,
        6
    ));
}
