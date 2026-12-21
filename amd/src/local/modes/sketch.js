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
 * Freehand and straight-line sketching of functions.
 *
 * Every stroke is kept as a function of x, and strokes never overlap: a new
 * stroke replaces whatever was drawn over the same range before.
 *
 * @module     qtype_graphplot/local/modes/sketch
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Mode from 'qtype_graphplot/local/modes/base';
import Definitions from 'qtype_graphplot/local/definitions';
import {cls, formatNumber, formatPair} from 'qtype_graphplot/graph_engine';
import {cutStrokes, smoothStroke} from 'qtype_graphplot/local/geometry';

/** @type {number} Most strokes, as on the server. */
const MAX_STROKES = 20;

/** @type {number} Most points kept per stroke, so that a full answer stays below the size limit. */
const MAX_POINTS = 120;

/** @type {number} Strokes with at most this many points show handles and can be typed. */
const MAX_EDITABLE = 12;

/**
 * Sketch mode. Handle keys are k:stroke:point.
 */
export default class SketchMode extends Mode {
    /**
     * Constructor.
     *
     * @param {Widget} widget the widget
     */
    constructor(widget) {
        super(widget);
        /** @type {number[]|null} Last point of the line being extended. */
        this.active = null;
    }

    /** @inheritdoc */
    tools() {
        return ['freehand', 'line', 'erase'];
    }

    /** @inheritdoc */
    cancel() {
        const active = super.cancel() || this.active !== null;
        this.active = null;
        return active;
    }

    /**
     * Draw the answer.
     *
     * @param {Object} state the answer
     */
    paint(state) {
        const {engine, drag, widget} = this;
        const status = this.statusClass('curve', 0);
        state.strokes.forEach((stroke) => engine.line(stroke, 'stroke' + status));
        if (drag?.columns) {
            engine.line(this.drawn(drag.columns).map(([px, py]) => [engine.fromX(px), engine.fromY(py)]), 'stroke');
        }
        if (widget.tool === 'erase' && this.pending) {
            const {top, height} = engine.plot;
            const [from, to] = [this.pending[0], this.preview[0]].map((x) => engine.toX(x)).sort((a, b) => a - b);
            engine.element('rect', {x: from, y: top, width: to - from, height, 'class': cls('erase')}, engine.plotarea);
        } else if (this.pending) {
            engine.dot(...this.pending, 5, 'pending-point');
        }
        if (this.config.readonly) {
            return;
        }
        state.strokes.forEach((stroke, i) => {
            if (stroke.length <= MAX_EDITABLE) {
                stroke.forEach((point, k) => {
                    const [x, y] = point.map(formatNumber);
                    const label = this.str('handlevertex', {number: i + 1, point: k + 1, x, y});
                    this.pointHandle(`k:${i}:${k}`, point, {label, r: 5});
                });
            }
        });
    }

    /**
     * Points of the stroke being drawn, sorted by pixel column.
     *
     * @param {Map<number, number>} columns pixel row for each column
     * @returns {number[][]}
     */
    drawn(columns) {
        return [...columns].sort((a, b) => a[0] - b[0]);
    }

    /**
     * Pointer pressed.
     *
     * @param {Object} pos pointer position
     * @param {string|null} hit key of the handle under the pointer
     */
    down(pos, hit) {
        const {tool} = this.widget;
        if (tool === 'erase') {
            this.startSegment(pos);
            this.pending = [pos.x, pos.y];
            this.preview = [pos.x, pos.y];
        } else if (tool === 'freehand') {
            const column = Math.round(pos.px);
            this.drag = {columns: new Map([[column, pos.py]]), last: [column, pos.py]};
        } else if (hit) {
            this.widget.select(hit);
            this.drag = {key: hit};
        } else {
            this.place(pos.sx, pos.sy);
        }
    }

    /**
     * Pointer moved while pressed.
     *
     * @param {Object} pos pointer position
     */
    move(pos) {
        const {drag} = this;
        if (!drag) {
            return;
        }
        if (drag.columns) {
            this.extend(drag, Math.round(pos.px), pos.py);
        } else if (drag.key) {
            this.widget.draft = this.moved(drag.key, pos.sx, pos.sy);
        } else {
            this.preview = [pos.x, pos.y];
        }
        this.engine.refresh();
    }

    /**
     * Nothing follows the pointer between clicks.
     */
    hover() {
        return;
    }

    /**
     * Fill the pixel columns between the last pointer position and the new one.
     *
     * Drawing back over the same columns replaces them, so the stroke stays a function.
     *
     * @param {Object} drag the stroke being drawn
     * @param {number} column new pixel column
     * @param {number} row new pixel row
     */
    extend(drag, column, row) {
        const [from, start] = drag.last;
        const count = Math.abs(column - from);
        for (let i = 1; i <= count; i++) {
            drag.columns.set(from + Math.sign(column - from) * i, start + (row - start) * i / count);
        }
        drag.columns.set(column, row);
        drag.last = [column, row];
    }

    /**
     * Pointer released.
     *
     * @param {Object} pos pointer position
     */
    up(pos) {
        const {drag, widget, engine} = this;
        this.drag = null;
        if (drag?.columns) {
            const points = smoothStroke(this.drawn(drag.columns), MAX_POINTS)
                .map(([px, py]) => [engine.tidy('x', engine.fromX(px)), engine.tidy('y', engine.fromY(py))]);
            // A click without movement is not a stroke.
            if (drag.columns.size < 4 || !this.commitStroke(points)) {
                engine.refresh();
            }
        } else if (drag?.key) {
            if (widget.draft) {
                const index = Number(drag.key.split(':')[1]);
                this.commitStroke(widget.draft.strokes[index], index);
            }
        } else if (drag) {
            this.erase(this.pending[0], pos.x);
        }
    }

    /**
     * Place a line point or an end of the erased range.
     *
     * @param {number} x x coordinate
     * @param {number} y y coordinate
     */
    place(x, y) {
        const {widget} = this;
        if (widget.tool === 'erase') {
            if (this.pending) {
                this.erase(this.pending[0], x);
            } else {
                this.pending = [x, y];
                this.preview = [x, y];
                widget.announce('announcestarted', {x, y});
                this.engine.refresh();
            }
            return;
        }
        const index = this.activeStroke();
        const existing = index < 0 ? [this.pending].filter(Boolean) : widget.state.strokes[index];
        const points = [...existing.filter((p) => p[0] !== x), [x, y]].sort((a, b) => a[0] - b[0]);
        if (points.length < 2) {
            this.pending = [x, y];
            this.preview = [x, y];
            widget.announce('announcestarted', {x, y});
            this.engine.refresh();
        } else if (this.hasRoom(points.length - 1, MAX_EDITABLE) && this.commitStroke(points, index)) {
            this.pending = null;
            this.active = [x, y];
            widget.announce('announceplaced', {x, y});
        }
    }

    /**
     * Number of the line that new points are added to.
     *
     * @returns {number} -1 when the next point starts a new line
     */
    activeStroke() {
        if (this.active === null) {
            return -1;
        }
        const [x, y] = this.active;
        return this.widget.state.strokes.findIndex((stroke) =>
            stroke.length <= MAX_EDITABLE && stroke.some((p) => p[0] === x && p[1] === y));
    }

    /**
     * Store a stroke and remove what it covers.
     *
     * @param {number[][]} points points sorted by x
     * @param {number} index stroke to replace, or -1 to add one
     * @returns {boolean} whether it was stored
     */
    commitStroke(points, index = -1) {
        const {strokes} = this.widget.state;
        const [from, to] = [points[0][0], points[points.length - 1][0]];
        const cut = (list) => this.clean(cutStrokes(list, from, to));
        const next = index < 0
            ? [...cut(strokes), points]
            : [...cut(strokes.slice(0, index)), points, ...cut(strokes.slice(index + 1))];
        if (!this.hasRoom(next.length - 1, MAX_STROKES)) {
            this.widget.draft = null;
            return false;
        }
        this.widget.commit({strokes: next});
        return true;
    }

    /**
     * Round the points of cut strokes and drop pieces that are too short to see.
     *
     * @param {number[][][]} strokes the strokes
     * @returns {number[][][]}
     */
    clean(strokes) {
        const {engine} = this;
        return strokes.map((stroke) => stroke.map(([x, y]) => [engine.tidy('x', x), engine.tidy('y', y)]))
            .filter((stroke) => engine.toX(stroke[stroke.length - 1][0]) - engine.toX(stroke[0][0]) > 2);
    }

    /**
     * Remove everything between two x values.
     *
     * @param {number} a one end
     * @param {number} b other end
     */
    erase(a, b) {
        this.cancel();
        const next = this.clean(cutStrokes(this.widget.state.strokes, Math.min(a, b), Math.max(a, b)));
        if (a !== b && this.hasRoom(next.length - 1, MAX_STROKES)
                && JSON.stringify(next) !== JSON.stringify(this.widget.state.strokes)) {
            this.widget.commit({strokes: next});
            this.widget.announce('announceremoved');
        } else {
            this.engine.refresh();
        }
    }

    /**
     * Move a line point with the arrow keys.
     *
     * @param {string} key handle key
     * @param {number} dx horizontal direction
     * @param {number} dy vertical direction
     * @param {boolean} fine small steps
     */
    nudge(key, dx, dy, fine) {
        const [, index, point] = key.split(':').map(Number);
        const {strokes} = this.widget.state;
        const [x, y] = strokes[index][point];
        const next = this.moved(key, this.engine.step('x', x, dx, fine), this.engine.step('y', y, dy, fine));
        this.widget.commit(next, 'nudge:' + key);
        this.widget.announceText(this.pair(...this.widget.state.strokes[index][point]));
    }

    /**
     * The answer with one line point moved between its neighbours and the neighbouring strokes.
     *
     * @param {string} key handle key
     * @param {number} x x coordinate
     * @param {number} y y coordinate
     * @returns {Object}
     */
    moved(key, x, y) {
        const [, index, point] = key.split(':').map(Number);
        const {strokes} = this.widget.state;
        const stroke = strokes[index];
        const old = stroke[point][0];
        const taken = strokes.flat().map((p) => p[0]);
        // Other points of the drawing limit the movement, so strokes neither fold nor overlap.
        const crossed = taken.some((other) => (other > old && x >= other) || (other < old && x <= other));
        const next = [crossed ? old : x, y];
        return {strokes: strokes.map((s, i) => (i === index ? s.map((p, k) => (k === point ? next : p)) : s))};
    }

    /**
     * Delete a line point, or the whole line when only one point would be left.
     *
     * @param {string} key handle key
     */
    remove(key) {
        const [, index, point] = key.split(':').map(Number);
        const {strokes} = this.widget.state;
        const rest = strokes[index].filter((p, k) => k !== point);
        this.widget.commit({strokes: rest.length < 2
            ? strokes.filter((s, i) => i !== index)
            : strokes.map((s, i) => (i === index ? rest : s))});
    }

    /**
     * Extra toolbar buttons.
     *
     * @returns {Array<{key: string, label: string, run: Function}>}
     */
    actions() {
        return [{key: 'newline', label: this.str('newline'), tool: 'line', run: () => {
            this.cancel();
            this.engine.refresh();
        }}];
    }

    /**
     * Store points typed by the student.
     *
     * @param {number} index stroke number
     * @param {string} text the text
     * @returns {boolean} whether the text was valid
     */
    setPoints(index, text) {
        const {engine} = this;
        let points;
        try {
            points = new Definitions().points(text);
        } catch (error) {
            return false;
        }
        const sorted = points.map(([x, y]) => [engine.clamp('x', x), engine.clamp('y', y)]).sort((a, b) => a[0] - b[0]);
        const distinct = sorted.filter((p, i) => i === 0 || p[0] !== sorted[i - 1][0]);
        return distinct.length >= 2 && distinct.length <= MAX_EDITABLE && this.commitStroke(distinct, index);
    }

    /**
     * The widest range of x that no stroke covers.
     *
     * @returns {number[]|null} [from, to], or null when the sketch leaves no visible gap
     */
    widestGap() {
        const {engine} = this;
        const {xmin, xmax} = engine.axis;
        const ranges = this.widget.state.strokes.map((s) => [s[0][0], s[s.length - 1][0]]).sort((a, b) => a[0] - b[0]);
        const edges = [xmin, ...ranges.flat(), xmax];
        const gaps = edges.filter((x, i) => i % 2 === 0).map((from, i) => [from, edges[2 * i + 1]]);
        const width = ([from, to]) => engine.toX(to) - engine.toX(from);
        const best = gaps.reduce((a, b) => (width(b) > width(a) ? b : a));
        return width(best) > 4 ? best : null;
    }

    /**
     * Coordinates shown next to the pointer.
     *
     * @param {Object} pos pointer position
     * @returns {string}
     */
    tooltip(pos) {
        return this.widget.tool === 'line' ? super.tooltip(pos) : formatPair(pos.x, pos.y);
    }

    /**
     * Accessible table of the answer.
     *
     * @returns {Array<Object>}
     */
    tables() {
        const {str, engine, widget} = this;
        const {strokes} = widget.state;
        return [{
            key: 'strokes',
            caption: str('strokes'),
            columns: [str('strokepoints')],
            rows: strokes.map((stroke, i) => {
                const editable = stroke.length <= MAX_EDITABLE;
                const ends = [stroke[0], stroke[stroke.length - 1]].map((p) => formatPair(...p));
                return {
                    name: this.rowName(str('strokeno', {number: i + 1}), 'curve', 0),
                    cells: [editable
                        ? {text: true, value: stroke.map((p) => formatPair(...p)).join(' '), set: (text) => this.setPoints(i, text)}
                        : {fixed: true, value: str('strokepointsvalue', {number: stroke.length, x: ends[0], y: ends[1]})}],
                    remove: () => widget.commit({strokes: widget.state.strokes.filter((s, k) => k !== i)}),
                };
            }),
            add: {label: str('addstroke'), run: () => {
                const y = engine.snap('y', engine.valueAt('y', 0.5));
                const gap = this.widestGap();
                if (gap === null) {
                    widget.announce('announcenoroom', {}, true);
                    return false;
                }
                return this.hasRoom(strokes.length, MAX_STROKES) && this.commitStroke(gap.map((x) => [x, y]));
            }},
        }];
    }
}
