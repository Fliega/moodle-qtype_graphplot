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
 * SVG graph: axes, grid, snapping, drawing primitives and draggable handles.
 *
 * The engine knows nothing about questions. Its owner passes a painter that is
 * called whenever the drawing has to be refreshed. Handles are matched by key
 * between refreshes, so the focused handle keeps the keyboard focus.
 *
 * @module     qtype_graphplot/graph_engine
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

const SVG = 'http://www.w3.org/2000/svg';

/** @type {number[]} Denominators tried for tick labels in multiples of pi. */
const PI_DENOMINATORS = [1, 2, 3, 4, 6, 8, 12];

/** @type {number} Most grid lines drawn per axis. */
const MAX_LINES = 400;

/** @type {number} Degrees between the labelled lines of a polar grid. */
const POLAR_MAJOR = 30;

/** @type {number} Degrees between the lines of a polar grid that points snap to. */
const POLAR_STEP = 15;

/**
 * Add the component prefix to class names.
 *
 * @param {string} names names separated by spaces
 * @returns {string}
 */
export const cls = (names) => names.split(' ').filter((name) => name !== '').map((name) => 'qtype_graphplot-' + name).join(' ');

/**
 * Text of a formatted string that may contain HTML entities.
 *
 * @param {string} html the string
 * @returns {string}
 */
export const plainText = (html) => new DOMParser().parseFromString(String(html ?? ''), 'text/html').body.textContent;

/**
 * Short text of a number.
 *
 * @param {number} value the number
 * @returns {string}
 */
export const formatNumber = (value) => String(Number(Number(value).toPrecision(6)) || 0);

/**
 * Text of a coordinate pair.
 *
 * @param {number} x x coordinate
 * @param {number} y y coordinate
 * @returns {string}
 */
export const formatPair = (x, y) => `(${formatNumber(x)}, ${formatNumber(y)})`;

/**
 * Tick label as a multiple of pi, or a plain number when there is no short fraction.
 *
 * @param {number} value the value
 * @returns {string}
 */
const piLabel = (value) => {
    const multiple = value / Math.PI;
    const denominator = PI_DENOMINATORS.find((d) => Math.abs(multiple * d - Math.round(multiple * d)) < 1e-6);
    const numerator = Math.round(multiple * denominator);
    if (denominator === undefined || numerator === 0) {
        return formatNumber(value);
    }
    const size = Math.abs(numerator) === 1 ? '' : Math.abs(numerator);
    return (numerator < 0 ? '-' : '') + size + 'π' + (denominator > 1 ? '/' + denominator : '');
};

/**
 * The graph.
 */
export class GraphEngine {
    /**
     * Constructor.
     *
     * @param {HTMLElement} container element that holds the SVG
     * @param {Object} axis axis settings as resolved by the server
     * @param {Object} options settings
     * @param {Function} options.painter draws the content, called with the engine
     * @param {string[]} [options.barlabels] labels that replace the x ticks
     * @param {string} [options.chart] bars, boxplot or pie for bar questions
     */
    constructor(container, axis, {painter, barlabels = null, chart = null}) {
        this.container = container;
        this.painter = painter;
        this.chart = chart;
        this.handles = new Map();
        this.svg = this.element('svg', {direction: 'ltr'});
        // Polar grid lines are clipped at the edge of the plot area like the content.
        this.backdrop = this.element('svg', {overflow: 'hidden', 'aria-hidden': 'true'}, this.svg);
        this.frame = this.element('g', {'aria-hidden': 'true'}, this.svg);
        // The nested svg clips curves at the edge of the plot area.
        this.plotarea = this.element('svg', {overflow: 'hidden', 'aria-hidden': 'true'}, this.svg);
        this.handlelayer = this.element('g', {}, this.svg);
        this.top = this.element('g', {'aria-hidden': 'true'}, this.svg);
        this.hover = this.element('g', {'aria-hidden': 'true'}, this.svg);
        container.replaceChildren(this.svg);
        this.setAxis(axis, barlabels);
        new ResizeObserver(() => {
            if (container.clientWidth !== this.width || container.clientHeight !== this.height) {
                this.layout();
            }
        }).observe(container);
    }

    /**
     * Create an SVG element.
     *
     * @param {string} name element name
     * @param {Object} attributes attributes
     * @param {Element|null} parent parent element
     * @param {string|null} text text content
     * @returns {SVGElement}
     */
    element(name, attributes = {}, parent = null, text = null) {
        const node = document.createElementNS(SVG, name);
        Object.entries(attributes).forEach(([key, value]) => node.setAttribute(key, value));
        if (text !== null) {
            node.textContent = text;
        }
        if (parent) {
            parent.append(node);
        }
        return node;
    }

    /**
     * Use new axis settings and redraw everything.
     *
     * @param {Object} axis axis settings
     * @param {string[]|null} barlabels labels that replace the x ticks
     * @param {string|null} chart chart type of a bar question
     */
    setAxis(axis, barlabels = null, chart = this.chart) {
        this.axis = axis;
        this.barlabels = barlabels;
        this.chart = chart;
        this.layout();
    }

    /**
     * Whether the grid is polar.
     *
     * @returns {boolean}
     */
    get polar() {
        return this.axis.grid === 'polar';
    }

    /**
     * Measure the container, then draw the frame and the content.
     */
    layout() {
        const {axis} = this;
        this.width = this.container.clientWidth;
        this.height = this.container.clientHeight;
        // Hidden containers have no size yet; the resize observer draws again once they are shown.
        const width = this.width || 640;
        const height = this.height || 480;
        this.svg.setAttribute('viewBox', `0 0 ${width} ${height}`);

        // A pie chart has no axes.
        const bare = this.chart === 'pie';
        const yticks = bare ? [] : this.ticks('y');
        const longest = Math.max(1, ...yticks.map((tick) => (tick.label ?? '').length));
        const left = bare ? 12 : 12 + 7 * longest + (axis.ylabel ? 18 : 0);
        const bottom = height - (bare ? 12 : 24 + (axis.xlabel ? 18 : 0));
        this.plot = {left, top: 12, right: width - (bare ? 12 : 16), bottom};
        // A container that is still being laid out can be narrower than the labels.
        this.plot.width = Math.max(1, this.plot.right - left);
        this.plot.height = Math.max(1, bottom - this.plot.top);
        const {top, right} = this.plot;
        const box = {x: left, y: top, width: this.plot.width, height: this.plot.height};
        [this.plotarea, this.backdrop].forEach((area) => {
            Object.entries(box).forEach(([key, value]) => area.setAttribute(key, value));
            area.setAttribute('viewBox', Object.values(box).join(' '));
        });

        this.frame.replaceChildren();
        this.backdrop.replaceChildren();
        if (bare) {
            this.refresh();
            return;
        }
        if (this.polar) {
            this.drawPolarGrid();
        }
        this.drawYTicks(yticks);
        if (this.barlabels) {
            this.drawBarLabels();
        } else {
            this.drawXTicks(this.ticks('x'));
        }
        this.drawAxes();
        if (axis.xlabel) {
            this.element('text', {x: (left + right) / 2, y: height - 6, 'text-anchor': 'middle', 'class': cls('axis-label')},
                this.frame, plainText(axis.xlabel));
        }
        if (axis.ylabel) {
            const y = (top + bottom) / 2;
            this.element('text', {x: 14, y, transform: `rotate(-90 14 ${y})`, 'text-anchor': 'middle', 'class': cls('axis-label')},
                this.frame, plainText(axis.ylabel));
        }
        this.refresh();
    }

    /**
     * Grid lines of an axis.
     *
     * @param {string} name x or y
     * @returns {Array<{value: number, label: ?string, index: number}>} minor lines have no label
     */
    ticks(name) {
        const {[name + 'min']: min, [name + 'max']: max, [name + 'step']: step, [name + 'minor']: minor} = this.axis;
        const scale = this.axis[name + 'scale'];
        if (scale === 'log') {
            return this.logTicks(min, max);
        }
        const divisions = minor + 1;
        const first = Math.ceil(min / step * divisions - 1e-9);
        const last = Math.min(Math.floor(max / step * divisions + 1e-9), first + MAX_LINES);
        const ticks = [];
        for (let i = first; i <= last; i++) {
            const value = i * step / divisions;
            const major = i % divisions === 0;
            const label = scale === 'pi' ? piLabel(value) : formatNumber(value);
            ticks.push({value, label: major ? label : null, index: i / divisions});
        }
        return ticks;
    }

    /**
     * Grid lines of a logarithmic axis: labels at powers of ten, thin lines between them.
     *
     * @param {number} min minimum
     * @param {number} max maximum
     * @returns {Array<{value: number, label: ?string, index: number}>}
     */
    logTicks(min, max) {
        const ticks = [];
        const decades = Math.floor(Math.log10(max) + 1e-9) - Math.ceil(Math.log10(min) - 1e-9) + 1;
        for (let e = Math.floor(Math.log10(min) + 1e-9); e <= Math.log10(max) + 1e-9; e++) {
            for (let m = 1; m <= 9; m++) {
                const value = Number((m * Math.pow(10, e)).toPrecision(12));
                if (value >= min * (1 - 1e-9) && value <= max * (1 + 1e-9)) {
                    const labelled = m === 1 || (decades < 2 && (m === 2 || m === 5));
                    ticks.push({value, label: labelled ? formatNumber(value) : null, index: m === 1 ? e : 0});
                }
            }
        }
        return ticks;
    }

    /**
     * Draw the horizontal grid lines and their labels.
     *
     * @param {Array<Object>} ticks grid lines
     */
    drawYTicks(ticks) {
        const {left, right} = this.plot;
        const skip = this.labelInterval(ticks, (tick) => this.toY(tick.value), () => 14);
        ticks.forEach((tick) => {
            const y = this.toY(tick.value);
            this.gridLine({x1: left, x2: right, y1: y, y2: y}, tick);
            if (tick.label !== null && tick.index % skip === 0) {
                const attributes = {x: left - 6, y, 'text-anchor': 'end', 'dominant-baseline': 'central'};
                attributes.class = cls('tick-label');
                this.element('text', attributes, this.frame, tick.label);
            }
        });
    }

    /**
     * Draw the vertical grid lines and their labels.
     *
     * @param {Array<Object>} ticks grid lines
     */
    drawXTicks(ticks) {
        const {top, bottom} = this.plot;
        const skip = this.labelInterval(ticks, (tick) => this.toX(tick.value), (tick) => 7 * tick.label.length + 8);
        ticks.forEach((tick) => {
            const x = this.toX(tick.value);
            this.gridLine({x1: x, x2: x, y1: top, y2: bottom}, tick);
            if (tick.label !== null && tick.index % skip === 0) {
                const attributes = {x, y: bottom + 16, 'text-anchor': 'middle', 'class': cls('tick-label')};
                this.element('text', attributes, this.frame, tick.label);
            }
        });
    }

    /**
     * Label every n-th grid line so that labels do not overlap.
     *
     * @param {Array<Object>} ticks grid lines
     * @param {Function} position position of a line in pixels
     * @param {Function} size space a label needs in pixels
     * @returns {number}
     */
    labelInterval(ticks, position, size) {
        const labelled = ticks.filter((tick) => tick.label !== null);
        if (labelled.length < 2) {
            return 1;
        }
        const spacing = Math.abs(position(labelled[1]) - position(labelled[0]));
        const needed = Math.ceil(Math.max(...labelled.map(size)) / Math.max(spacing, 0.1));
        return [1, 2, 5, 10, 20, 50, 100].find((n) => n >= needed) ?? 200;
    }

    /**
     * Draw one grid line.
     *
     * @param {Object} ends line coordinates
     * @param {Object} tick the grid line
     */
    gridLine(ends, tick) {
        if (!this.polar) {
            this.element('line', {...ends, 'class': cls('grid' + (tick.label === null ? ' grid-minor' : ''))}, this.frame);
        }
    }

    /**
     * Draw circles around the origin, one x grid step apart, and lines through it every 15 degrees.
     */
    drawPolarGrid() {
        const {xmin, xmax, ymin, ymax, xstep, xminor} = this.axis;
        const reach = Math.max(...[[xmin, ymin], [xmin, ymax], [xmax, ymin], [xmax, ymax]].map(([x, y]) => Math.hypot(x, y)));
        const divisions = xminor + 1;
        const count = Math.min(MAX_LINES, Math.ceil(reach / xstep * divisions));
        const [cx, cy] = [this.toX(0), this.toY(0)];
        for (let i = 1; i <= count; i++) {
            const r = i * xstep / divisions;
            this.element('ellipse', {cx, cy, rx: this.toX(r) - cx, ry: cy - this.toY(r),
                'class': cls('grid' + (i % divisions ? ' grid-minor' : ''))}, this.backdrop);
        }
        for (let degrees = 0; degrees < 360; degrees += POLAR_STEP) {
            const angle = degrees * Math.PI / 180;
            this.element('line', {x1: cx, y1: cy, x2: this.toX(reach * Math.cos(angle)), y2: this.toY(reach * Math.sin(angle)),
                'class': cls('grid' + (degrees % POLAR_MAJOR ? ' grid-minor' : ''))}, this.backdrop);
        }
    }

    /**
     * Radius and angle in degrees (0 to 360) of a point.
     *
     * @param {number} x x coordinate
     * @param {number} y y coordinate
     * @returns {{r: number, theta: number}}
     */
    toPolar(x, y) {
        const theta = Math.atan2(y, x) * 180 / Math.PI;
        return {r: Math.hypot(x, y), theta: theta < -1e-9 ? theta + 360 : Math.max(0, theta)};
    }

    /**
     * The point at a radius and an angle, or null when it is outside the visible range.
     *
     * @param {number} r radius
     * @param {number} theta angle in degrees
     * @returns {number[]|null}
     */
    fromPolar(r, theta) {
        const angle = theta * Math.PI / 180;
        const point = [this.tidy('x', r * Math.cos(angle)), this.tidy('y', r * Math.sin(angle))];
        const inside = Math.abs(point[0] - r * Math.cos(angle)) < 1e-3 * this.axis.xstep
            && Math.abs(point[1] - r * Math.sin(angle)) < 1e-3 * this.axis.ystep;
        return inside ? point : null;
    }

    /**
     * Move a point to the nearest snap position, on circles and lines for a polar grid.
     *
     * @param {number} x x coordinate
     * @param {number} y y coordinate
     * @returns {number[]}
     */
    snapPoint(x, y) {
        if (!this.polar || this.axis.snap === 'free') {
            return [this.snap('x', x), this.snap('y', y)];
        }
        const {r, theta} = this.toPolar(x, y);
        const [rstep, astep] = [this.snapStep('x'), POLAR_STEP / (this.axis.snap === 'grid' ? 1 : 2)];
        let radius = Math.round(r / rstep) * rstep;
        // Step inwards until the point is visible.
        while (radius > 0) {
            const point = this.fromPolar(radius, Math.round(theta / astep) * astep);
            if (point) {
                return point;
            }
            radius -= rstep;
        }
        return [this.snap('x', 0), this.snap('y', 0)];
    }

    /**
     * Next position of a point for an arrow key. On a polar grid left and right
     * turn around the origin and up and down move outwards and inwards.
     *
     * @param {number} x x coordinate
     * @param {number} y y coordinate
     * @param {number} dx horizontal direction
     * @param {number} dy vertical direction
     * @param {boolean} fine small steps
     * @returns {number[]}
     */
    stepPoint(x, y, dx, dy, fine) {
        if (!this.polar) {
            return [this.step('x', x, dx, fine), this.step('y', y, dy, fine)];
        }
        const {r, theta} = this.toPolar(x, y);
        const free = fine || this.axis.snap === 'free';
        const astep = fine ? 1 : POLAR_STEP / (this.axis.snap === 'half' ? 2 : 1);
        const rstep = fine ? this.axis.xstep / 10 : this.snapStep('x');
        const round = (value, step) => (free ? value : Math.round(value / step) * step);
        const radius = Math.max(0, round(r + dy * rstep, rstep));
        const angle = round(theta + dx * astep, astep);
        return this.fromPolar(radius, angle) ?? [x, y];
    }

    /**
     * Draw the labels under the bars.
     */
    drawBarLabels() {
        const count = this.barlabels.length;
        this.barlabels.forEach((label, i) => {
            const slot = this.barSlot(i, count);
            const text = plainText(label);
            const room = Math.max(1, Math.floor(slot.pitch / 7));
            const node = this.element('text',
                {x: slot.x + slot.width / 2, y: this.plot.bottom + 16, 'text-anchor': 'middle', 'class': cls('bar-label')},
                this.frame, text.length > room ? text.slice(0, Math.max(1, room - 1)) + '…' : text);
            this.element('title', {}, node, text);
        });
    }

    /**
     * Draw the axes at zero, or at the edge when zero is not visible.
     */
    drawAxes() {
        const {left, right, top, bottom} = this.plot;
        const y = this.toY(this.baseline());
        const {xmin, xmax, xscale} = this.axis;
        const x = !this.barlabels && xscale !== 'log' && xmin < 0 && xmax >= 0 ? this.toX(0) : left;
        this.element('line', {x1: left, x2: right, y1: y, y2: y, 'class': cls('axis')}, this.frame);
        this.element('line', {x1: x, x2: x, y1: top, y2: bottom, 'class': cls('axis')}, this.frame);
    }

    /**
     * The y value of the horizontal axis, where bars start.
     *
     * @returns {number}
     */
    baseline() {
        return this.axis.yscale === 'log' ? this.axis.ymin : this.clamp('y', 0);
    }

    /**
     * Position and width of a bar in pixels.
     *
     * @param {number} index bar number from 0
     * @param {number} count number of bars
     * @returns {{x: number, width: number, pitch: number}}
     */
    barSlot(index, count) {
        const pitch = this.plot.width / Math.max(1, count);
        return {x: this.plot.left + pitch * (index + 0.12), width: pitch * 0.76, pitch};
    }

    /**
     * Position of a value along an axis, from 0 to 1.
     *
     * @param {string} name x or y
     * @param {number} value the value
     * @returns {number}
     */
    fraction(name, value) {
        const {[name + 'min']: min, [name + 'max']: max, [name + 'scale']: scale} = this.axis;
        return scale === 'log' ? Math.log(value / min) / Math.log(max / min) : (value - min) / (max - min);
    }

    /**
     * Value at a position along an axis.
     *
     * @param {string} name x or y
     * @param {number} fraction position from 0 to 1
     * @returns {number}
     */
    valueAt(name, fraction) {
        const {[name + 'min']: min, [name + 'max']: max, [name + 'scale']: scale} = this.axis;
        return scale === 'log' ? min * Math.pow(max / min, fraction) : min + fraction * (max - min);
    }

    /**
     * Pixel column of an x value.
     *
     * @param {number} x the value
     * @returns {number}
     */
    toX(x) {
        return this.plot.left + this.fraction('x', x) * this.plot.width;
    }

    /**
     * Pixel row of a y value.
     *
     * @param {number} y the value
     * @returns {number}
     */
    toY(y) {
        return this.plot.bottom - this.fraction('y', y) * this.plot.height;
    }

    /**
     * The x value of a pixel column.
     *
     * @param {number} px pixel column
     * @returns {number}
     */
    fromX(px) {
        return this.valueAt('x', (px - this.plot.left) / this.plot.width);
    }

    /**
     * The y value of a pixel row.
     *
     * @param {number} py pixel row
     * @returns {number}
     */
    fromY(py) {
        return this.valueAt('y', (this.plot.bottom - py) / this.plot.height);
    }

    /**
     * Keep a value inside the visible range.
     *
     * @param {string} name x or y
     * @param {number} value the value
     * @returns {number}
     */
    clamp(name, value) {
        return Math.min(this.axis[name + 'max'], Math.max(this.axis[name + 'min'], value));
    }

    /**
     * Round a value to a precision well below one pixel.
     *
     * @param {string} name x or y
     * @param {number} value the value
     * @returns {number}
     */
    tidy(name, value) {
        if (this.axis[name + 'scale'] === 'log') {
            return this.clamp(name, Number(value.toPrecision(4)));
        }
        const range = this.axis[name + 'max'] - this.axis[name + 'min'];
        const decimals = Math.min(6, Math.max(0, 4 - Math.floor(Math.log10(range))));
        return this.clamp(name, Number(value.toFixed(decimals)));
    }

    /**
     * Distance between snap positions on a linear axis.
     *
     * @param {string} name x or y
     * @returns {number}
     */
    snapStep(name) {
        return this.axis[name + 'step'] / (this.axis.snap === 'grid' ? 1 : 2);
    }

    /**
     * Move a value to the nearest snap position.
     *
     * @param {string} name x or y
     * @param {number} value the value
     * @returns {number}
     */
    snap(name, value) {
        if (this.axis.snap === 'free') {
            return this.tidy(name, value);
        }
        const {[name + 'min']: min, [name + 'max']: max, [name + 'scale']: scale} = this.axis;
        if (scale === 'log') {
            const decade = Math.pow(10, Math.floor(Math.log10(value) + 1e-9));
            const parts = this.axis.snap === 'grid' ? 1 : 2;
            return this.clamp(name, Number((Math.round(value / decade * parts) / parts * decade).toPrecision(6)));
        }
        const step = this.snapStep(name);
        let index = Math.round(value / step);
        if (index * step > max + 1e-9 * step) {
            index--;
        }
        if (index * step < min - 1e-9 * step) {
            index++;
        }
        return this.clamp(name, Number((index * step).toFixed(6)));
    }

    /**
     * Next value for an arrow key.
     *
     * @param {string} name x or y
     * @param {number} value current value
     * @param {number} direction -1, 0 or 1
     * @param {boolean} fine use a tenth of a grid step
     * @returns {number}
     */
    step(name, value, direction, fine) {
        if (direction === 0) {
            return value;
        }
        if (this.axis[name + 'scale'] === 'log') {
            if (fine || this.axis.snap === 'free') {
                return this.clamp(name, Number((value * Math.pow(10, direction * (fine ? 0.01 : 0.1))).toPrecision(4)));
            }
            const below = direction < 0 ? value * (1 - 1e-6) : value;
            const decade = Math.pow(10, Math.floor(Math.log10(below) + 1e-9));
            return this.snap(name, value + direction * decade / (this.axis.snap === 'grid' ? 1 : 2));
        }
        if (fine) {
            return this.clamp(name, Number((value + direction * this.axis[name + 'step'] / 10).toFixed(6)));
        }
        return this.snap(name, value + direction * this.snapStep(name));
    }

    /**
     * Pointer position in pixels and in graph units, plain and snapped.
     *
     * @param {PointerEvent} event the event
     * @returns {{px: number, py: number, x: number, y: number, sx: number, sy: number}}
     */
    position(event) {
        const box = this.svg.getBoundingClientRect();
        const {left, right, top, bottom} = this.plot;
        const px = Math.min(right, Math.max(left, (event.clientX - box.left) * (this.width || 640) / box.width));
        const py = Math.min(bottom, Math.max(top, (event.clientY - box.top) * (this.height || 480) / box.height));
        const x = this.tidy('x', this.fromX(px));
        const y = this.tidy('y', this.fromY(py));
        const [sx, sy] = this.snapPoint(this.fromX(px), this.fromY(py));
        return {px, py, x, y, sx, sy};
    }

    /**
     * Draw the content again.
     */
    refresh() {
        this.plotarea.replaceChildren();
        this.top.replaceChildren();
        this.handles.forEach((handle) => {
            handle.used = false;
        });
        this.painter(this);
        this.handles.forEach((handle, key) => {
            if (!handle.used) {
                handle.node.remove();
                this.handles.delete(key);
            }
        });
    }

    /**
     * Path data for points in graph units, interrupted where a value is undefined.
     *
     * @param {number[][]} points the points
     * @returns {string}
     */
    path(points) {
        const limit = 20 * this.plot.height;
        let data = '';
        let last = null;
        points.forEach(([x, y]) => {
            const px = this.toX(x);
            const py = Math.max(-limit, Math.min(limit, this.toY(y)));
            if (!Number.isFinite(px) || !Number.isFinite(py)) {
                last = null;
                return;
            }
            // A jump over the whole plot between two samples is a pole, not a line.
            const jump = last !== null && Math.abs(py - last) > 3 * this.plot.height && points.length > 50;
            data += `${last === null || jump ? 'M' : 'L'}${px.toFixed(2)} ${py.toFixed(2)}`;
            last = py;
        });
        return data;
    }

    /**
     * Draw a line through points.
     *
     * @param {number[][]} points points in graph units
     * @param {string} names class names without prefix
     * @returns {SVGElement}
     */
    line(points, names) {
        return this.element('path', {d: this.path(points), 'class': cls(names)}, this.plotarea);
    }

    /**
     * Values of a function across the visible range or part of it.
     *
     * @param {Function} fn function of x
     * @param {number|null} from start, or null for the left edge
     * @param {number|null} to end, or null for the right edge
     * @returns {number[][]}
     */
    sample(fn, from = null, to = null) {
        const start = this.fraction('x', this.clamp('x', from ?? this.axis.xmin));
        const end = this.fraction('x', this.clamp('x', to ?? this.axis.xmax));
        const count = Math.max(60, Math.round(this.plot.width * (end - start)));
        return Array.from({length: count + 1}, (unused, i) => {
            const x = this.valueAt('x', start + (end - start) * i / count);
            return [x, fn(x)];
        });
    }

    /**
     * Fill a polygon.
     *
     * @param {number[][]} points corners in graph units
     * @param {string} names class names without prefix
     */
    polygon(points, names) {
        if (points.length < 3) {
            return;
        }
        // Straight edges are curved on logarithmic axes.
        const parts = this.axis.xscale === 'log' || this.axis.yscale === 'log' ? 40 : 1;
        const outline = points.flatMap((p, i) => {
            const q = points[(i + 1) % points.length];
            return Array.from({length: parts}, (unused, k) => [p[0] + (q[0] - p[0]) * k / parts, p[1] + (q[1] - p[1]) * k / parts]);
        });
        this.element('path', {d: this.path(outline) + 'Z', 'class': cls(names)}, this.plotarea);
    }

    /**
     * Draw a straight line between two points in graph units.
     *
     * @param {number[][]} ends both ends
     * @param {string} names class names without prefix
     */
    segment(ends, names) {
        if (ends.length === 2) {
            const [[x1, y1], [x2, y2]] = ends;
            const parts = this.axis.xscale === 'log' || this.axis.yscale === 'log' ? 40 : 1;
            const points = Array.from({length: parts + 1}, (unused, k) => [x1 + (x2 - x1) * k / parts, y1 + (y2 - y1) * k / parts]);
            this.line(points, names);
        }
    }

    /**
     * Draw a ray from its start through a second point to the edge of the graph.
     *
     * @param {number[]} coords [x1, y1, x2, y2]
     * @param {string} names class names without prefix
     */
    ray([x1, y1, x2, y2], names) {
        const [dx, dy] = [x2 - x1, y2 - y1];
        const {xmin, xmax, ymin, ymax} = this.axis;
        const exits = [];
        if (dx !== 0) {
            exits.push(((dx > 0 ? xmax : xmin) - x1) / dx);
        }
        if (dy !== 0) {
            exits.push(((dy > 0 ? ymax : ymin) - y1) / dy);
        }
        const t = Math.max(1, Math.min(...exits));
        if (Number.isFinite(t)) {
            this.segment([[x1, y1], [x1 + t * dx, y1 + t * dy]], names);
        }
    }

    /**
     * Draw an arrow.
     *
     * @param {number[]} coords [x1, y1, x2, y2]
     * @param {string} names class names of the shaft
     * @param {string} headnames class names of the head
     */
    arrow([x1, y1, x2, y2], names, headnames) {
        const [ax, ay, bx, by] = [this.toX(x1), this.toY(y1), this.toX(x2), this.toY(y2)];
        const length = Math.hypot(bx - ax, by - ay);
        if (!(length > 0)) {
            return;
        }
        const [ux, uy] = [(bx - ax) / length, (by - ay) / length];
        const size = Math.min(14, length);
        const [cx, cy] = [bx - ux * size, by - uy * size];
        this.element('line', {x1: ax, y1: ay, x2: cx, y2: cy, 'class': cls(names)}, this.plotarea);
        const corners = [[bx, by], [cx - uy * size / 2.4, cy + ux * size / 2.4], [cx + uy * size / 2.4, cy - ux * size / 2.4]];
        this.element('polygon', {points: corners.map((p) => p.join(',')).join(' '), 'class': cls(headnames)}, this.plotarea);
    }

    /**
     * Draw a circle that is not a handle.
     *
     * @param {number} x x coordinate
     * @param {number} y y coordinate
     * @param {number} r radius in pixels
     * @param {string} names class names without prefix
     */
    dot(x, y, r, names) {
        this.element('circle', {cx: this.toX(x), cy: this.toY(y), r, 'class': cls(names)}, this.plotarea);
    }

    /**
     * Draw or update a handle, an element that people can grab and focus.
     *
     * @param {string} key identifies the handle between refreshes
     * @param {string} shape circle or rect
     * @param {Object} attributes attributes, including class and ARIA
     * @param {number} px pixel column used to find the handle
     * @param {number} py pixel row used to find the handle
     */
    handle(key, shape, attributes, px, py) {
        const existing = this.handles.get(key);
        const node = existing ? existing.node : this.element(shape, {'data-key': key}, this.handlelayer);
        Object.entries(attributes).forEach(([name, value]) => {
            if (value === null) {
                node.removeAttribute(name);
            } else if (node.getAttribute(name) !== String(value)) {
                node.setAttribute(name, value);
            }
        });
        this.handles.set(key, {node, px, py, used: true});
    }

    /**
     * The handle nearest to a pointer position.
     *
     * @param {{px: number, py: number}} position pointer position
     * @param {number} reach largest distance in pixels
     * @returns {string|null} its key
     */
    hit(position, reach) {
        let best = null;
        let distance = reach;
        this.handles.forEach((handle, key) => {
            const d = Math.hypot(handle.px - position.px, handle.py - position.py);
            if (d <= distance) {
                best = key;
                distance = d;
            }
        });
        return best;
    }

    /**
     * Show the crosshair or the coordinates next to a position, or hide both.
     *
     * @param {{px: number, py: number}|null} position position in pixels
     * @param {string} text the text
     * @param {boolean} crosshair whether to draw the keyboard crosshair
     */
    tooltip(position, text = '', crosshair = false) {
        this.hover.replaceChildren();
        if (!position || (text === '' && !crosshair)) {
            return;
        }
        const {px, py} = position;
        const {left, right, top, bottom} = this.plot;
        if (crosshair) {
            this.element('path', {d: `M${left} ${py}H${right}M${px} ${top}V${bottom}`, 'class': cls('cursor')}, this.hover);
        }
        const width = 7 * text.length + 10;
        const x = px + 14 + width > right ? px - 14 - width : px + 14;
        const y = py - 32 < top ? py + 12 : py - 32;
        this.element('rect', {x, y, width, height: 20, rx: 4, 'class': cls('tooltip')}, this.hover);
        this.element('text', {x: x + width / 2, y: y + 10, 'class': cls('tooltip-text')}, this.hover, text);
    }
}
