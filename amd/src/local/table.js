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
 * Data tables that show the answer as numbers and let people type exact values.
 *
 * @module     qtype_graphplot/local/table
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {parseNumber} from 'qtype_graphplot/expression';
import {formatNumber} from 'qtype_graphplot/graph_engine';

/**
 * Create an HTML element.
 *
 * @param {string} name element name
 * @param {string} className class attribute
 * @param {string|null} text text content
 * @returns {HTMLElement}
 */
const create = (name, className = '', text = null) => {
    const node = document.createElement(name);
    if (className) {
        node.className = className;
    }
    if (text !== null) {
        node.textContent = text;
    }
    return node;
};

/**
 * The tables of one graph.
 */
export default class AnswerTable {
    /**
     * Constructor.
     *
     * @param {HTMLElement} container where to put the tables
     * @param {Object} options settings
     * @param {Function} options.str returns a language string
     * @param {boolean} options.readonly whether values are shown as text
     * @param {Function} options.clamp keeps a value in the range of an axis
     * @param {Function} options.invalid called when typed text is not usable
     * @param {Function} options.removed called after a row was deleted
     */
    constructor(container, options) {
        this.container = container;
        this.options = options;
        this.signature = null;
        this.fields = new Map();
        container.addEventListener('change', (event) => this.changed(event));
        container.addEventListener('click', (event) => this.clicked(event));
    }

    /**
     * Show new tables. Fields stay in place when only the values changed, so typing is not interrupted.
     *
     * @param {Array<Object>} tables table descriptions of the mode
     */
    update(tables) {
        this.tables = tables;
        const signature = JSON.stringify(tables.map((table) => [table.key, table.rows.map((row) =>
            [row.name, row.cells.map((cell) => (cell.fixed ? 'fixed' : cell.text ?? 'field'))])]));
        if (signature !== this.signature) {
            this.signature = signature;
            const focused = this.container.contains(document.activeElement) ? document.activeElement.dataset.field : null;
            this.fields.clear();
            this.container.replaceChildren(...tables.map((table) => this.build(table)));
            this.fields.get(focused)?.focus();
        }
        tables.forEach((table) => table.rows.forEach((row, r) => row.cells.forEach((cell, c) => {
            const field = this.fields.get(`${table.key}:${r}:${c}`);
            const text = this.text(cell);
            if (field.matches('input, select')) {
                field.value = cell.options ? cell.value : text;
            } else {
                field.textContent = text;
            }
        })));
    }

    /**
     * Text of a cell.
     *
     * @param {Object} cell the cell
     * @returns {string}
     */
    text(cell) {
        if (cell.options) {
            return cell.options.find((option) => option.value === cell.value).label;
        }
        return cell.text || cell.fixed ? cell.value : formatNumber(cell.value);
    }

    /**
     * Build one table.
     *
     * @param {Object} table the description
     * @returns {HTMLElement}
     */
    build(table) {
        const {str, readonly} = this.options;
        const wrapper = create('div', 'mb-2');
        const node = create('table', 'table table-sm mb-1');
        if (table.caption) {
            node.append(create('caption', 'caption-top py-1', table.caption));
        }
        const head = create('tr');
        head.append(create('td'), ...table.columns.map((column) => {
            const th = create('th', '', column);
            th.scope = 'col';
            return th;
        }));
        if (!readonly && table.add) {
            head.append(create('td'));
        }
        const thead = create('thead');
        thead.append(head);
        const tbody = create('tbody');
        table.rows.forEach((row, r) => {
            const tr = create('tr');
            const th = create('th', 'fw-normal', row.name);
            th.scope = 'row';
            tr.append(th, ...row.cells.map((cell, c) => {
                const td = create('td');
                td.append(this.field(cell, `${table.key}:${r}:${c}`, `${row.name}, ${table.columns[c]}`));
                return td;
            }));
            if (!readonly && row.remove) {
                const td = create('td');
                td.append(this.button(str('deleteelement', {name: row.name}), `${table.key}:${r}:remove`, '×'));
                tr.append(td);
            }
            tbody.append(tr);
        });
        node.append(thead, tbody);
        if (table.rows.length) {
            const scroller = create('div', 'table-responsive');
            scroller.append(node);
            wrapper.append(scroller);
        } else if (table.caption) {
            wrapper.append(create('div', 'py-1', table.caption));
        }
        if (!readonly && table.add) {
            wrapper.append(this.button(table.add.label, `${table.key}:add`));
        }
        return wrapper;
    }

    /**
     * Build the control of a cell.
     *
     * @param {Object} cell the cell
     * @param {string} key identifies the field
     * @param {string} label accessible name
     * @returns {HTMLElement}
     */
    field(cell, key, label) {
        let node;
        if (this.options.readonly || cell.fixed) {
            node = create('span');
        } else if (cell.options) {
            node = create('select', 'form-select form-select-sm');
            cell.options.forEach((option) => node.add(new Option(option.label, option.value)));
        } else {
            node = create('input', 'form-control form-control-sm' + (cell.text ? ' qtype_graphplot-wide' : ''));
            node.type = 'text';
            node.autocomplete = 'off';
        }
        if (node.matches('input, select')) {
            node.setAttribute('aria-label', label);
        }
        node.dataset.field = key;
        this.fields.set(key, node);
        return node;
    }

    /**
     * Build a button.
     *
     * @param {string} label accessible name
     * @param {string} key identifies the button
     * @param {string|null} symbol shown instead of the label
     * @returns {HTMLElement}
     */
    button(label, key, symbol = null) {
        const node = create('button', 'btn btn-sm btn-outline-secondary', symbol ?? label);
        node.type = 'button';
        node.dataset.field = key;
        if (symbol) {
            node.setAttribute('aria-label', label);
            node.title = label;
        }
        this.fields.set(key, node);
        return node;
    }

    /**
     * Find the table, row and cell of a field.
     *
     * @param {HTMLElement} node the field
     * @returns {{table: Object, row: Object, cell: Object, part: string, index: number}|null}
     */
    find(node) {
        const [key, index, part] = (node?.dataset.field ?? '').split(':');
        const table = this.tables.find((candidate) => candidate.key === key);
        const row = table?.rows[index];
        return table ? {table, row, cell: row?.cells[part], part, index: Number(index)} : null;
    }

    /**
     * A value was typed or chosen.
     *
     * @param {Event} event the event
     */
    changed(event) {
        event.stopPropagation();
        const node = event.target;
        const cell = this.find(node)?.cell;
        if (!cell || (!cell.options && node.value === this.text(cell))) {
            return;
        }
        let value = node.value;
        if (!cell.options && !cell.text) {
            value = parseNumber(value);
            if (!Number.isNaN(value)) {
                value = this.options.clamp(cell.axis, value);
            }
        }
        if (Number.isNaN(value) || cell.set(value) === false) {
            node.value = this.text(cell);
            this.options.invalid();
            return;
        }
        // The answer may have kept its old value, for example when both ends would meet.
        this.update(this.tables);
    }

    /**
     * An add or delete button was pressed.
     *
     * @param {Event} event the event
     */
    clicked(event) {
        const button = event.target.closest('button');
        const found = button ? this.find(button) : null;
        if (!found) {
            return;
        }
        const {table, row, part, index} = found;
        if (part === 'remove') {
            row.remove();
            this.options.removed();
            const next = Math.min(index, this.tables.find((t) => t.key === table.key).rows.length - 1);
            (this.fields.get(`${table.key}:${next}:remove`) ?? this.fields.get(`${table.key}:add`))?.focus();
        } else if (table.add.run() !== false) {
            const rows = this.tables.find((t) => t.key === table.key).rows.length;
            this.fields.get(`${table.key}:${rows - 1}:0`)?.focus();
        }
    }
}
