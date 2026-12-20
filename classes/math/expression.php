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

namespace qtype_graphplot\math;

/**
 * A compiled expression that can be evaluated many times.
 *
 * @package    qtype_graphplot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class expression {
    /**
     * Constructor.
     *
     * @param string $source the original text
     * @param \Closure $fn compiled evaluator taking an array of variable values
     * @param string[] $variables variable names the expression uses
     */
    public function __construct(
        /** @var string The original text. */
        public readonly string $source,
        /** @var \Closure The compiled evaluator. */
        private readonly \Closure $fn,
        /** @var string[] Variables used. */
        public readonly array $variables,
    ) {
    }

    /**
     * Evaluate the expression.
     *
     * @param array $values variable values
     * @return float the value, NAN when undefined (division by zero, log of a negative number and so on)
     */
    public function evaluate(array $values = []): float {
        $result = ($this->fn)($values);
        return is_finite($result) ? $result : NAN;
    }

    /**
     * Evaluate as a function of x with fixed other values.
     *
     * @param float $x the x value
     * @param array $values other variable values
     * @return float
     */
    public function at(float $x, array $values = []): float {
        $values['x'] = $x;
        return $this->evaluate($values);
    }

    /**
     * Whether the expression depends on the given variable.
     *
     * @param string $name variable name
     * @return bool
     */
    public function uses(string $name): bool {
        return in_array($name, $this->variables, true);
    }
}
