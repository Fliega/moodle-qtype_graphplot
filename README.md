<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/hero-dark.svg"><img src="docs/images/hero-light.svg" width="100%" alt="Graph plot, a Moodle question type. A tax of 2 is added and the student has moved the supply curve up to p = 2.8 + q. Wanted was p = 3 + q with a tolerance of 0.3, so the answer gets full marks."></picture>

<p align="center">
<a href="https://github.com/Fliega/moodle-qtype_graphplot/releases"><img src="docs/images/button-download.svg" width="124" alt="Download"></a>
<a href="docs/reference.md#grading"><img src="docs/images/button-reference.svg" width="168" alt="Marking in detail"></a>
</p>

Usually such a question shows four pictures and asks which one is right. Here students draw the answer themselves: they move the
curve, and Moodle measures how far it is from yours. Inside your tolerance they get full marks, further away the marks fall
gradually.

| Students can | and it is marked by |
|---|---|
| place points, vectors, segments and rays | distance, length and angle |
| drag a curve or its sliders | average distance from your curve, or rules |
| sketch a curve freehand | the same, plus how much of it was drawn |
| build bar charts, box plots, pie charts | heights, shares, or mean, median, skewness ... |
| shade regions | overlap of the areas, and solid or dashed borders |

**"I only care that it moved to the right."** Then write that instead of a curve:

```text
shift right 2
increasing on [0, 5]
maximum at 3
yintercept > 0
asymptote y = 0 right
```

Each rule is an element of the answer key, with its own weight and feedback.

<details>
<summary><b>Every student gets other numbers</b>, up to 100 variants</summary>

<br>

Set random variables, then write `{a}` or `{=2*a}` in the question text and the bare names in the answer key. The editing form
shows the graph and the answer key while you type. In points and bar questions you can click the key into the preview.

</details>

<details>
<summary><b>Without a mouse</b></summary>

<br>

Arrow keys move the selected element or a crosshair, Shift makes the steps small, Enter places, Delete removes, Ctrl+Z undoes.
A data table lists every value for exact typing, and changes are announced to screen readers.

</details>

<details>
<summary><b>What it cannot do</b>: the Moodle app, curved borders of regions, tiny axes</summary>

<br>

Attempts work in the browser, not in the app. Borders are straight lines; for curved ones only the shaded area counts. An axis
narrower than about 0.001 cannot be marked reliably, so use larger units. A question has at most 50 elements of each kind,
10 borders and 40 bars.

</details>

## Quality

<details>
<summary>230 unit tests, and 1,275 marks near the tolerances checked against a separate calculation. Not tried with real pens or Safari.</summary>

<br>

| What | How much (version 1.0.3) |
|---|---|
| Unit tests | 230 tests with 1,203 checks, Moodle 4.5 and 5.3, each on PostgreSQL and MariaDB |
| Browser tests | 15 scenarios with 212 steps in Chrome on Moodle 4.5 and 5.3; in Firefox with version 1.0.2 |
| JavaScript tests | 45 tests of drawing, dragging and typing in Node.js 22 |
| Marks (0.5.4-beta) | 1,275 marks at and around the tolerances, 4,093 expressions read by browser and server and compared |
| Trial (0.5.4-beta) | 300 students, 16 questions of all modes, two quizzes with 300 attempts each, with regrading, backup and restore |
| Drawing (0.5.4-beta) | mouse, touch and keyboard events in Chrome, a stroke with 5,000 movements, reload, ended session |
| Update (from 0.5.3-beta) | 600 attempts, marks the same. A regrade changed the marks of four questions, all upwards |

The code that marks answers has not changed since 0.5.4-beta. Not tested: real phones, tablets and pens, Safari, screen
readers, and more than 300 students at the same moment. Repeat it on your own site with the [test plan](docs/TEST_PLAN.md).

</details>

**Install** on Moodle 4.5 to 5.3: upload the ZIP under *Site administration > Plugins > Install plugins*, or copy it to
`question/type/graphplot` (from Moodle 5.1 `public/question/type/graphplot`). It needs no other plugin or service.

---

<p align="center"><a href="docs/reference.md">Reference</a> | <a href="CHANGELOG.md">Changes</a> | <a href="SUPPORT.md">Help</a> | <a href="SECURITY.md">Security</a> | <a href="CONTRIBUTING.md">Contribute</a> | <a href="LICENSE">GPL v3 or later</a>, by <a href="http://fliega.com">Fliega</a>, no warranty</p>
