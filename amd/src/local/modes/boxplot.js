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
 * Dragging the five values of a box plot.
 *
 * @module     qtype_graphplot/local/modes/boxplot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Mode from 'qtype_graphplot/local/modes/base';
import {cls, formatNumber, plainText} from 'qtype_graphplot/graph_engine';

/** @type {number} Narrower plots have the box on the left, so that the labels fit beside it. */
const NARROW = 480;

/**
 * Where the box goes: at most 160 pixels wide, centred or on the left of a narrow plot.
 *
 * @param {GraphEngine} engine the graph
 * @returns {{left: number, right: number, centre: number, width: number}}
 */
export const boxGeometry = (engine) => {
    const width = Math.max(40, Math.min(160, engine.plot.width * 0.4));
    const centre = engine.plot.left + (engine.plot.width < NARROW ? width / 2 + 12 : engine.plot.width / 2);
    return {left: centre - width / 2, right: centre + width / 2, centre, width};
};

/**
 * Draw a box plot: whiskers from the minimum to Q1 and from Q3 to the maximum, the box and the median.
 *
 * @param {GraphEngine} engine the graph
 * @param {number[]} values minimum, Q1, median, Q3 and maximum
 * @param {string} names extra class names without prefix
 */
export const drawBoxPlot = (engine, values, names = '') => {
    const {left, width, centre} = boxGeometry(engine);
    const [min, q1, median, q3, max] = values.map((value) => engine.toY(engine.clamp('y', value)));
    const line = (x1, x2, y1, y2, kind) => engine.element('line', {x1, x2, y1, y2, 'class': cls(kind + names)}, engine.plotarea);
    line(centre, centre, min, q1, 'whisker');
    line(centre, centre, q3, max, 'whisker');
    line(centre - width / 4, centre + width / 4, min, min, 'whisker');
    line(centre - width / 4, centre + width / 4, max, max, 'whisker');
    const box = {x: left, width, y: Math.min(q1, q3), height: Math.max(1, Math.abs(q1 - q3)), 'class': cls('box' + names)};
    engine.element('rect', box, engine.plotarea);
    line(left, left + width, median, median, 'whisker box-median');
};

/**
 * Box plot mode. The answer holds the five values in ascending order; handle keys are b:index.
 */
export default class BoxPlotMode extends Mode {
    /** @inheritdoc */
    hint() {
        return 'hintboxplot';
    }

    /**
     * No labels under the chart: the values are labelled next to the box.
     *
     * @returns {string[]}
     */
    barlabels() {
        return [];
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
     * Lowest and highest value a handle can take without passing its neighbours.
     *
     * @param {number[]} values the five values
     * @param {number} index value number
     * @returns {number[]}
     */
    limits(values, index) {
        const {ymin, ymax} = this.config.axis;
        return [index > 0 ? values[index - 1] : ymin, index < values.length - 1 ? values[index + 1] : ymax];
    }

    /**
     * Draw the answer.
     *
     * @param {Object} state the answer
     */
    paint(state) {
        const {engine} = this;
        const {readonly} = this.config;
        const {left, right, width, centre} = boxGeometry(engine);
        drawBoxPlot(engine, state.bars);
        state.bars.forEach((value, i) => {
            const key = `b:${i}`;
            const y = engine.toY(engine.clamp('y', value));
            // The whisker ends are shorter than the box.
            const [x1, x2] = i === 0 || i === 4 ? [centre - width / 4, centre + width / 4] : [left, right];
            const [low, high] = this.limits(state.bars, i);
            const selected = this.widget.selected === key ? ' selected' : '';
            const label = plainText(this.config.bars.labels[i]);
            engine.handle(key, 'rect', {
                x: x1,
                width: x2 - x1,
                y: y - 4,
                height: 8,
                'class': cls('box-handle' + this.statusClass('bar', i) + selected),
                tabindex: readonly ? null : 0,
                role: readonly ? null : 'slider',
                'aria-orientation': readonly ? null : 'vertical',
                'aria-label': readonly ? null : label,
                'aria-valuemin': readonly ? null : low,
                'aria-valuemax': readonly ? null : high,
                'aria-valuenow': readonly ? null : value,
                'aria-valuetext': readonly ? null : formatNumber(value),
            }, centre, y);
            const text = engine.element('text', {x: right + 8, y, 'dominant-baseline': 'central', 'class': cls('bar-label')},
                engine.top, `${label}: ${formatNumber(value)}`);
            // A long name would be cut off at the edge: the value alone still fits.
            if (right + 8 + text.getComputedTextLength() > engine.plot.right + 16) {
                text.textContent = formatNumber(value);
            }
        });
    }

    /**
     * Pointer pressed: take the value nearest to the pointer.
     *
     * @param {Object} pos pointer position
     */
    down(pos) {
        const distances = this.widget.state.bars.map((value) => Math.abs(this.engine.toY(value) - pos.py));
        const index = distances.indexOf(Math.min(...distances));
        this.drag = {index};
        this.widget.select(`b:${index}`);
        this.move(pos);
    }

    /**
     * Pointer moved while pressed.
     *
     * @param {Object} pos pointer position
     */
    move(pos) {
        if (this.drag) {
            this.widget.draft = this.withValue(this.drag.index, pos.sy);
            this.engine.refresh();
        }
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
     * Change a value with the arrow keys.
     *
     * @param {string} key handle key
     * @param {number} dx horizontal direction
     * @param {number} dy vertical direction
     * @param {boolean} fine small steps
     */
    nudge(key, dx, dy, fine) {
        const index = Number(key.split(':')[1]);
        const value = this.engine.step('y', this.widget.state.bars[index], dy || dx, fine);
        this.widget.commit(this.withValue(index, value), 'nudge:' + key);
    }

    /**
     * Move a value as far down or up as its neighbours allow.
     *
     * @param {string} key handle key
     * @param {boolean} top whether to go up
     */
    extreme(key, top) {
        const index = Number(key.split(':')[1]);
        this.widget.commit(this.withValue(index, this.limits(this.widget.state.bars, index)[top ? 1 : 0]));
    }

    /** @inheritdoc */
    tooltip(pos) {
        return formatNumber(pos.sy);
    }

    /**
     * The answer with one value changed, kept between its neighbours.
     *
     * @param {number} index value number
     * @param {number} value the new value
     * @returns {Object}
     */
    withValue(index, value) {
        const values = this.widget.state.bars;
        const [low, high] = this.limits(values, index);
        return {bars: values.map((old, i) => (i === index ? Math.min(high, Math.max(low, value)) : old))};
    }

    /**
     * Accessible table of the answer.
     *
     * @returns {Array<Object>}
     */
    tables() {
        return [{
            key: 'boxplot',
            caption: '',
            columns: [this.str('value')],
            rows: this.widget.state.bars.map((value, i) => ({
                name: this.rowName(plainText(this.config.bars.labels[i]), 'bar', i),
                cells: [{axis: 'y', value, set: (entered) => this.widget.commit(this.withValue(i, entered))}],
            })),
        }];
    }
}
