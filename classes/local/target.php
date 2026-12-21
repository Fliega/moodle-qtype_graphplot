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

namespace qtype_graphplot\local;

/**
 * One answer key element: a point, vector, segment, ray, equation, rule, bar, statistic or region.
 *
 * @package    qtype_graphplot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class target {
    /** @var string[] Known element types. */
    public const TYPES = ['point', 'vector', 'segment', 'ray', 'equation', 'rule', 'bar', 'stat', 'region'];

    /**
     * Constructor.
     *
     * @param int $index position in the answer key, from 0
     * @param string $type element type
     * @param string $definition definition text
     * @param float $tolerance inner tolerance (full marks inside)
     * @param float $outer outer tolerance (no marks beyond)
     * @param float $weight relative weight
     * @param string $feedback message shown when the element is not right
     */
    public function __construct(
        /** @var int Position, from 0. */
        public readonly int $index,
        /** @var string Element type. */
        public readonly string $type,
        /** @var string Definition text. */
        public readonly string $definition,
        /** @var float Inner tolerance. */
        public readonly float $tolerance,
        /** @var float Outer tolerance. */
        public readonly float $outer,
        /** @var float Weight. */
        public readonly float $weight,
        /** @var string Feedback text. */
        public readonly string $feedback = '',
    ) {
    }

    /**
     * Build from a database record of qtype_graphplot_targets.
     *
     * @param int $index position
     * @param \stdClass $record the record
     * @return self
     */
    public static function from_record(int $index, \stdClass $record): self {
        $data = json_decode((string)($record->targetdata ?? ''), true);
        $data = is_array($data) ? $data : [];
        $tolerance = max(0.0, (float)$record->tolerance);
        $outer = isset($data['outer']) && is_numeric($data['outer']) ? (float)$data['outer'] : $tolerance;
        return new self(
            $index,
            (string)$record->elementtype,
            (string)($data['def'] ?? ''),
            $tolerance,
            $outer,
            max(0.0, (float)$record->weight),
            (string)($record->feedback ?? '')
        );
    }

    /**
     * Default inner and outer tolerance for a type on a graph.
     *
     * @param string $type element type
     * @param graph $graph the graph
     * @return float[] [inner, outer]
     */
    public static function default_tolerances(string $type, graph $graph): array {
        $unit = $graph->unit();
        return match ($type) {
            'point', 'vector', 'segment', 'ray' => [0.25 * $unit, $unit],
            'equation' => [0.25 * $graph->axis['ystep'], $graph->axis['ystep']],
            'rule' => [0.5 * $graph->axis['xstep'], 0.5 * $graph->axis['ystep']],
            'bar' => [0.25 * $graph->axis['ystep'], $graph->axis['ystep']],
            'stat' => [0.1 * $graph->axis['xstep'], 0.5 * $graph->axis['xstep']],
            'region' => [0.9, 0.5],
            default => [0.0, 0.0],
        };
    }
}
