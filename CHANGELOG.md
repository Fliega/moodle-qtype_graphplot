# Changelog

All notable changes to Graph plot are listed here.

## 1.0.3

- Box plots: values that lie on top of each other can be pulled apart in both directions.
- Pie charts: a boundary stops at the top instead of jumping to the other end, and empty slices can be opened again from both
  sides.
- Curves dragged on a grid move by whole steps. Before, a drag by 2 could end at 1.99998.
- A number that is still being typed is kept when the graph is drawn again, and counts before a drag.
- After the back button of the browser, the answer is always the graph that is shown.
- Editing form: numbers with a decimal comma are read. Before, a correct value of "1,5" was stored as 1 and a step of "0,5"
  as 0. Please check curve questions that were written with a comma.
- Editing form: questions with very large grid steps can be saved again, and numbers too large for the database are named.
- Preview in the editing form: the second end of a vector, segment or ray follows the mouse while it is dragged.
- Feedback with control characters no longer prevents the import of an exported question.
- The response history shows an emptied graph as such.

## 1.0.2

Released on 2026-12-31. Marking of turning points.

- The rules `minimum at` and `maximum at` rejected wide turning points, such as an exact parabola, when the allowed wobble was left on automatic. The curve is now
  followed on both sides until it comes back to the height of the turning point. Curves that were accepted before are still accepted.
- Marks of finished attempts change only when a teacher regrades them. Regrade quizzes that use these rules.

## 1.0.1

Released on 2026-12-31. Unfinished drawings are kept.

- Region questions: boundary lines without a shaded area were lost when a student went to another page of the quiz, reloaded
  the page or pressed *Check*. They are now stored and shown again. The answer still counts as not complete and gets no marks
  until an area is shaded.
- Points questions with points placed by the teacher: when a student removed all of them, they came back on the next page.
- The response history and the Responses report list the boundaries of such an unfinished region.
- Finished attempts keep their marks. Drawings that earlier versions did not store cannot be recovered.

## 1.0.0

Released on 2026-12-27. First stable version. The code is the same as in 0.5.4-beta.

- All browser tests also run in Firefox now.

## 0.5.4-beta

Marking. Marks of finished attempts change only when a teacher regrades them.

- Sketches on logarithmic axes: a straight stroke was read as a curve between its two ends, so that right drawings could get
  no marks.
- Sketches of a curve that leaves the graph at the top or bottom lost marks for the part that nobody can draw.
- Sketches that start a few pixels beside the axis failed the rules `yintercept`, `value`, `slope`, `increasing` and
  `decreasing`.
- Regions: cells exactly on a boundary were counted as wrong, and two regions that share a line needed it twice.
- Answers exactly on the edge of a tolerance could count as outside, because answers are stored with six decimals.
- Rules: a small allowed wobble was raised to the tolerance without a note.
- The model answer of a region question shows all regions of the answer key. For curved boundaries, which cannot be drawn,
  the answer key is listed and no wrong drawing is filled in.
- Regrading with a changed question is refused when old answers no longer fit: another interaction mode, removed tools,
  renamed parameters, inserted, moved or removed bars. Corrected labels, new bars at the end, new tools
  and new parameters are fine.

Display and editing.

- Box plots and pie charts were missing in the preview of the editing form, and an error covered the form. In the review of
  a box plot the right values were missing.
- Axis labels, bar labels and feedback such as `n<30` or `p<0.05` were cut at the sign when saving. Texts that were
  cut before have to be typed again. Bar labels such as `<18` can be used in the answer key.
- Tolerances, limits and weights above 99999 are refused in the form. Before, saving ended with a database error.
- The numbers in the markers of the review can be read in dark mode.
- Expressions pasted with a non-breaking space are read.
- On Moodle 4.5, the numbers of the markers had no colour next to the feedback, tools and sliders were laid out without
  space, and the menus of the data table had no style. They look the same as on Moodle 5.3 now.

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
