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
 * Raised when an expression or graph definition cannot be parsed.
 *
 * The message is the translated, human readable problem so that forms can
 * show it next to the field.
 *
 * @package    qtype_graphplot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class expression_exception extends \moodle_exception {
    /**
     * Constructor.
     *
     * @param string $errorcode language string key in qtype_graphplot
     * @param mixed $a extra data for the string
     */
    public function __construct(string $errorcode, $a = null) {
        parent::__construct($errorcode, 'qtype_graphplot', '', $a);
    }
}
