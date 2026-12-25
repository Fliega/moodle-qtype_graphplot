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
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Mode from 'qtype_graphplot/local/modes/base';
import {cls, formatNumber, plainText} from 'qtype_graphplot/graph_engine';

/** @type {number} Total of all slices. */
const TOTAL = 100;

/**
 * Centre and radius of the pie in pixels.
 *
 * @param {GraphEngine} engine the graph
 * @returns {{cx: number, cy: number, r: number}}
 */
export const pieGeometry = (engine) => {
    const {left, top, width, height} = engine.plot;
    return {cx: left + width / 2, cy: top + height / 2, r: Math.max(20, Math.min(width, height) / 2 - 30)};
};

/**
 * Pixel position at a share of the way round, clockwise from the top.
 *
 * @param {Object} geometry centre and radius
 * @param {number} geometry.cx centre column
 * @param {number} geometry.cy centre row
 * @param {number} share from 0 to 100
 * @param {number} radius distance from the centre in pixels
 * @returns {number[]}
 */
const around = ({cx, cy}, share, radius) => {
    const angle = 2 * Math.PI * share / TOTAL;
    return [cx + radius * Math.sin(angle), cy - radius * Math.cos(angle)];
};

/**
 * Running totals before each slice, and the full total at the end.
 *
 * @param {number[]} shares slice sizes
 * @returns {number[]}
 */
const cumulative = (shares) => shares.reduce((sums, share) => [...sums, sums[sums.length - 1] + share], [0]);

/**
 * Draw a pie chart with its labels.
 *
 * @param {GraphEngine} engine the graph
 * @param {number[]} shares slice sizes in percent
 * @param {string[]} labels slice labels (formatted strings)
 * @param {Function} names class names of a slice, called with its number
 * @param {boolean} labelled whether to write the labels
 */
export const drawPie = (engine, shares, labels, names, labelled = true) => {
    const geometry = pieGeometry(engine);
    const {cx, cy, r} = geometry;
    const sums = cumulative(shares);
    shares.forEach((share, i) => {
        if (share <= 0) {
            return;
        }
        const [x1, y1] = around(geometry, sums[i], r);
        const [x2, y2] = around(geometry, sums[i + 1], r);
        const d = share >= TOTAL - 1e-6
            ? `M${cx - r} ${cy}a${r} ${r} 0 1 1 ${2 * r} 0a${r} ${r} 0 1 1 ${-2 * r} 0Z`
            : `M${cx} ${cy}L${x1} ${y1}A${r} ${r} 0 ${share > TOTAL / 2 ? 1 : 0} 1 ${x2} ${y2}Z`;
        engine.element('path', {d, 'class': cls(names(i))}, engine.plotarea);
    });
    if (!labelled) {
        return;
    }
    shares.forEach((share, i) => {
        // Small slices are labelled outside the pie.
        const [x, y] = around(geometry, (sums[i] + sums[i + 1]) / 2, share < 8 ? r + 16 : r * 0.62);
        const [name, size] = [plainText(labels[i]), `${formatNumber(share)} %`];
        const text = engine.element('text', {x, y, 'text-anchor': 'middle', 'dominant-baseline': 'central',
            'class': cls('slice-label')}, engine.top, `${name} ${size}`);
        // In a small pie the labels of neighbouring slices would run into each other: use two lines.
        if (share >= 8 && text.getComputedTextLength() > r * 0.9) {
            text.textContent = '';
            engine.element('tspan', {x, dy: '-0.6em'}, text, `${name} `);
            engine.element('tspan', {x, dy: '1.2em'}, text, size);
        }
    });
};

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
            this.drag = {index: Number(hit.split(':')[1])};
            this.widget.select(hit);
        }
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
        const {cx, cy} = pieGeometry(this.engine);
        let angle = Math.atan2(pos.px - cx, cy - pos.py);
        if (angle < 0) {
            angle += 2 * Math.PI;
        }
        const step = {grid: 1, half: 0.5}[this.config.axis.snap] ?? 0;
        const raw = angle / (2 * Math.PI) * TOTAL;
        this.widget.draft = this.withBoundary(this.drag.index, step ? Math.round(raw / step) * step : raw);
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
