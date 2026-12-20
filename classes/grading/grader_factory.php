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

/**
 * Maps a grading method name to its strategy.
 *
 * @package    qtype_graphplot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class grader_factory {
    /** @var array<string, class-string<grader_interface>> Method => class. */
    public const GRADERS = [
        'coordinate' => coordinate_grader::class,
        'curve_sample' => curve_grader::class,
        'qualitative' => qualitative_grader::class,
        'stats' => stats_grader::class,
        'region' => region_grader::class,
    ];

    /**
     * Create the grader for a method.
     *
     * @param string $method grading method
     * @return grader_interface
     * @throws \coding_exception for an unknown method
     */
    public static function create(string $method): grader_interface {
        if (!isset(self::GRADERS[$method])) {
            throw new \coding_exception('Unknown graph grading method: ' . $method);
        }
        $class = self::GRADERS[$method];
        return new $class();
    }
}
