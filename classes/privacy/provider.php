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

namespace qtype_graphplot\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\transform;
use core_privacy\local\request\writer;

/**
 * Privacy provider for qtype_graphplot.
 *
 * Question definitions hold no personal data, and students' answers are stored and exported by the question engine
 * (core_question).
 * The settings an author used last are kept as user preferences and prefill the form of the next new question.
 *
 * @package    qtype_graphplot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\user_preference_provider {
    /** @var string[] Remembered setting => how its value is exported. */
    private const PREFERENCES = [
        'defaultmark' => 'text',
        'penalty' => 'percentage',
    ];

    /**
     * Describes the user preferences of this question type.
     *
     * @param collection $collection Collection to add to.
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        foreach (array_keys(self::PREFERENCES) as $name) {
            $collection->add_user_preference('qtype_graphplot_' . $name, 'privacy:preference:' . $name);
        }
        return $collection;
    }

    /**
     * Exports the settings the user chose last for new questions.
     *
     * @param int $userid User whose data is exported.
     */
    public static function export_user_preferences(int $userid) {
        foreach (self::PREFERENCES as $name => $kind) {
            $value = get_user_preferences('qtype_graphplot_' . $name, null, $userid);
            if ($value === null) {
                continue;
            }
            $value = match ($kind) {
                'percentage' => transform::percentage((float)$value),
                default => $value,
            };
            $description = get_string('privacy:preference:' . $name, 'qtype_graphplot');
            writer::export_user_preference('qtype_graphplot', $name, $value, $description);
        }
    }
}
