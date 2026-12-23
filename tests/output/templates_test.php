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

namespace qtype_graphplot\output;

#[\PHPUnit\Framework\Attributes\CoversNothing]
/**
 * Tests for the Mustache templates of the plugin.
 *
 * @package    qtype_graphplot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @coversNothing
 */
final class templates_test extends \advanced_testcase {
    /**
     * The widget escapes its values and holds every region the JavaScript fills.
     */
    public function test_widget(): void {
        global $OUTPUT;
        $this->resetAfterTest();
        $html = $OUTPUT->render_from_template('qtype_graphplot/widget', [
            'id' => 'qtype_graphplot_q1',
            'config' => '{"mode":"points","label":"<b>"}',
            'fieldname' => 'q1:1_answer',
            'value' => '{"points":[[1,2]]}',
            'summary' => 'Points: (1, 2)',
            'readonly' => true,
            'mode' => 'points',
        ]);
        $this->assertStringContainsString('qtype_graphplot-mode-points qtype_graphplot-readonly', $html);
        $config = '{&quot;mode&quot;:&quot;points&quot;,&quot;label&quot;:&quot;&lt;b&gt;&quot;}';
        $this->assertStringContainsString('data-config="' . $config . '"', $html);
        $this->assertStringContainsString('name="q1:1_answer" value="{&quot;points&quot;:[[1,2]]}"', $html);
        foreach (['toolbar', 'canvas', 'controls', 'table', 'live', 'answer'] as $region) {
            $this->assertStringContainsString('data-region="' . $region . '"', $html);
        }
        $this->assertStringContainsString('aria-live="polite"', $html);
    }

    /**
     * Callouts show the marker number only for items with a marker.
     */
    public function test_callouts(): void {
        global $OUTPUT;
        $this->resetAfterTest();
        $html = $OUTPUT->render_from_template('qtype_graphplot/callouts', ['callouts' => [
            ['number' => 1, 'status' => 'incorrect', 'statuslabel' => 'Not right', 'message' => 'Where y &lt; 2'],
            ['number' => null, 'status' => 'note', 'statuslabel' => 'Note', 'message' => 'A note'],
        ]]);
        $this->assertSame(2, substr_count($html, 'qtype_graphplot-callout '));
        $this->assertSame(1, substr_count($html, 'qtype_graphplot-marker-badge'));
        $this->assertStringContainsString('</span>Where y &lt; 2</span>', $html);
        $this->assertStringContainsString('qtype_graphplot-callout-note', $html);
    }
}
