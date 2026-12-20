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

namespace qtype_graphplot\grading;

use qtype_graphplot\local\graph;
use qtype_graphplot\local\target;

/**
 * Contract for all grading strategies.
 *
 * Graders work only on the normalised state that the server built from the
 * response; they never see anything computed in the browser.
 *
 * @package    qtype_graphplot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
interface grader_interface {
    /**
     * Grade a response.
     *
     * @param graph $graph the graph of the attempt
     * @param array $state normalised student state
     * @param target[] $targets answer key elements this grader handles
     * @return grading_result
     */
    public function grade(graph $graph, array $state, array $targets): grading_result;
}
