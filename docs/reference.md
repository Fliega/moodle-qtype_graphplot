# Graph plot: reference

## Features

### Interaction modes

- Points, vectors, segments and rays, in any combination per question
- Curve manipulation by dragging, with sliders or by typing parameter values
- Freehand sketch, also with straight segments and an eraser
- Bar charts, box plots and pie charts
- Region and inequality shading with solid or dashed boundaries

### Graph

- Interactive SVG graph that resizes with the page and follows the light and dark colours of the theme
- Axis bounds as expressions such as `-2*pi`; linear, logarithmic and multiples-of-pi scales; minor grid lines
- Polar grid for points mode on linear axes
- Snapping to the grid or to half steps, or free placement
- Reference layers: fixed functions, vertical lines and data points
- Undo, redo and reset

### Authoring

- Answer key in plain text, with weights and feedback per element
- Live preview of the axes, reference layers, starting graph and answer key. In points and bar questions, clicking or
  dragging on the preview adds answer key points, vectors and bar heights.
- Random variables per variant: `{a}` and `{=2*a}` in the question text, bare names in definitions
- Locked curve parameters and a maximum number of elements and boundaries, enforced on the server
- Moodle XML import and export, combined feedback, hints and interactive behaviour

### Review

- Elements coloured by result, with numbered markers that match the feedback
- Answer key with tolerance circles, target curves with their band, target bars and regions, when the right answer is
  shown

## Compatibility

| | |
| --- | --- |
| Component | `qtype_graphplot` |
| Install path | `question/type/graphplot` |
| Moodle | 4.5 LTS to 5.3 LTS |
| PHP | 8.1 or later, as required by the Moodle release |
| Databases | PostgreSQL and MariaDB (tested) |
| Release | 1.0.3 |
| Dependencies | None. No external services, CDNs or additional PHP extensions are needed. |

## Configuration

*Site administration > Plugins > Question types > Graph plot*

| Setting | Default | Purpose |
| --- | --- | --- |
| Default snapping | Grid lines | Snapping used for new questions |
| Default sample points | 100 | Number of x values at which curves are compared |
| Default region grid | 60 | Rows and columns of the grid used to compare shaded regions |

## Grading

| Method | Modes | What is compared |
| --- | --- | --- |
| Coordinate and vector tolerance | Points | Distance to the target, with full credit inside a tolerance and linear partial credit up to a limit |
| Curve comparison | Curve, sketch | RMSE over sampled x values |
| Qualitative rules | Curve, sketch | Properties of the curve, such as shifts, extrema and roots |
| Bars and statistics | Bars | Bar heights, pie shares, box plot values or statistics of the distribution |
| Region overlap | Region | Intersection over union of the shaded area, and the boundary lines |

- **Coordinate and vector tolerance.** The distance is a straight line, or measured per axis in grid steps so that x and
  y can have different units. Vectors are graded by length, angle and, optionally, tail position; segments by both ends
  in either order; rays by origin and direction. Extra elements can cost a penalty.
- **Curve comparison.** Samples are log-spaced on logarithmic axes. Sketches have a coverage requirement; parts of the curve
  above or below the graph do not count. Targets can be piecewise, for example `2x + 3 on [-2, 4]`.
- **Qualitative rules.** Examples are `shift right 2`, `increasing on [0, 5]`, `maximum at 3`, `root at -1`,
  `yintercept > 0`, `value at 2 = 5`, `slope on [0, 4] < 0`, `asymptote y = 0 right` and `param a > 0`.
- **Bars and statistics.** Statistics are mean, median, quartiles, interquartile range, mode, variance, standard
  deviation, skewness, total, minimum, maximum and range.
- **Region overlap.** Every linear boundary must be in the right place and style: dashed for `<`, solid for `<=`.

## Security and privacy

- The question type adds no capabilities and no web services. The question bank capabilities of Moodle apply.
- Expressions are evaluated by a recursive-descent parser with a fixed list of functions. `eval()` is not used.
- Answers are stored and exported by the Moodle question engine. The plugin has no tables with personal data.
  Moodle keeps the default mark and penalty an author last used as user preferences; the privacy provider declares and
  exports them.

## Backup and restore

Course and question bank backups contain the graph settings, the answer key and the random variables. On restore,
questions that already exist in the target question bank are reused rather than duplicated.

## Accessibility

Arrow keys move the selected element or a crosshair (Shift for small steps), Enter places an element, Space switches a
boundary between solid and dashed, Delete removes, Escape cancels and Ctrl+Z undoes. Changes are announced to screen
readers, and a data table lists every value for exact typing.

## Known limitations

- The Moodle app is not supported. It shows its standard message for question types it cannot display. Attempts work in
  the browser.
- Region boundaries are straight lines. Curved boundaries are graded on the shaded area only.
- Values are stored with six decimals. An axis narrower than about 0.001 cannot be marked reliably; use larger units.
- A question has at most 100 random variants, 50 elements of each kind, 10 boundaries and 40 bars.

## Roadmap

- Curved region boundaries
