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
 * Drawing boundary lines and shading the areas between them.
 *
 * @module     qtype_graphplot/local/modes/region
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Mode from 'qtype_graphplot/local/modes/base';
import {formatNumber} from 'qtype_graphplot/graph_engine';
import {clipPolygon, lineInView, lineOf, sides, viewport} from 'qtype_graphplot/local/geometry';

/** @type {number} Most shaded areas, as on the server. */
const MAX_SEEDS = 20;

/**
 * Region mode. Handle keys are l:index:end for boundaries and s:index for shaded areas.
 */
export default class RegionMode extends Mode {
    /**
     * Constructor.
     *
     * @param {Widget} widget the widget
     */
    constructor(widget) {
        super(widget);
        /** @type {number} Style of the next boundary, 1 for dashed. */
        this.dashed = 0;
    }

    /** @inheritdoc */
    tools() {
        return ['boundary', 'shade'];
    }

    /**
     * Name of a line style.
     *
     * @param {number} dashed 1 for dashed
     * @returns {string}
     */
    styleName(dashed) {
        return this.str(dashed ? 'dashed' : 'solid');
    }

    /**
     * Draw the answer.
     *
     * @param {Object} state the answer
     */
    paint(state) {
        const {engine} = this;
        const lines = state.boundaries.map(lineOf);
        const drawn = new Set();
        state.shaded.forEach(([x, y]) => {
            const signature = sides(lines, x, y);
            // Two areas on the same side of every line are the same area.
            if (!drawn.has(signature.join())) {
                drawn.add(signature.join());
                const area = lines.reduce((polygon, line, i) => clipPolygon(polygon, line, signature[i]), viewport(engine.axis));
                engine.polygon(area, 'region-fill' + this.statusClass('region', 0));
            }
        });
        state.boundaries.forEach((b, i) => {
            const selected = this.widget.selected?.startsWith(`l:${i}:`) ? ' selected-line' : '';
            const names = 'boundary' + (b[4] ? ' boundary-dashed' : '') + this.statusClass('boundary', i) + selected;
            engine.segment(lineInView(lines[i], engine.axis), names);
        });
        this.paintPending();
        if (this.config.readonly) {
            return;
        }
        state.boundaries.forEach((b, i) => [0, 1].forEach((end) => {
            const point = b.slice(end * 2, end * 2 + 2);
            const [x, y] = point.map(formatNumber);
            const label = this.str('handleboundary', {number: i + 1, end: end + 1, style: this.styleName(b[4]), x, y});
            this.pointHandle(`l:${i}:${end}`, point, {label, r: 6});
        }));
        state.shaded.forEach((point, i) => {
            const [x, y] = point.map(formatNumber);
            this.pointHandle(`s:${i}`, point, {label: this.str('handleseed', {number: i + 1, x, y}), names: 'seed', r: 5});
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
        if (widget.tool === 'shade') {
            this.toggleShade(pos.x, pos.y);
        } else if (this.pending) {
            this.startSegment(pos);
        } else if (hit) {
            widget.select(hit);
            this.drag = {kind: 'handle', key: hit};
        } else if (this.hasRoom(widget.state.boundaries.length, this.config.maxboundaries)) {
            this.startSegment(pos);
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
        } else if (this.drag) {
            const seed = this.drag.key.startsWith('s:');
            widget.draft = this.moved(this.drag.key, seed ? pos.x : pos.sx, seed ? pos.y : pos.sy, widget.draft ?? widget.state);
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
            this.finishSegment([pos.sx, pos.sy], (segment) => this.addBoundary(segment, true));
        } else if (widget.draft) {
            widget.commit(widget.draft);
        }
    }

    /**
     * Place a line end or shade an area with the keyboard.
     *
     * @param {number} x x coordinate
     * @param {number} y y coordinate
     */
    place(x, y) {
        const {state, tool} = this.widget;
        if (tool === 'shade') {
            this.toggleShade(x, y);
        } else if (this.pending || this.hasRoom(state.boundaries.length, this.config.maxboundaries)) {
            this.placeEnd(x, y, (segment) => this.addBoundary(segment));
        }
    }

    /**
     * Add a boundary line.
     *
     * @param {number[]} segment [x1, y1, x2, y2]
     * @param {boolean} focus move the focus to the new line, so that Space changes its style
     */
    addBoundary(segment, focus = false) {
        const {state} = this.widget;
        this.widget.commit({...state, boundaries: [...state.boundaries, [...segment, this.dashed]]});
        this.widget.select(`l:${state.boundaries.length}:1`, focus);
        this.widget.announce('announceplaced', {x: segment[2], y: segment[3]});
    }

    /**
     * Shade the area around a point, or clear it when it is shaded.
     *
     * @param {number} x x coordinate
     * @param {number} y y coordinate
     */
    toggleShade(x, y) {
        const {state} = this.widget;
        const lines = state.boundaries.map(lineOf);
        const area = sides(lines, x, y).join();
        const others = state.shaded.filter((seed) => sides(lines, ...seed).join() !== area);
        if (others.length < state.shaded.length) {
            this.widget.commit({...state, shaded: others});
            this.widget.announce('announceunshaded');
        } else if (this.hasRoom(others.length, MAX_SEEDS)) {
            this.widget.commit({...state, shaded: [...others, [x, y]]});
            this.widget.announce('announceshaded');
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
        const [type, index, end] = key.split(':');
        const {state} = this.widget;
        const [x, y] = type === 's' ? state.shaded[index] : state.boundaries[index].slice(end * 2, end * 2 + 2);
        const [nx, ny] = [this.engine.step('x', x, dx, fine), this.engine.step('y', y, dy, fine)];
        this.widget.commit(this.moved(key, nx, ny, state), 'nudge:' + key);
        this.widget.announceText(this.pair(nx, ny));
    }

    /**
     * The answer with one handle moved. Both ends of a line stay apart.
     *
     * @param {string} key handle key
     * @param {number} x x coordinate
     * @param {number} y y coordinate
     * @param {Object} state the answer
     * @returns {Object}
     */
    moved(key, x, y, state) {
        const [type, index, end] = key.split(':');
        if (type === 's') {
            return {...state, shaded: state.shaded.map((seed, i) => (i === Number(index) ? [x, y] : seed))};
        }
        const boundaries = state.boundaries.map((b, i) => {
            if (i !== Number(index)) {
                return b;
            }
            const next = end === '1' ? [b[0], b[1], x, y, b[4]] : [x, y, b[2], b[3], b[4]];
            return next[0] === next[2] && next[1] === next[3] ? b : next;
        });
        return {...state, boundaries};
    }

    /**
     * Switch the selected boundary, or the next one, between solid and dashed.
     */
    toggleStyle() {
        const [type, index] = (this.widget.selected ?? '').split(':');
        const {state} = this.widget;
        const current = type === 'l' ? state.boundaries[index] : null;
        this.dashed = (current ? current[4] : this.dashed) ? 0 : 1;
        if (current) {
            this.setStyle(Number(index), this.dashed);
        }
        this.widget.announceText(this.styleName(this.dashed));
    }

    /**
     * Set the style of a boundary.
     *
     * @param {number} index boundary number
     * @param {number} dashed 1 for dashed
     */
    setStyle(index, dashed) {
        const {state} = this.widget;
        this.widget.commit({...state, boundaries: state.boundaries.map((b, i) => (i === index ? [...b.slice(0, 4), dashed] : b))});
    }

    /**
     * Extra toolbar buttons.
     *
     * @returns {Array<{key: string, label: string, run: Function}>}
     */
    actions() {
        return [{key: 'style', label: this.str('togglestyle'), run: () => this.toggleStyle()}];
    }

    /**
     * Delete the element of a handle.
     *
     * @param {string} key handle key
     */
    remove(key) {
        const [type, index] = key.split(':');
        const {state} = this.widget;
        const without = (list) => list.filter((item, i) => i !== Number(index));
        this.widget.commit(type === 's'
            ? {...state, shaded: without(state.shaded)}
            : {...state, boundaries: without(state.boundaries)});
    }

    /**
     * Accessible tables of the answer.
     *
     * @returns {Array<Object>}
     */
    tables() {
        const {str, engine, widget} = this;
        const {state} = widget;
        const centre = () => ['x', 'y'].map((name) => engine.snap(name, engine.valueAt(name, 0.5)));
        const styles = [0, 1].map((dashed) => ({value: dashed, label: this.styleName(dashed)}));
        return [{
            key: 'boundaries',
            caption: str('boundaries'),
            columns: [str('startx'), str('starty'), str('endx'), str('endy'), str('boundarystyle')],
            rows: state.boundaries.map((b, i) => ({
                name: this.rowName(str('boundaryno', {number: i + 1}), 'boundary', i),
                cells: [
                    ...b.slice(0, 4).map((value, c) => ({
                        axis: c % 2 ? 'y' : 'x',
                        value,
                        set: (entered) => {
                            const next = widget.state.boundaries[i].slice(0, 4).map((old, k) => (k === c ? entered : old));
                            const end = c < 2 ? 0 : 1;
                            widget.commit(this.moved(`l:${i}:${end}`, next[end * 2], next[end * 2 + 1], widget.state));
                        },
                    })),
                    {options: styles, value: b[4], set: (value) => this.setStyle(i, Number(value))},
                ],
                remove: () => this.remove(`l:${i}:0`),
            })),
            add: {label: str('addboundary'), run: () => {
                const room = this.hasRoom(state.boundaries.length, this.config.maxboundaries);
                if (room) {
                    const [x, y] = centre();
                    this.addBoundary([x, y, engine.step('x', x, 1, false), y]);
                }
                return room;
            }},
        }, {
            key: 'shaded',
            caption: str('shadedareas'),
            columns: [str('xvalue'), str('yvalue')],
            rows: state.shaded.map((seed, i) => ({
                name: this.rowName(str('seedno', {number: i + 1}), 'region', 0),
                cells: seed.map((value, c) => ({
                    axis: c ? 'y' : 'x',
                    value,
                    set: (entered) => {
                        const next = widget.state.shaded[i].map((old, k) => (k === c ? entered : old));
                        widget.commit(this.moved(`s:${i}`, ...next, widget.state));
                    },
                })),
                remove: () => this.remove(`s:${i}`),
            })),
            add: {label: str('addshading'), run: () => {
                const room = this.hasRoom(state.shaded.length, MAX_SEEDS);
                if (room) {
                    widget.commit({...state, shaded: [...state.shaded, centre()]});
                }
                return room;
            }},
        }];
    }
}
