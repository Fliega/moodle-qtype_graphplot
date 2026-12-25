# Changelog

All notable changes to Graph plot are listed here.

## 0.5.3-beta

- The data table of a question scrolls inside its own area on phones. Before, a table with several columns made the whole
  attempt page wider than the screen.
- Graphs with a polar grid have a clear background again. The circles of the grid were filled with black.
- On small screens the names beside a box plot are no longer cut off, and the labels of a pie chart no longer overlap.

## 0.5.2-beta

- Privacy: the default mark and the penalty an author last used are declared in the privacy registry and included in
  data exports. Before, the plugin stated that it stores no personal data.

## 0.5.1-beta

Security: parts of the answer key could be seen before the right answer was released.

- Feedback about boundary lines no longer names the inequality. The exact message appears together with the right
  answer.
- Random values that only the answer key uses are sent to the browser together with the right answer, not before.
- Feedback shows signs such as < as written, not as HTML code.
- Numbered markers of qualitative rules mark the position the rule asks for, so they appear with the right answer only.

## 0.5.0-beta

First beta. The feature set matches the specification; from here on changes to the response format and the answer key
syntax come with an upgrade path.

Documentation.

- README screenshots of every interaction mode, the review overlay and the editing form.
- Release notes and upgrade notes cover everything since 0.1.0.

Segments, rays, polar grids, box plots and pie charts.

- Points mode offers any combination of point, vector, segment and ray tools. Segments are graded by both ends in
  either order, rays by origin and direction. Answer keys accept `segment (1, 2) -- (4, 3)` and
  `ray (0, 0) -> (2, 1)`, and so do the starting elements.
- Polar grid for points mode on linear axes, with snapping to radius and 15 degree steps; arrow keys turn around the
  origin and change the radius.
- Coordinate grading can measure distance per axis in grid steps, so x and y tolerances follow their own units.
- Bars mode draws box plots (five handles kept in order) and pie charts (slices that always add up to 100 %).
  Statistics grading adds lower and upper quartiles and the interquartile range, and box plots are graded on their
  five values.

Tests.

- PHPUnit tests for the expression and definition parsers, every grader, the graph normalisation, random variables,
  the form mapping and validation, the question and question type (save, load, delete, Moodle XML round trip),
  rendering through the question engine, the templates, the schema repair and the privacy provider.
- A test helper with one question per interaction mode, used by the question generator and Behat.
- Behat scenarios for creating, editing and previewing questions, answering through the data table.

## 0.3.0

Interactive graph.

- SVG graph for all five modes, drawn in the browser with the same expression grammar as the server: points and
  vectors, curves moved by dragging, sliders or number fields, freehand and straight-line sketches with an eraser,
  draggable bars, and boundary lines with shading.
- Snapping to grid lines or half steps, logarithmic and multiples-of-pi axes, a coordinate read-out next to the
  pointer, and limits that match the server (elements, boundaries, strokes).
- Keyboard control with a crosshair, Shift for small steps, undo and redo (Ctrl+Z, Ctrl+Y), reset, and announcements
  for screen readers. A data table, shown or hidden from the toolbar, lists every value and accepts typed values.
- Review overlay with the result of each element, numbered markers that match the feedback, and the answer key.
- Live preview in the editing form, with click and drag to fill in answer key points, vectors and bar heights. Grading
  methods that do not fit the interaction mode can no longer be chosen.

## 0.2.0

Backup, restore and styles.

- Course and question bank backup and restore of the graph settings, answer key and random variables, with links in
  the combined feedback decoded on restore.
- Restore recognises questions that already exist in the target bank (identity hash covers the answer key and
  variables), so they are reused rather than duplicated.
- Styles for the canvas, review overlay, feedback callouts and data table, built on the theme colour variables so
  the graph follows light and dark mode, with visible focus rings and forced-colours support.
- The Moodle app is not supported; see the known limitations in the README.

## 0.1.0

Core question type and server-side grading.

- Five interaction modes: points and vectors, curve manipulation, freehand sketch, bars and distributions, region and
  inequality shading.
- Five grading methods, all run on the server against the normalised response: coordinate and vector tolerance with
  linear partial credit, sampled curve comparison (RMSE with coverage), qualitative rules (shifts, monotonicity,
  extrema, roots, values, slopes, asymptotes, parameters), bar heights and distribution statistics, and region overlap
  (IoU) with boundary line and style checks.
- Safe expression parser without `eval()`, with implicit multiplication and common functions.
- Answer key written as short text definitions with inner tolerance, limit, weight and a feedback callout.
- Random variables per variant, usable in the question text (`{a}`, `{=2*a}`), definitions and reference layers.
- Reference layers (functions, vertical lines, data points), linear, logarithmic and pi axis scales, snapping.
- Review feedback: numbered callouts for the parts that are not right, and a model answer where one can be derived.
- Moodle XML import and export.
- Upgrade step that keeps the data of an earlier build with a different schema in renamed tables.
