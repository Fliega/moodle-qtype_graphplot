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
 * Placing points and vectors.
 *
 * @module     qtype_graphplot/local/modes/points
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Mode from 'qtype_graphplot/local/modes/base';
import {formatNumber} from 'qtype_graphplot/graph_engine';

/** @type {number} Distance in pixels at which the shaft of a vector can be grabbed. */
const REACH = 7;

/**
 * Points and vectors mode. Handle keys are p:index and v:index:end, end 0 being the tail.
 */
export default class PointsMode extends Mode {
    /** @inheritdoc */
    tools() {
        return {points: ['point'], vectors: ['vector'], both: ['point', 'vector']}[this.config.pointtools];
    }

    /**
     * Draw the answer.
     *
     * @param {Object} state the answer
     */
    paint(state) {
        const {engine} = this;
        state.vectors.forEach((v, i) => {
            const status = this.statusClass('vector', i);
            const selected = this.widget.selected?.startsWith(`v:${i}:`) ? ' selected-line' : '';
            engine.arrow(v, 'vector' + status + selected, 'arrowhead' + status);
        });
        this.paintPending();
        state.vectors.forEach((v, i) => {
            if (!this.config.readonly) {
                [0, 1].forEach((end) => {
                    const [x, y] = v.slice(end * 2, end * 2 + 2);
                    const label = this.str(end ? 'handlevectorend' : 'handlevectorstart',
                        {number: i + 1, x: formatNumber(x), y: formatNumber(y)});
                    this.pointHandle(`v:${i}:${end}`, [x, y], {label, r: 6, names: end ? 'handle handle-head' : 'handle'});
                });
            }
        });
        state.points.forEach(([x, y], i) => {
            const label = this.str('handlepoint', {number: i + 1, x: formatNumber(x), y: formatNumber(y)});
            this.pointHandle(`p:${i}`, [x, y], {label, names: 'point' + this.statusClass('point', i)});
        });
    }

    /**
     * The vector whose shaft is under the pointer.
     *
     * @param {Object} pos pointer position
     * @returns {number} index, or -1
     */
    vectorAt(pos) {
        return this.widget.state.vectors.findIndex((v) => {
            const [ax, ay] = [this.engine.toX(v[0]), this.engine.toY(v[1])];
            const [dx, dy] = [this.engine.toX(v[2]) - ax, this.engine.toY(v[3]) - ay];
            const t = Math.max(0, Math.min(1, ((pos.px - ax) * dx + (pos.py - ay) * dy) / (dx * dx + dy * dy || 1)));
            return Math.hypot(ax + t * dx - pos.px, ay + t * dy - pos.py) <= REACH;
        });
    }

    /**
     * Pointer pressed.
     *
     * @param {Object} pos pointer position
     * @param {string|null} hit key of the handle under the pointer
     */
    down(pos, hit) {
        const {widget} = this;
        const drawing = widget.tool === 'vector';
        // Several vectors often share a start, so only a selected start or a head can be grabbed while drawing.
        const reuse = drawing && hit && widget.selected !== hit && !/^v:\d+:1$/.test(hit)
            && widget.state.vectors.length < this.config.maxelements;
        if (this.pending || reuse) {
            this.startSegment(pos);
            this.drag.origin = hit;
            return;
        }
        if (hit) {
            widget.select(hit);
            this.drag = {kind: 'handle', key: hit};
            return;
        }
        const shaft = this.vectorAt(pos);
        if (shaft >= 0) {
            widget.select(`v:${shaft}:1`);
            this.drag = {kind: 'shaft', index: shaft, from: pos, vector: widget.state.vectors[shaft]};
        } else if (drawing) {
            if (this.hasRoom(widget.state.vectors.length, this.config.maxelements)) {
                this.startSegment(pos);
            }
        } else if (this.hasRoom(widget.state.points.length, this.config.maxelements)) {
            // The new point follows the pointer until it is released.
            widget.draft = this.withPoint(pos.sx, pos.sy);
            this.drag = {kind: 'handle', key: `p:${widget.state.points.length}`};
            widget.selected = this.drag.key;
            this.engine.refresh();
        }
    }

    /**
     * Pointer moved while pressed.
     *
     * @param {Object} pos pointer position
     */
    move(pos) {
        const {widget} = this;
        if (this.drag?.kind === 'segment') {
            this.hover(pos);
        } else if (this.drag?.kind === 'handle') {
            widget.draft = this.moved(widget.draft ?? widget.state, this.drag.key, pos.sx, pos.sy);
            this.engine.refresh();
        } else if (this.drag?.kind === 'shaft') {
            widget.draft = this.shifted(this.drag, pos);
            this.engine.refresh();
        }
    }

    /**
     * Pointer released.
     *
     * @param {Object} pos pointer position
     */
    up(pos) {
        const {drag, widget} = this;
        this.drag = null;
        if (drag?.kind === 'segment') {
            const end = [pos.sx, pos.sy];
            if (drag.origin && this.pending[0] === end[0] && this.pending[1] === end[1]) {
                // A click on an existing element selects it instead of starting a vector there.
                this.cancel();
                widget.select(drag.origin);
                return;
            }
            this.finishSegment(end, (v) => this.addVector(v));
        } else if (widget.draft) {
            widget.commit(widget.draft);
            widget.select(widget.selected);
        }
    }

    /**
     * Place an element with the keyboard.
     *
     * @param {number} x x coordinate
     * @param {number} y y coordinate
     */
    place(x, y) {
        const {state, tool} = this.widget;
        if (tool === 'vector') {
            if (this.pending || this.hasRoom(state.vectors.length, this.config.maxelements)) {
                this.placeEnd(x, y, (v) => this.addVector(v));
            }
        } else if (this.hasRoom(state.points.length, this.config.maxelements)) {
            this.widget.commit(this.withPoint(x, y));
            this.widget.announce('announceplaced', {x, y});
        }
    }

    /**
     * Move a handle with the arrow keys.
     *
     * @param {string} key handle key
     * @param {number} dx horizontal direction
     * @param {number} dy vertical direction
     * @param {boolean} fine small steps
     */
    nudge(key, dx, dy, fine) {
        const {state} = this.widget;
        const [x, y] = this.locate(state, key);
        const [nx, ny] = [this.engine.step('x', x, dx, fine), this.engine.step('y', y, dy, fine)];
        this.widget.commit(this.moved(state, key, nx, ny), 'nudge:' + key);
        this.widget.announceText(this.pair(...this.locate(this.widget.state, key)));
    }

    /**
     * Coordinates of a handle.
     *
     * @param {Object} state the answer
     * @param {string} key handle key
     * @returns {number[]}
     */
    locate(state, key) {
        const [type, index, end] = key.split(':');
        return type === 'p' ? state.points[index] : state.vectors[index].slice(end * 2, end * 2 + 2);
    }

    /**
     * The answer with one handle moved. A vector never shrinks to a point.
     *
     * @param {Object} state the answer
     * @param {string} key handle key
     * @param {number} x x coordinate
     * @param {number} y y coordinate
     * @returns {Object}
     */
    moved(state, key, x, y) {
        const [type, index, end] = key.split(':').map((part, i) => (i ? Number(part) : part));
        if (type === 'p') {
            return {...state, points: state.points.map((p, i) => (i === index ? [x, y] : p))};
        }
        const vectors = state.vectors.map((v, i) => {
            if (i !== index) {
                return v;
            }
            const next = end ? [v[0], v[1], x, y] : [x, y, v[2], v[3]];
            return next[0] === next[2] && next[1] === next[3] ? v : next;
        });
        return {...state, vectors};
    }

    /**
     * The answer with a whole vector moved.
     *
     * @param {Object} drag what is being dragged
     * @param {number} drag.index vector number
     * @param {Object} drag.from pointer position at the start
     * @param {number[]} drag.vector the vector at the start
     * @param {Object} pos pointer position
     * @returns {Object}
     */
    shifted({index, from, vector}, pos) {
        const {engine} = this;
        const x = engine.snap('x', vector[0] + pos.x - from.x);
        const y = engine.snap('y', vector[1] + pos.y - from.y);
        const next = [x, y, vector[2] + x - vector[0], vector[3] + y - vector[1]].map((value) => Number(value.toFixed(6)));
        const {state, draft} = this.widget;
        // Stop at the edge instead of bending the vector.
        if (engine.clamp('x', next[2]) !== next[2] || engine.clamp('y', next[3]) !== next[3]) {
            return draft ?? state;
        }
        return {...state, vectors: state.vectors.map((v, i) => (i === index ? next : v))};
    }

    /**
     * The answer with another point.
     *
     * @param {number} x x coordinate
     * @param {number} y y coordinate
     * @returns {Object}
     */
    withPoint(x, y) {
        const {state} = this.widget;
        return {...state, points: [...state.points, [x, y]]};
    }

    /**
     * Add a vector.
     *
     * @param {number[]} vector [x1, y1, x2, y2]
     */
    addVector(vector) {
        const {state} = this.widget;
        this.widget.commit({...state, vectors: [...state.vectors, vector]});
        this.widget.announce('announceplaced', {x: vector[2], y: vector[3]});
    }

    /**
     * Delete the element of a handle.
     *
     * @param {string} key handle key
     */
    remove(key) {
        const {state} = this.widget;
        const [type, index] = key.split(':');
        const without = (list) => list.filter((item, i) => i !== Number(index));
        this.widget.commit(type === 'p'
            ? {...state, points: without(state.points)}
            : {...state, vectors: without(state.vectors)});
    }

    /**
     * Accessible tables of the answer.
     *
     * @returns {Array<Object>}
     */
    tables() {
        const {state} = this.widget;
        const {str, engine} = this;
        const set = (key, x, y) => this.widget.commit(this.moved(this.widget.state, key, x, y));
        const tables = [];
        const tools = this.tools();
        if (tools.includes('point')) {
            tables.push({
                key: 'points',
                caption: str('points'),
                columns: [str('xvalue'), str('yvalue')],
                rows: state.points.map(([x, y], i) => ({
                    name: this.rowName(str('pointno', {number: i + 1}), 'point', i),
                    cells: [
                        {axis: 'x', value: x, set: (value) => set(`p:${i}`, value, this.widget.state.points[i][1])},
                        {axis: 'y', value: y, set: (value) => set(`p:${i}`, this.widget.state.points[i][0], value)},
                    ],
                    remove: () => this.remove(`p:${i}`),
                })),
                add: {label: str('addpoint'), run: () => this.ifRoom(state.points.length, () => this.widget.commit(
                    this.withPoint(engine.snap('x', engine.valueAt('x', 0.5)), engine.snap('y', engine.valueAt('y', 0.5)))))},
            });
        }
        if (tools.includes('vector')) {
            tables.push({
                key: 'vectors',
                caption: str('vectors'),
                columns: [str('startx'), str('starty'), str('endx'), str('endy')],
                rows: state.vectors.map((v, i) => ({
                    name: this.rowName(str('vectorno', {number: i + 1}), 'vector', i),
                    cells: v.map((value, c) => ({
                        axis: c % 2 ? 'y' : 'x',
                        value,
                        set: (entered) => {
                            const next = this.widget.state.vectors[i].map((old, k) => (k === c ? entered : old));
                            set(`v:${i}:${c < 2 ? 0 : 1}`, ...(c < 2 ? next.slice(0, 2) : next.slice(2)));
                        },
                    })),
                    remove: () => this.remove(`v:${i}:0`),
                })),
                add: {label: str('addvector'), run: () => this.ifRoom(state.vectors.length, () => {
                    const [x, y] = [engine.snap('x', engine.valueAt('x', 0.5)), engine.snap('y', engine.valueAt('y', 0.5))];
                    this.addVector([x, y, engine.step('x', x, 1, false), y]);
                })},
            });
        }
        return tables;
    }

    /**
     * Run an action when there is room for another element.
     *
     * @param {number} count current number of elements
     * @param {Function} action the action
     * @returns {boolean} whether it ran
     */
    ifRoom(count, action) {
        if (!this.hasRoom(count, this.config.maxelements)) {
            return false;
        }
        action();
        return true;
    }
}
