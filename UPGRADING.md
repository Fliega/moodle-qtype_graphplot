# Upgrading

Notes for developers and site administrators moving between versions of Graph plot.

## Unreleased

- No database changes. Settings are kept in the existing JSON option columns.
- `pointtools` is now a comma-separated list of `point`, `vector`, `segment` and `ray`. The earlier values `points`,
  `vectors` and `both` are still read and are saved in the new format the next time a question is edited.
- New settings: `grid` (`cartesian` or `polar`) in the axis options, `chart` (`bars`, `boxplot` or `pie`) in the
  state options and `pointdistance` (`euclidean` or `axes`) in the grading options. Missing values fall back to the
  first of each list, so existing questions behave as before.
- The points mode response now always carries four lists:
  `{"points": [...], "vectors": [...], "segments": [[x1, y1, x2, y2], ...], "rays": [[x1, y1, x2, y2], ...]}`.
  Responses saved by earlier versions are read with empty segment and ray lists.
- Bars mode responses keep the `{"bars": [...]}` format. For a box plot they hold five sorted values (minimum,
  lower quartile, median, upper quartile, maximum); for a pie chart, shares that add up to 100.

## 0.1.0

- First release. Tables `qtype_graphplot_options`, `qtype_graphplot_targets` and `qtype_graphplot_vars`.
- If an earlier or different build of `qtype_graphplot` is installed, the upgrade compares its tables with
  `db/install.xml`. Tables that differ are renamed to `qtype_graphplot_old_<name>` with their data and created again.
  Questions whose settings were moved away show a notice until they are edited and saved. The renamed tables are
  dropped when the plugin is uninstalled.
- Responses are stored in the question attempt step as one JSON value `answer`. Its format per mode:
  - points: `{"points": [[x, y], ...], "vectors": [[x1, y1, x2, y2], ...]}`
  - curve: `{"params": {"name": value, ...}}`
  - sketch: `{"strokes": [[[x, y], ...], ...]}`
  - bars: `{"bars": [height, ...]}`
  - region: `{"boundaries": [[x1, y1, x2, y2, dashed], ...], "shaded": [[x, y], ...]}`
- The attempt's random variable values are stored in the first step as `_vars` (JSON) and `_variant`.
