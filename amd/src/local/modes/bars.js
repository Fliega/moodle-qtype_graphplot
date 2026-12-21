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
 * Dragging bars to a height.
 *
 * @module     qtype_graphplot/local/modes/bars
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Mode from 'qtype_graphplot/local/modes/base';
import {cls, formatNumber, plainText} from 'qtype_graphplot/graph_engine';

/**
 * Bars mode. Handle keys are b:index.
 */
export default class BarsMode extends Mode {
    /** @inheritdoc */
    hint() {
        return 'hintbars';
    }

    /**
     * Labels written under the chart, in place of the x-axis ticks.
     *
     * @returns {string[]}
     */
    barlabels() {
        return this.config.bars.labels;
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
     * Draw the answer.
     *
     * @param {Object} state the answer
     */
    paint(state) {
        const {engine} = this;
        const {readonly, axis} = this.config;
        const base = engine.toY(engine.baseline());
        state.bars.forEach((value, i) => {
            const key = `b:${i}`;
            const slot = engine.barSlot(i, state.bars.length);
            const y = engine.toY(engine.clamp('y', value));
            const height = Math.max(2, Math.abs(base - y));
            const selected = this.widget.selected === key ? ' selected' : '';
            const names = 'bar' + this.statusClass('bar', i) + selected;
            engine.handle(key, 'rect', {
                x: slot.x,
                width: slot.width,
                y: y > base ? base : base - height,
                height,
                'class': cls(names),
                tabindex: readonly ? null : 0,
                role: readonly ? null : 'slider',
                'aria-orientation': readonly ? null : 'vertical',
                'aria-label': readonly ? null : plainText(this.config.bars.labels[i]),
                'aria-valuemin': readonly ? null : axis.ymin,
                'aria-valuemax': readonly ? null : axis.ymax,
                'aria-valuenow': readonly ? null : value,
                'aria-valuetext': readonly ? null : formatNumber(value),
            }, slot.x + slot.width / 2, y);
            engine.element('text', {x: slot.x + slot.width / 2, y: y > base ? y + 14 : Math.max(engine.plot.top + 12, y - 6),
                'text-anchor': 'middle', 'class': cls('bar-label')}, engine.top, formatNumber(value));
        });
    }

    /**
     * Pointer pressed anywhere in the column of a bar.
     *
     * @param {Object} pos pointer position
     */
    down(pos) {
        const count = this.widget.state.bars.length;
        const index = Math.min(count - 1, Math.floor((pos.px - this.engine.plot.left) / this.engine.plot.width * count));
        if (index < 0) {
            return;
        }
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
            this.widget.draft = this.withBar(this.drag.index, pos.sy);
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
     * Change a bar with the arrow keys. The slider role announces the new value.
     *
     * @param {string} key handle key
     * @param {number} dx horizontal direction
     * @param {number} dy vertical direction
     * @param {boolean} fine small steps
     */
    nudge(key, dx, dy, fine) {
        const index = Number(key.split(':')[1]);
        const value = this.engine.step('y', this.widget.state.bars[index], dy || dx, fine);
        this.widget.commit(this.withBar(index, value), 'nudge:' + key);
    }

    /**
     * Move a bar to the bottom or the top of the graph.
     *
     * @param {string} key handle key
     * @param {boolean} top whether to go to the top
     */
    extreme(key, top) {
        this.widget.commit(this.withBar(Number(key.split(':')[1]), this.config.axis[top ? 'ymax' : 'ymin']));
    }

    /** @inheritdoc */
    tooltip(pos) {
        return formatNumber(pos.sy);
    }

    /**
     * The answer with one bar changed.
     *
     * @param {number} index bar number
     * @param {number} value new height
     * @returns {Object}
     */
    withBar(index, value) {
        return {bars: this.widget.state.bars.map((old, i) => (i === index ? value : old))};
    }

    /**
     * Accessible table of the answer.
     *
     * @returns {Array<Object>}
     */
    tables() {
        return [{
            key: 'bars',
            caption: '',
            columns: [this.str('height')],
            rows: this.widget.state.bars.map((value, i) => ({
                name: this.rowName(plainText(this.config.bars.labels[i]), 'bar', i),
                cells: [{axis: 'y', value, set: (entered) => this.widget.commit(this.withBar(i, entered))}],
            })),
        }];
    }
}
