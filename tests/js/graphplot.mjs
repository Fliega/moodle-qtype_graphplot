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
 * A graph on the page of a quiz and the preview in the editing form, for the tests.
 *
 * @module     qtype_graphplot/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {load, page, send, settle, template} from './kit/moodle.mjs';

const AXIS = {
    xmin: -5, xmax: 5, ymin: -5, ymax: 5, xstep: 1, ystep: 1, xminor: 0, yminor: 0, xscale: 'linear', yscale: 'linear', xlabel: 'x', ylabel: 'y',
    snap: 'grid', showtable: 1, grid: 'cartesian',
};

/** What the server sends for an untouched question of each mode. */
const START = {
    points: {points: [], vectors: [], segments: [], rays: []},
    curve: {params: {h: 0, k: 0}},
    sketch: {strokes: []},
    bars: {bars: [0, 0, 0]},
    region: {boundaries: [], shaded: []},
};

const param = (name, more = {}) => ({name, min: -5, max: 5, step: 0, value: 0, locked: 0, ...more});

/** A pointer that works in graph units. */
const pointer = (svg, axis) => {
    const at = (x, y) => {
        const plot = [...svg.children].filter((node) => node.localName === 'svg')[1];
        const [left, top, width, height] = ['x', 'y', 'width', 'height'].map((name) => Number(plot.getAttribute(name)));
        return {clientX: left + (x - axis.xmin) / (axis.xmax - axis.xmin) * width, clientY: top + (axis.ymax - y) / (axis.ymax - axis.ymin) * height};
    };
    const act = (type) => (x, y, more = {}) => send(svg, type, {pointerId: 1, pointerType: 'mouse', button: 0, ...at(x, y), ...more});
    return {
        at, down: act('pointerdown'), move: act('pointermove'), up: act('pointerup'), cancel: act('pointercancel'),
        click(x, y) {
            this.down(x, y);
            this.up(x, y);
        },
        drag(...way) {
            this.down(...way[0]);
            way.slice(1).forEach((place) => this.move(...place));
            this.up(...way[way.length - 1]);
        },
    };
};

/**
 * The configuration that the server sends for a question.
 *
 * @param {String} mode
 * @param {Object} [more] Other settings than usual
 * @returns {Object}
 */
export const settings = (mode, {axis = {}, ...more} = {}) => {
    const initial = more.initial ?? START[mode];
    return {
        mode, axis: {...AXIS, ...axis}, vars: {}, layers: [], initial, state: initial, answered: false, readonly: false, maxelements: 20,
        pointtools: ['point'], maxboundaries: 4, template: '(x - h)^2 + k', hparam: 'h', vparam: 'k', params: [param('h'), param('k')],
        bars: {labels: ['A', 'B', 'C'], xvalues: [1, 2, 3], chart: 'bars'}, ...more,
    };
};

const widget = (id, config, value) => template('widget', {
    id, config: JSON.stringify(config), fieldname: `${id}_answer`, value, summary: '', readonly: config.readonly, mode: config.mode,
});

const control = (id, config) => {
    const root = document.getElementById(id);
    const region = (name) => root.querySelector(`[data-region="${name}"]`);
    const svg = region('canvas').querySelector('svg');
    const heard = [];
    region('answer').addEventListener('change', () => heard.push(region('answer').value));
    return {
        root, region, svg, heard, pointer: svg && pointer(svg, config.axis),
        answer: () => (region('answer').value === '' ? null : JSON.parse(region('answer').value)),
        press: (action) => root.querySelector(`[data-action="${action}"]`).click(),
        cell: (label) => root.querySelector(`[aria-label="${label}"]`),
        handles: () => [...svg.querySelectorAll('[data-key]')].map((node) => node.dataset.key),
        handle: (key) => svg.querySelector(`[data-key="${key}"]`),
        says: () => region('live').textContent.trim(),
    };
};

/** Gives the canvas a size, which the page of the tests has not. */
const measure = () => {
    Object.getPrototypeOf(Object.getPrototypeOf(document.createElement('div'))).getComputedTextLength ??= () => 40;
    document.querySelectorAll('.qtype_graphplot-canvas').forEach((canvas) => {
        canvas.box = {width: 640, height: 480};
    });
};

/**
 * Opens an attempt with the given graphs.
 *
 * @param {Object} configs Settings by id
 * @param {Object} [values] Values that the browser put into the answer fields
 * @returns {Promise<Object[]>}
 */
export const attempts = async(configs, values = {}) => {
    page(`<form id="responseform">${Object.entries(configs).map(([id, config]) =>
        widget(id, config, values[id] ?? (config.answered ? JSON.stringify(config.state) : ''))).join('')}</form>`);
    measure();
    const {init} = await load('student_plot');
    await Promise.all(Object.keys(configs).map((id) => init(id)));
    await settle();
    document.querySelectorAll('.qtype_graphplot-canvas > svg').forEach((svg) => {
        svg.box = {width: 640, height: 480};
    });
    return Object.entries(configs).map(([id, config]) => control(id, config));
};

/** Opens an attempt with one graph. */
export const attempt = async(mode, more = {}, value = undefined) => (await attempts({q1: settings(mode, more)}, {q1: value}))[0];

export {param};

const METHODS = {points: ['coordinate'], curve: ['curve_sample', 'qualitative'], sketch: ['curve_sample', 'qualitative'], bars: ['stats'], region: ['region']};
const TYPES = {coordinate: ['point', 'vector', 'segment', 'ray'], curve_sample: ['equation'], qualitative: ['rule'], stats: ['bar', 'stat'], region: ['region']};

/**
 * Opens the editing form.
 *
 * @param {Object} [values] Values of the fields
 * @param {Number} [rows] Rows of the answer key
 * @returns {Promise<Object>}
 */
export const author = async(values = {}, rows = 3) => {
    const fields = {
        plotmode: 'points', gradingmethod: 'coordinate', ...Object.fromEntries(Object.entries(AXIS).map(([name, value]) => [name, String(value)])), snapmode: 'grid',
        gridtype: 'cartesian', layers: '', initialpoints: '', pointtool_point: '1', pointtool_vector: '', pointtool_segment: '', pointtool_ray: '', barchart: 'bars',
        barlabels: '', barvalues: '', curvetemplate: '',
        ...Object.fromEntries(Array.from({length: rows}, (unused, i) => [[`targettype[${i}]`, 'point'], [`targetdef[${i}]`, '']]).flat()), ...values,
    };
    page(`<form>${Object.keys(fields).map((name) => (name === 'gradingmethod'
        ? `<select name="gradingmethod">${Object.keys(TYPES).map((method) => `<option value="${method}">${method}</option>`).join('')}</select>`
        : `<input type="text" name="${name}">`)).join('')}<div data-region="qtype_graphplot-author"></div></form>`);
    globalThis.RadioNodeList ??= class {};
    const {elements} = document.querySelector('form');
    Object.entries(fields).forEach(([name, value]) => {
        elements.namedItem(name).value = value;
    });
    await (await load('author_plot')).init(METHODS, TYPES);
    await settle();
    const region = document.querySelector('[data-region="qtype_graphplot-author"]');
    const svg = region.querySelector('svg');
    const canvas = region.querySelector('.qtype_graphplot-canvas');
    [canvas, svg].forEach((node) => {
        node.box = {width: 640, height: 480};
    });
    document.observers.filter((one) => one.nodes.some(({node}) => node === canvas)).forEach((one) => one.listener([], one));
    return {
        region, svg, pointer: pointer(svg, {...AXIS, ...Object.fromEntries(['xmin', 'xmax', 'ymin', 'ymax'].map((name) => [name, Number(fields[name])]))}),
        value: (name) => elements.namedItem(name).value,
        write(name, value) {
            elements.namedItem(name).value = value;
            send(elements.namedItem(name), 'input');
            send(elements.namedItem(name), 'change');
        },
        /** The preview waits a moment after each change. */
        async drawn() {
            await new Promise((resolve) => {
                setTimeout(resolve, 230);
            });
            await settle();
        },
        note: () => region.querySelector('[role="status"]').textContent,
        problems: () => [...region.querySelectorAll('li')].map((item) => item.textContent),
    };
};
