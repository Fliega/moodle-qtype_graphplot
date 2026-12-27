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
 * Drawing of box plots and pie charts, for the answer, the review and the preview of the author.
 *
 * These functions need a module of their own: a module with a default export passes on nothing else.
 *
 * @module     qtype_graphplot/local/charts
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {cls, formatNumber, plainText} from 'qtype_graphplot/graph_engine';

/** @type {number} Total of all slices. */
export const TOTAL = 100;

/**
 * Centre and radius of the pie in pixels.
 *
 * @param {GraphEngine} engine the graph
 * @returns {{cx: number, cy: number, r: number}}
 */
export const pieGeometry = (engine) => {
    const {left, top, width, height} = engine.plot;
    return {cx: left + width / 2, cy: top + height / 2, r: Math.max(20, Math.min(width, height) / 2 - 30)};
};

/**
 * Pixel position at a share of the way round, clockwise from the top.
 *
 * @param {Object} geometry centre and radius
 * @param {number} geometry.cx centre column
 * @param {number} geometry.cy centre row
 * @param {number} share from 0 to 100
 * @param {number} radius distance from the centre in pixels
 * @returns {number[]}
 */
export const around = ({cx, cy}, share, radius) => {
    const angle = 2 * Math.PI * share / TOTAL;
    return [cx + radius * Math.sin(angle), cy - radius * Math.cos(angle)];
};

/**
 * Running totals before each slice, and the full total at the end.
 *
 * @param {number[]} shares slice sizes
 * @returns {number[]}
 */
export const cumulative = (shares) => shares.reduce((sums, share) => [...sums, sums[sums.length - 1] + share], [0]);

/**
 * Draw a pie chart with its labels.
 *
 * @param {GraphEngine} engine the graph
 * @param {number[]} shares slice sizes in percent
 * @param {string[]} labels slice labels (formatted strings)
 * @param {Function} names class names of a slice, called with its number
 * @param {boolean} labelled whether to write the labels
 */
export const drawPie = (engine, shares, labels, names, labelled = true) => {
    const geometry = pieGeometry(engine);
    const {cx, cy, r} = geometry;
    const sums = cumulative(shares);
    shares.forEach((share, i) => {
        if (share <= 0) {
            return;
        }
        const [x1, y1] = around(geometry, sums[i], r);
        const [x2, y2] = around(geometry, sums[i + 1], r);
        const d = share >= TOTAL - 1e-6
            ? `M${cx - r} ${cy}a${r} ${r} 0 1 1 ${2 * r} 0a${r} ${r} 0 1 1 ${-2 * r} 0Z`
            : `M${cx} ${cy}L${x1} ${y1}A${r} ${r} 0 ${share > TOTAL / 2 ? 1 : 0} 1 ${x2} ${y2}Z`;
        engine.element('path', {d, 'class': cls(names(i))}, engine.plotarea);
    });
    if (!labelled) {
        return;
    }
    shares.forEach((share, i) => {
        // Small slices are labelled outside the pie.
        const [x, y] = around(geometry, (sums[i] + sums[i + 1]) / 2, share < 8 ? r + 16 : r * 0.62);
        const [name, size] = [plainText(labels[i]), `${formatNumber(share)} %`];
        const text = engine.element('text', {x, y, 'text-anchor': 'middle', 'dominant-baseline': 'central',
            'class': cls('slice-label')}, engine.top, `${name} ${size}`);
        // In a small pie the labels of neighbouring slices would run into each other: use two lines.
        if (share >= 8 && text.getComputedTextLength() > r * 0.9) {
            text.textContent = '';
            engine.element('tspan', {x, dy: '-0.6em'}, text, `${name} `);
            engine.element('tspan', {x, dy: '1.2em'}, text, size);
        }
    });
};

/** @type {number} Narrower plots have the box on the left, so that the labels fit beside it. */
const NARROW = 480;

/**
 * Where the box goes: at most 160 pixels wide, centred or on the left of a narrow plot.
 *
 * @param {GraphEngine} engine the graph
 * @returns {{left: number, right: number, centre: number, width: number}}
 */
export const boxGeometry = (engine) => {
    const width = Math.max(40, Math.min(160, engine.plot.width * 0.4));
    const centre = engine.plot.left + (engine.plot.width < NARROW ? width / 2 + 12 : engine.plot.width / 2);
    return {left: centre - width / 2, right: centre + width / 2, centre, width};
};

/**
 * Draw a box plot: whiskers from the minimum to Q1 and from Q3 to the maximum, the box and the median.
 *
 * @param {GraphEngine} engine the graph
 * @param {number[]} values minimum, Q1, median, Q3 and maximum
 * @param {string} names extra class names without prefix
 */
export const drawBoxPlot = (engine, values, names = '') => {
    const {left, width, centre} = boxGeometry(engine);
    const [min, q1, median, q3, max] = values.map((value) => engine.toY(engine.clamp('y', value)));
    const line = (x1, x2, y1, y2, kind) => engine.element('line', {x1, x2, y1, y2, 'class': cls(kind + names)}, engine.plotarea);
    line(centre, centre, min, q1, 'whisker');
    line(centre, centre, q3, max, 'whisker');
    line(centre - width / 4, centre + width / 4, min, min, 'whisker');
    line(centre - width / 4, centre + width / 4, max, max, 'whisker');
    const box = {x: left, width, y: Math.min(q1, q3), height: Math.max(1, Math.abs(q1 - q3)), 'class': cls('box' + names)};
    engine.element('rect', box, engine.plotarea);
    line(left, left + width, median, median, 'whisker box-median');
};
