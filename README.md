# Graph plot question type for Moodle

Interactive graph questions with server-side grading: students plot points and vectors, reshape or sketch curves,
shape bar charts or shade regions, and Moodle marks the result against an answer key with tolerances.

[![Moodle 4.5 to 5.3](https://img.shields.io/badge/Moodle-4.5%20to%205.3-f98012)](https://moodle.org)
[![CI](https://github.com/Fliega/moodle-qtype_graphplot/actions/workflows/ci.yml/badge.svg)](https://github.com/Fliega/moodle-qtype_graphplot/actions/workflows/ci.yml)
[![License: GPL v3+](https://img.shields.io/badge/License-GPL%20v3%2B-blue.svg)](LICENSE)

Most graph questions in Moodle end up as an image plus a multiple choice. Graph plot lets students do the actual
graphing work (shift a supply curve, sketch a derivative, build a skewed distribution, shade the feasible region of a
linear programme) and grades it mathematically. Nothing the browser computes is trusted: the server normalises the
response and runs the grading itself.

> **Status:** 0.5.1 (beta). All five interaction modes and grading methods, backup and restore, the interactive graph
> and the PHPUnit and Behat tests are complete. Please report problems in the issue tracker before using it for exams.

## Screenshots

Review of a points and vectors question: each element is coloured by its result and numbered to match its feedback,
with the answer key's tolerance circles and target vector shown.

![Points and vectors question in review](docs/screenshots/points-review.svg)

Curve manipulation: drag the curve or its handle, use the sliders or type exact values. Locked parameters cannot be
changed.

![Curve manipulation question](docs/screenshots/curve.svg)

Bars mode draws histograms, box plots and pie charts.

![Histogram, box plot and pie chart](docs/screenshots/bars.svg)

Region shading with solid and dashed boundaries.

![Region and inequality shading question](docs/screenshots/region.svg)

The editing form previews the graph, the answer key and its tolerance band as you type.

![Editing form with live preview](docs/screenshots/editing-form.svg)

## Features

- **Five interaction modes:** points, vectors, segments and rays (any mix of tools per question), curve manipulation
  with parameter sliders, freehand sketch, bars, box plots and pie charts, region and inequality shading with solid or
  dashed boundaries.
- **Five grading methods:**
  - *Coordinate and vector tolerance:* distance with linear partial credit between an inner tolerance and a limit,
    measured as a straight-line distance or per axis in grid steps (so x and y can have different units); vectors by
    length, angle and (optionally) tail position; segments by both ends in either order; rays by origin and direction;
    penalty for extra elements.
  - *Curve comparison:* RMSE over sampled x values, log-spaced on logarithmic axes, with a coverage requirement for
    sketches and piecewise targets ("2x + 3 on [-2, 4]").
  - *Qualitative rules:* `shift right 2`, `increasing on [0, 5]`, `maximum at 3`, `root at -1`, `yintercept > 0`,
    `value at 2 = 5`, `slope on [0, 4] < 0`, `asymptote y = 0 right`, `param a > 0`.
  - *Bars and statistics:* bar heights, pie shares or box plot values, or mean, median, quartiles, interquartile range,
    mode, variance, standard deviation, skewness, total and range of the distribution the bars or box plot describe.
  - *Region overlap:* intersection over union of the shaded area, plus a check that every linear boundary is drawn in
    the right place and style (dashed for `<`, solid for `<=`).
- **Answer key in plain text** with weights and a feedback callout per element.
- **Random variables** per variant (`{a}` and `{=2*a}` in the question text, bare names in definitions).
- **Reference layers:** fixed functions, vertical asymptotes and data points.
- **Axes:** expression bounds such as `-2*pi`, linear, logarithmic and multiples-of-pi scales, minor grid lines, a
  polar grid for points mode, snapping to the grid, half steps or free.
- **Guardrails:** locked curve parameters, maximum number of elements and boundaries, all enforced on the server.
- **Safe maths:** a recursive-descent expression parser with a fixed function list; no `eval()`.
- **Interactive SVG graph** that resizes with the page and follows the theme's light and dark colours: drag points,
  vector ends, curves, bars and boundary lines; draw freehand or with straight segments; erase parts of a sketch;
  undo, redo and reset.
- **Keyboard and screen reader support:** arrow keys move the selected element or a crosshair (Shift for small steps),
  Enter places an element, Space switches a boundary between solid and dashed, Delete removes, Escape cancels and
  Ctrl+Z undoes. Changes are announced, and a data table lists every value for exact typing.
- **Review overlay:** elements coloured by result, numbered markers that match the feedback callouts, and the answer
  key (tolerance circles, target curves with their band, target bars and regions) when the right answer is shown.
- **Live preview in the editing form:** shows the axes, reference layers, starting graph and answer key as you type;
  click or drag on it to add answer key points, vectors and bar heights.
- Moodle XML import and export, combined feedback, hints and interactive behaviour.

## Use cases

- Economics: shift supply and demand curves and mark the new equilibrium.
- Calculus: sketch f'(x) under a dashed f(x); transform functions with parameters.
- Physics: draw force vectors or velocity-time graphs.
- Statistics: build a distribution with a given mean and skewness.
- Linear programming: shade the feasible region of a system of inequalities.

## Requirements

- Moodle 4.5 LTS to 5.3 (PHP 8.1 or later).
- No external services, CDNs or PHP extensions beyond what Moodle needs, so it works on exam networks and with Safe
  Exam Browser.

## Installation

1. Download the release zip from [Releases](https://github.com/Fliega/moodle-qtype_graphplot/releases), or clone this
   repository into `question/type/graphplot` (Moodle 5.1 and later: `public/question/type/graphplot`).
2. Visit *Site administration > Notifications* to finish the installation.
3. Optional: set defaults for new questions in *Site administration > Plugins > Question types > Graph plot*.

To uninstall, delete all graph plot questions, then use *Site administration > Plugins > Plugins overview*.

## Configuration

| Setting | Purpose |
| --- | --- |
| Default snapping | Snapping used for new questions. |
| Default sample points | Number of x values at which curves are compared. |
| Default region grid | Grid size used to compare shaded regions. |

## Capabilities, privacy and web services

Graph plot uses the standard question bank capabilities and adds none. It stores no personal data: answers are kept
and exported by the question engine (privacy null provider). It has no web services.

## Known limitations

- The Moodle app is not supported: the question needs the full canvas, so the app shows its standard message for
  question types it cannot display. Attempts work in the browser.
- Region boundaries are straight lines; curved boundaries are graded on the shaded area only.

## Roadmap

- Stable release after feedback from the beta.
- Curved region boundaries.

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md). Security problems: [SECURITY.md](SECURITY.md).

## License and author

Copyright 2026 [Fliega](https://github.com/Fliega). Licensed under the
[GNU General Public License v3 or later](LICENSE).

Use at your own risk.
