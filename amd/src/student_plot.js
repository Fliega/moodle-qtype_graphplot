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
 * The interactive graph of a question attempt.
 *
 * Keeps the answer, its undo history and the hidden form field, and connects
 * the toolbar, the graph, the controls and the data table to the interaction
 * mode of the question. Grading happens on the server only.
 *
 * @module     qtype_graphplot/student_plot
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Notification from 'core/notification';
import Pending from 'core/pending';
import {GraphEngine, cls} from 'qtype_graphplot/graph_engine';
import BarsMode from 'qtype_graphplot/local/modes/bars';
import BoxPlotMode from 'qtype_graphplot/local/modes/boxplot';
import CurveMode from 'qtype_graphplot/local/modes/curve';
import PieMode from 'qtype_graphplot/local/modes/pie';
import PointsMode from 'qtype_graphplot/local/modes/points';
import RegionMode from 'qtype_graphplot/local/modes/region';
import SketchMode from 'qtype_graphplot/local/modes/sketch';
import Definitions from 'qtype_graphplot/local/definitions';
import {drawLayers, drawMarker, drawTarget} from 'qtype_graphplot/local/overlay';
import {loadStrings} from 'qtype_graphplot/local/strings';
import AnswerTable from 'qtype_graphplot/local/table';

/** @type {Object<string, Function>} Class of each interaction mode. */
const MODES = {points: PointsMode, curve: CurveMode, sketch: SketchMode, bars: BarsMode, region: RegionMode};

/** @type {Object<string, Function>} Class of each chart type of the bars mode. */
const CHARTS = {bars: BarsMode, boxplot: BoxPlotMode, pie: PieMode};

/** @type {Object<string, number[]>} Direction of each arrow key. */
const ARROWS = {ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, 1], ArrowDown: [0, -1]};

/** @type {number} Most steps that can be undone. */
const MAX_HISTORY = 100;

/** @type {number} Arrow key presses within this many milliseconds are undone together. */
const MERGE_TIME = 1000;

/**
 * One graph on the page.
 */
class Widget {
    /**
     * Constructor.
     *
     * @param {HTMLElement} root the widget element
     * @param {Object} config configuration from the renderer
     * @param {Function} str returns a language string
     */
    constructor(root, config, str) {
        this.root = root;
        this.config = config;
        this.str = str;
        this.state = config.state;
        this.answered = config.answered;
        /** @type {Object|null} The answer while something is being dragged. */
        this.draft = null;
        /** @type {string|null} Key of the selected handle. */
        this.selected = null;
        this.pointer = null;
        this.cursor = null;
        this.history = [{state: this.state, answered: this.answered}];
        this.step = 0;
        this.merge = {tag: null, time: 0};
        this.statuses = this.readStatuses();
        this.targets = this.readTargets();
        const Kind = config.mode === 'bars' ? CHARTS[config.bars.chart] ?? BarsMode : MODES[config.mode];
        this.mode = new Kind(this);
        this.tool = this.mode.tools()[0] ?? null;

        this.engine = null;
        this.engine = new GraphEngine(this.region('canvas'), config.axis, {
            painter: (engine) => this.paint(engine),
            barlabels: this.mode.barlabels ? this.mode.barlabels() : null,
            chart: config.bars?.chart ?? null,
        });
        this.buildControls();
        if (config.readonly) {
            this.region('toolbar').remove();
        } else {
            this.buildToolbar();
            this.listen();
        }
        // After a reload or the back button, browsers put an older value into the field than the graph shows.
        this.region('answer').value = this.answered ? JSON.stringify(this.state) : '';
        this.describeGraph();
        this.engine.refresh();
        this.updateTable();
        this.updateToolbar();
    }

    /**
     * An element of the widget template.
     *
     * @param {string} name region name
     * @returns {HTMLElement}
     */
    region(name) {
        return this.root.querySelector(`[data-region="${name}"]`);
    }

    /**
     * Review status of each graph element, from the graded items.
     *
     * @returns {Map<string, string>}
     */
    readStatuses() {
        const statuses = new Map();
        (this.config.review?.items ?? []).filter((item) => item.status !== 'neutral').forEach((item) => {
            // Curves and regions are one element that several items can refer to.
            const whole = {equation: 'curve', rule: 'curve', region: 'region'}[item.kind];
            const key = whole ? `${whole}:0` : `${item.kind}:${item.kind === 'bar' ? item.bar : item.student}`;
            const known = statuses.get(key);
            statuses.set(key, known === undefined || known === item.status ? item.status : 'partial');
        });
        return statuses;
    }

    /**
     * The answer key in drawable form, when the review options show it.
     *
     * @returns {Array<Object>}
     */
    readTargets() {
        const definitions = new Definitions(this.config.vars);
        return (this.config.review?.targets ?? []).map((target) => (target.type === 'region'
            ? {...target, inequalities: target.inequalities.map(({source}) => definitions.inequality(source))}
            : target));
    }

    /**
     * Review status of a graph element.
     *
     * @param {string} kind element kind
     * @param {number} index element number
     * @returns {string|undefined}
     */
    status(kind, index) {
        return this.statuses.get(`${kind}:${index}`);
    }

    /**
     * Draw the content of the graph.
     *
     * @param {GraphEngine} engine the graph
     */
    paint(engine) {
        if (!this.engine) {
            // The engine draws once while it is created; the constructor draws again when all is ready.
            return;
        }
        const {review, vars, layers} = this.config;
        drawLayers(engine, layers, vars);
        this.targets.forEach((target) => drawTarget(engine, target, vars));
        if (review?.model) {
            this.mode.paintModel(review.model);
        }
        this.mode.paint(this.draft ?? this.state);
        (review?.items ?? []).filter((item) => item.marker).forEach((item) => drawMarker(engine, item.marker, item.number));
    }

    /**
     * Give the graph its accessible name and keyboard instructions.
     */
    describeGraph() {
        const {svg} = this.engine;
        if (this.config.readonly) {
            svg.setAttribute('role', 'img');
            svg.setAttribute('aria-label', this.str('graphlabelreadonly'));
            return;
        }
        const help = document.createElement('span');
        help.id = `${this.root.id}_help`;
        help.className = 'visually-hidden';
        help.textContent = this.str('keyboardhelp');
        this.region('controls').append(help);
        // Screen readers pass the arrow keys on to an application.
        svg.setAttribute('role', 'application');
        svg.setAttribute('aria-label', this.str('graphlabel'));
        svg.setAttribute('aria-describedby', `${this.hint.id} ${help.id}`);
        if (this.mode.usesCursor()) {
            svg.setAttribute('tabindex', '0');
        }
    }

    /**
     * Build the hint, the parameter controls and the data table.
     */
    buildControls() {
        const controls = this.region('controls');
        if (!this.config.readonly) {
            this.hint = document.createElement('p');
            this.hint.id = `${this.root.id}_hint`;
            this.hint.className = 'form-text mt-0 mb-2';
            controls.append(this.hint);
        }
        if (this.mode.buildControls) {
            this.mode.buildControls(controls);
        }
        this.table = new AnswerTable(this.region('table'), {
            str: this.str,
            readonly: this.config.readonly,
            clamp: (axis, value) => (axis ? this.engine.clamp(axis, Number(value.toFixed(6))) : Number(value.toFixed(6))),
            invalid: () => this.announce('announceinvalid', {}, true),
            removed: () => this.announce('announceremoved'),
        });
        this.region('table').id = `${this.root.id}_table`;
        this.region('table').hidden = !this.config.axis.showtable && !this.config.readonly;
    }

    /**
     * Build the toolbar.
     */
    buildToolbar() {
        const toolbar = this.region('toolbar');
        this.buttons = new Map();
        const tools = this.mode.tools();
        if (tools.length > 1) {
            const group = document.createElement('div');
            group.className = 'btn-group btn-group-sm';
            group.setAttribute('role', 'group');
            tools.forEach((tool) => group.append(this.button(tool, this.str('tool_' + tool), () => this.setTool(tool))));
            toolbar.append(group);
        }
        const actions = [
            ...this.mode.actions(),
            {key: 'delete', label: this.str('deleteselected'), run: () => this.removeSelected()},
            {key: 'undo', label: this.str('undo'), run: () => this.travel(-1)},
            {key: 'redo', label: this.str('redo'), run: () => this.travel(1)},
            {key: 'reset', label: this.str('resetgraph'), run: () => this.reset()},
            {key: 'table', label: this.str('datatable'), run: () => this.toggleTable()},
        ].filter(({key}) => (key !== 'delete' || this.mode.canDelete()) && (key !== 'table' || this.mode.tables().length));
        this.actions = actions;
        toolbar.append(...actions.map(({key, label, run}) => this.button(key, label, run)));
        this.buttons.get('table')?.setAttribute('aria-controls', this.region('table').id);

        // One tab stop for the toolbar; the arrow keys move between its buttons.
        const all = [...this.buttons.values()];
        all.forEach((button, i) => {
            button.tabIndex = i ? -1 : 0;
        });
        toolbar.addEventListener('focusin', (event) => all.forEach((button) => {
            button.tabIndex = button === event.target ? 0 : -1;
        }));
        toolbar.addEventListener('keydown', (event) => {
            const direction = {ArrowLeft: -1, ArrowRight: 1}[event.key];
            if (direction) {
                event.preventDefault();
                all[(all.indexOf(document.activeElement) + direction + all.length) % all.length].focus();
            }
        });
    }

    /**
     * Create a toolbar button.
     *
     * @param {string} key identifies the button
     * @param {string} label the text
     * @param {Function} run called when it is pressed
     * @returns {HTMLButtonElement}
     */
    button(key, label, run) {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'btn btn-sm btn-outline-secondary';
        button.textContent = label;
        button.dataset.action = key;
        button.addEventListener('click', () => {
            if (button.getAttribute('aria-disabled') !== 'true') {
                run();
            }
        });
        this.buttons.set(key, button);
        return button;
    }

    /**
     * Show the active tool and which actions are possible.
     */
    updateToolbar() {
        if (this.config.readonly) {
            return;
        }
        this.mode.tools().forEach((tool) => {
            const button = this.buttons.get(tool);
            button?.classList.toggle('active', tool === this.tool);
            button?.setAttribute('aria-pressed', tool === this.tool);
        });
        const initial = JSON.stringify(this.state) === JSON.stringify(this.config.initial);
        const disabled = {
            'delete': this.selected === null,
            undo: this.step === 0,
            redo: this.step === this.history.length - 1,
            reset: initial && !this.answered,
        };
        // Buttons stay focusable, so the focus is not lost when an action becomes impossible.
        Object.entries(disabled).forEach(([key, value]) => {
            this.buttons.get(key)?.setAttribute('aria-disabled', value);
            this.buttons.get(key)?.classList.toggle('disabled', value);
        });
        this.actions.filter((action) => action.tool).forEach((action) => {
            this.buttons.get(action.key).hidden = action.tool !== this.tool;
        });
        this.buttons.get('table')?.setAttribute('aria-expanded', !this.region('table').hidden);
        this.hint.textContent = this.str(this.mode.hint());
    }

    /**
     * Show the current values in the data table.
     */
    updateTable() {
        this.table.update(this.mode.tables());
    }

    /**
     * Show or hide the data table.
     */
    toggleTable() {
        this.region('table').hidden = !this.region('table').hidden;
        this.updateToolbar();
    }

    /**
     * Listen for pointer and keyboard input.
     */
    listen() {
        const {svg} = this.engine;
        svg.addEventListener('pointerdown', (event) => this.pointerDown(event));
        svg.addEventListener('pointermove', (event) => this.pointerMove(event));
        svg.addEventListener('pointerup', (event) => this.pointerUp(event));
        svg.addEventListener('pointercancel', () => this.abort());
        svg.addEventListener('pointerleave', () => {
            if (this.pointer === null) {
                this.engine.tooltip(null);
            }
        });
        svg.addEventListener('focusin', (event) => this.focused(event));
        svg.addEventListener('focusout', () => this.engine.tooltip(null));
        this.root.addEventListener('keydown', (event) => this.keyDown(event));
    }

    /**
     * Pointer pressed on the graph.
     *
     * @param {PointerEvent} event the event
     */
    pointerDown(event) {
        if (event.button !== 0 || this.pointer !== null) {
            return;
        }
        event.preventDefault();
        const {svg} = this.engine;
        svg.setPointerCapture(event.pointerId);
        this.pointer = event.pointerId;
        // A number that is still being typed counts first, and the drawing starts from there.
        const active = document.activeElement;
        if (active && this.root.contains(active) && active.matches('input, select')) {
            active.blur();
        }
        const pos = this.engine.position(event);
        this.mode.down(pos, this.engine.hit(pos, event.pointerType === 'touch' ? 22 : 12));
        // Keyboard shortcuts such as undo work after using the pointer.
        if (this.pointer !== null && !this.root.contains(document.activeElement) && this.mode.usesCursor()) {
            svg.focus({preventScroll: true});
        }
        this.engine.tooltip(pos, this.mode.tooltip(pos));
    }

    /**
     * Pointer moved over the graph.
     *
     * @param {PointerEvent} event the event
     */
    pointerMove(event) {
        if (this.pointer !== null && event.pointerId !== this.pointer) {
            return;
        }
        const pos = this.engine.position(event);
        if (this.pointer === null) {
            this.mode.hover(pos);
        } else {
            this.mode.move(pos);
        }
        this.engine.tooltip(pos, this.mode.tooltip(pos));
    }

    /**
     * Pointer released.
     *
     * @param {PointerEvent} event the event
     */
    pointerUp(event) {
        if (event.pointerId !== this.pointer) {
            return;
        }
        this.pointer = null;
        this.mode.up(this.engine.position(event));
        if (event.pointerType === 'touch') {
            this.engine.tooltip(null);
        }
    }

    /**
     * Drop whatever is being drawn or dragged.
     */
    abort() {
        this.pointer = null;
        this.draft = null;
        this.mode.cancel();
        this.engine.tooltip(null);
        this.engine.refresh();
    }

    /**
     * The graph or a handle received the keyboard focus.
     *
     * @param {FocusEvent} event the event
     */
    focused(event) {
        const key = event.target.dataset.key ?? null;
        if (key !== null && key !== this.selected) {
            this.selected = key;
            this.engine.refresh();
            this.updateToolbar();
        } else if (key === null && this.pointer === null && event.target.matches(':focus-visible')) {
            this.showCursor();
        }
    }

    /**
     * Key pressed inside the widget.
     *
     * @param {KeyboardEvent} event the event
     */
    keyDown(event) {
        if (event.target.matches('input, select')) {
            if (event.key === 'Enter') {
                // Enter would submit the quiz page.
                event.preventDefault();
                event.target.dispatchEvent(new Event('change', {bubbles: true}));
            }
            return;
        }
        const letter = event.key.toLowerCase();
        if ((event.ctrlKey || event.metaKey) && !event.altKey && (letter === 'z' || letter === 'y')) {
            event.preventDefault();
            this.travel(letter === 'y' || event.shiftKey ? 1 : -1);
        } else if (this.engine.svg.contains(event.target) && !event.ctrlKey && !event.metaKey && !event.altKey
                && this.pointer === null && this.graphKey(event)) {
            event.preventDefault();
        }
    }

    /**
     * Key pressed on the graph.
     *
     * @param {KeyboardEvent} event the event
     * @returns {boolean} whether the key was used
     */
    graphKey(event) {
        const key = event.target.dataset.key ?? null;
        if (ARROWS[event.key]) {
            const [dx, dy] = ARROWS[event.key];
            if (key === null) {
                this.moveCursor(dx, dy, event.shiftKey);
            } else {
                this.mode.nudge(key, dx, dy, event.shiftKey);
            }
            return true;
        }
        switch (event.key) {
            case 'Enter':
            case ' ':
                if (key === null) {
                    this.showCursor();
                    this.mode.place(...this.cursor);
                } else if (event.key === ' ' && key.startsWith('l:')) {
                    this.mode.toggleStyle();
                }
                return true;
            case 'Delete':
            case 'Backspace':
                this.removeSelected();
                return true;
            case 'Home':
            case 'End':
                if (this.mode.extreme && key !== null) {
                    this.mode.extreme(key, event.key === 'End');
                    return true;
                }
                return false;
            case 'Escape':
                if (this.mode.cancel()) {
                    this.engine.refresh();
                    this.announce('announcecancelled');
                    return true;
                }
                return false;
            default:
                return false;
        }
    }

    /**
     * Show the keyboard crosshair.
     */
    showCursor() {
        const {engine} = this;
        this.cursor = this.cursor ?? engine.snapPoint(engine.valueAt('x', 0.5), engine.valueAt('y', 0.5));
        const [x, y] = this.cursor;
        engine.tooltip({px: engine.toX(x), py: engine.toY(y)}, this.mode.pair(x, y), true);
    }

    /**
     * Move the keyboard crosshair.
     *
     * @param {number} dx horizontal direction
     * @param {number} dy vertical direction
     * @param {boolean} fine small steps
     */
    moveCursor(dx, dy, fine) {
        this.showCursor();
        const [x, y] = this.cursor;
        this.cursor = this.engine.stepPoint(x, y, dx, dy, fine);
        this.showCursor();
        if (this.mode.pending) {
            this.mode.preview = this.cursor;
            this.engine.refresh();
        }
        this.announceText(this.mode.pair(...this.cursor));
    }

    /**
     * Choose a drawing tool.
     *
     * @param {string} tool tool name
     */
    setTool(tool) {
        this.mode.cancel();
        this.tool = tool;
        this.engine.refresh();
        this.updateToolbar();
        this.announceText(this.hint.textContent);
    }

    /**
     * Select a handle.
     *
     * @param {string|null} key handle key
     * @param {boolean} focus whether to move the keyboard focus to it
     */
    select(key, focus = true) {
        this.selected = key;
        this.engine.refresh();
        if (key !== null && focus) {
            this.engine.handles.get(key)?.node.focus({preventScroll: true});
        }
        this.updateToolbar();
    }

    /**
     * Delete the selected element.
     */
    removeSelected() {
        if (this.selected === null || !this.mode.canDelete() || !this.engine.handles.has(this.selected)) {
            return;
        }
        const infocus = this.engine.svg.contains(document.activeElement);
        this.mode.cancel();
        const key = this.selected;
        this.selected = null;
        this.mode.remove(key);
        if (infocus) {
            this.engine.svg.focus({preventScroll: true});
        }
        this.announce('announceremoved');
    }

    /**
     * Store a new answer.
     *
     * @param {Object} state the answer
     * @param {string|null} tag changes with the same tag in quick succession are undone together
     */
    commit(state, tag = null) {
        this.draft = null;
        if (this.answered && JSON.stringify(state) === JSON.stringify(this.state)) {
            this.engine.refresh();
            this.updateTable();
            return;
        }
        const now = Date.now();
        const merged = tag !== null && tag === this.merge.tag && now - this.merge.time < MERGE_TIME && this.step > 0;
        this.merge = {tag, time: now};
        this.history.splice(merged ? this.step : this.step + 1);
        this.history.push({state, answered: true});
        if (this.history.length > MAX_HISTORY) {
            this.history.shift();
        }
        this.step = this.history.length - 1;
        this.show(this.history[this.step]);
    }

    /**
     * Undo or redo.
     *
     * @param {number} direction -1 to undo, 1 to redo
     */
    travel(direction) {
        const entry = this.history[this.step + direction];
        if (entry && this.pointer === null) {
            this.step += direction;
            this.merge = {tag: null, time: 0};
            this.mode.cancel();
            this.show(entry);
            this.announce(direction < 0 ? 'announceundone' : 'announceredone');
        }
    }

    /**
     * Go back to the starting graph, which counts as no answer. This can be undone.
     */
    reset() {
        this.mode.cancel();
        this.commit(this.config.initial);
        this.history[this.step].answered = false;
        this.show(this.history[this.step]);
        this.announce('announcereset');
    }

    /**
     * Show an answer and write it to the form.
     *
     * @param {{state: Object, answered: boolean}} entry the answer
     */
    show({state, answered}) {
        this.state = state;
        this.answered = answered;
        this.engine.refresh();
        if (this.selected !== null && !this.engine.handles.has(this.selected)) {
            this.selected = null;
        }
        const field = this.region('answer');
        field.value = answered ? JSON.stringify(state) : '';
        // The quiz saves automatically and warns about unsaved changes on change events.
        field.dispatchEvent(new Event('change', {bubbles: true}));
        this.updateTable();
        this.updateToolbar();
    }

    /**
     * Read a message to screen reader users.
     *
     * @param {string} key language string
     * @param {Object} values values for the string
     * @param {boolean} visible also show it in place of the hint
     */
    announce(key, values = {}, visible = false) {
        const text = this.str(key, values);
        this.announceText(text);
        if (visible) {
            this.hint.textContent = text;
        }
    }

    /**
     * Read a text to screen reader users.
     *
     * @param {string} text the text
     */
    announceText(text) {
        const live = this.region('live');
        // The same text twice is only read again when it differs.
        live.textContent = live.textContent === text ? text + '\u00a0' : text;
    }
}

/**
 * Set up the graph of one question attempt.
 *
 * @param {string} id id of the widget element
 */
export const init = async(id) => {
    const root = document.getElementById(id);
    if (!root || root.dataset.initialised) {
        return;
    }
    root.dataset.initialised = 'true';
    root.classList.add(cls('ready'));
    const pending = new Pending('qtype_graphplot/student_plot:init');
    try {
        new Widget(root, JSON.parse(root.dataset.config), await loadStrings());
    } catch (error) {
        Notification.exception(error);
    }
    pending.resolve();
};
