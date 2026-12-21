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
 * Common behaviour of the interaction modes.
 *
 * A mode knows how to draw one kind of answer and how pointer, keyboard and
 * table input change it. The widget owns the answer, its history and the page
 * elements around the graph.
 *
 * @module     qtype_graphplot/local/modes/base
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {cls, formatNumber, formatPair} from 'qtype_graphplot/graph_engine';

/**
 * Base class of the interaction modes.
 */
export default class Mode {
    /**
     * Constructor.
     *
     * @param {Widget} widget the widget that owns the answer
     */
    constructor(widget) {
        this.widget = widget;
        this.config = widget.config;
        this.str = widget.str;
        /** @type {Object|null} What the pointer is dragging. */
        this.drag = null;
        /** @type {number[]|null} First end of an element that needs two ends. */
        this.pending = null;
        /** @type {number[]|null} Where the second end would go. */
        this.preview = null;
    }

    /**
     * The graph.
     *
     * @returns {GraphEngine}
     */
    get engine() {
        return this.widget.engine;
    }

    /**
     * Drawing tools offered in the toolbar.
     *
     * @returns {string[]} tool names, the first one is active at the start
     */
    tools() {
        return [];
    }

    /**
     * Language string that tells the student what to do.
     *
     * @returns {string}
     */
    hint() {
        return 'hint' + this.widget.tool;
    }

    /**
     * Whether the graph itself takes the keyboard focus to place elements.
     *
     * @returns {boolean}
     */
    usesCursor() {
        return true;
    }

    /**
     * Whether dragging changes a selected element that can be deleted.
     *
     * @returns {boolean}
     */
    canDelete() {
        return true;
    }

    /**
     * Forget an unfinished element.
     *
     * @returns {boolean} whether there was one
     */
    cancel() {
        const active = this.pending !== null || this.drag !== null;
        this.pending = null;
        this.preview = null;
        this.drag = null;
        return active;
    }

    /**
     * Start an element with two ends, or continue one whose first end is placed.
     *
     * @param {Object} pos pointer position
     */
    startSegment(pos) {
        this.pending = this.pending ?? [pos.sx, pos.sy];
        this.preview = [pos.sx, pos.sy];
        this.drag = {kind: 'segment'};
    }

    /**
     * Follow the pointer with the second end.
     *
     * @param {Object} pos pointer position
     */
    hover(pos) {
        if (this.pending) {
            this.preview = [pos.sx, pos.sy];
            this.engine.refresh();
        }
    }

    /**
     * Finish the element when both ends differ, otherwise wait for a second click.
     *
     * @param {number[]} end the second end
     * @param {Function} create called with [x1, y1, x2, y2]
     */
    finishSegment(end, create) {
        const start = this.pending;
        if (start[0] === end[0] && start[1] === end[1]) {
            this.engine.refresh();
            return;
        }
        this.cancel();
        create([...start, ...end]);
    }

    /**
     * Place an end with the keyboard.
     *
     * @param {number} x x coordinate
     * @param {number} y y coordinate
     * @param {Function} create called with [x1, y1, x2, y2]
     */
    placeEnd(x, y, create) {
        if (this.pending) {
            this.finishSegment([x, y], create);
            return;
        }
        this.pending = [x, y];
        this.preview = [x, y];
        this.widget.announce('announcestarted', {x, y});
        this.engine.refresh();
    }

    /**
     * Draw the unfinished element.
     */
    paintPending() {
        if (this.pending) {
            this.engine.dot(...this.pending, 5, 'pending-point');
            this.engine.segment([this.pending, this.preview], 'pending');
        }
    }

    /**
     * Draw a round handle.
     *
     * @param {string} key handle key
     * @param {number[]} point [x, y]
     * @param {Object} options settings
     * @param {string} options.label accessible name
     * @param {string} [options.names] class names without prefix
     * @param {number} [options.r] radius
     */
    pointHandle(key, [x, y], {label, names = 'handle', r = 7}) {
        const px = this.engine.toX(x);
        const py = this.engine.toY(y);
        const selected = this.widget.selected === key ? ' selected' : '';
        const readonly = this.config.readonly;
        this.engine.handle(key, 'circle', {
            cx: px,
            cy: py,
            r,
            'class': cls(names + selected),
            tabindex: readonly ? null : 0,
            role: readonly ? null : 'button',
            'aria-label': readonly ? null : label,
        }, px, py);
    }

    /**
     * Whether another element can be added; tells the student when not.
     *
     * @param {number} count current number
     * @param {number} max largest number
     * @returns {boolean}
     */
    hasRoom(count, max) {
        if (count >= max) {
            this.widget.announce('announcelimit', {max}, true);
            return false;
        }
        return true;
    }

    /**
     * Coordinates shown next to the pointer.
     *
     * @param {Object} pos pointer position
     * @returns {string}
     */
    tooltip(pos) {
        return this.pair(pos.sx, pos.sy);
    }

    /**
     * Draw the model answer in the review, for modes where the answer key alone does not show it.
     * Modes that need this override it.
     */
    paintModel() {
        // Most modes show the answer key through the targets.
    }

    /**
     * Extra toolbar buttons.
     *
     * @returns {Array<{key: string, label: string, run: Function}>}
     */
    actions() {
        return [];
    }

    /**
     * Text of a position for announcements.
     *
     * @param {number} x x coordinate
     * @param {number} y y coordinate
     * @returns {string}
     */
    pair(x, y) {
        if (!this.engine.polar) {
            return formatPair(x, y);
        }
        const {r, theta} = this.engine.toPolar(x, y);
        return formatPair(x, y) + ', ' + this.str('polarposition', {x: formatNumber(r), y: formatNumber(theta)});
    }

    /**
     * Class name for the review status of an element.
     *
     * @param {string} kind element kind
     * @param {number} index element number
     * @returns {string}
     */
    statusClass(kind, index) {
        const status = this.widget.status(kind, index);
        return status ? ' is-' + status : '';
    }

    /**
     * Name of a table row, with its review status.
     *
     * @param {string} name name of the row
     * @param {string} kind element kind
     * @param {number} index element number
     * @returns {string}
     */
    rowName(name, kind, index) {
        const status = this.widget.status(kind, index);
        return status ? `${name} (${this.str('status' + status)})` : name;
    }
}
