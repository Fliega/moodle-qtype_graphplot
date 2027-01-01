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

/**
 * Dragging the boundaries between the slices of a pie chart.
 *
 * @module     qtype_graphplot/local/modes/pie
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Mode from 'qtype_graphplot/local/modes/base';
import {TOTAL, around, cumulative, drawPie, pieGeometry} from 'qtype_graphplot/local/charts';
import {cls, formatNumber, plainText} from 'qtype_graphplot/graph_engine';

/**
 * Pie chart mode. The answer holds the share of each slice; handle keys are s:index
 * for the boundary before slice index, from 1.
 */
export default class PieMode extends Mode {
    /** @inheritdoc */
    hint() {
        return 'hintpie';
    }

    /**
     * No axis labels.
     *
     * @returns {null}
     */
    barlabels() {
        return null;
    }

    /** @inheritdoc */
    usesCursor() {
        return false;
    }

    /** @inheritdoc */
    canDelete() {
        return false;
    }

    /**
     * Step of the arrow keys in percent.
     *
     * @param {boolean} fine small steps
     * @returns {number}
     */
    stepSize(fine) {
        if (fine) {
            return 0.1;
        }
        return this.config.axis.snap === 'half' ? 0.5 : 1;
    }

    /**
     * Draw the answer.
     *
     * @param {Object} state the answer
     */
    paint(state) {
        const {engine} = this;
        const {readonly, bars} = this.config;
        const shares = state.bars;
        drawPie(engine, shares, bars.labels, (i) => `slice slice-${i % 4}` + this.statusClass('bar', i));
        const geometry = pieGeometry(engine);
        const sums = cumulative(shares);
        for (let k = 1; k < shares.length; k++) {
            const key = `s:${k}`;
            const [x, y] = around(geometry, sums[k], geometry.r);
            const [from, to] = [plainText(bars.labels[k - 1]), plainText(bars.labels[k])];
            engine.handle(key, 'circle', {
                cx: x,
                cy: y,
                r: 7,
                'class': cls('handle' + (this.widget.selected === key ? ' selected' : '')),
                tabindex: readonly ? null : 0,
                role: readonly ? null : 'slider',
                'aria-label': readonly ? null : this.str('handlepieboundary', {from, to}),
                'aria-valuemin': readonly ? null : sums[k - 1],
                'aria-valuemax': readonly ? null : sums[k + 1],
                'aria-valuenow': readonly ? null : sums[k],
                'aria-valuetext': readonly ? null : this.str('piesharetext',
                    {from, to, x: formatNumber(shares[k - 1]), y: formatNumber(shares[k])}),
            }, x, y);
        }
    }

    /**
     * Draw the model answer in the review as a ring around the pie.
     *
     * @param {number[]} shares slice sizes of the model answer
     */
    paintModel(shares) {
        const geometry = pieGeometry(this.engine);
        cumulative(shares).slice(0, -1).forEach((sum) => {
            const [x1, y1] = around(geometry, sum, geometry.r);
            const [x2, y2] = around(geometry, sum, geometry.r + 12);
            this.engine.element('line', {x1, y1, x2, y2, 'class': cls('target target-solid')}, this.engine.top);
        });
    }

    /**
     * Pointer pressed: grab the boundary under the pointer.
     *
     * @param {Object} pos pointer position
     * @param {string|null} hit key of the handle under the pointer
     */
    down(pos, hit) {
        if (hit) {
            const index = Number(hit.split(':')[1]);
            const start = this.turn(pos, cumulative(this.widget.state.bars)[index]);
            this.drag = {index, start, at: start, chosen: false};
            this.widget.select(hit);
        }
    }

    /**
     * Position of the pointer around the pie in percent. It goes on below 0 and above 100, so that a boundary stops at the top
     * instead of jumping to the other end.
     *
     * @param {Object} pos pointer position
     * @param {number} near the last position
     * @returns {number}
     */
    turn(pos, near) {
        const {cx, cy} = pieGeometry(this.engine);
        const raw = Math.atan2(pos.px - cx, cy - pos.py) / (2 * Math.PI) * TOTAL;
        return raw + TOTAL * Math.round((near - raw) / TOTAL);
    }

    /**
     * Of several boundaries at the same place, the one that can move in a direction. Empty slices lie between them.
     *
     * @param {number} index boundary under the pointer
     * @param {boolean} clockwise direction
     * @returns {number}
     */
    movable(index, clockwise) {
        const sums = cumulative(this.widget.state.bars);
        const same = sums.map((sum, i) => i).filter((i) => {
            const apart = Math.abs(sums[i] - sums[index]);
            return i > 0 && i < sums.length - 1 && Math.min(apart, Math.abs(TOTAL - apart)) < 1e-6;
        });
        return (clockwise ? same.reverse().find((i) => sums[i] < TOTAL - 1e-6) : same.find((i) => sums[i] > 1e-6)) ?? index;
    }

    /**
     * Pointer moved while pressed.
     *
     * @param {Object} pos pointer position
     */
    move(pos) {
        if (!this.drag) {
            return;
        }
        const {drag} = this;
        drag.at = this.turn(pos, drag.at);
        if (!drag.chosen && Math.abs(drag.at - drag.start) > 0.2) {
            const sums = cumulative(this.widget.state.bars);
            const index = this.movable(drag.index, drag.at > drag.start);
            // The same place counts as 0 for one boundary and as 100 for another one.
            drag.at += sums[index] - sums[drag.index];
            drag.index = index;
            drag.chosen = true;
            this.widget.select(`s:${index}`);
        }
        const step = {grid: 1, half: 0.5}[this.config.axis.snap] ?? 0;
        this.widget.draft = this.withBoundary(drag.index, step ? Math.round(drag.at / step) * step : drag.at);
        this.engine.refresh();
    }

    /**
     * Pointer released.
     */
    up() {
        this.drag = null;
        if (this.widget.draft) {
            this.widget.commit(this.widget.draft);
        }
    }

    /**
     * Move a boundary with the arrow keys; right and up move it clockwise.
     *
     * @param {string} key handle key
     * @param {number} dx horizontal direction
     * @param {number} dy vertical direction
     * @param {boolean} fine small steps
     */
    nudge(key, dx, dy, fine) {
        const index = Number(key.split(':')[1]);
        const sums = cumulative(this.widget.state.bars);
        this.widget.commit(this.withBoundary(index, sums[index] + (dx || dy) * this.stepSize(fine)), 'nudge:' + key);
    }

    /**
     * Move a boundary as far as its neighbours allow.
     *
     * @param {string} key handle key
     * @param {boolean} end whether to go clockwise
     */
    extreme(key, end) {
        const index = Number(key.split(':')[1]);
        const sums = cumulative(this.widget.state.bars);
        this.widget.commit(this.withBoundary(index, sums[end ? index + 1 : index - 1]));
    }

    /** @inheritdoc */
    tooltip() {
        return '';
    }

    /**
     * The answer with one boundary moved; only the two slices next to it change.
     *
     * @param {number} index boundary number, from 1
     * @param {number} position share of the way round, from 0 to 100
     * @returns {Object}
     */
    withBoundary(index, position) {
        const shares = this.widget.state.bars;
        const sums = cumulative(shares);
        const at = Math.min(sums[index + 1], Math.max(sums[index - 1], position));
        const round = (value) => Number(value.toFixed(6));
        return {bars: shares.map((share, i) => {
            if (i === index - 1) {
                return round(at - sums[index - 1]);
            }
            return i === index ? round(sums[index + 1] - at) : share;
        })};
    }

    /**
     * The answer with one slice changed; the next slice (the one before for the last) makes up the difference.
     *
     * @param {number} index slice number
     * @param {number} value the new share
     * @returns {Object|boolean} false when there is no other slice
     */
    withShare(index, value) {
        const shares = this.widget.state.bars;
        if (shares.length < 2) {
            return false;
        }
        const other = index < shares.length - 1 ? index + 1 : index - 1;
        const both = shares[index] + shares[other];
        const share = Math.min(both, Math.max(0, value));
        return {bars: shares.map((old, i) => {
            if (i === index) {
                return Number(share.toFixed(6));
            }
            return i === other ? Number((both - share).toFixed(6)) : old;
        })};
    }

    /**
     * Accessible table of the answer.
     *
     * @returns {Array<Object>}
     */
    tables() {
        return [{
            key: 'pie',
            caption: '',
            columns: [this.str('share')],
            rows: this.widget.state.bars.map((value, i) => ({
                name: this.rowName(plainText(this.config.bars.labels[i]), 'bar', i),
                cells: [{axis: null, value, set: (entered) => {
                    const next = this.withShare(i, entered);
                    if (next === false) {
                        return false;
                    }
                    this.widget.commit(next);
                    return true;
                }}],
            })),
        }];
    }
}
