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
 * Reshaping a function with sliders, number fields and by dragging it.
 *
 * @module     qtype_graphplot/local/modes/curve
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Mode from 'qtype_graphplot/local/modes/base';
import {parse, parseNumber} from 'qtype_graphplot/expression';
import {cls, formatNumber} from 'qtype_graphplot/graph_engine';

/** @type {number} Distance in pixels at which the curve can be grabbed. */
const REACH = 14;

/**
 * Median of the finite numbers in a list.
 *
 * @param {number[]} list the numbers
 * @returns {number} NaN when there are none
 */
const median = (list) => {
    const sorted = list.filter(Number.isFinite).sort((a, b) => a - b);
    return sorted.length ? sorted[Math.floor(sorted.length / 2)] : NaN;
};

/**
 * Curve mode. The answer holds the parameter values.
 */
export default class CurveMode extends Mode {
    /**
     * Constructor.
     *
     * @param {Widget} widget the widget
     */
    constructor(widget) {
        super(widget);
        const template = String(this.config.template).replace(/^\s*(?:y|f\s*\(\s*x\s*\))\s*=/i, '');
        const names = [...Object.keys(this.config.vars), ...this.config.params.map((p) => p.name)];
        try {
            const fn = parse(template, ['x', ...names]);
            // Random variables win over parameters of the same name, as on the server.
            this.curve = (params) => (x) => fn({...params, ...this.config.vars, x});
        } catch (error) {
            this.curve = () => () => NaN;
        }
        this.inputs = new Map();
        this.hparam = this.movable(this.config.hparam);
        this.vparam = this.movable(this.config.vparam);
        this.start = {...this.config.initial.params};
        this.anchor = this.findAnchor();
    }

    /** @inheritdoc */
    hint() {
        return this.hparam || this.vparam ? 'hintcurve' : 'hintcurveslider';
    }

    /**
     * Draw the model answer in the review.
     *
     * @param {Object<string, number>} params parameter values of the model answer
     */
    paintModel(params) {
        this.engine.line(this.engine.sample(this.curve(params)), 'target');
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
     * Settings of a parameter that dragging may change.
     *
     * @param {string} name parameter name
     * @returns {Object|null}
     */
    movable(name) {
        return this.config.params.find((p) => p.name === name && !p.locked) ?? null;
    }

    /**
     * A recognisable spot of the starting curve: its turning point, or the middle of the visible part.
     *
     * @returns {number} x coordinate
     */
    findAnchor() {
        const {ymin, ymax, xmin, xmax} = this.config.axis;
        const fn = this.curve(this.start);
        const points = Array.from({length: 401}, (unused, i) => xmin + (xmax - xmin) * i / 400)
            .map((x) => [x, fn(x)]).filter(([, y]) => y >= ymin && y <= ymax);
        const turns = points.slice(1, -1).filter(([, y], i) => {
            const [before, after] = [points[i][1], points[i + 2][1]];
            return (y >= before && y > after) || (y <= before && y < after);
        });
        const candidates = turns.length ? turns : points;
        return candidates.length ? candidates[Math.floor(candidates.length / 2)][0] : (xmin + xmax) / 2;
    }

    /**
     * How far the curve moves when a parameter grows by one.
     *
     * Usually this is 1, but it is -1 for (x + h) and -1/b for sin(b*x + h).
     *
     * @param {Object} params parameter values
     * @param {Object} param the parameter
     * @param {boolean} horizontal sideways movement
     * @returns {number}
     */
    rate(params, param, horizontal) {
        const {xmin, xmax} = this.config.axis;
        const fn = this.curve(params);
        const delta = (param.max - param.min || 1) * 1e-5;
        // The difference to both sides is exact enough for whole grid steps. To one side only, a drag by 2 ended at 1.99998.
        const [more, less] = [delta, -delta].map((change) => this.curve({...params, [param.name]: params[param.name] + change}));
        const dx = (xmax - xmin) * 1e-6;
        const rate = median(Array.from({length: 101}, (unused, i) => {
            const x = xmin + (xmax - xmin) * i / 100;
            const change = (more(x) - less(x)) / (2 * delta);
            return horizontal ? -change / ((fn(x + dx) - fn(x - dx)) / (2 * dx)) : change;
        }));
        return Number.isFinite(rate) && Math.abs(rate) > 1e-6 ? rate : 1;
    }

    /**
     * Current position of the drag handle.
     *
     * @param {Object} params parameter values
     * @returns {number[]|null} null when it is not visible
     */
    handlePosition(params) {
        const {engine, hparam} = this;
        let x = this.anchor;
        if (hparam) {
            x += this.rate(params, hparam, true) * (params[hparam.name] - this.start[hparam.name]);
        }
        const fn = this.curve(params);
        const visible = ([px, py]) => px >= engine.axis.xmin && px <= engine.axis.xmax
            && py >= engine.axis.ymin && py <= engine.axis.ymax;
        if (visible([x, fn(x)])) {
            return [x, fn(x)];
        }
        // The usual spot left the graph, so use the nearest visible one.
        const points = engine.sample(fn).filter(visible);
        return points.length ? points.reduce((best, p) => (Math.abs(p[0] - x) < Math.abs(best[0] - x) ? p : best)) : null;
    }

    /**
     * Draw the answer.
     *
     * @param {Object} state the answer
     */
    paint(state) {
        this.engine.line(this.engine.sample(this.curve(state.params)), 'curve' + this.statusClass('curve', 0));
        if (!this.config.readonly && (this.hparam || this.vparam)) {
            const position = this.handlePosition(state.params);
            if (position) {
                const [x, y] = position.map(formatNumber);
                this.pointHandle('curve', position, {label: this.str('handlecurve', {x, y})});
            }
        }
        this.updateControls(state.params);
    }

    /**
     * Pointer pressed.
     *
     * @param {Object} pos pointer position
     * @param {string|null} hit key of the handle under the pointer
     */
    down(pos, hit) {
        const {state} = this.widget;
        const fn = this.curve(state.params);
        const near = this.engine.sample(fn).some(([x, y]) =>
            Math.hypot(this.engine.toX(x) - pos.px, this.engine.toY(y) - pos.py) <= REACH);
        if ((!hit && !near) || (!this.hparam && !this.vparam)) {
            return;
        }
        this.drag = {
            from: pos,
            params: state.params,
            h: this.hparam && this.rate(state.params, this.hparam, true),
            v: this.vparam && this.rate(state.params, this.vparam, false),
        };
        this.widget.select('curve');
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
        const {from, params, h, v} = this.drag;
        const next = {...params};
        if (this.hparam) {
            next[this.hparam.name] = this.fit(this.hparam, params[this.hparam.name] + (pos.x - from.x) / h, 'x', h);
        }
        if (this.vparam) {
            next[this.vparam.name] = this.fit(this.vparam, params[this.vparam.name] + (pos.y - from.y) / v, 'y', v);
        }
        this.widget.draft = {params: next};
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
     * Move the curve with the arrow keys.
     *
     * @param {string} key handle key
     * @param {number} dx horizontal direction
     * @param {number} dy vertical direction
     * @param {boolean} fine small steps
     */
    nudge(key, dx, dy, fine) {
        const param = dx ? this.hparam : this.vparam;
        if (!param) {
            return;
        }
        const {params} = this.widget.state;
        const direction = (dx || dy) * Math.sign(this.rate(params, param, dx !== 0));
        const size = param.step || this.config.axis[dx ? 'xstep' : 'ystep'] / 2;
        const value = this.limit(param, params[param.name] + direction * size / (fine ? 10 : 1));
        this.widget.commit({params: {...params, [param.name]: value}}, 'nudge:' + param.name);
        this.widget.announceText(`${param.name} = ${formatNumber(value)}`);
    }

    /**
     * Keep a parameter value in its range.
     *
     * @param {Object} param the parameter
     * @param {number} value the value
     * @returns {number}
     */
    limit(param, value) {
        return Number(Math.min(param.max, Math.max(param.min, value)).toFixed(6));
    }

    /**
     * Move a dragged parameter value to the nearest step in its range.
     *
     * Parameters without a step follow the snapping of the graph, so that a
     * curve dragged on a grid moves by whole grid steps.
     *
     * @param {Object} param the parameter
     * @param {number} value the value
     * @param {string} axis the axis the drag follows, x or y
     * @param {number} rate how far the curve moves when the parameter grows by one
     * @returns {number}
     */
    fit(param, value, axis, rate) {
        const linear = this.config.axis[axis + 'scale'] !== 'log';
        const step = param.step || (this.config.axis.snap !== 'free' && linear ? this.engine.snapStep(axis) / Math.abs(rate) : 0);
        const base = param.step ? param.min : 0;
        return this.limit(param, step > 0 ? base + Math.round((value - base) / step) * step : Number(value.toPrecision(4)));
    }

    /**
     * Build a slider and a number field for each parameter.
     *
     * @param {HTMLElement} region where to put them
     */
    buildControls(region) {
        this.config.params.forEach((param, i) => {
            const id = `${this.widget.root.id}_param${i}`;
            const row = document.createElement('div');
            row.className = cls('param') + ' d-flex flex-wrap align-items-center gap-2 mb-1';
            const label = document.createElement('label');
            label.htmlFor = id;
            label.textContent = param.name + ' =';
            const field = document.createElement('input');
            Object.assign(field, {type: 'text', id, className: 'form-control form-control-sm', autocomplete: 'off'});
            const slider = document.createElement('input');
            Object.assign(slider, {type: 'range', min: param.min, max: param.max, className: 'form-range'});
            slider.step = param.step || (param.max - param.min) / 200 || 'any';
            slider.setAttribute('aria-label', this.str('paramslider', {name: param.name}));
            [field, slider].forEach((input) => {
                input.disabled = param.locked || this.config.readonly;
            });
            slider.addEventListener('input', () => {
                this.widget.draft = this.withParam(param, Number(slider.value));
                this.engine.refresh();
            });
            slider.addEventListener('change', (event) => {
                event.stopPropagation();
                this.widget.commit(this.withParam(param, Number(slider.value)));
            });
            // A half-typed value stays when the graph is drawn again, for example because a phone was turned.
            const input = {field, slider, typing: false};
            field.addEventListener('input', () => {
                input.typing = true;
            });
            field.addEventListener('blur', () => {
                input.typing = false;
            });
            field.addEventListener('change', (event) => {
                event.stopPropagation();
                input.typing = false;
                const value = parseNumber(field.value);
                if (Number.isNaN(value)) {
                    this.widget.announce('announceinvalid', {}, true);
                    this.updateControls(this.widget.state.params);
                } else {
                    this.widget.commit(this.withParam(param, value));
                }
            });
            row.append(label, field, slider);
            if (param.locked) {
                const note = document.createElement('small');
                note.className = 'text-body-secondary';
                note.textContent = this.str('paramlockednote');
                row.append(note);
            }
            region.append(row);
            this.inputs.set(param.name, input);
        });
    }

    /**
     * The answer with one parameter changed.
     *
     * @param {Object} param the parameter
     * @param {number} value new value
     * @returns {Object}
     */
    withParam(param, value) {
        return {params: {...this.widget.state.params, [param.name]: this.limit(param, value)}};
    }

    /**
     * Show the parameter values in the controls.
     *
     * @param {Object} params parameter values
     */
    updateControls(params) {
        this.inputs.forEach(({field, slider, typing}, name) => {
            if (!typing) {
                field.value = formatNumber(params[name]);
            }
            slider.value = params[name];
        });
    }

    /**
     * The controls already show every value, so there is no table.
     *
     * @returns {Array<Object>}
     */
    tables() {
        return [];
    }
}
