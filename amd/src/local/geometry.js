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
 * Geometry helpers for regions and sketched strokes.
 *
 * @module     qtype_graphplot/local/geometry
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Line through both ends of a segment as [a, b, c] with ax + by + c = 0, as in graph::region_function().
 *
 * @param {number[]} segment [x1, y1, x2, y2]
 * @returns {number[]}
 */
export const lineOf = ([x1, y1, x2, y2]) => {
    const a = y2 - y1;
    const b = x1 - x2;
    return [a, b, -(a * x1 + b * y1)];
};

/**
 * On which side of each line a point lies.
 *
 * @param {number[][]} lines lines as [a, b, c]
 * @param {number} x x coordinate
 * @param {number} y y coordinate
 * @returns {boolean[]}
 */
export const sides = (lines, x, y) => lines.map(([a, b, c]) => a * x + b * y + c >= 0);

/**
 * Part of a convex polygon on one side of a line.
 *
 * @param {number[][]} polygon corners
 * @param {number[]} line line as [a, b, c]
 * @param {boolean} positive keep the side where ax + by + c is positive
 * @returns {number[][]}
 */
export const clipPolygon = (polygon, [a, b, c], positive) => {
    const value = ([x, y]) => (a * x + b * y + c) * (positive ? 1 : -1);
    const result = [];
    polygon.forEach((p, i) => {
        const q = polygon[(i + 1) % polygon.length];
        const vp = value(p);
        const vq = value(q);
        if (vp >= 0) {
            result.push(p);
        }
        if ((vp > 0 && vq < 0) || (vp < 0 && vq > 0)) {
            const t = vp / (vp - vq);
            result.push([p[0] + t * (q[0] - p[0]), p[1] + t * (q[1] - p[1])]);
        }
    });
    return result;
};

/**
 * Corners of the visible area.
 *
 * @param {Object} axis axis settings
 * @returns {number[][]}
 */
export const viewport = (axis) => [
    [axis.xmin, axis.ymin], [axis.xmax, axis.ymin], [axis.xmax, axis.ymax], [axis.xmin, axis.ymax],
];

/**
 * The part of a line that crosses the visible area.
 *
 * @param {number[]} line line as [a, b, c]
 * @param {Object} axis axis settings
 * @returns {number[][]} two points, or an empty list when the line is outside
 */
export const lineInView = ([a, b, c], axis) => {
    const inside = (v, min, max) => v >= min - 1e-9 * (max - min) && v <= max + 1e-9 * (max - min);
    const found = [];
    if (b !== 0) {
        [axis.xmin, axis.xmax].forEach((x) => found.push([x, -(a * x + c) / b]));
    }
    if (a !== 0) {
        [axis.ymin, axis.ymax].forEach((y) => found.push([-(b * y + c) / a, y]));
    }
    const hits = found.filter(([x, y]) => inside(x, axis.xmin, axis.xmax) && inside(y, axis.ymin, axis.ymax));
    if (hits.length < 2) {
        return [];
    }
    // A line through a corner is found twice, so use the two hits that are furthest apart.
    const distance = (p) => Math.abs(p[0] - hits[0][0]) / (axis.xmax - axis.xmin)
        + Math.abs(p[1] - hits[0][1]) / (axis.ymax - axis.ymin);
    const far = hits.reduce((best, p) => (distance(p) > distance(best) ? p : best));
    return [hits[0], far];
};

/**
 * Height of a stroke at x by linear interpolation.
 *
 * @param {number[][]} stroke points sorted by x
 * @param {number} x x coordinate
 * @returns {number}
 */
const strokeAt = (stroke, x) => {
    const i = Math.max(1, stroke.findIndex((p) => p[0] >= x));
    const [p, q] = [stroke[i - 1], stroke[i]];
    return q[0] === p[0] ? q[1] : p[1] + (x - p[0]) / (q[0] - p[0]) * (q[1] - p[1]);
};

/**
 * Remove the part of every stroke between two x values, splitting strokes where needed.
 *
 * @param {number[][][]} strokes strokes with points sorted by x
 * @param {number} from start of the range
 * @param {number} to end of the range
 * @returns {number[][][]}
 */
export const cutStrokes = (strokes, from, to) => strokes.flatMap((stroke) => {
    const [first, last] = [stroke[0][0], stroke[stroke.length - 1][0]];
    if (last <= from || first >= to) {
        return [stroke];
    }
    const parts = [];
    if (first < from) {
        parts.push([...stroke.filter((p) => p[0] < from), [from, strokeAt(stroke, from)]]);
    }
    if (last > to) {
        parts.push([[to, strokeAt(stroke, to)], ...stroke.filter((p) => p[0] > to)]);
    }
    return parts;
});

/**
 * Ramer-Douglas-Peucker simplification.
 *
 * @param {number[][]} points points
 * @param {number} tolerance largest allowed distance
 * @returns {number[][]}
 */
const simplify = (points, tolerance) => {
    const keep = new Set([0, points.length - 1]);
    const stack = [[0, points.length - 1]];
    while (stack.length) {
        const [start, end] = stack.pop();
        const [a, b, c] = lineOf([...points[start], ...points[end]]);
        const length = Math.hypot(a, b) || 1;
        let worst = tolerance;
        let split = -1;
        for (let i = start + 1; i < end; i++) {
            const distance = Math.abs(a * points[i][0] + b * points[i][1] + c) / length;
            if (distance > worst) {
                worst = distance;
                split = i;
            }
        }
        if (split > 0) {
            keep.add(split);
            stack.push([start, split], [split, end]);
        }
    }
    return points.filter((p, i) => keep.has(i));
};

/**
 * Smooth a freehand stroke and reduce it to a small number of points.
 *
 * @param {number[][]} points one point per pixel column, sorted by x
 * @param {number} limit largest number of points to return
 * @returns {number[][]}
 */
export const smoothStroke = (points, limit) => {
    const weights = [1, 4, 6, 4, 1];
    // The window shrinks towards the ends so that they stay where they were drawn.
    const blur = (ys) => ys.map((y, i) => {
        const reach = Math.min(2, i, ys.length - 1 - i);
        let sum = 0;
        let total = 0;
        for (let k = -reach; k <= reach; k++) {
            sum += weights[k + 2] * ys[i + k];
            total += weights[k + 2];
        }
        return sum / total;
    });
    const ys = blur(blur(blur(points.map((p) => p[1]))));
    const smooth = points.map((p, i) => [p[0], ys[i]]);
    let tolerance = 0.4;
    let result = simplify(smooth, tolerance);
    while (result.length > limit) {
        tolerance *= 1.5;
        result = simplify(smooth, tolerance);
    }
    return result;
};
