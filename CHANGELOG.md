# Changelog

All notable changes to Graph plot are listed here.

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
