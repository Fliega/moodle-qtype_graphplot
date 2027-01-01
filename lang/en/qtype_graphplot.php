<?php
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
 * Strings for component 'qtype_graphplot', language 'en'.
 *
 * @package    qtype_graphplot
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['addboundary'] = 'Add a boundary line';
$string['addparam'] = 'Add a parameter';
$string['addpoint'] = 'Add a point';
$string['addray'] = 'Add a ray';
$string['addsegment'] = 'Add a segment';
$string['addshading'] = 'Add a shaded area';
$string['addstroke'] = 'Add a line';
$string['addtargets'] = 'Add 2 more answer key elements';
$string['addvar'] = 'Add a variable';
$string['addvector'] = 'Add a vector';
$string['angletol'] = 'Vector angle tolerance (degrees)';
$string['angletol_help'] = 'Vectors whose direction is within this many degrees of the target direction get full credit for direction.';
$string['angletolmax'] = 'Vector angle limit (degrees)';
$string['angletolmax_help'] = 'Beyond this many degrees the direction earns no credit. Between the tolerance and the limit, credit falls in a straight line. Use the same value as the tolerance for all-or-nothing marking.';
$string['announcecancelled'] = 'Cancelled.';
$string['announceinvalid'] = 'This value cannot be used. The previous value was kept.';
$string['announcelimit'] = 'No more than {$a->max} can be placed. Delete one first.';
$string['announcenoroom'] = 'There is no free space for another line. Erase part of the sketch first.';
$string['announceplaced'] = 'Placed at ({$a->x}, {$a->y}).';
$string['announceredone'] = 'Redone.';
$string['announceremoved'] = 'Deleted.';
$string['announcereset'] = 'Back to the starting graph.';
$string['announceshaded'] = 'Area shaded.';
$string['announcestarted'] = 'Start placed at ({$a->x}, {$a->y}). Now choose the other end.';
$string['announceundone'] = 'Undone.';
$string['announceunshaded'] = 'Shading removed.';
$string['auto'] = 'Auto';
$string['barchart'] = 'Chart type';
$string['barchart_help'] = 'Bar chart: students drag bars to a height. Box plot: students drag the minimum, quartiles, median and maximum along the y-axis; they always stay in order. Pie chart: students drag the boundaries between slices, and the slices always add up to 100 %.';
$string['barlabels'] = 'Bar labels';
$string['barlabels_help'] = 'Comma separated labels, one per bar or pie slice, for example "Mo, Di, Mi, Do, Fr" or "0-10, 10-20, 20-30". Answer key elements refer to bars by label or by position (#1, #2 ...). Box plots use their fixed values Min, Q1, Median, Q3 and Max instead.';
$string['barvalues'] = 'Starting heights';
$string['barvalues_help'] = 'Comma separated values that the chart starts with: bar heights, the five box plot values in ascending order, or pie slice sizes (scaled to 100 %). Leave empty to start bars at zero, a box plot spread over the y range and pie slices of equal size.';
$string['barxvalues'] = 'Bar values for statistics';
$string['barxvalues_help'] = 'The number each bar stands for when statistics such as the mean or median are calculated, for example the midpoint of a class. Leave empty to use numeric labels, or 1, 2, 3 ... otherwise.';
$string['boundaries'] = 'Boundary lines';
$string['boundarycheckstyle'] = 'Check the line style of boundary {$a}.';
$string['boundarymatches'] = 'Boundary {$a} is correct.';
$string['boundarymissing'] = 'No boundary drawn along {$a}.';
$string['boundaryno'] = 'Boundary {$a->number}';
$string['boundarynotfound'] = 'A boundary line is missing or not in the right place.';
$string['boundaryok'] = 'Boundary of {$a} is correct.';
$string['boundaryshouldbedashed'] = 'The boundary of {$a} should be dashed, because the inequality is strict.';
$string['boundaryshouldbesolid'] = 'The boundary of {$a} should be solid, because points on the line are included.';
$string['boundarystyle'] = 'Line style';
$string['boundarytol'] = 'Boundary distance tolerance';
$string['boundarytol_help'] = 'How far, in graph units, a student boundary line may be from the line of a linear inequality and still count as that boundary. Leave empty for a quarter of the smaller grid step.';
$string['box_max'] = 'Maximum';
$string['box_median'] = 'Median';
$string['box_min'] = 'Minimum';
$string['box_q1'] = 'Lower quartile (Q1)';
$string['box_q3'] = 'Upper quartile (Q3)';
$string['cannotregradebars'] = 'The bars or slices were moved, removed or changed to another kind of chart. The stored answers no longer match them.';
$string['cannotregrademode'] = 'The kind of graph was changed. The stored answers do not fit the new one.';
$string['cannotregradeparams'] = 'A parameter of the curve was removed or renamed. The stored answers hold a value for it.';
$string['cannotregradetools'] = 'A drawing tool was removed. The stored answers can hold elements drawn with it.';
$string['chart_bars'] = 'Bar chart';
$string['chart_boxplot'] = 'Box plot';
$string['chart_pie'] = 'Pie chart';
$string['correctansweris'] = 'A correct answer is: {$a}';
$string['correctanswerrules'] = 'The answer key checks:';
$string['curvetemplate'] = 'Curve';
$string['curvetemplate_help'] = 'The function students reshape, written in x and the parameters below, for example "a*(x - h)^2 + k" or "m*x + b". Students change the parameters with sliders, number fields and by dragging the curve.';
$string['dashed'] = 'dashed';
$string['datatable'] = 'Data table';
$string['defaultsamples'] = 'Default sample points';
$string['defaultsamples_desc'] = 'Number of x values at which curves are compared, used for new questions.';
$string['defaultsnap'] = 'Default snapping';
$string['defaultsnap_desc'] = 'Snapping used for new questions.';
$string['deleteelement'] = 'Delete {$a->name}';
$string['deleteselected'] = 'Delete selected';
$string['distance_axes'] = 'Separately along x and y';
$string['distance_euclidean'] = 'Straight-line distance';
$string['endx'] = 'End x';
$string['endy'] = 'End y';
$string['errorbar'] = 'Write a bar target as "label = value", for example "Mo = 4" or "#2 = 4": {$a}';
$string['errorbarcount'] = 'Give exactly one value per bar ({$a} values).';
$string['errorbarlabel'] = 'There is no bar called "{$a}".';
$string['errorbetween'] = 'Enter a number from {$a->min} to {$a->max}.';
$string['errorboxorder'] = 'The five box plot values must be in ascending order: minimum, Q1, median, Q3, maximum.';
$string['errorbrackets'] = 'The brackets do not match.';
$string['errorduplicate'] = 'The name "{$a}" is used more than once.';
$string['errorduplicatelabels'] = 'Each bar needs its own label.';
$string['errorexprargs'] = 'The function {$a} has the wrong number of arguments.';
$string['errorexprchar'] = 'The character "{$a}" is not allowed in an expression.';
$string['errorexprdepth'] = 'The expression is nested too deeply.';
$string['errorexprempty'] = 'The expression is empty.';
$string['errorexprend'] = 'The expression ends too early; "{$a}" is missing.';
$string['errorexprincomplete'] = 'The expression is incomplete.';
$string['errorexprneedsbracket'] = 'Write the argument of {$a} in brackets, for example {$a}(x).';
$string['errorexprtoolong'] = 'The expression is longer than {$a} characters.';
$string['errorexprundefined'] = 'The value of "{$a}" is not defined (for example a division by zero).';
$string['errorexprunexpected'] = 'Unexpected "{$a}" in the expression.';
$string['errorexprunknown'] = 'Unknown name "{$a}". Use x, the curve parameters, the random variables, pi, e and the listed functions.';
$string['errorfield'] = '{$a}';
$string['errorinequality'] = 'Write inequalities in x and y joined by "and", for example "y >= 2x + 1 and x + y < 4": {$a}';
$string['errorinterval'] = 'Write an interval as [from, to] with two different numbers: {$a}';
$string['errorioutolerance'] = 'For regions the tolerances are overlap ratios from 0 to 1.';
$string['errorlogpositive'] = 'A logarithmic axis needs a minimum above zero.';
$string['errormethodmode'] = 'This grading method does not work with the chosen interaction mode.';
$string['errorname'] = '"{$a}" is not a valid name. Start with a letter, use letters, digits and _, and avoid x, y, pi, e and function names.';
$string['errornobars'] = 'Enter at least one bar label.';
$string['errornonnegative'] = 'Enter a number of zero or more.';
$string['errornoparams'] = 'Define at least one parameter for the curve.';
$string['errornotargets'] = 'Add at least one answer key element.';
$string['errornotools'] = 'Choose at least one element.';
$string['errornumber'] = '{$a}: enter a number such as 0.5, or leave the field empty.';
$string['errorparamanswer'] = 'The correct value must lie between the minimum and the maximum.';
$string['errorparamrange'] = 'Give the parameter a minimum and a larger maximum.';
$string['errorparamrule'] = 'Parameter rules only work in curve questions.';
$string['errorparamvalue'] = 'The starting value must lie between the minimum and the maximum.';
$string['errorpievalues'] = 'Pie slices cannot be negative and must add up to more than zero.';
$string['errorplotmode'] = 'Choose an interaction mode.';
$string['errorpoint'] = 'Write a point as (x, y): {$a}';
$string['errorpointdistance'] = 'Choose how distances are measured.';
$string['errorpolarscale'] = 'A polar grid needs linear x and y axes.';
$string['errorrange'] = 'The maximum must be larger than the minimum.';
$string['errorray'] = 'Write a ray as (x1, y1) -> (x2, y2), starting at the first point and passing through the second: {$a}';
$string['errorrule'] = 'This rule is not recognised: {$a}';
$string['errorruleparam'] = 'There is no curve parameter called "{$a}".';
$string['errorsegment'] = 'Write a segment as (x1, y1) -- (x2, y2) with two different ends: {$a}';
$string['errorshiftreference'] = 'Shift rules compare with a starting curve. Use a curve question, or add a function as a reference layer.';
$string['errorstat'] = 'Write a statistic as "mean = 50"; known statistics are mean, median, mode, variance, stddev, skewness, total, min, max, range, q1, q3 and iqr: {$a}';
$string['errorstatboxplot'] = 'A box plot defines only these statistics: {$a}.';
$string['errorstatpie'] = 'Statistics are not graded on a pie chart. Use slice targets such as "Rent = 30".';
$string['errorstep'] = 'The step must be larger than zero.';
$string['errortargettype'] = 'The chosen grading method accepts only these element types: {$a}.';
$string['errortoomanylines'] = 'This step draws more than {$a} grid lines. Choose a larger step.';
$string['errorunknownparam'] = 'There is no parameter called "{$a}".';
$string['errorvarnamemissing'] = 'Give the variable a name.';
$string['errorvarrange'] = 'Give the variable a minimum and a maximum that is not smaller.';
$string['errorvarstep'] = 'The step must be larger than zero.';
$string['errorvector'] = 'Write a vector as (x1, y1) -> (x2, y2), optionally starting with "free": {$a}';
$string['errorweights'] = 'At least one element needs a weight above zero.';
$string['extrapenalty'] = 'Penalty per extra element';
$string['extrapenalty_help'] = 'Subtracted from the grade for every element the student places beyond those that match the answer key. 0.1 takes off 10 % per extra element.';
$string['gradingheader'] = 'Grading thresholds';
$string['gradingmethod'] = 'Grading method';
$string['gradingmethod_help'] = 'How the answer is marked. Point and vector questions use distances. Curve questions compare the curve with the target function at many points, or check rules such as "increasing on [0, 5]". Bar questions check bar heights or statistics. Region questions compare the shaded area and the boundaries.';
$string['graphheader'] = 'Graph';
$string['graphlabel'] = 'Interactive graph';
$string['graphlabelreadonly'] = 'Graph of the answer. The values are listed below.';
$string['grid_cartesian'] = 'Square grid';
$string['grid_polar'] = 'Polar grid';
$string['gridtype'] = 'Grid';
$string['gridtype_help'] = 'A square grid, or circles around the origin with lines every 15 degrees. On a polar grid, points snap to the circles (one x grid step apart) and the lines, the arrow keys turn around the origin (left and right) and move outwards or inwards (up and down), and the coordinates show the radius r and the angle θ as well. Answers are still stored and graded as x and y. Needs linear axes.';
$string['handleboundary'] = 'Boundary {$a->number}, {$a->style}, point {$a->end} at ({$a->x}, {$a->y})';
$string['handlecurve'] = 'Curve, handle at ({$a->x}, {$a->y})';
$string['handlepieboundary'] = 'Boundary between {$a->from} and {$a->to}';
$string['handlepoint'] = 'Point {$a->number} at ({$a->x}, {$a->y})';
$string['handleray'] = 'Ray {$a->number}, start at ({$a->x}, {$a->y})';
$string['handleraythrough'] = 'Ray {$a->number}, passes through ({$a->x}, {$a->y})';
$string['handleseed'] = 'Shaded area {$a->number}, marked at ({$a->x}, {$a->y})';
$string['handlesegment'] = 'Segment {$a->number}, end {$a->end} at ({$a->x}, {$a->y})';
$string['handlevectorend'] = 'Vector {$a->number}, head at ({$a->x}, {$a->y})';
$string['handlevectorstart'] = 'Vector {$a->number}, tail at ({$a->x}, {$a->y})';
$string['handlevertex'] = 'Line {$a->number}, point {$a->point} at ({$a->x}, {$a->y})';
$string['height'] = 'Height';
$string['hintbars'] = 'Drag the bars to the right height.';
$string['hintboundary'] = 'Drag, or click two places, to draw a boundary line. Drag its points to move it.';
$string['hintboxplot'] = 'Drag the lines of the box plot to the five values. They always stay in order.';
$string['hintcurve'] = 'Drag the curve, or use the sliders and number fields.';
$string['hintcurveslider'] = 'Use the sliders and number fields to change the curve.';
$string['hinterase'] = 'Drag sideways over the part of the sketch you want to remove.';
$string['hintfreehand'] = 'Draw with the mouse, a pen or a finger. Drawing over a part replaces it.';
$string['hintline'] = 'Click to add the points of a line one after another. Use "New line" to start another one.';
$string['hintpie'] = 'Drag the boundaries between the slices. The slices always add up to 100 %.';
$string['hintpoint'] = 'Click to place a point. Drag a point to move it.';
$string['hintray'] = 'Drag, or click two places, to draw a ray from its start through a second point. Drag either point to move it.';
$string['hintsegment'] = 'Drag, or click two places, to draw a segment. Drag either end to move it.';
$string['hintshade'] = 'Click an area to shade it. Click it again to remove the shading.';
$string['hintvector'] = 'Drag, or click two places, to draw a vector from its tail to its head. Drag either end to move it.';
$string['hparam'] = 'Horizontal drag parameter';
$string['hparam_help'] = 'The parameter that changes when students drag the curve left or right, for example h in a*(x - h)^2 + k. Leave empty if dragging should not move the curve sideways.';
$string['initialpoints'] = 'Starting elements';
$string['initialpoints_help'] = 'Elements already on the graph when the student starts, one per line: points as (1, 2) (3, 4), a vector as (0, 0) -> (2, 1), a segment as segment (0, 0) -- (2, 1) and a ray as ray (0, 0) -> (2, 1).';
$string['iouweight'] = 'Weight of the shaded area';
$string['iouweight_help'] = 'Share of the grade that comes from how well the shaded area matches (0 to 1). The rest comes from drawing every boundary line in the right place and style. Regions without straight boundaries are graded on the area alone.';
$string['keyboardhelp'] = 'Move with the arrow keys, or in small steps with Shift. On the graph, press Enter to place an element at the crosshair. Press Tab to reach the elements, Delete to remove one, Space on a boundary to switch between solid and dashed, Escape to cancel, and Ctrl+Z to undo. Exact values can be typed in the data table or the number fields.';
$string['layers'] = 'Reference layers';
$string['layers_help'] = 'Fixed curves and points shown on the graph for context. One per line:

* y = x^2 (a function of x)
* x = 3 (a vertical line)
* points (1, 2) (2, 4) (data points)

Add "| solid", "| dashed" or "| dotted" for the line style and any other text after "|" as a label, for example "y = x^2 | dashed | f(x)". Random variables can be used.';
$string['marker'] = 'marker {$a}';
$string['maxboundaries'] = 'Maximum boundary lines';
$string['maxboundaries_help'] = 'How many boundary lines a student may draw (1 to 10).';
$string['maxpoints'] = 'Maximum elements';
$string['maxpoints_help'] = 'How many elements of each kind a student may place. 0 allows up to 50.';
$string['method_coordinate'] = 'Coordinate and vector tolerance';
$string['method_curve_sample'] = 'Curve comparison (RMSE)';
$string['method_qualitative'] = 'Qualitative rules';
$string['method_region'] = 'Region overlap and boundaries';
$string['method_stats'] = 'Bar heights and statistics';
$string['mincoverage'] = 'Required coverage';
$string['mincoverage_help'] = 'Share of the graded range (0 to 1) that a sketch must cover for full credit. Below it, the credit is reduced in proportion.';
$string['missingoptions'] = 'The graph settings of this question are missing. It was probably created with a different build of the graph plot question type. Ask the question author to open and save the question again.';
$string['mode_bars'] = 'Bars and distributions';
$string['mode_curve'] = 'Curve manipulation';
$string['mode_points'] = 'Points, vectors and lines';
$string['mode_region'] = 'Region and inequality shading';
$string['mode_sketch'] = 'Freehand sketch';
$string['modeheader'] = 'What the student does';
$string['newline'] = 'New line';
$string['noanswer'] = 'No answer given.';
$string['nogradingsettings'] = 'This grading method has no extra thresholds. Set tolerances on each answer key element.';
$string['noscript'] = 'This question needs JavaScript to draw on the graph.';
$string['notecoverage'] = 'The sketch covers only {$a} % of the graded range, so the credit was reduced.';
$string['noteextraelements'] = '{$a} extra element(s) on the graph reduced the grade.';
$string['notenocoverage'] = 'The sketch does not cover the graded range.';
$string['paramanswer'] = 'Correct';
$string['paramlocked'] = 'Locked';
$string['paramlockednote'] = 'fixed';
$string['parammax'] = 'Max';
$string['parammin'] = 'Min';
$string['paramname'] = 'Name';
$string['paramrow'] = 'Parameter {no}';
$string['paramrow_help'] = 'A parameter of the curve. Min and Max limit the slider, Step sets its increment (0 for any value), Start is the value students begin with and Correct is the value of the model answer. Locked parameters are shown but cannot be changed, for example to keep the slope fixed while students move a line.';
$string['paramslider'] = 'Slider for {$a->name}';
$string['paramstep'] = 'Step';
$string['paramvalue'] = 'Start';
$string['piesharetext'] = '{$a->from} {$a->x} %, {$a->to} {$a->y} %';
$string['pleaseplot'] = 'Please plot your answer on the graph.';
$string['plotmode'] = 'Interaction mode';
$string['plotmode_help'] = 'What students do on the graph:

* Points, vectors and lines: place points, or draw vectors, segments and rays between two points, on a square or polar grid.
* Curve manipulation: reshape a given function with sliders or by dragging it.
* Freehand sketch: draw a curve with the mouse, a pen or a finger.
* Bars and distributions: drag bars, box plot values or pie slices to the right size.
* Region and inequality shading: draw boundary lines, mark them dashed or solid and shade the solution region.';
$string['pluginname'] = 'Graph plot';
$string['pluginname_help'] = 'Students answer by working on an interactive graph: placing points and vectors, reshaping or sketching curves, shaping bar charts or shading regions. The answer is marked on the server against an answer key with tolerances.';
$string['pluginname_link'] = 'question/type/graphplot';
$string['pluginnameadding'] = 'Adding a graph plot question';
$string['pluginnameediting'] = 'Editing a graph plot question';
$string['pluginnamesummary'] = 'Students plot points, vectors, curves, bars or regions on an interactive graph. Grading runs on the server with tolerances, curve comparison, qualitative rules, statistics or region overlap.';
$string['pointdistance'] = 'Distance measure';
$string['pointdistance_help'] = 'How far a point is from its target. Straight-line distance: the tolerance is a circle around the target. Separately along x and y: the tolerance is a box, measured in grid steps, so a tolerance of 0.5 with an x step of 1 and a y step of 10 allows 0.5 sideways and 5 up or down. Use it when the axes have different units. It applies to points and to the ends of vectors, segments and rays.';
$string['pointno'] = 'Point {$a->number}';
$string['points'] = 'Points';
$string['pointtools'] = 'Elements';
$string['pointtools_help'] = 'Which elements students may place: points, vectors (arrows from a tail to a head), segments (a line between two ends) and rays (a line from a start through a second point, going on to the edge of the graph). Tick one or more.';
$string['polarposition'] = 'r = {$a->x}, θ = {$a->y}°';
$string['preview'] = 'Preview';
$string['preview_help'] = 'A live preview of the graph with the reference layers and the answer key. In points and bar questions you can click or drag on the preview to fill in the answer key.';
$string['previewexpression'] = 'This element uses an expression. Change it in the answer key.';
$string['previewfull'] = 'Every answer key row is in use. Add more elements below to place another one.';
$string['previewhintbars'] = 'Click or drag in the column of a bar to set its height in the answer key.';
$string['previewhintcharts'] = 'Write the answer key below. Box plot values are Min, Q1, Median, Q3 and Max, for example "Q1 = 12". Pie slices are percentages, for example "Rent = 30".';
$string['previewhintpoints'] = 'Click to add a point to the answer key. Drag a point to move it.';
$string['previewhintvectors'] = 'Drag to add a vector, segment or ray to the answer key (the first of them that is ticked). Drag either end to move it. If points are allowed too, click to add one.';
$string['previewlabel'] = 'Preview of the graph with the answer key';
$string['privacy:preference:defaultmark'] = 'The default mark set for a given question.';
$string['privacy:preference:penalty'] = 'The penalty for each incorrect try when questions are run using the \'Interactive with multiple tries\' or \'Adaptive mode\' behaviour.';
$string['rayno'] = 'Ray {$a->number}';
$string['rays'] = 'Rays';
$string['redo'] = 'Redo';
$string['regionresolution'] = 'Default region grid';
$string['regionresolution_desc'] = 'Number of rows and columns of the grid used to compare shaded regions, used for new questions.';
$string['resetgraph'] = 'Reset';
$string['resolution'] = 'Region sampling grid';
$string['resolution_help'] = 'Shaded areas are compared on a grid of this many rows and columns (10 to 200). Larger grids are more exact and take longer to grade.';
$string['responseclasscorrect'] = 'Correct';
$string['responseclassincorrect'] = 'Incorrect';
$string['responseclasspartial'] = 'Partially correct';
$string['samples'] = 'Sample points';
$string['samples_help'] = 'The number of x values at which the student curve and the target function are compared (10 to 1000).';
$string['scale_linear'] = 'Linear';
$string['scale_log'] = 'Logarithmic';
$string['scale_pi'] = 'Multiples of pi';
$string['seedno'] = 'Shaded area {$a->number}';
$string['segmentno'] = 'Segment {$a->number}';
$string['segments'] = 'Segments';
$string['shadedareas'] = 'Shaded areas';
$string['share'] = 'Share (%)';
$string['showtable'] = 'Show data table';
$string['showtable_help'] = 'Show a table under the graph where students can type exact values. The table stays in step with the graph and is always available to screen reader and keyboard users.';
$string['sketchinfo'] = 'Students draw freehand. Each stroke is smoothed, and where strokes overlap the last one counts.';
$string['snap_free'] = 'Free';
$string['snap_grid'] = 'Grid lines';
$string['snap_half'] = 'Half grid steps';
$string['snapmode'] = 'Snapping';
$string['snapmode_help'] = 'Where points land when students click or drag: on the grid, on half grid steps, or anywhere.';
$string['solid'] = 'solid';
$string['startx'] = 'Start x';
$string['starty'] = 'Start y';
$string['statuscorrect'] = 'Correct';
$string['statusincorrect'] = 'Not right';
$string['statusnote'] = 'Note';
$string['statuspartial'] = 'Partly right';
$string['strokeno'] = 'Line {$a->number}';
$string['strokepoints'] = 'Points';
$string['strokepointsvalue'] = '{$a->number} points from {$a->x} to {$a->y}';
$string['strokes'] = 'Sketched lines';
$string['summarybars'] = 'Bars: {$a}';
$string['summaryparams'] = 'Parameters: {$a}';
$string['summarypoints'] = 'Points: {$a}';
$string['summaryray'] = 'Ray {$a}';
$string['summaryregion'] = 'Boundaries: {$a->boundaries}; shaded at {$a->shaded}';
$string['summaryregionunshaded'] = 'Boundaries: {$a}; nothing shaded';
$string['summarysegment'] = 'Segment {$a}';
$string['summarysketch'] = 'Sketch with {$a->strokes} stroke(s) and {$a->points} points';
$string['summaryvector'] = 'Vector {$a}';
$string['targetdef'] = 'Definition';
$string['targetdef_help'] = 'The element in plain text. Numbers may be expressions with random variables.

* Point: (2, 3)
* Vector: (0, 0) -> (3, 4), or free (0, 0) -> (3, 4) to ignore where it starts
* Segment: (0, 0) -- (3, 4), the ends in any order
* Ray: (0, 0) -> (3, 4), starting at the first point and passing through the second
* Equation: 2x + 3, optionally "on [-2, 5]"
* Rule: shift right 2, increasing on [0, 5], maximum at 3, root at -1, yintercept > 0, value at 2 = 5, slope on [0, 4] < 0, asymptote y = 0 right, param a > 0
* Bar: Mo = 4 or #1 = 4; box plot: Q1 = 12 (Min, Q1, Median, Q3, Max); pie slice in percent: Rent = 30
* Statistic: mean = 50, skewness > 0.5, iqr = 10
* Region: y >= 2x + 1 and x + y < 4';
$string['targetfeedback'] = 'Feedback if wrong';
$string['targetfeedback_help'] = 'Shown next to a numbered marker on the graph when this element is not right, for example "Correct slope, but shifted left instead of right".';
$string['targetheader'] = 'Answer key';
$string['targetnumbers'] = 'Tolerance, limit, weight';
$string['targetnumbers_help'] = 'Tolerance: inside it the element earns full credit. Limit: beyond it, no credit; in between, credit falls in a straight line. Weight: the share of the grade compared with the other elements. Leave tolerance and limit empty for defaults based on the grid.

For curves the tolerance is the allowed RMSE, for rules the allowed error of the position or value checked (the limit is the allowed wobble of a sketch), and for regions both are overlap ratios such as 0.9 and 0.5.';
$string['targetouter'] = 'Limit';
$string['targetsyntax'] = 'Each element is one row. Choose its type and write it in the short form shown in the help, for example (2, 3) for a point or 2x + 3 for an equation.';
$string['targettol'] = 'Tolerance';
$string['targettype'] = 'Element type';
$string['targettype_help'] = 'Points, vectors, segments and rays are graded by distance, equations by comparing curves, rules by checking a property, bars and statistics by value, and regions by overlap. The grading method decides which types are used.';
$string['targettypeno'] = 'Element {no}';
$string['targetweight'] = 'Weight';
$string['throughx'] = 'Through x';
$string['throughy'] = 'Through y';
$string['togglestyle'] = 'Solid or dashed';
$string['tool_boundary'] = 'Boundary line';
$string['tool_erase'] = 'Erase';
$string['tool_freehand'] = 'Freehand';
$string['tool_line'] = 'Straight lines';
$string['tool_point'] = 'Point';
$string['tool_ray'] = 'Ray';
$string['tool_segment'] = 'Segment';
$string['tool_shade'] = 'Shade';
$string['tool_vector'] = 'Vector';
$string['toolbar'] = 'Graph tools';
$string['type_bar'] = 'Bar';
$string['type_equation'] = 'Equation';
$string['type_point'] = 'Point';
$string['type_ray'] = 'Ray';
$string['type_region'] = 'Region';
$string['type_rule'] = 'Rule';
$string['type_segment'] = 'Segment';
$string['type_stat'] = 'Statistic';
$string['type_vector'] = 'Vector';
$string['undo'] = 'Undo';
$string['value'] = 'Value';
$string['varheader'] = 'Random variables';
$string['varinfo'] = 'Variables get a different value for each student. Use {a} in the question text, {=2*a} for a calculated value, and the bare name a in definitions and layers.';
$string['varmax'] = 'Max';
$string['varmin'] = 'Min';
$string['varname'] = 'Name';
$string['varrow'] = 'Variable {no}';
$string['varrow_help'] = 'Values run from Min to Max in steps of Step. With few combinations every variant is different; the question engine hands out up to 100 variants.';
$string['varstep'] = 'Step';
$string['vectorno'] = 'Vector {$a->number}';
$string['vectors'] = 'Vectors';
$string['vparam'] = 'Vertical drag parameter';
$string['vparam_help'] = 'The parameter that changes when students drag the curve up or down, for example k in a*(x - h)^2 + k.';
$string['xlabel'] = 'x-axis label';
$string['xlabel_help'] = 'Axis labels with units, for example "Time (s)" or "Menge (Stück)".';
$string['xmax'] = 'x maximum';
$string['xmin'] = 'x minimum';
$string['xmin_help'] = 'The visible range of the axes. Expressions such as -2*pi are allowed.';
$string['xminor'] = 'x minor divisions';
$string['xminor_help'] = 'Number of thinner grid lines between two labelled grid lines.';
$string['xscale'] = 'x-axis scale';
$string['xscale_help'] = 'Linear, logarithmic (labels at powers of ten, needs a positive minimum) or multiples of pi (labels such as pi/2, useful for trigonometric functions).';
$string['xstep'] = 'x grid step';
$string['xstep_help'] = 'Distance between labelled grid lines. Points snap to these lines when snapping is on.';
$string['xvalue'] = 'x';
$string['ylabel'] = 'y-axis label';
$string['ymax'] = 'y maximum';
$string['ymin'] = 'y minimum';
$string['yminor'] = 'y minor divisions';
$string['yscale'] = 'y-axis scale';
$string['ystep'] = 'y grid step';
$string['yvalue'] = 'y';
