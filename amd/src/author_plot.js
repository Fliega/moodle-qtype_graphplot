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
 * Live preview in the editing form.
 *
 * Draws the graph, the starting state and the answer key from the current
 * form values, and lets teachers place answer key points, vectors and bars on
 * the preview. The form fields stay the source of truth.
 *
 * @module     qtype_graphplot/author_plot
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Notification from 'core/notification';
import Pending from 'core/pending';
import {getString, getStrings} from 'core/str';
import {ExpressionError, functionOfX, parseNumber} from 'qtype_graphplot/expression';
import {GraphEngine, cls, formatNumber, formatPair} from 'qtype_graphplot/graph_engine';
import {drawBoxPlot, drawPie} from 'qtype_graphplot/local/charts';
import Definitions from 'qtype_graphplot/local/definitions';
import {drawLayers, drawTarget} from 'qtype_graphplot/local/overlay';

/** @type {number} Wait this many milliseconds after typing before drawing again. */
const DELAY = 200;

/** @type {number} Pointer movement in pixels that turns a click into a vector, segment or ray. */
const DRAG = 10;

/** @type {string[]} The fixed values of a box plot, as graph::BOX_LABELS. */
const BOX_LABELS = ['Min', 'Q1', 'Median', 'Q3', 'Max'];

/** @type {string[]} Element tools of points questions, in the order of graph::POINT_KINDS. */
const TOOLS = ['point', 'vector', 'segment', 'ray'];

/** @type {Object<string, string>} How each two-ended element is written in the answer key. */
const JOINERS = {vector: ' -> ', segment: ' -- ', ray: ' -> '};

/**
 * Escape text for places that expect formatted strings.
 *
 * @param {string} text the text
 * @returns {string}
 */
const escape = (text) => {
    const node = document.createElement('div');
    node.textContent = text;
    return node.innerHTML;
};

/**
 * The preview.
 */
class Preview {
    /**
     * Constructor.
     *
     * @param {HTMLElement} region where to put the preview
     * @param {Object<string, string[]>} methods grading methods per interaction mode, the first is the default
     * @param {Object<string, string[]>} types element types per grading method, the first is the default
     * @param {Object<string, string>} strings language strings
     */
    constructor(region, methods, types, strings) {
        this.form = region.closest('form');
        this.methods = methods;
        this.types = types;
        this.strings = strings;
        this.drag = null;
        this.revision = 0;

        this.canvas = document.createElement('div');
        this.canvas.className = cls('canvas');
        this.note = document.createElement('div');
        this.note.className = 'form-text';
        this.note.setAttribute('role', 'status');
        this.problems = document.createElement('ul');
        this.problems.className = cls('problems') + ' text-danger small mb-0';
        region.replaceChildren(this.canvas, this.note, this.problems);

        this.syncMethod();
        this.model = this.read();
        this.engine = new GraphEngine(this.canvas, this.model.axis, {
            painter: (engine) => this.paint(engine),
            barlabels: this.model.barlabels,
            chart: this.model.chart,
        });
        this.engine.svg.setAttribute('role', 'img');
        this.engine.svg.setAttribute('aria-label', strings.previewlabel);
        this.update();
        this.listen();
    }

    /**
     * Value of a form field.
     *
     * @param {string} name field name
     * @returns {string}
     */
    value(name) {
        const field = this.form.elements.namedItem(name);
        if (field instanceof RadioNodeList) {
            // Checkboxes come with a hidden field of the same name.
            return [...field].find((node) => node.type === 'checkbox')?.checked ? '1' : '';
        }
        return field?.value?.trim() ?? '';
    }

    /**
     * The ticked element tools of a points question; a point when none is ticked.
     *
     * @returns {string[]}
     */
    tools() {
        const ticked = TOOLS.filter((tool) => this.value(`pointtool_${tool}`) === '1');
        return ticked.length ? ticked : ['point'];
    }

    /**
     * The two-ended element that dragging on the preview adds, or null.
     *
     * @returns {string|null}
     */
    lineTool() {
        return this.tools().find((tool) => tool !== 'point') ?? null;
    }

    /**
     * Row numbers of a repeated field.
     *
     * @param {string} name field name without the index
     * @returns {number[]}
     */
    rows(name) {
        const fields = this.form.querySelectorAll(`[name^="${name}["]`);
        return [...fields].map((field) => parseInt(field.name.slice(name.length + 1), 10));
    }

    /**
     * Read a number with a fallback, as graph::resolve_axis() does.
     *
     * @param {string} name field name
     * @param {number} fallback value for empty or broken fields
     * @returns {number}
     */
    number(name, fallback) {
        const value = parseNumber(this.value(name));
        return Number.isNaN(value) ? fallback : value;
    }

    /**
     * Run a parser and collect its error.
     *
     * @param {Array<Object>} errors list to add the error to
     * @param {string} label what was parsed
     * @param {Function} parser the parser
     * @param {*} fallback result when it fails
     * @returns {*}
     */
    attempt(errors, label, parser, fallback) {
        try {
            return parser();
        } catch (error) {
            if (!(error instanceof ExpressionError)) {
                throw error;
            }
            errors.push({label, key: error.key, a: error.a});
            return fallback;
        }
    }

    /**
     * Read the axis settings.
     *
     * @returns {Object}
     */
    readAxis() {
        const axis = {
            xmin: this.number('xmin', -10), xmax: this.number('xmax', 10),
            ymin: this.number('ymin', -10), ymax: this.number('ymax', 10),
            xstep: Math.abs(this.number('xstep', 1)), ystep: Math.abs(this.number('ystep', 1)),
            xminor: parseInt(this.value('xminor'), 10) || 0, yminor: parseInt(this.value('yminor'), 10) || 0,
            xscale: this.value('xscale') || 'linear', yscale: this.value('yscale') || 'linear',
            xlabel: escape(this.value('xlabel')), ylabel: escape(this.value('ylabel')),
            snap: this.value('snapmode') || 'grid',
            grid: this.value('plotmode') === 'points' && this.value('gridtype') === 'polar' ? 'polar' : 'cartesian',
        };
        ['x', 'y'].forEach((name) => {
            const [min, max, step, scale] = ['min', 'max', 'step', 'scale'].map((key) => name + key);
            if (axis[max] <= axis[min]) {
                axis[max] = axis[min] + 10;
            }
            if (axis[step] <= 0) {
                axis[step] = (axis[max] - axis[min]) / 10;
            }
            if (axis[scale] === 'log' && axis[min] <= 0) {
                axis[scale] = 'linear';
            }
        });
        if (axis.xscale !== 'linear' || axis.yscale !== 'linear') {
            axis.grid = 'cartesian';
        }
        return axis;
    }

    /**
     * Sample values of the random variables, as in variables::sample_values().
     *
     * @returns {Object<string, number>}
     */
    readVariables() {
        const values = {};
        this.rows('varname').filter((i) => this.value(`varname[${i}]`) !== '').forEach((i) => {
            const min = this.number(`varmin[${i}]`, 0);
            const step = this.number(`varstep[${i}]`, 1) || 1;
            const count = Math.max(1, Math.floor((this.number(`varmax[${i}]`, 0) - min) / step + 1e-9) + 1);
            values[this.value(`varname[${i}]`)] = Number((min + Math.floor(count / 2) * step).toFixed(6));
        });
        return values;
    }

    /**
     * Read everything that the preview shows.
     *
     * @returns {Object}
     */
    read() {
        const errors = [];
        const mode = this.value('plotmode');
        const values = this.readVariables();
        const definitions = new Definitions(values);
        const model = {mode, values, errors, axis: this.readAxis(), barlabels: null, chart: null, points: [], vectors: [],
            segments: [], rays: [], bars: [], curves: []};
        model.layers = this.attempt(errors, this.strings.layers, () => definitions.layers(this.value('layers')), [])
            .map((layer) => ({...layer, label: escape(layer.label)}));
        if (mode === 'points') {
            Object.assign(model, this.attempt(errors, this.strings.initialpoints,
                () => definitions.initialElements(this.value('initialpoints')), {}));
        } else if (mode === 'bars') {
            this.readChart(model, definitions);
        } else if (mode === 'curve') {
            model.curves = this.readCurves(errors, definitions);
        }
        model.targets = this.readTargets(errors, definitions, model);
        return model;
    }

    /**
     * Read the chart of a bars question, as graph::bar_initial() does.
     *
     * @param {Object} model the settings read so far
     * @param {Definitions} definitions the parser
     */
    readChart(model, definitions) {
        const chart = this.value('barchart') || 'bars';
        const {axis, errors} = model;
        const labels = chart === 'boxplot' ? BOX_LABELS
            : this.value('barlabels').split(',').map((label) => label.trim()).filter((label) => label !== '');
        const values = this.attempt(errors, this.strings.barvalues, () => definitions.numberList(this.value('barvalues')), []);
        model.chart = chart;
        model.labels = labels;
        model.barlabels = {bars: labels.map(escape), boxplot: [], pie: null}[chart];
        if (chart === 'boxplot') {
            model.bars = values.length === 5 ? [...values].sort((a, b) => a - b)
                : labels.map((label, i) => axis.ymin + (axis.ymax - axis.ymin) * (i + 1) / 6);
        } else if (chart === 'pie') {
            const shares = labels.map((label, i) => Math.max(0, values[i] ?? 0));
            const total = shares.reduce((sum, share) => sum + share, 0);
            model.bars = shares.map((share) => (total > 0 ? share * 100 / total : 100 / labels.length));
        } else {
            model.bars = labels.map((label, i) => values[i] ?? Math.max(0, axis.ymin));
        }
    }

    /**
     * Starting curve and, when correct values are given, the model answer.
     *
     * @param {Array<Object>} errors list to add errors to
     * @param {Definitions} definitions the parser
     * @returns {Array<{fn: Function, names: string}>}
     */
    readCurves(errors, definitions) {
        const start = {};
        const answer = {};
        this.rows('paramname').filter((i) => this.value(`paramname[${i}]`) !== '').forEach((i) => {
            const name = this.value(`paramname[${i}]`);
            start[name] = this.number(`paramvalue[${i}]`, 0);
            answer[name] = this.number(`paramanswer[${i}]`, start[name]);
        });
        if (this.value('curvetemplate') === '') {
            return [];
        }
        const source = this.attempt(errors, this.strings.curvetemplate,
            () => definitions.functionOfX(this.value('curvetemplate'), Object.keys(start)), null);
        if (source === null) {
            return [];
        }
        const curves = [{fn: functionOfX(source, {...start, ...definitions.values}), names: 'curve'}];
        if (Object.keys(start).some((name) => start[name] !== answer[name])) {
            curves.push({fn: functionOfX(source, {...answer, ...definitions.values}), names: 'target'});
        }
        return curves;
    }

    /**
     * Read the drawable answer key elements.
     *
     * @param {Array<Object>} errors list to add errors to
     * @param {Definitions} definitions the parser
     * @param {Object} model the other settings
     * @returns {Array<Object>}
     */
    readTargets(errors, definitions, model) {
        const allowed = this.types[this.value('gradingmethod')] ?? [];
        return this.rows('targetdef').map((row) => {
            const text = this.value(`targetdef[${row}]`);
            const type = this.value(`targettype[${row}]`);
            if (text === '' || !allowed.includes(type)) {
                return null;
            }
            const label = this.strings.targetdef + ' ' + (row + 1);
            const target = this.attempt(errors, label, () => this.parseTarget(type, text, definitions, model), null);
            return target ? {...target, type, row} : null;
        }).filter((target) => target !== null);
    }

    /**
     * Parse one answer key element.
     *
     * @param {string} type element type
     * @param {string} text the definition
     * @param {Definitions} definitions the parser
     * @param {Object} model the other settings
     * @param {string[]} model.labels bar labels
     * @param {Object} model.axis axis settings
     * @returns {Object|null} null for elements that cannot be drawn
     */
    parseTarget(type, text, definitions, {labels = [], axis}) {
        switch (type) {
            case 'point': {
                const [x, y] = definitions.point(text);
                return {x, y, tolerance: 0.25 * Math.min(axis.xstep, axis.ystep)};
            }
            case 'vector':
                return {coords: definitions.vector(text)};
            case 'segment':
                return {coords: definitions.segment(text)};
            case 'ray':
                return {coords: definitions.ray(text)};
            case 'equation':
                return definitions.equation(text);
            case 'bar':
                return definitions.bar(text, labels);
            case 'region':
                return {inequalities: definitions.region(text)};
            default:
                return null;
        }
    }

    /**
     * Draw the preview.
     *
     * @param {GraphEngine} engine the graph
     */
    paint(engine) {
        const {layers, values, curves, bars, points, vectors, segments, rays, targets, chart} = this.model;
        drawLayers(engine, layers, values);
        if (chart === 'boxplot') {
            drawBoxPlot(engine, bars);
        } else if (chart === 'pie') {
            drawPie(engine, bars, this.model.labels.map(escape), (i) => `slice slice-${i % 4}`);
        } else {
            bars.forEach((value, i) => {
                const slot = engine.barSlot(i, bars.length);
                const [y, base] = [engine.toY(engine.clamp('y', value)), engine.toY(engine.baseline())];
                engine.element('rect', {x: slot.x, width: slot.width, y: Math.min(y, base),
                    height: Math.max(1, Math.abs(base - y)), 'class': cls('bar')}, engine.plotarea);
            });
        }
        curves.forEach(({fn, names}) => engine.line(engine.sample(fn), names));
        vectors.forEach((vector) => engine.arrow(vector, 'vector', 'arrowhead'));
        segments.forEach((v) => engine.segment([v.slice(0, 2), v.slice(2)], 'vector'));
        rays.forEach((v) => engine.ray(v, 'vector'));
        [...segments, ...rays].forEach((v) => [v.slice(0, 2), v.slice(2)].forEach(([x, y]) => engine.dot(x, y, 4, 'point')));
        points.forEach(([x, y]) => engine.dot(x, y, 6, 'point'));
        targets.forEach((target) => {
            drawTarget(engine, target, values);
            const coords = target.coords ?? [];
            let ends = coords.length ? [coords.slice(0, 2), coords.slice(2)] : null;
            if (target.type === 'point') {
                ends = [[target.x, target.y]];
            }
            (ends ?? []).forEach(([x, y], end) => {
                const [px, py] = [engine.toX(x), engine.toY(y)];
                engine.handle(`${target.row}:${end}`, 'circle', {cx: px, cy: py, r: 6, 'class': cls('key-handle')}, px, py);
            });
        });
        // While an end of an existing element is dragged, "end" is its number and there is no new line to draw.
        if (this.drag?.start && this.drag.end) {
            const line = [...this.drag.start, ...this.drag.end];
            if (this.lineTool() === 'vector') {
                engine.arrow(line, 'pending', 'pending-point');
            } else {
                engine.segment([this.drag.start, this.drag.end], 'pending');
            }
        }
    }

    /**
     * Read the form and draw again.
     */
    update() {
        this.model = this.read();
        this.engine.setAxis(this.model.axis, this.model.barlabels, this.model.chart);
        const {mode, errors, chart} = this.model;
        this.note.textContent = {
            points: this.lineTool() ? this.strings.previewhintvectors : this.strings.previewhintpoints,
            bars: chart === 'bars' ? this.strings.previewhintbars : this.strings.previewhintcharts,
        }[mode] ?? '';
        this.showErrors(errors);
    }

    /**
     * List the definitions that cannot be drawn.
     *
     * @param {Array<Object>} errors the errors
     */
    async showErrors(errors) {
        const revision = ++this.revision;
        const texts = await Promise.all(errors.map(({key, a}) => getString(key, 'qtype_graphplot', a)));
        // Newer input may have been checked in the meantime.
        if (revision === this.revision) {
            this.problems.replaceChildren(...texts.map((text, i) => {
                const item = document.createElement('li');
                item.textContent = `${errors[i].label}: ${text}`;
                return item;
            }));
        }
    }

    /**
     * Listen for form changes and pointer input.
     */
    listen() {
        let timer = null;
        const schedule = () => {
            clearTimeout(timer);
            timer = setTimeout(() => this.update(), DELAY);
        };
        this.form.addEventListener('input', schedule);
        this.form.addEventListener('change', (event) => {
            if (event.target.name === 'plotmode') {
                this.syncMethod();
            }
            schedule();
        });
        const {svg} = this.engine;
        svg.addEventListener('pointerdown', (event) => this.down(event));
        svg.addEventListener('pointermove', (event) => this.move(event));
        svg.addEventListener('pointerup', (event) => this.up(event));
        svg.addEventListener('pointercancel', () => {
            this.drag = null;
            this.update();
        });
        svg.addEventListener('pointerleave', () => this.engine.tooltip(null));
    }

    /**
     * Offer only the grading methods and element types that fit the interaction mode.
     */
    syncMethod() {
        const allowed = this.methods[this.value('plotmode')] ?? [];
        const select = this.form.elements.namedItem('gradingmethod');
        if (!select?.options || !allowed.length) {
            return;
        }
        if (!allowed.includes(select.value)) {
            this.write('gradingmethod', allowed[0]);
        }
        [...select.options].forEach((option) => {
            option.disabled = !allowed.includes(option.value);
        });
        const types = this.types[select.value];
        this.rows('targettype').forEach((row) => {
            // Rows that are filled in keep their type, so nothing changes unnoticed.
            if (this.value(`targetdef[${row}]`) === '' && !types.includes(this.value(`targettype[${row}]`))) {
                this.write(`targettype[${row}]`, types[0]);
            }
        });
    }

    /**
     * Change a form field as if a person had done it.
     *
     * @param {string} name field name
     * @param {string} value new value
     */
    write(name, value) {
        const field = this.form.elements.namedItem(name);
        field.value = value;
        field.dispatchEvent(new Event('input', {bubbles: true}));
        field.dispatchEvent(new Event('change', {bubbles: true}));
    }

    /**
     * Pointer pressed on the preview.
     *
     * @param {PointerEvent} event the event
     */
    down(event) {
        const {mode, chart} = this.model;
        if (event.button !== 0 || (mode !== 'points' && (chart !== 'bars' || !this.model.bars.length))) {
            return;
        }
        event.preventDefault();
        this.engine.svg.setPointerCapture(event.pointerId);
        const pos = this.engine.position(event);
        if (mode === 'bars') {
            const {left, width} = this.engine.plot;
            const count = this.model.bars.length;
            this.drag = {bar: Math.min(count - 1, Math.floor((pos.px - left) / width * count))};
            return;
        }
        const hit = this.engine.hit(pos, 12);
        if (hit === null) {
            this.drag = {from: pos, start: [pos.sx, pos.sy], end: null};
            return;
        }
        const [row, end] = hit.split(':').map(Number);
        const text = this.value(`targetdef[${row}]`);
        if (/[a-z]/i.test(text.replace(/^free\b/i, ''))) {
            // Dragging would replace the expression by a fixed number.
            this.note.textContent = this.strings.previewexpression;
            return;
        }
        this.drag = {row, end, free: /^free\b/i.test(text) ? 'free ' : ''};
    }

    /**
     * Pointer moved over the preview.
     *
     * @param {PointerEvent} event the event
     */
    move(event) {
        const {mode, chart} = this.model;
        if (mode !== 'points' && chart !== 'bars') {
            return;
        }
        const pos = this.engine.position(event);
        this.engine.tooltip(pos, mode === 'bars' ? formatNumber(pos.sy) : formatPair(pos.sx, pos.sy));
        const {drag} = this;
        if (drag?.from && this.lineTool()) {
            const far = Math.hypot(pos.px - drag.from.px, pos.py - drag.from.py) > DRAG;
            drag.end = far ? [pos.sx, pos.sy] : drag.end;
            this.engine.refresh();
        } else if (drag?.row !== undefined) {
            this.model.targets = this.model.targets.map((target) => (target.row === drag.row ? this.moved(target, pos) : target));
            this.engine.refresh();
        }
    }

    /**
     * An answer key element with the dragged end at the pointer.
     *
     * @param {Object} target the element
     * @param {Object} pos pointer position
     * @param {Object} drag what is being dragged
     * @param {number} drag.end which end of a vector, 1 for the head
     * @returns {Object}
     */
    moved(target, pos, {end} = this.drag) {
        if (target.type === 'point') {
            return {...target, x: pos.sx, y: pos.sy};
        }
        const [x1, y1, x2, y2] = target.coords;
        return {...target, coords: end ? [x1, y1, pos.sx, pos.sy] : [pos.sx, pos.sy, x2, y2]};
    }

    /**
     * Pointer released: write the result to the answer key.
     *
     * @param {PointerEvent} event the event
     */
    up(event) {
        const {drag} = this;
        this.drag = null;
        if (!drag) {
            return;
        }
        const pos = this.engine.position(event);
        const line = (type, c) => `${formatPair(c[0], c[1])}${JOINERS[type]}${formatPair(c[2], c[3])}`;
        if (drag.bar !== undefined) {
            this.writeBar(drag.bar, pos.sy);
        } else if (drag.row !== undefined) {
            const target = this.moved(this.model.targets.find((candidate) => candidate.row === drag.row), pos, drag);
            this.write(`targetdef[${drag.row}]`,
                target.type === 'point' ? formatPair(target.x, target.y) : drag.free + line(target.type, target.coords));
        } else if (drag.end) {
            if (drag.start.join() !== drag.end.join()) {
                this.add(this.lineTool(), line(this.lineTool(), [...drag.start, ...drag.end]));
            }
        } else if (this.tools().includes('point')) {
            this.add('point', formatPair(...drag.start));
        }
        this.engine.refresh();
    }

    /**
     * Set the height of a bar in the answer key.
     *
     * @param {number} index bar number
     * @param {number} height the height
     */
    writeBar(index, height) {
        const label = this.model.labels[index];
        // Labels with comparison signs cannot be told apart from the definition, so use the position.
        const text = `${/[<>=≤≥≠#]/.test(label) ? '#' + (index + 1) : label} = ${formatNumber(height)}`;
        const existing = this.model.targets.find((target) => target.type === 'bar' && target.index === index);
        if (existing) {
            this.write(`targetdef[${existing.row}]`, text);
        } else {
            this.add('bar', text);
        }
    }

    /**
     * Fill the first empty answer key row.
     *
     * @param {string} type element type
     * @param {string} text the definition
     */
    add(type, text) {
        const row = this.rows('targetdef').find((i) => this.value(`targetdef[${i}]`) === '');
        if (row === undefined) {
            this.note.textContent = this.strings.previewfull;
            return;
        }
        this.write(`targettype[${row}]`, type);
        this.write(`targetdef[${row}]`, text);
    }
}

/**
 * Set up the preview.
 *
 * @param {Object<string, string[]>} methods grading methods per interaction mode
 * @param {Object<string, string[]>} types element types per grading method
 */
export const init = async(methods, types) => {
    const region = document.querySelector('[data-region="qtype_graphplot-author"]');
    if (!region?.closest('form')) {
        return;
    }
    const pending = new Pending('qtype_graphplot/author_plot:init');
    const keys = ['barvalues', 'curvetemplate', 'initialpoints', 'layers', 'previewexpression', 'previewfull', 'previewhintbars',
        'previewhintcharts', 'previewhintpoints', 'previewhintvectors', 'previewlabel', 'targetdef'];
    try {
        const texts = await getStrings(keys.map((key) => ({key, component: 'qtype_graphplot'})));
        new Preview(region, methods, types, Object.fromEntries(keys.map((key, i) => [key, texts[i]])));
    } catch (error) {
        Notification.exception(error);
    }
    pending.resolve();
};
