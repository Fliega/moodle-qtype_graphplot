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
 * Loads the language strings of the widget once and fills in values without further requests.
 *
 * @module     qtype_graphplot/local/strings
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getStrings} from 'core/str';

/** @type {string[]} Strings used by the student widget. */
const KEYS = [
    'addboundary', 'addpoint', 'addray', 'addsegment', 'addshading', 'addstroke', 'addvector', 'announcecancelled',
    'announceinvalid', 'announcelimit', 'announcenoroom', 'announceplaced', 'announceredone', 'announceremoved',
    'announcereset', 'announceshaded', 'announcestarted', 'announceundone', 'announceunshaded', 'boundaries', 'boundaryno',
    'boundarystyle', 'dashed', 'datatable', 'deleteelement', 'deleteselected', 'endx', 'endy', 'graphlabel',
    'graphlabelreadonly', 'handleboundary', 'handlecurve', 'handlepieboundary', 'handlepoint', 'handleray', 'handleraythrough',
    'handleseed', 'handlesegment', 'handlevectorend', 'handlevectorstart', 'handlevertex', 'height', 'hintbars', 'hintboundary',
    'hintboxplot', 'hintcurve', 'hintcurveslider', 'hinterase', 'hintfreehand', 'hintline', 'hintpie', 'hintpoint', 'hintray',
    'hintsegment', 'hintshade', 'hintvector', 'keyboardhelp', 'newline', 'paramlockednote', 'paramslider', 'piesharetext',
    'pointno', 'points', 'polarposition', 'rayno', 'rays', 'redo', 'resetgraph', 'seedno', 'segmentno', 'segments',
    'shadedareas', 'share', 'solid', 'startx', 'starty', 'statuscorrect', 'statusincorrect', 'statuspartial', 'strokeno',
    'strokepoints', 'strokepointsvalue', 'strokes', 'throughx', 'throughy', 'togglestyle', 'tool_boundary', 'tool_erase',
    'tool_freehand', 'tool_line', 'tool_point', 'tool_ray', 'tool_segment', 'tool_shade', 'tool_vector', 'undo', 'value',
    'vectorno', 'vectors', 'xvalue', 'yvalue',
];

/** @type {string[]} Placeholders used in these strings. */
const PLACEHOLDERS = ['end', 'from', 'max', 'name', 'number', 'point', 'style', 'to', 'x', 'y'];

/**
 * Load the strings.
 *
 * @returns {Promise<Function>} resolves to a function (key, values) that returns the text
 */
export const loadStrings = async() => {
    // Each placeholder is replaced by its own name in braces, which is filled in later.
    const param = Object.fromEntries(PLACEHOLDERS.map((name) => [name, `{${name}}`]));
    const texts = await getStrings(KEYS.map((key) => ({key, component: 'qtype_graphplot', param})));
    const strings = new Map(KEYS.map((key, i) => [key, texts[i]]));
    return (key, values = {}) => strings.get(key).replace(/\{(\w+)\}/g, (match, name) => String(values[name] ?? match));
};
