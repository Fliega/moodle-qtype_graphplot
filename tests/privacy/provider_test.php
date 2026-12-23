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

namespace qtype_graphplot\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\transform;
use core_privacy\local\request\writer;

#[\PHPUnit\Framework\Attributes\CoversClass(provider::class)]
/**
 * Tests for the privacy provider.
 *
 * @package    qtype_graphplot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qtype_graphplot\privacy\provider
 */
final class provider_test extends \core_privacy\tests\provider_testcase {
    /** @var string[] Settings as the question form stores them. */
    private const STORED = [
        'defaultmark' => '2',
        'penalty' => '0.3333333',
    ];

    /**
     * Every setting the question form remembers is declared and described.
     */
    public function test_metadata(): void {
        global $CFG;
        $this->resetAfterTest();
        $this->setAdminUser();
        require_once($CFG->libdir . '/questionlib.php');
        \question_bank::get_qtype('graphplot')->save_defaults_for_new_questions((object)self::STORED);

        $items = provider::get_metadata(new collection('qtype_graphplot'))->get_collection();
        $declared = array_map(static fn($item) => $item->get_name(), $items);
        $saved = array_values(array_filter(
            array_keys(get_user_preferences()),
            static fn($name) => str_starts_with($name, 'qtype_graphplot_')
        ));
        $this->assertNotEmpty($saved);
        $this->assertEqualsCanonicalizing($saved, $declared);
        foreach ($items as $item) {
            $this->assertTrue(get_string_manager()->string_exists($item->get_summary(), 'qtype_graphplot'));
        }
    }

    /**
     * A person without remembered settings has nothing to export.
     */
    public function test_export_without_data(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        provider::export_user_preferences((int)$user->id);
        $this->assertFalse(writer::with_context(\context_system::instance())->has_any_data());
    }

    /**
     * The settings of one person are exported, and those of nobody else.
     */
    public function test_export(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $other = $this->getDataGenerator()->create_user();
        foreach (self::STORED as $name => $value) {
            set_user_preference('qtype_graphplot_' . $name, $value, $user);
        }
        set_user_preference('qtype_graphplot_defaultmark', '7', $other);

        provider::export_user_preferences((int)$user->id);
        $exported = writer::with_context(\context_system::instance())->get_user_preferences('qtype_graphplot');
        $this->assertCount(count(self::STORED), (array)$exported);
        $this->assertSame('2', $exported->defaultmark->value);
        $this->assertSame(transform::percentage(0.3333333), $exported->penalty->value);
    }
}
