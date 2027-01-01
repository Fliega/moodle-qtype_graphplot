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
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Mode from 'qtype_graphplot/local/modes/base';
import {boxGeometry, drawBoxPlot} from 'qtype_graphplot/local/charts';
import {cls, formatNumber, plainText} from 'qtype_graphplot/graph_engine';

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
     * Pointer pressed: take the value nearest to the pointer. Values can lie on top of each other; then the direction of the
     * movement tells which one is meant, because the others are in its way.
     *
     * @param {Object} pos pointer position
     */
    down(pos) {
        const distances = this.widget.state.bars.map((value) => Math.abs(this.engine.toY(value) - pos.py));
        const first = distances.indexOf(Math.min(...distances));
        const value = this.widget.state.bars[first];
        this.drag = {first, last: this.widget.state.bars.lastIndexOf(value), value};
        this.widget.select(`b:${first}`);
        this.move(pos);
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
        const {first, last, value} = this.drag;
        if (first !== last && pos.sy !== value) {
            const index = pos.sy > value ? last : first;
            this.drag = {first: index, last: index, value};
            this.widget.select(`b:${index}`);
        }
        this.widget.draft = this.withValue(this.drag.first, pos.sy);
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
