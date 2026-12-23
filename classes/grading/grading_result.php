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
 * Outcome of grading one response: the fraction and what each part scored.
 *
 * The items drive the review overlay (green, partial, red markers) and the
 * list of callouts in the specific feedback.
 *
 * @package    qtype_graphplot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class grading_result {
    /** @var array<int, array> Scored items. */
    private array $items = [];

    /** @var array<int, array{0: string, 1: mixed}> General notes as [string key, $a]. */
    private array $notes = [];

    /** @var float Penalty subtracted from the weighted score, for example for extra points. */
    private float $penalty = 0.0;

    /**
     * Add a scored item.
     *
     * @param float $score score from 0 to 1
     * @param float $weight relative weight
     * @param int|null $target index of the answer key element, if any
     * @param string $message feedback to show when the score is below 1; it must not give away the answer key
     * @param array $overlay drawing hints for the review overlay (student, target, marker) and, as keymessage, a
     *      more exact message for people who may see the right answer
     */
    public function add(float $score, float $weight, ?int $target, string $message = '', array $overlay = []): void {
        $score = max(0.0, min(1.0, $score));
        $this->items[] = [
            'target' => $target,
            'score' => $score,
            'weight' => max(0.0, $weight),
            'status' => self::status($score),
            'message' => $message,
            'overlay' => $overlay,
        ];
    }

    /**
     * Add a general note, shown with the feedback.
     *
     * @param string $key language string key in qtype_graphplot
     * @param mixed $a string parameter
     */
    public function note(string $key, $a = null): void {
        $this->notes[] = [$key, $a];
    }

    /**
     * Add a penalty.
     *
     * @param float $penalty amount to subtract from the fraction
     */
    public function add_penalty(float $penalty): void {
        $this->penalty += max(0.0, $penalty);
    }

    /**
     * Status word for a score.
     *
     * @param float $score the score
     * @return string correct, partial or incorrect
     */
    public static function status(float $score): string {
        if ($score >= 0.9999) {
            return 'correct';
        }
        return $score > 0.0001 ? 'partial' : 'incorrect';
    }

    /**
     * The scored items.
     *
     * @return array<int, array>
     */
    public function get_items(): array {
        return $this->items;
    }

    /**
     * The general notes.
     *
     * @return array<int, array{0: string, 1: mixed}>
     */
    public function get_notes(): array {
        return $this->notes;
    }

    /**
     * The penalty.
     *
     * @return float
     */
    public function get_penalty(): float {
        return $this->penalty;
    }

    /**
     * Weighted fraction between 0 and 1, after penalties.
     *
     * @return float
     */
    public function get_fraction(): float {
        $total = 0.0;
        $sum = 0.0;
        foreach ($this->items as $item) {
            $total += $item['weight'];
            $sum += $item['weight'] * $item['score'];
        }
        if ($total <= 0) {
            return 0.0;
        }
        return max(0.0, min(1.0, round($sum / $total - $this->penalty, 7)));
    }

    /**
     * Number of items scored as fully right.
     *
     * @return int
     */
    public function count_correct(): int {
        return count(array_filter($this->items, fn($i) => $i['status'] === 'correct'));
    }
}
