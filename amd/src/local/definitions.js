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
 * Parser for the short text definitions of targets, reference layers and starting graphs.
 *
 * Mirrors the drawable parts of classes/local/definition_parser.php for the
 * live preview in the editing form. The server validates every definition
 * again when the question is saved.
 *
 * @module     qtype_graphplot/local/definitions
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {ExpressionError, parse} from 'qtype_graphplot/expression';

/**
 * Split text on a separator that is not inside brackets.
 *
 * @param {string} text the text
 * @param {string} separator one character
 * @returns {string[]}
 */
const splitTopLevel = (text, separator) => {
    const parts = [''];
    let depth = 0;
    for (const ch of text) {
        if (ch === '(' || ch === '[') {
            depth++;
        } else if (ch === ')' || ch === ']') {
            depth--;
        }
        if (ch === separator && depth === 0) {
            parts.push('');
        } else {
            parts[parts.length - 1] += ch;
        }
    }
    return parts.map((part) => part.trim());
};

/**
 * Contents of the top-level bracket groups of a text such as "(1, 2) (3, 4)".
 *
 * @param {string} text the text
 * @param {string} open opening bracket
 * @param {string} close closing bracket
 * @returns {string[]}
 */
const groups = (text, open = '(', close = ')') => {
    const found = [];
    let depth = 0;
    let current = '';
    for (const ch of text) {
        if (ch === close && --depth <= 0) {
            if (depth < 0) {
                throw new ExpressionError('errorbrackets');
            }
            found.push(current);
            current = '';
        } else if (depth > 0) {
            current += ch;
        } else if (ch !== open && !/[\s,;]/.test(ch)) {
            throw new ExpressionError('errorexprunexpected', ch);
        }
        if (ch === open) {
            depth++;
        }
    }
    if (depth !== 0) {
        throw new ExpressionError('errorbrackets');
    }
    return found;
};

/**
 * Split "lhs op rhs" on the first comparison operator.
 *
 * @param {string} text the text
 * @returns {string[]|null} [lhs, op, rhs]
 */
const splitComparison = (text) => {
    const source = text.replace(/≤/g, '<=').replace(/≥/g, '>=').replace(/≠/g, '!=');
    const match = source.match(/<=|>=|!=|=<|=>|<|>|=/);
    if (!match) {
        return null;
    }
    const op = {'=<': '<=', '=>': '>='}[match[0]] ?? match[0];
    return [source.slice(0, match.index).trim(), op, source.slice(match.index + match[0].length).trim()];
};

/**
 * Find a, b, c with g(x, y) = ax + by + c, or null when g is not linear.
 *
 * @param {Function} g function of x and y
 * @returns {number[]|null}
 */
const linearCoefficients = (g) => {
    const c = g(0, 0);
    const a = g(1, 0) - c;
    const b = g(0, 1) - c;
    if (Number.isNaN(a + b + c) || (a === 0 && b === 0)) {
        return null;
    }
    const scale = Math.max(1, Math.abs(a), Math.abs(b), Math.abs(c));
    const linear = [[2.5, -1.5], [-3.25, 4.75], [7, 3]].every(([x, y]) => Math.abs(g(x, y) - (a * x + b * y + c)) <= 1e-6 * scale);
    return linear ? [a, b, c] : null;
};

/**
 * Definition parser bound to a set of random variable values.
 */
export default class Definitions {
    /**
     * Constructor.
     *
     * @param {Object<string, number>} values random variable values
     */
    constructor(values = {}) {
        this.values = values;
        this.names = Object.keys(values);
    }

    /**
     * Evaluate a constant expression.
     *
     * @param {string} text expression text
     * @returns {number}
     */
    number(text) {
        const value = parse(text, this.names)(this.values);
        if (Number.isNaN(value)) {
            throw new ExpressionError('errorexprundefined', text.trim());
        }
        return value;
    }

    /**
     * Compile a function of x, with an optional leading "y =" or "f(x) =".
     *
     * @param {string} text expression text
     * @param {string[]} extra extra variable names
     * @returns {string} the expression without the leading part, checked for errors
     */
    functionOfX(text, extra = []) {
        const source = text.replace(/^\s*(?:y|f\s*\(\s*x\s*\))\s*=/i, '').trim();
        parse(source, ['x', ...extra, ...this.names]);
        return source;
    }

    /**
     * Parse a list of points "(1, 2) (3, 4)".
     *
     * @param {string} text the text
     * @returns {number[][]}
     */
    points(text) {
        return groups(text).map((group) => {
            const parts = splitTopLevel(group, ',');
            if (parts.length !== 2) {
                throw new ExpressionError('errorpoint', `(${group})`);
            }
            return parts.map((part) => this.number(part));
        });
    }

    /**
     * Parse exactly one point.
     *
     * @param {string} text the text
     * @param {string} error language string used when it is not one point
     * @param {string} whole text shown in the error
     * @returns {number[]}
     */
    point(text, error = 'errorpoint', whole = text) {
        const points = this.points(text);
        if (points.length !== 1) {
            throw new ExpressionError(error, whole);
        }
        return points[0];
    }

    /**
     * Parse a vector "(x1, y1) -> (x2, y2)", optionally starting with "free".
     *
     * @param {string} text the text
     * @returns {number[]} [x1, y1, x2, y2]
     */
    vector(text) {
        const ends = text.trim().replace(/^free\b/i, '').replace(/→|=>/g, '->').split('->');
        if (ends.length !== 2) {
            throw new ExpressionError('errorvector', text);
        }
        return ends.flatMap((end) => this.point(end, 'errorvector', text));
    }

    /**
     * Parse the two different ends of a segment or ray, joined by "--", "->" or nothing.
     *
     * @param {string} text the text
     * @param {string} error language string used when the text is not two points
     * @returns {number[]} [x1, y1, x2, y2]
     */
    twoPoints(text, error) {
        let depth = 0;
        let plain = '';
        for (const ch of text) {
            depth += {'(': 1, ')': -1}[ch] ?? 0;
            plain += depth === 0 && '->→–—'.includes(ch) ? ' ' : ch;
        }
        const points = this.points(plain);
        if (points.length !== 2 || (points[0][0] === points[1][0] && points[0][1] === points[1][1])) {
            throw new ExpressionError(error, text.trim());
        }
        return [...points[0], ...points[1]];
    }

    /**
     * Parse a segment "(x1, y1) -- (x2, y2)".
     *
     * @param {string} text the text
     * @returns {number[]} [x1, y1, x2, y2]
     */
    segment(text) {
        return this.twoPoints(text, 'errorsegment');
    }

    /**
     * Parse a ray "(x1, y1) -> (x2, y2)" from the first point through the second.
     *
     * @param {string} text the text
     * @returns {number[]} [x1, y1, x2, y2]
     */
    ray(text) {
        return this.twoPoints(text, 'errorray');
    }

    /**
     * Parse an equation "2*x + 3" with an optional domain "on [a, b]".
     *
     * @param {string} text the text
     * @returns {{expr: string, from: ?number, to: ?number}}
     */
    equation(text) {
        const match = text.match(/^([^]*)\bon\s*(\[[^]*\])\s*$/i);
        if (!match) {
            return {expr: this.functionOfX(text), from: null, to: null};
        }
        const parts = groups(match[2], '[', ']').flatMap((group) => splitTopLevel(group, ','));
        if (parts.length !== 2) {
            throw new ExpressionError('errorinterval', match[2]);
        }
        const [a, b] = parts.map((part) => this.number(part));
        if (a === b) {
            throw new ExpressionError('errorinterval', match[2]);
        }
        return {expr: this.functionOfX(match[1]), from: Math.min(a, b), to: Math.max(a, b)};
    }

    /**
     * Parse an inequality in x and y such as "y >= 2x + 1".
     *
     * @param {string} text the text
     * @returns {{g: Function, op: string, linear: ?number[]}} the region is g op 0
     */
    inequality(text) {
        const parts = splitComparison(text);
        if (!parts || !['<', '<=', '>', '>='].includes(parts[1]) || parts[0] === '' || parts[2] === '') {
            throw new ExpressionError('errorinequality', text);
        }
        const fn = parse(`(${parts[0]}) - (${parts[2]})`, ['x', 'y', ...this.names]);
        const g = (x, y) => fn({...this.values, x, y});
        return {g, op: parts[1], linear: linearCoefficients(g)};
    }

    /**
     * Parse a region: inequalities joined by "and", "&&" or ";".
     *
     * @param {string} text the text
     * @returns {Array<{g: Function, op: string, linear: ?number[]}>}
     */
    region(text) {
        const parts = text.split(/\s+and\s+|&&|;/i).filter((part) => part.trim() !== '');
        if (!parts.length) {
            throw new ExpressionError('errorinequality', text);
        }
        return parts.map((part) => this.inequality(part));
    }

    /**
     * Parse a bar target "Label = value" or "#3 = value".
     *
     * @param {string} text the text
     * @param {string[]} labels bar labels
     * @returns {{index: number, value: number}}
     */
    bar(text, labels) {
        // The last sign counts, because labels such as "<18" or "p=0.05" hold signs of their own.
        const sign = text.lastIndexOf('=');
        if (sign < 0) {
            throw new ExpressionError('errorbar', text);
        }
        const name = text.slice(0, sign).trim();
        const position = name.match(/^#\s*(\d+)$/);
        const index = position
            ? parseInt(position[1], 10) - 1
            : labels.findIndex((label) => label.trim().toLowerCase() === name.toLowerCase());
        if (index < 0 || index >= labels.length) {
            throw new ExpressionError('errorbarlabel', name);
        }
        return {index, value: this.number(text.slice(sign + 1))};
    }

    /**
     * Parse the reference layer list, one layer per line.
     *
     * @param {string} text all lines
     * @returns {Array<Object>}
     */
    layers(text) {
        return text.split(/\r\n|\r|\n/).map((line) => line.trim()).filter((line) => line !== '' && !line.startsWith('#'))
            .map((line) => this.layer(line));
    }

    /**
     * Parse one reference layer.
     *
     * @param {string} line the line
     * @returns {Object}
     */
    layer(line) {
        const [main, ...options] = line.split('|').map((part) => part.trim());
        const layer = {style: 'dashed', label: ''};
        options.filter((option) => option !== '').forEach((option) => {
            const isstyle = ['solid', 'dashed', 'dotted'].includes(option.toLowerCase());
            layer[isstyle ? 'style' : 'label'] = isstyle ? option.toLowerCase() : option;
        });
        const points = main.match(/^points?\s+(.*)$/i);
        const vertical = main.match(/^x\s*=\s*(.+)$/i);
        if (points) {
            return {...layer, type: 'points', points: this.points(points[1])};
        }
        if (vertical) {
            return {...layer, type: 'vline', x: this.number(vertical[1])};
        }
        return {...layer, type: 'function', expr: this.functionOfX(main)};
    }

    /**
     * Parse the starting elements of a points question: per line a point list, a vector,
     * "segment (0, 0) -- (2, 1)" or "ray (0, 0) -> (2, 1)".
     *
     * @param {string} text all lines
     * @returns {{points: number[][], vectors: number[][], segments: number[][], rays: number[][]}}
     */
    initialElements(text) {
        const elements = {points: [], vectors: [], segments: [], rays: []};
        text.split(/\r\n|\r|\n/).filter((line) => line.trim() !== '').forEach((line) => {
            const named = line.trim().match(/^(segment|ray)s?\b([^]*)$/i);
            if (named) {
                const kind = named[1].toLowerCase();
                elements[kind + 's'].push(kind === 'ray' ? this.ray(named[2]) : this.segment(named[2]));
            } else if (/->|→/.test(line)) {
                elements.vectors.push(this.vector(line));
            } else {
                elements.points.push(...this.points(line));
            }
        });
        return elements;
    }

    /**
     * Parse a comma separated list of numbers or expressions.
     *
     * @param {string} text the list
     * @returns {number[]}
     */
    numberList(text) {
        return text.trim() === '' ? [] : splitTopLevel(text, ',').map((part) => this.number(part));
    }
}
