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
 * Safe parser for real-valued maths expressions.
 *
 * Mirrors classes/math/expression_parser.php, including the grammar, the
 * function list and the error identifiers, so that the graph drawn in the
 * browser agrees with the server. Nothing is ever passed to eval().
 *
 * @module     qtype_graphplot/expression
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/** @type {number} Longest accepted expression in characters. */
const MAX_LENGTH = 1000;

/** @type {number} Deepest accepted nesting. */
const MAX_DEPTH = 40;

/** @type {Map<string, number[]>} Function name to [min args, max args]; -1 means unlimited. */
const FUNCTIONS = new Map([
    ['abs', [1, 1]], ['acos', [1, 1]], ['asin', [1, 1]], ['atan', [1, 1]], ['atan2', [2, 2]],
    ['ceil', [1, 1]], ['cos', [1, 1]], ['cosh', [1, 1]], ['cot', [1, 1]], ['csc', [1, 1]],
    ['exp', [1, 1]], ['floor', [1, 1]], ['ln', [1, 1]], ['log', [1, 2]], ['log10', [1, 1]],
    ['log2', [1, 1]], ['max', [1, -1]], ['min', [1, -1]], ['pow', [2, 2]], ['round', [1, 1]],
    ['sec', [1, 1]], ['sign', [1, 1]], ['sin', [1, 1]], ['sinh', [1, 1]], ['sqrt', [1, 1]],
    ['tan', [1, 1]], ['tanh', [1, 1]],
]);

/** @type {Map<string, number>} Named constants. */
const CONSTANTS = new Map([['pi', Math.PI], ['e', Math.E]]);

/**
 * A problem in an expression or definition. The key is a language string of the plugin.
 */
export class ExpressionError extends Error {
    /**
     * Constructor.
     *
     * @param {string} key language string identifier
     * @param {string|number} a value for the string placeholder
     */
    constructor(key, a = '') {
        super(key);
        this.key = key;
        this.a = a;
    }
}

/**
 * Real power that is undefined instead of complex, except for odd roots written as fractions.
 *
 * @param {number} b base
 * @param {number} e exponent
 * @returns {number}
 */
const power = (b, e) => {
    if (b < 0 && Math.floor(e) !== e) {
        const inverse = 1 / e;
        const root = Math.round(inverse);
        return Math.abs(inverse - root) < 1e-9 && root % 2 !== 0 ? -Math.pow(-b, e) : NaN;
    }
    return Math.pow(b, e);
};

/**
 * Logarithm with an optional base, base 10 by default.
 *
 * @param {number} x the value
 * @param {number|undefined} base the base
 * @returns {number}
 */
const logarithm = (x, base) => {
    if (base === undefined) {
        return x > 0 ? Math.log10(x) : NaN;
    }
    return x > 0 && base > 0 && base !== 1 ? Math.log(x) / Math.log(base) : NaN;
};

/** @type {Object<string, Function>} Implementations that differ from the Math function of the same name. */
const SPECIAL = {
    cot: (x) => Math.cos(x) / Math.sin(x),
    csc: (x) => 1 / Math.sin(x),
    ln: (x) => (x > 0 ? Math.log(x) : NaN),
    log: logarithm,
    log10: (x) => logarithm(x),
    log2: (x) => (x > 0 ? Math.log2(x) : NaN),
    pow: power,
    round: (x) => Math.sign(x) * Math.floor(Math.abs(x) + 0.5),
    sec: (x) => 1 / Math.cos(x),
};

/**
 * Split the text into tokens.
 *
 * @param {string} text expression text
 * @returns {Array<{type: string, value: (string|number)}>}
 */
const tokenise = (text) => {
    const source = text.replace(/[−–]/g, '-').replace(/[×·]/g, '*').replace(/÷/g, '/').replace(/π/g, 'pi').replace(/\*\*/g, '^');
    const pattern = /\s+|((?:\d+\.?\d*|\.\d+)(?:[eE][+-]?\d+)?)|([A-Za-z_][A-Za-z0-9_]*)|([+\-*/^(),])/y;
    const tokens = [];
    while (pattern.lastIndex < source.length) {
        const start = pattern.lastIndex;
        const match = pattern.exec(source);
        if (match === null) {
            throw new ExpressionError('errorexprchar', String.fromCodePoint(source.codePointAt(start)));
        }
        if (match[1] !== undefined) {
            tokens.push({type: 'num', value: parseFloat(match[1])});
        } else if (match[2] !== undefined) {
            tokens.push({type: 'name', value: match[2]});
        } else if (match[3] !== undefined) {
            tokens.push({type: 'op', value: match[3]});
        }
    }
    return tokens;
};

/**
 * Recursive-descent parser that builds a tree of closures.
 *
 *   expr    := term (('+' | '-') term)*
 *   term    := unary (('*' | '/') unary | <implicit> unary)*
 *   unary   := ('+' | '-') unary | power
 *   power   := primary ('^' unary)?
 *   primary := number | name | name '(' args ')' | '(' expr ')'
 */
class Parser {
    /**
     * Constructor.
     *
     * @param {string} source expression text
     * @param {string[]} variables allowed variable names
     */
    constructor(source, variables) {
        this.tokens = tokenise(source);
        this.allowed = new Set(variables);
        this.pos = 0;
        this.depth = 0;
    }

    /**
     * Parse the whole text.
     *
     * @returns {Function} evaluator taking an object of variable values
     */
    run() {
        const fn = this.expr();
        if (this.pos < this.tokens.length) {
            throw new ExpressionError('errorexprunexpected', this.tokens[this.pos].value);
        }
        return fn;
    }

    /**
     * Whether the current token is one of the given operators.
     *
     * @param {string} ops operator characters
     * @returns {boolean}
     */
    isOp(ops) {
        const token = this.tokens[this.pos];
        return token !== undefined && token.type === 'op' && ops.includes(token.value);
    }

    /**
     * Consume an expected operator.
     *
     * @param {string} op operator character
     */
    expect(op) {
        if (!this.isOp(op)) {
            const token = this.tokens[this.pos];
            throw token === undefined
                ? new ExpressionError('errorexprend', op)
                : new ExpressionError('errorexprunexpected', token.value);
        }
        this.pos++;
    }

    /**
     * Run a nested rule with a guard against runaway nesting.
     *
     * @param {Function} rule the rule
     * @returns {Function}
     */
    nested(rule) {
        if (++this.depth > MAX_DEPTH) {
            throw new ExpressionError('errorexprdepth');
        }
        const fn = rule.call(this);
        this.depth--;
        return fn;
    }

    /**
     * Parse a sum.
     *
     * @returns {Function}
     */
    expr() {
        return this.nested(() => {
            let left = this.term();
            while (this.isOp('+-')) {
                const op = this.tokens[this.pos++].value;
                const l = left;
                const r = this.term();
                left = op === '+' ? (v) => l(v) + r(v) : (v) => l(v) - r(v);
            }
            return left;
        });
    }

    /**
     * Parse a product, with implicit multiplication.
     *
     * @returns {Function}
     */
    term() {
        let left = this.unary();
        while (this.isOp('*/(') || ['num', 'name'].includes(this.tokens[this.pos]?.type)) {
            const op = this.isOp('*/') ? this.tokens[this.pos++].value : '*';
            const l = left;
            const r = this.unary();
            left = op === '*' ? (v) => l(v) * r(v) : (v) => l(v) / r(v);
        }
        return left;
    }

    /**
     * Parse a signed operand.
     *
     * @returns {Function}
     */
    unary() {
        if (!this.isOp('+-')) {
            return this.power();
        }
        const negative = this.tokens[this.pos++].value === '-';
        const inner = this.nested(this.unary);
        return negative ? (v) => -inner(v) : inner;
    }

    /**
     * Parse a power, right associative.
     *
     * @returns {Function}
     */
    power() {
        const base = this.primary();
        if (!this.isOp('^')) {
            return base;
        }
        this.pos++;
        const exponent = this.nested(this.unary);
        return (v) => power(base(v), exponent(v));
    }

    /**
     * Parse a number, name, call or bracketed expression.
     *
     * @returns {Function}
     */
    primary() {
        const token = this.tokens[this.pos];
        if (token === undefined) {
            throw new ExpressionError('errorexprincomplete');
        }
        if (token.type === 'num') {
            this.pos++;
            return () => token.value;
        }
        if (token.type === 'name') {
            this.pos++;
            return this.name(token.value);
        }
        if (token.value !== '(') {
            throw new ExpressionError('errorexprunexpected', token.value);
        }
        this.pos++;
        const inner = this.expr();
        this.expect(')');
        return inner;
    }

    /**
     * Resolve a name to a function call, variable or constant.
     *
     * @param {string} name the name
     * @returns {Function}
     */
    name(name) {
        const lower = name.toLowerCase();
        if (FUNCTIONS.has(lower)) {
            if (!this.isOp('(')) {
                throw new ExpressionError('errorexprneedsbracket', name);
            }
            return this.call(lower);
        }
        if (this.allowed.has(name)) {
            return (v) => (Object.prototype.hasOwnProperty.call(v, name) ? Number(v[name]) : NaN);
        }
        if (CONSTANTS.has(lower)) {
            const value = CONSTANTS.get(lower);
            return () => value;
        }
        throw new ExpressionError('errorexprunknown', name);
    }

    /**
     * Parse the arguments of a function call.
     *
     * @param {string} name function name in lower case
     * @returns {Function}
     */
    call(name) {
        this.expect('(');
        const args = [];
        if (!this.isOp(')')) {
            args.push(this.expr());
            while (this.isOp(',')) {
                this.pos++;
                args.push(this.expr());
            }
        }
        this.expect(')');
        const [min, max] = FUNCTIONS.get(name);
        if (args.length < min || (max >= 0 && args.length > max)) {
            throw new ExpressionError('errorexprargs', name);
        }
        const fn = SPECIAL[name] ?? Math[name];
        return (v) => fn(...args.map((arg) => arg(v)));
    }
}

/**
 * Compile an expression.
 *
 * @param {string} source expression text
 * @param {string[]} variables names that may appear as variables
 * @returns {Function} evaluator taking an object of variable values; NaN when undefined
 */
export const parse = (source, variables = ['x']) => {
    const text = String(source).trim();
    if (text === '') {
        throw new ExpressionError('errorexprempty');
    }
    if ([...text].length > MAX_LENGTH) {
        throw new ExpressionError('errorexprtoolong', MAX_LENGTH);
    }
    const fn = new Parser(text, variables).run();
    return (values = {}) => {
        const result = fn(values);
        return Number.isFinite(result) ? result : NaN;
    };
};

/**
 * Compile a function of x with fixed other values. Broken expressions give an undefined function.
 *
 * @param {string} source expression text
 * @param {Object<string, number>} values other variable values
 * @returns {Function} function of x
 */
export const functionOfX = (source, values = {}) => {
    try {
        const fn = parse(source, ['x', ...Object.keys(values)]);
        return (x) => fn({...values, x});
    } catch (error) {
        return () => NaN;
    }
};

/**
 * Read a number typed by a person: a plain number, a decimal comma or a constant expression.
 *
 * @param {string} text the text
 * @returns {number} NaN when it is not a number
 */
export const parseNumber = (text) => {
    try {
        return parse(String(text).trim().replace(/^([+-]?\d*),(\d+)$/, '$1.$2'), [])();
    } catch (error) {
        return NaN;
    }
};
