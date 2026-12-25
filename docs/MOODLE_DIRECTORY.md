# Listing for the Moodle plugins directory

## Name

Graph plot: function graph and chart question type

## Short summary

Graphing question type for Moodle 4.5 to 5.3 quizzes: students plot points and vectors, sketch functions, build bar charts or shade inequalities. Marked automatically with tolerances. Beta release.

## Description

Recognising the right graph among four pictures is a different skill from drawing it. Graph plot tests the drawing: the student gets a coordinate system in the quiz and produces the graph, and Moodle marks it.

This is a beta release. Try it on a test site and in practice quizzes first, and check the marks before you rely on it for exams.

### Five task types and how each is marked

Points, vectors and lines. Students place points, vectors, segments or rays. Marks depend on the distance to the target, with full credit inside a tolerance and less further away.

Curve manipulation. Students drag a given curve, move sliders or type parameter values, for example to shift a demand curve. The curve is compared with the target over many x values.

Freehand sketch. Students draw a curve, for instance f'(x) below a given f(x). You can compare it with a target function or check properties such as "increasing on [0, 5]", "maximum at 3" or "root at -1".

Bars and distributions. Students set the heights of a bar chart, the five values of a box plot or the slices of a pie chart. You can ask for exact heights or for a statistic such as the mean, median or skewness.

Region and inequality shading. Students draw boundary lines, solid or dashed, and shade the area. Marks depend on the overlap with the right region and on the lines.

No task needs marking by hand. Partial credit, weights and feedback for single elements are possible, and extra points can cost marks.

### Writing a question

The answer key is typed as plain text, and a preview shows the graph with the key and its tolerance. In point and bar tasks you can click in the preview to fill in the key. Axes can be linear, logarithmic or in multiples of pi, and a polar grid is available for points. Fixed curves, lines and data points can be shown as a reference. Random variables give each student other numbers, with up to 100 versions of a question.

### What students see afterwards

The review colours each element by result and links it to its feedback with a number. If the quiz shows the right answer, the target graph is drawn over the student's work, including the tolerance.

Values can also be typed in a table, and elements moved with the arrow keys, so the mouse is optional. Changes are announced to screen readers.

### Subjects

Mathematics and physics are the obvious users. The type also suits economics (supply and demand), statistics (distributions with a given mean) and operations research (feasible regions).

### From installation to the first quiz

1. Install the plugin and finish the upgrade. No other plugin is required.
2. Set the default snapping under Site administration > Plugins > Question types > Graph plot. The other two settings control how finely curves and areas are compared and can stay as they are.
3. Create a question of the type Graph plot and choose what the student does, the axes and the answer key.
4. Answer it in the question preview, once correctly and once slightly wrong, to see whether the tolerance is fair.
5. Add it to a quiz.

### Permissions and data

Anyone who may add questions to a question bank can use the type. It defines no capabilities of its own.

Marking runs on your Moodle server, and the plugin loads no library from other sites. Answers are part of the quiz attempt, so Moodle handles their export and deletion. The plugin keeps two preferences for each author, the default mark and penalty used last, and declares them through the Privacy API.

### Known limits

- Boundaries of shaded regions are straight lines. For curved regions, only the shaded area is marked.
- A question allows up to 50 elements of each kind, 10 boundaries and 40 bars.
- The Moodle App cannot show the question. Students need a browser.

## Tags

graphing question, function graph, question type, vectors, bar chart, inequalities, curve sketching, mathematics

## Links

- Source code: https://github.com/Fliega/moodle-qtype_graphplot
- Documentation: https://github.com/Fliega/moodle-qtype_graphplot#readme
- Issue tracker: https://github.com/Fliega/moodle-qtype_graphplot/issues
