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
 * Draws reference layers, the answer key and numbered markers.
 *
 * Shared by the student widget and the preview in the editing form.
 *
 * @module     qtype_graphplot/local/overlay
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {functionOfX} from 'qtype_graphplot/expression';
import {cls, plainText} from 'qtype_graphplot/graph_engine';
import {clipPolygon, lineInView, viewport} from 'qtype_graphplot/local/geometry';
import {boxGeometry} from 'qtype_graphplot/local/modes/boxplot';

/** @type {number} Columns and rows used to draw regions with curved boundaries. */
const GRID = 120;

/**
 * Write a layer label next to the last visible point of a line.
 *
 * @param {GraphEngine} engine the graph
 * @param {number[][]} points points of the line
 * @param {string} label the label
 */
const drawLabel = (engine, points, label) => {
    const {ymin, ymax} = engine.axis;
    const visible = points.filter(([, y]) => y >= ymin && y <= ymax);
    if (label === '' || !visible.length) {
        return;
    }
    const [x, y] = visible[visible.length - 1];
    const {left, right, top} = engine.plot;
    const px = engine.toX(x);
    const atend = px > (left + right) / 2;
    engine.element('text', {
        x: px + (atend ? -6 : 6),
        y: Math.max(top + 14, engine.toY(y) - 8),
        'text-anchor': atend ? 'end' : 'start',
        'class': cls('reference-label'),
    }, engine.plotarea, plainText(label));
};

/**
 * Draw the reference layers.
 *
 * @param {GraphEngine} engine the graph
 * @param {Array<Object>} layers layers with type, style, label and data
 * @param {Object<string, number>} values random variable values
 */
export const drawLayers = (engine, layers, values) => {
    layers.forEach((layer) => {
        const names = 'reference reference-' + layer.style;
        if (layer.type === 'points') {
            layer.points.forEach(([x, y]) => engine.dot(x, y, 4, 'reference-point'));
            drawLabel(engine, layer.points, layer.label);
            return;
        }
        const points = layer.type === 'vline'
            ? [[layer.x, engine.axis.ymin], [layer.x, engine.axis.ymax]]
            : engine.sample(functionOfX(layer.expr, values));
        engine.line(points, names);
        drawLabel(engine, points, layer.label);
    });
};

/**
 * Whether a value satisfies "value op 0".
 *
 * @param {number} value the value
 * @param {string} op comparison operator
 * @returns {boolean}
 */
const holds = (value, op) => {
    switch (op) {
        case '<': return value < 0;
        case '<=': return value <= 0;
        case '>': return value > 0;
        default: return value >= 0;
    }
};

/**
 * Fill the area where every inequality holds.
 *
 * @param {GraphEngine} engine the graph
 * @param {Array<Object>} inequalities parsed inequalities
 */
const drawRegion = (engine, inequalities) => {
    if (inequalities.every((inequality) => inequality.linear)) {
        const area = inequalities.reduce(
            (polygon, {linear, op}) => clipPolygon(polygon, linear, op.startsWith('>')),
            viewport(engine.axis)
        );
        engine.polygon(area, 'target target-region target-area');
    } else {
        // Curved boundaries: join the cells of a fine grid to one path of horizontal runs.
        const {left, top, width, height} = engine.plot;
        let data = '';
        for (let row = 0; row < GRID; row++) {
            const y = engine.valueAt('y', 1 - (row + 0.5) / GRID);
            let start = null;
            for (let column = 0; column <= GRID; column++) {
                const x = engine.valueAt('x', (column + 0.5) / GRID);
                const inside = column < GRID && inequalities.every(({g, op}) => holds(g(x, y), op));
                if (inside && start === null) {
                    start = column;
                } else if (!inside && start !== null) {
                    data += `M${left + start * width / GRID} ${top + row * height / GRID}`
                        + `h${(column - start) * width / GRID}v${height / GRID}h${(start - column) * width / GRID}z`;
                    start = null;
                }
            }
        }
        engine.element('path', {d: data, 'class': cls('target target-region target-area')}, engine.plotarea);
    }
    inequalities.filter((inequality) => inequality.linear).forEach(({linear, op}) => {
        engine.segment(lineInView(linear, engine.axis), op.length === 1 ? 'target' : 'target target-solid');
    });
};

/**
 * Draw one element of the answer key.
 *
 * @param {GraphEngine} engine the graph
 * @param {Object} target the element
 * @param {Object<string, number>} values random variable values
 */
export const drawTarget = (engine, target, values) => {
    switch (target.type) {
        case 'point': {
            const {x, y, tolerance} = target;
            const toly = target.tolerancey ?? null;
            if (tolerance > 0 && toly !== null) {
                // Separate x and y tolerances give a box.
                engine.polygon([[x - tolerance, y - toly], [x + tolerance, y - toly], [x + tolerance, y + toly],
                    [x - tolerance, y + toly]], 'target target-region');
            } else if (tolerance > 0) {
                const angles = Array.from({length: 48}, (unused, i) => 2 * Math.PI * i / 48);
                const circle = angles.map((t) => [x + tolerance * Math.cos(t), y + tolerance * Math.sin(t)]);
                engine.polygon(circle, 'target target-region');
            }
            engine.dot(x, y, 6, 'target target-point');
            break;
        }
        case 'vector':
            engine.arrow(target.coords, 'target', 'target target-point');
            break;
        case 'segment':
        case 'ray': {
            const [x1, y1, x2, y2] = target.coords;
            if (target.type === 'ray') {
                engine.ray(target.coords, 'target');
            } else {
                engine.segment([[x1, y1], [x2, y2]], 'target');
            }
            engine.dot(x1, y1, 5, 'target target-point');
            engine.dot(x2, y2, 5, 'target target-point');
            break;
        }
        case 'equation': {
            const points = engine.sample(functionOfX(target.expr, values), target.from, target.to);
            if (target.band > 0) {
                const defined = points.filter(([, y]) => Number.isFinite(y));
                const lower = defined.map(([x, y]) => [x, y - target.band]).reverse();
                const outline = engine.path([...defined.map(([x, y]) => [x, y + target.band]), ...lower]);
                // A function with gaps has no simple outline, so only the curve is drawn.
                if (defined.length === points.length && outline.lastIndexOf('M') === 0) {
                    engine.element('path', {d: outline + 'Z', 'class': cls('target-band')}, engine.plotarea);
                }
            }
            engine.line(points, 'target');
            break;
        }
        case 'bar': {
            if (engine.chart === 'pie') {
                // Pie modes draw the whole model answer instead.
                break;
            }
            if (engine.chart === 'boxplot') {
                const {left, right} = boxGeometry(engine);
                const y = engine.toY(engine.clamp('y', target.value));
                engine.element('line', {x1: left - 10, x2: right + 10, y1: y, y2: y, 'class': cls('target')}, engine.plotarea);
                break;
            }
            const slot = engine.barSlot(target.index, engine.barlabels.length);
            const [y, base] = [engine.toY(target.value), engine.toY(engine.baseline())];
            engine.element('rect', {
                x: slot.x,
                width: slot.width,
                y: Math.min(y, base),
                height: Math.max(1, Math.abs(base - y)),
                'class': cls('target'),
            }, engine.plotarea);
            break;
        }
        case 'region':
            drawRegion(engine, target.inequalities);
            break;
    }
};

/**
 * Draw a numbered marker that matches a feedback callout.
 *
 * @param {GraphEngine} engine the graph
 * @param {number[]} position [x, y] in graph units
 * @param {number} number the number
 */
export const drawMarker = (engine, position, number) => {
    const [x, y] = position.map(Number);
    if (!Number.isFinite(x)) {
        return;
    }
    const {left, right, top, bottom} = engine.plot;
    const value = position[1] !== null && Number.isFinite(y) ? engine.toY(y) : (top + bottom) / 2;
    // Beside the marked spot, so that the element itself stays visible.
    const cx = Math.max(left + 10, Math.min(right - 10, engine.toX(x) + 15));
    const cy = Math.max(top + 10, Math.min(bottom - 10, value - 15));
    const group = engine.element('g', {'class': cls('marker')}, engine.top);
    engine.element('circle', {cx, cy, r: 9}, group);
    engine.element('text', {x: cx, y: cy}, group, String(number));
};
