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
 * Placing points, vectors, segments and rays.
 *
 * @module     qtype_graphplot/local/modes/points
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Mode from 'qtype_graphplot/local/modes/base';
import {formatNumber} from 'qtype_graphplot/graph_engine';

/** @type {number} Distance in pixels at which the shaft of a line can be grabbed. */
const REACH = 7;

/**
 * Elements with two ends: the state key, handle letter and strings of each kind.
 *
 * @type {Object<string, Object>}
 */
const LINES = {
    vector: {key: 'vectors', letter: 'v', handles: ['handlevectorstart', 'handlevectorend'], row: 'vectorno',
        columns: ['startx', 'starty', 'endx', 'endy'], add: 'addvector'},
    segment: {key: 'segments', letter: 's', handles: ['handlesegment', 'handlesegment'], row: 'segmentno',
        columns: ['startx', 'starty', 'endx', 'endy'], add: 'addsegment'},
    ray: {key: 'rays', letter: 'r', handles: ['handleray', 'handleraythrough'], row: 'rayno',
        columns: ['startx', 'starty', 'throughx', 'throughy'], add: 'addray'},
};

/** @type {Object<string, string>} Kind of each handle letter. */
const KINDS = {p: 'point', v: 'vector', s: 'segment', r: 'ray'};

/**
 * Points, vectors, segments and rays. Handle keys are p:index and letter:index:end
 * (v, s or r), end 0 being the start.
 */
export default class PointsMode extends Mode {
    /** @inheritdoc */
    tools() {
        return this.config.pointtools;
    }

    /**
     * State key of the list that holds a kind of element.
     *
     * @param {string} kind point, vector, segment or ray
     * @returns {string}
     */
    listKey(kind) {
        return kind === 'point' ? 'points' : LINES[kind].key;
    }

    /**
     * Draw the answer.
     *
     * @param {Object} state the answer
     */
    paint(state) {
        const {engine} = this;
        Object.entries(LINES).forEach(([kind, {key, letter}]) => {
            (state[key] ?? []).forEach((v, i) => {
                const status = this.statusClass(kind, i);
                const selected = this.widget.selected?.startsWith(`${letter}:${i}:`) ? ' selected-line' : '';
                if (kind === 'vector') {
                    engine.arrow(v, 'vector' + status + selected, 'arrowhead' + status);
                } else if (kind === 'ray') {
                    engine.ray(v, 'vector' + status + selected);
                } else {
                    engine.segment([v.slice(0, 2), v.slice(2)], 'vector' + status + selected);
                }
            });
        });
        this.paintPending();
        Object.entries(LINES).forEach(([kind, {key, letter, handles}]) => {
            (state[key] ?? []).forEach((v, i) => {
                [0, 1].forEach((end) => {
                    const [x, y] = v.slice(end * 2, end * 2 + 2);
                    const label = this.str(handles[end], {number: i + 1, end: end + 1, x: formatNumber(x), y: formatNumber(y)});
                    // Segment ends and ray starts are drawn as points, so the element is visible when read only.
                    const shown = !this.config.readonly || kind !== 'vector';
                    if (shown) {
                        const names = (end && kind !== 'segment' ? 'handle handle-head' : 'handle') + this.statusClass(kind, i);
                        this.pointHandle(`${letter}:${i}:${end}`, [x, y], {label, r: 6, names});
                    }
                });
            });
        });
        state.points.forEach(([x, y], i) => {
            const label = this.str('handlepoint', {number: i + 1, x: formatNumber(x), y: formatNumber(y)});
            this.pointHandle(`p:${i}`, [x, y], {label, names: 'point' + this.statusClass('point', i)});
        });
    }

    /**
     * The two-ended element whose shaft is under the pointer.
     *
     * @param {Object} pos pointer position
     * @returns {{kind: string, index: number}|null}
     */
    lineAt(pos) {
        for (const [kind, {key}] of Object.entries(LINES)) {
            const index = (this.widget.state[key] ?? []).findIndex((v) => {
                const [ax, ay] = [this.engine.toX(v[0]), this.engine.toY(v[1])];
                const [dx, dy] = [this.engine.toX(v[2]) - ax, this.engine.toY(v[3]) - ay];
                const t = Math.max(0, Math.min(1, ((pos.px - ax) * dx + (pos.py - ay) * dy) / (dx * dx + dy * dy || 1)));
                return Math.hypot(ax + t * dx - pos.px, ay + t * dy - pos.py) <= REACH;
            });
            if (index >= 0) {
                return {kind, index};
            }
        }
        return null;
    }

    /**
     * Pointer pressed.
     *
     * @param {Object} pos pointer position
     * @param {string|null} hit key of the handle under the pointer
     */
    down(pos, hit) {
        const {widget} = this;
        const drawing = LINES[widget.tool] !== undefined;
        const count = (widget.state[this.listKey(widget.tool)] ?? []).length;
        // Several elements often share a start, so only a selected start or a far end can be grabbed while drawing.
        const reuse = drawing && hit && widget.selected !== hit && !/^[vsr]:\d+:1$/.test(hit)
            && count < this.config.maxelements;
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
        const shaft = this.lineAt(pos);
        if (shaft) {
            const {key, letter} = LINES[shaft.kind];
            widget.select(`${letter}:${shaft.index}:1`);
            this.drag = {kind: 'shaft', key, index: shaft.index, from: pos, line: widget.state[key][shaft.index]};
        } else if (drawing) {
            if (this.hasRoom(count, this.config.maxelements)) {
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
                // A click on an existing element selects it instead of starting a new one there.
                this.cancel();
                widget.select(drag.origin);
                return;
            }
            const tool = widget.tool;
            this.finishSegment(end, (v) => this.addLine(tool, v));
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
        if (LINES[tool]) {
            if (this.pending || this.hasRoom(state[LINES[tool].key].length, this.config.maxelements)) {
                this.placeEnd(x, y, (v) => this.addLine(tool, v));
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
        const [nx, ny] = this.engine.stepPoint(x, y, dx, dy, fine);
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
        const [letter, index, end] = key.split(':');
        return letter === 'p' ? state.points[index] : state[LINES[KINDS[letter]].key][index].slice(end * 2, end * 2 + 2);
    }

    /**
     * The answer with one handle moved. A two-ended element never shrinks to a point.
     *
     * @param {Object} state the answer
     * @param {string} key handle key
     * @param {number} x x coordinate
     * @param {number} y y coordinate
     * @returns {Object}
     */
    moved(state, key, x, y) {
        const [letter, index, end] = key.split(':').map((part, i) => (i ? Number(part) : part));
        if (letter === 'p') {
            return {...state, points: state.points.map((p, i) => (i === index ? [x, y] : p))};
        }
        const list = LINES[KINDS[letter]].key;
        const lines = state[list].map((v, i) => {
            if (i !== index) {
                return v;
            }
            const next = end ? [v[0], v[1], x, y] : [x, y, v[2], v[3]];
            return next[0] === next[2] && next[1] === next[3] ? v : next;
        });
        return {...state, [list]: lines};
    }

    /**
     * The answer with a whole two-ended element moved.
     *
     * @param {Object} drag what is being dragged
     * @param {string} drag.key state key of the list
     * @param {number} drag.index element number
     * @param {Object} drag.from pointer position at the start
     * @param {number[]} drag.line the element at the start
     * @param {Object} pos pointer position
     * @returns {Object}
     */
    shifted({key, index, from, line}, pos) {
        const {engine} = this;
        const [x, y] = engine.snapPoint(line[0] + pos.x - from.x, line[1] + pos.y - from.y);
        const next = [x, y, line[2] + x - line[0], line[3] + y - line[1]].map((value) => Number(value.toFixed(6)));
        const {state, draft} = this.widget;
        // Stop at the edge instead of bending the element.
        if (engine.clamp('x', next[2]) !== next[2] || engine.clamp('y', next[3]) !== next[3]) {
            return draft ?? state;
        }
        return {...state, [key]: state[key].map((v, i) => (i === index ? next : v))};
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
     * Add a vector, segment or ray.
     *
     * @param {string} kind vector, segment or ray
     * @param {number[]} line [x1, y1, x2, y2]
     */
    addLine(kind, line) {
        const {state} = this.widget;
        const {key} = LINES[kind];
        this.widget.commit({...state, [key]: [...state[key], line]});
        this.widget.announce('announceplaced', {x: line[2], y: line[3]});
    }

    /**
     * Delete the element of a handle.
     *
     * @param {string} key handle key
     */
    remove(key) {
        const {state} = this.widget;
        const [letter, index] = key.split(':');
        const list = this.listKey(KINDS[letter]);
        this.widget.commit({...state, [list]: state[list].filter((item, i) => i !== Number(index))});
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
        const middle = () => engine.snapPoint(engine.valueAt('x', 0.5), engine.valueAt('y', 0.5));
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
                    this.withPoint(...middle())))},
            });
        }
        Object.entries(LINES).filter(([kind]) => tools.includes(kind)).forEach(([kind, {key, letter, row, columns, add}]) => {
            tables.push({
                key,
                caption: str(key),
                columns: columns.map((column) => str(column)),
                rows: state[key].map((v, i) => ({
                    name: this.rowName(str(row, {number: i + 1}), kind, i),
                    cells: v.map((value, c) => ({
                        axis: c % 2 ? 'y' : 'x',
                        value,
                        set: (entered) => {
                            const next = this.widget.state[key][i].map((old, k) => (k === c ? entered : old));
                            set(`${letter}:${i}:${c < 2 ? 0 : 1}`, ...(c < 2 ? next.slice(0, 2) : next.slice(2)));
                        },
                    })),
                    remove: () => this.remove(`${letter}:${i}:0`),
                })),
                add: {label: str(add), run: () => this.ifRoom(state[key].length, () => {
                    const [x, y] = middle();
                    this.addLine(kind, [x, y, engine.step('x', x, 1, false), y]);
                })},
            });
        });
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
