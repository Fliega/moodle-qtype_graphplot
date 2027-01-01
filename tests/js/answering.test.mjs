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
 * Drawing an answer with the pointer, the keyboard and the number fields.
 *
 * @module     qtype_graphplot/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {test} from 'node:test';
import {attempt, attempts, param, settings} from './graphplot.mjs';
import {choose, key, load, page, seen, send, settle, stub, template, type} from './kit/moodle.mjs';

test('A click places a point on the grid, and a drag beyond the graph ends at its edge', async() => {
    const graph = await attempt('points');
    graph.pointer.click(1.2, 2.9);
    assert.deepEqual(graph.answer().points, [[1, 3]]);
    graph.pointer.drag([1, 3], [4, 4], [40, -90]);
    assert.deepEqual(graph.answer().points, [[5, -5]]);
    assert.equal(graph.heard.length, 2);
    assert.equal(graph.cell('Point 1, x').value, '5');
});

test('A touch that the phone takes away changes nothing, and the next one works', async() => {
    const graph = await attempt('points');
    graph.pointer.down(1, 1, {pointerType: 'touch'});
    graph.pointer.move(2, 2, {pointerType: 'touch'});
    graph.pointer.cancel(2, 2);
    assert.equal(graph.answer(), null);
    assert.deepEqual(graph.handles(), []);
    graph.pointer.click(3, 3);
    assert.deepEqual(graph.answer().points, [[3, 3]]);
});

test('A second finger does not disturb the first one', async() => {
    const graph = await attempt('points');
    graph.pointer.down(1, 1);
    graph.pointer.down(4, 4, {pointerId: 2});
    graph.pointer.move(4, 4, {pointerId: 2});
    graph.pointer.up(4, 4, {pointerId: 2});
    graph.pointer.up(1, 1);
    assert.deepEqual(graph.answer().points, [[1, 1]]);
});

test('No more elements than allowed, with a message', async() => {
    const graph = await attempt('points', {maxelements: 2});
    [[1, 1], [2, 2], [3, 3]].forEach(([x, y]) => graph.pointer.click(x, y));
    assert.equal(graph.answer().points.length, 2);
    assert.match(graph.says(), /2/);
    graph.press('undo');
    assert.equal(graph.answer().points.length, 1);
    graph.press('undo');
    assert.equal(graph.answer(), null);
    graph.press('redo');
    graph.press('reset');
    assert.equal(graph.answer(), null);
    graph.press('undo');
    assert.deepEqual(graph.answer().points, [[1, 1]]);
});

test('Everything works with the keyboard alone', async() => {
    const graph = await attempt('points', {pointtools: ['vector']});
    graph.svg.focus();
    ['Enter', 'ArrowRight', 'ArrowUp', 'Enter'].forEach((name) => key(graph.svg, name));
    assert.deepEqual(graph.answer().vectors, [[0, 0, 1, 1]]);
    graph.handle('v:0:1').focus();
    key(graph.handle('v:0:1'), 'ArrowLeft');
    assert.deepEqual(graph.answer().vectors, [[0, 0, 0, 1]]);
    key(graph.handle('v:0:1'), 'ArrowDown');
    assert.deepEqual(graph.answer().vectors, [[0, 0, 0, 1]], 'A vector never shrinks to a point');
    key(graph.handle('v:0:1'), 'z', {ctrlKey: true});
    assert.deepEqual(graph.answer().vectors, [[0, 0, 1, 1]]);
    graph.handle('v:0:1').focus();
    key(graph.handle('v:0:1'), 'Delete');
    assert.deepEqual(graph.answer().vectors, []);
});

test('The number fields read a decimal comma, keep to the graph and refuse text', async() => {
    const graph = await attempt('points');
    graph.pointer.click(1, 1);
    const change = (value) => choose(graph.cell('Point 1, x'), value);
    change('2,5');
    assert.deepEqual(graph.answer().points, [[2.5, 1]]);
    change('1/4');
    assert.deepEqual(graph.answer().points, [[0.25, 1]]);
    change('99');
    assert.deepEqual(graph.answer().points, [[5, 1]]);
    for (const text of ['abc', '', '1e999', '1/0', '1,2,3']) {
        change(text);
        assert.deepEqual(graph.answer().points, [[5, 1]], text);
        assert.equal(graph.cell('Point 1, x').value, '5', text);
    }
    assert.equal(key(graph.cell('Point 1, x'), 'Enter'), false, 'Enter does not send the page');
});

test('After the back button, the answer field holds what the graph shows', async() => {
    const old = '{"points":[[4,4]],"vectors":[],"segments":[],"rays":[]}';
    const empty = await attempt('points', {}, old);
    assert.equal(empty.answer(), null);
    const state = {points: [[1, 2]], vectors: [], segments: [], rays: []};
    const graph = await attempt('points', {state, answered: true}, old);
    assert.deepEqual(graph.answer(), state);
    assert.deepEqual(graph.heard, [], 'Opening a page is no change');
});

test('A curve follows its sliders and its fields', async() => {
    const graph = await attempt('curve', {params: [param('h', {step: 0.5}), param('k', {locked: 1})]});
    const [h, k] = [0, 1].map((number) => document.getElementById(`q1_param${number}`));
    choose(h, '1,5');
    assert.deepEqual(graph.answer().params, {h: 1.5, k: 0});
    assert.ok(k.disabled);
    graph.pointer.drag([1.5, 0], [3.5, 2]);
    assert.deepEqual(graph.answer().params, {h: 3.5, k: 0}, 'The locked parameter stays');
});

test('A curve on a grid moves by whole steps, whatever its parameters do', async() => {
    const graph = await attempt('curve');
    graph.pointer.drag([0, 0], [2, 3]);
    assert.deepEqual(graph.answer().params, {h: 2, k: 3});
    const wave = await attempt('curve', {template: '3*sin(2*x + h) - k'});
    wave.pointer.drag([0, 0], [1, 2]);
    assert.deepEqual(wave.answer().params, {h: -2, k: -2});
});

test('A number that is still being typed survives a new drawing, and counts before a drag', async() => {
    const graph = await attempt('curve');
    const field = document.getElementById('q1_param0');
    // A browser tells about the change when the field loses the focus.
    field.addEventListener('blur', () => send(field, 'change'));
    type(field, '-');
    const canvas = graph.region('canvas');
    canvas.box = {width: 360, height: 300};
    document.observers.filter((one) => one.nodes.some(({node}) => node === canvas)).forEach((one) => one.listener([], one));
    assert.equal(field.value, '-');
    canvas.box = {width: 640, height: 480};
    document.observers.filter((one) => one.nodes.some(({node}) => node === canvas)).forEach((one) => one.listener([], one));
    type(field, '2');
    graph.pointer.drag([2, 0], [2, 3]);
    assert.deepEqual(graph.answer().params, {h: 2, k: 3});
    assert.equal(field.value, '2');
});

test('Bars stop at the edge of the graph and take their names from the teacher', async() => {
    const labels = ['p&lt;0.05', 'A &amp; B', '😀'];
    const graph = await attempt('bars', {bars: {labels, xvalues: [1, 2, 3], chart: 'bars'}});
    graph.pointer.drag([-4, 0], [-4, 50]);
    assert.deepEqual(graph.answer().bars, [5, 0, 0]);
    assert.equal(graph.handle('b:0').getAttribute('aria-label'), 'p<0.05');
    assert.ok(graph.cell('A & B, Height'));
    key(graph.handle('b:2'), 'End');
    key(graph.handle('b:2'), 'ArrowDown');
    assert.deepEqual(graph.answer().bars, [5, 0, 4]);
});

const boxplot = (bars) => ({initial: {bars}, bars: {labels: ['Min', 'Q1', 'Median', 'Q3', 'Max'], xvalues: [], chart: 'boxplot'}});

test('Values of a box plot that lie on top of each other can be pulled apart in both directions', async() => {
    const graph = await attempt('bars', boxplot([1, 1, 1, 1, 1]));
    graph.pointer.drag([0, 1], [0, 2], [0, 4]);
    assert.deepEqual(graph.answer().bars, [1, 1, 1, 1, 4]);
    graph.pointer.drag([0, 1], [0, 3]);
    assert.deepEqual(graph.answer().bars, [1, 1, 1, 3, 4]);
    graph.pointer.drag([0, 1], [0, 0], [0, -2]);
    assert.deepEqual(graph.answer().bars, [-2, 1, 1, 3, 4]);
    graph.pointer.drag([0, 1], [0, 5]);
    assert.deepEqual(graph.answer().bars, [-2, 1, 3, 3, 4], 'A value never passes its neighbour');
});

test('A click on a box plot without a movement keeps the values and counts as an answer', async() => {
    const graph = await attempt('bars', boxplot([1, 1, 2, 3, 4]));
    graph.pointer.click(0, 1);
    assert.deepEqual(graph.answer().bars, [1, 1, 2, 3, 4]);
});

/** A pie with a pointer that works in percent of the way round. */
const pie = async(bars, snap = 'grid') => {
    const graph = await attempt('bars', {initial: {bars}, axis: {snap}, bars: {labels: bars.map((share, i) => `S${i + 1}`), xvalues: [], chart: 'pie'}});
    const plot = [...graph.svg.children].filter((node) => node.localName === 'svg')[1];
    const [left, top, width, height] = ['x', 'y', 'width', 'height'].map((name) => Number(plot.getAttribute(name)));
    const r = Math.min(width, height) / 2 - 30;
    const at = (share) => ({clientX: left + width / 2 + r * Math.sin(share * Math.PI / 50), clientY: top + height / 2 - r * Math.cos(share * Math.PI / 50),
        pointerId: 1, button: 0});
    return {...graph, turn(...way) {
        send(graph.svg, 'pointerdown', at(way[0]));
        way.slice(1).forEach((share) => send(graph.svg, 'pointermove', at(share)));
        send(graph.svg, 'pointerup', at(way[way.length - 1]));
    }};
};

test('A boundary of a pie that is dragged past the top stops there', async() => {
    const graph = await pie([30, 40, 30]);
    graph.turn(70, 80, 95, 103, 108);
    assert.deepEqual(graph.answer().bars, [30, 70, 0]);
    graph.turn(30, 20, 5, -3, -8);
    assert.deepEqual(graph.answer().bars, [0, 100, 0]);
});

test('Empty slices of a pie can be opened again in both directions', async() => {
    const graph = await pie([0, 50, 0, 50, 0]);
    graph.turn(50, 55, 60);
    assert.deepEqual(graph.answer().bars, [0, 50, 10, 40, 0]);
    graph.turn(0, 5, 10);
    assert.deepEqual(graph.answer().bars, [10, 40, 10, 40, 0]);
    graph.turn(100, 97, 90);
    assert.deepEqual(graph.answer().bars, [10, 40, 10, 30, 10]);
    const other = await pie([50, 0, 50]);
    other.turn(50, 45, 40);
    assert.deepEqual(other.answer().bars, [40, 10, 50]);
});

test('A sketched stroke stays a function, and a new one replaces what it covers', async() => {
    const graph = await attempt('sketch');
    graph.pointer.drag([-4, 0], [4, 0]);
    graph.pointer.drag([-1, 3], [1, 3], [0, 3]);
    const {strokes} = graph.answer();
    assert.equal(strokes.length, 3);
    strokes.flat().forEach((point) => assert.ok(point.every(Number.isFinite)));
    strokes.forEach((stroke) => stroke.slice(1).forEach(([x], i) => assert.ok(x > stroke[i][0])));
    graph.press('erase');
    graph.pointer.drag([-5, 0], [5, 0]);
    assert.deepEqual(graph.answer().strokes, []);
});

test('The largest sketch that can be drawn fits into an answer', async() => {
    const graph = await attempt('sketch', {axis: {xmin: 0.0001, xmax: 0.0011, xstep: 0.0001, ymin: -123456, ymax: 123456, ystep: 10000}});
    for (let i = 0; i < 25; i++) {
        const from = 0.0001 + i * 0.00004;
        graph.pointer.drag(...Array.from({length: 24}, (unused, k) => [from + k * 0.0000016, k % 2 ? 120000 : -120000]));
    }
    const text = graph.region('answer').value;
    assert.ok(graph.answer().strokes.length <= 20);
    assert.ok(text.length < 65536, String(text.length));
});

test('Areas are shaded and cleared, and a line can be dashed', async() => {
    const graph = await attempt('region');
    graph.pointer.drag([-3, -3], [3, 3]);
    graph.press('style');
    assert.deepEqual(graph.answer().boundaries, [[-3, -3, 3, 3, 1]]);
    graph.press('shade');
    graph.pointer.click(-2, 3);
    graph.pointer.click(2, -3);
    assert.equal(graph.answer().shaded.length, 2);
    graph.pointer.click(-4, 2);
    assert.equal(graph.answer().shaded.length, 1);
});

test('Two graphs on a page do not mix, and a second start changes nothing', async() => {
    const [one, two] = await attempts({q1: settings('points'), q2: settings('bars')});
    one.pointer.click(1, 1);
    two.pointer.click(-4, 3);
    assert.deepEqual(one.answer().points, [[1, 1]]);
    assert.deepEqual(two.answer().bars, [3, 0, 0]);
    await (await load('student_plot')).init('q1');
    assert.equal(one.root.querySelectorAll('[data-action="undo"]').length, 1);
    assert.deepEqual(one.answer().points, [[1, 1]]);
});

test('The review shows the graph and takes no input', async() => {
    const state = {points: [[1, 2], [3, 4]], vectors: [], segments: [], rays: []};
    const review = {items: [{status: 'incorrect', kind: 'point', student: 1, marker: [3, 4], number: 1}], targets: [], model: null};
    const graph = await attempt('points', {state, answered: true, readonly: true, review});
    assert.equal(graph.region('toolbar'), null);
    assert.equal(graph.root.querySelectorAll('input:not([type="hidden"]), button, [tabindex]').length, 0);
    assert.match(graph.region('table').textContent, /Point 2 \(/);
    graph.pointer.click(0, 0);
    assert.deepEqual(graph.answer(), state);
});

test('Without the language texts there is a message, and the saved answer stays', async() => {
    page(template('widget', {id: 'q1', config: JSON.stringify(settings('points')), fieldname: 'a', value: 'kept', mode: 'points'}));
    stub('core/str', {getStrings: async() => {
        throw new Error('down');
    }});
    await (await load('student_plot')).init('q1');
    await settle();
    assert.equal(document.querySelector('[data-region="answer"]').value, 'kept');
    assert.equal(seen.exceptions.length, 1);
});
