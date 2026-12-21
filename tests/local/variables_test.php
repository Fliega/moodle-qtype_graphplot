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

#[\PHPUnit\Framework\Attributes\CoversClass(variables::class)]
/**
 * Tests for the random variables.
 *
 * @package    qtype_graphplot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qtype_graphplot\local\variables
 */
final class variables_test extends \basic_testcase {
    /**
     * A variable definition.
     *
     * @param string $name name
     * @param float $min smallest value
     * @param float $max largest value
     * @param float $step step
     * @return \stdClass
     */
    protected static function definition(string $name, float $min, float $max, float $step): \stdClass {
        return (object)['varname' => $name, 'minval' => $min, 'maxval' => $max, 'step' => $step];
    }

    /**
     * Counting values and variants.
     */
    public function test_counts(): void {
        $this->assertSame(4, variables::count_values(self::definition('a', 2, 5, 1)));
        $this->assertSame(31, variables::count_values(self::definition('a', 0, 3, 0.1)));
        $this->assertSame(1, variables::count_values(self::definition('a', 5, 2, 1)));
        $this->assertSame(1, variables::count_values(self::definition('a', 0, 1, 0)));
        $this->assertSame(variables::MAX_VALUES, variables::count_values(self::definition('a', 0, 1e9, 1)));
        $this->assertSame(1, variables::num_variants([]));
        $this->assertSame(12, variables::num_variants([self::definition('a', 1, 4, 1), self::definition('b', 0, 2, 1)]));
        $large = [self::definition('a', 1, 20, 1), self::definition('b', 1, 20, 1)];
        $this->assertSame(variables::MAX_VARIANTS, variables::num_variants($large));
    }

    /**
     * Small sets of combinations give every combination exactly once.
     */
    public function test_pick_enumerates_combinations(): void {
        $vars = [self::definition('a', 1, 3, 1), self::definition('b', 0, 0.2, 0.1)];
        $seen = [];
        for ($variant = 1; $variant <= 9; $variant++) {
            $values = variables::pick($vars, $variant);
            $seen[json_encode($values)] = true;
            $this->assertContains($values['a'], [1.0, 2.0, 3.0]);
            $this->assertContains($values['b'], [0.0, 0.1, 0.2]);
        }
        $this->assertCount(9, $seen);
        $this->assertSame(variables::pick($vars, 1), variables::pick($vars, 10));
    }

    /**
     * Large sets are hashed and stay repeatable and in range.
     */
    public function test_pick_large_sets(): void {
        $vars = [self::definition('a', 0, 100, 1), self::definition('b', -50, 50, 0.5)];
        for ($variant = 1; $variant <= 20; $variant++) {
            $values = variables::pick($vars, $variant);
            $this->assertSame($values, variables::pick($vars, $variant));
            $this->assertGreaterThanOrEqual(0, $values['a']);
            $this->assertLessThanOrEqual(100, $values['a']);
            $this->assertEqualsWithDelta(0.0, fmod($values['b'] * 2, 1.0), 1e-9);
        }
    }

    /**
     * Formatting and placeholder substitution.
     */
    public function test_format_and_substitute(): void {
        $this->assertSame('0.3', variables::format(0.1 + 0.2));
        $this->assertSame('2', variables::format(2.0));
        $this->assertSame('0', variables::format(-0.0));
        $this->assertSame('?', variables::format(NAN));
        $this->assertSame(0.3, variables::round(0.1 + 0.2));

        $values = ['a' => 2.0, 'b' => 0.5];
        $this->assertSame('Plot (1, 2) and 2.5.', variables::substitute('Plot (1, {a}) and {=a + b}.', $values));
        $this->assertSame('Keep {c}, {=a +} and \\frac{1}{2}', variables::substitute('Keep {c}, {=a +} and \\frac{1}{2}', $values));
        $this->assertSame('{a}', variables::substitute('{a}', []));
    }

    /**
     * Sample values sit in the middle of each range.
     */
    public function test_sample_values(): void {
        $vars = [self::definition('a', 1, 5, 1), self::definition('b', 0, 1, 0.5)];
        $this->assertSame(['a' => 3.0, 'b' => 0.5], variables::sample_values($vars));
    }
}
