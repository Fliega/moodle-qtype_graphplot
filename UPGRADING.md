# Upgrading

Notes for developers and site administrators moving between versions of Graph plot.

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
