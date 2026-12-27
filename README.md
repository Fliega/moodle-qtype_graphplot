# Graph plot question type for Moodle

A question type for interactive graph questions: students plot points and vectors, reshape or sketch curves, build charts
or shade regions, and Moodle marks the result on the server against an answer key with tolerances.

[![CI](https://github.com/Fliega/moodle-qtype_graphplot/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/Fliega/moodle-qtype_graphplot/actions/workflows/ci.yml)
[![Release](https://img.shields.io/github/v/release/Fliega/moodle-qtype_graphplot?include_prereleases&label=release)](https://github.com/Fliega/moodle-qtype_graphplot/releases)
![Moodle 4.5 to 5.3](https://img.shields.io/badge/Moodle-4.5%20to%205.3-f98012)
[![License: GPL v3 or later](https://img.shields.io/badge/license-GPL--3.0--or--later-blue)](LICENSE)

[Features](#features) · [Grading](#grading) · [Compatibility](#compatibility) · [Installation](#installation) ·
[Changelog](CHANGELOG.md) · [Support](SUPPORT.md)

![Points and vectors question in review, with coloured results, numbered markers and the answer key](docs/screenshots/points-review.svg)

## Overview

Graph questions in Moodle are often reduced to an image with multiple choice answers. With Graph plot, students do the
graphing work itself: they shift a supply curve, sketch a derivative, build a skewed distribution or shade the feasible
region of a linear programme.

The browser provides the interactive graph, but its calculations are not trusted. The server normalises the response and
runs the grading itself.

> **Status:** This is a beta release. Test it on a staging site and report problems in the
> [issue tracker](https://github.com/Fliega/moodle-qtype_graphplot/issues) before using it for exams.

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

## Screenshots

The images are drawings of the interface, not screen captures.

**Curve manipulation.** Students drag the curve or its handle, use the sliders or type exact values. Locked parameters
cannot be changed.

![Curve manipulation question with sliders](docs/screenshots/curve.svg)

**Bars mode** with histograms, box plots and pie charts

![Histogram, box plot and pie chart](docs/screenshots/bars.svg)

**Region shading** with solid and dashed boundaries

![Region and inequality shading question](docs/screenshots/region.svg)

**Editing form** with a preview of the graph, the answer key and its tolerance band

![Editing form with live preview](docs/screenshots/editing-form.svg)

## Compatibility

| | |
| --- | --- |
| Component | `qtype_graphplot` |
| Install path | `question/type/graphplot` |
| Moodle | 4.5 LTS to 5.3 LTS |
| PHP | 8.1 or later, as required by the Moodle release |
| Databases | PostgreSQL and MariaDB (tested) |
| Release | 0.5.4-beta (beta) |
| Dependencies | None. No external services, CDNs or additional PHP extensions are needed. |

## Quality

| What | How much, version 0.5.4-beta |
| --- | --- |
| Unit tests | 190 tests with 1,019 checks on Moodle 5.3 (PostgreSQL and MariaDB) and Moodle 4.5 (PostgreSQL) |
| Browser tests | 11 scenarios with 122 steps in Chrome on Moodle 5.3 |
| Marks | 1,275 marks at and around the tolerances compared with an own calculation, for all interaction modes; 4,093 expressions read by the browser and by the server and compared |
| Trial with realistic data | 300 students, 16 questions of all modes, two quizzes with 300 attempts each: marks, reports, regrading, backup and two restores, copy, course reset and deletion of personal data |
| Drawing | Mouse, touch and keyboard events in Chrome, a stroke with 5,000 movements, page change, reload and an ended session |
| Update | Update from 0.5.3-beta with 600 attempts: marks and answers the same. A regrade of 9,600 answers changed the marks of four questions, all upwards |
| Security | Pages and reports called as manager, teacher, tutor of one group, teacher without a group, student and visitor |

Not tested: real phones, tablets and pens, Safari, Firefox and screen readers in this version, and more than 300 students
at the same moment. The figures do not replace a trial on your own site. The [test
plan](https://github.com/Fliega/moodle-qtype_graphplot/blob/main/docs/TEST_PLAN.md) describes all cases, the test data and
the measured times.

## Installation

1. Download the ZIP file from the [releases page](https://github.com/Fliega/moodle-qtype_graphplot/releases) and upload it
   under *Site administration > Plugins > Install plugins*. Alternatively, copy the plugin to `question/type/graphplot`
   (`public/question/type/graphplot` in Moodle 5.1 and later).
2. Open *Site administration > Notifications* and complete the installation.
3. Optional: set defaults for new questions, see [Configuration](#configuration).

To uninstall the plugin, delete all graph plot questions and then use *Site administration > Plugins > Plugins overview*.

## Configuration

*Site administration > Plugins > Question types > Graph plot*

| Setting | Default | Purpose |
| --- | --- | --- |
| Default snapping | Grid lines | Snapping used for new questions |
| Default sample points | 100 | Number of x values at which curves are compared |
| Default region grid | 60 | Rows and columns of the grid used to compare shaded regions |

## Usage

Typical uses are:

- Economics: shift supply and demand curves and mark the new equilibrium
- Calculus: sketch f'(x) under a dashed f(x), or transform functions with parameters
- Physics: draw force vectors or velocity-time graphs
- Statistics: build a distribution with a given mean and skewness
- Linear programming: shade the feasible region of a system of inequalities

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

- Stable release after feedback from the beta
- Curved region boundaries

## Support and contributing

- Questions, bug reports and feature requests: [SUPPORT.md](SUPPORT.md)
- Security problems: [SECURITY.md](SECURITY.md)
- Development and pull requests: [CONTRIBUTING.md](CONTRIBUTING.md)
- Version history: [CHANGELOG.md](CHANGELOG.md)

## License

Copyright 2026 [Fliega](https://github.com/Fliega). Licensed under the [GNU General Public License v3 or later](LICENSE).
Provided without warranty; use at your own risk.
