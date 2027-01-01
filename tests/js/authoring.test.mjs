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
 * The preview in the editing form.
 *
 * @module     qtype_graphplot/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {test} from 'node:test';
import {author} from './graphplot.mjs';
import {texts} from './kit/moodle.mjs';

test('A click on the preview fills the first empty row, until every row is in use', async() => {
    const form = await author({'targetdef[0]': '(1, 1)'}, 2);
    form.pointer.click(2, 3);
    assert.equal(form.value('targetdef[1]'), '(2, 3)');
    await form.drawn();
    form.pointer.click(-2, -3);
    assert.equal(form.note(), texts.previewfull);
    form.pointer.drag([2, 3], [4, -4]);
    assert.equal(form.value('targetdef[1]'), '(4, -4)');
});

test('An element that is given by an expression is not replaced by numbers', async() => {
    const form = await author({'targetdef[0]': '(sqrt(4), 1)'});
    form.pointer.drag([2, 1], [3, 3]);
    assert.equal(form.value('targetdef[0]'), '(sqrt(4), 1)');
    assert.equal(form.note(), texts.previewexpression);
});

test('Dragging draws a vector, and a dragged end keeps the word "free"', async() => {
    const form = await author({pointtool_point: '', pointtool_vector: '1', 'targetdef[0]': 'free (0, 0) -> (2, 2)', 'targettype[0]': 'vector'});
    form.pointer.drag([-3, -3], [-2, -2], [-1, -3]);
    assert.deepEqual([form.value('targettype[1]'), form.value('targetdef[1]')], ['vector', '(-3, -3) -> (-1, -3)']);
    await form.drawn();
    form.pointer.drag([2, 2], [3, 1]);
    assert.equal(form.value('targetdef[0]'), 'free (0, 0) -> (3, 1)');
});

test('Bars with signs in their names are written so that the server finds them', async() => {
    const form = await author({plotmode: 'bars', gradingmethod: 'stats', barlabels: 'A & B, p<0.05', 'targettype[0]': 'bar', 'targettype[1]': 'bar'});
    form.pointer.click(-3, 2);
    await form.drawn();
    form.pointer.click(3, 4);
    await form.drawn();
    assert.deepEqual([form.value('targetdef[0]'), form.value('targetdef[1]')], ['A & B = 2', '#2 = 4']);
    form.pointer.click(3, 1);
    assert.equal(form.value('targetdef[1]'), '#2 = 1');
});

test('Mistakes are listed and go away again, and the grading follows the kind of graph', async() => {
    const form = await author({'targetdef[0]': '(1, 2'});
    assert.equal(form.problems().length, 1);
    form.write('targetdef[0]', '(1, 2)');
    form.write('layers', 'sin x');
    await form.drawn();
    assert.equal(form.problems().length, 1);
    form.write('layers', '');
    form.write('plotmode', 'sketch');
    await form.drawn();
    assert.deepEqual(form.problems(), []);
    assert.equal(form.value('gradingmethod'), 'curve_sample');
    assert.deepEqual([form.value('targettype[0]'), form.value('targettype[1]')], ['point', 'equation'], 'A filled row is not changed unnoticed');
});

test('Settings that make no sense yet do not stop the preview', async() => {
    const form = await author();
    for (const [name, value] of [['xmax', '-50'], ['xstep', '0'], ['xscale', 'log'], ['ymin', ''], ['ystep', '1e-9'], ['barlabels', ','], ['plotmode', 'bars'],
        ['barchart', 'pie'], ['barchart', 'boxplot'], ['plotmode', 'curve'], ['curvetemplate', 'y = ']]) {
        form.write(name, value);
        await form.drawn();
        assert.ok(form.region.querySelector('svg').children.length, `${name} ${value}`);
    }
});
