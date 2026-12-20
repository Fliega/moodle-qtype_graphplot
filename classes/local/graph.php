<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

declare(strict_types=1);

namespace qtype_graphplot\local;

use qtype_graphplot\math\expression;
use qtype_graphplot\math\expression_exception;
use qtype_graphplot\math\expression_parser;

/**
 * The resolved graph of one question attempt: axes, layers, starting state and limits.
 *
 * Built from the stored question options and the random variable values of
 * the attempt. All student input passes through normalise_state() before it
 * is graded or displayed, so nothing the browser sends is trusted.
 *
 * @package    qtype_graphplot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class graph {
    /** @var string[] Interaction modes. */
    public const MODES = ['points', 'curve', 'sketch', 'bars', 'region'];

    /** @var array<string, string[]> Grading methods allowed per mode, the first is the default. */
    public const MODE_METHODS = [
        'points' => ['coordinate'],
        'curve' => ['curve_sample', 'qualitative'],
        'sketch' => ['curve_sample', 'qualitative'],
        'bars' => ['stats'],
        'region' => ['region'],
    ];

    /** @var array<string, string[]> Target types allowed per grading method. */
    public const METHOD_TARGETS = [
        'coordinate' => ['point', 'vector'],
        'curve_sample' => ['equation'],
        'qualitative' => ['rule'],
        'stats' => ['bar', 'stat'],
        'region' => ['region'],
    ];

    /** @var int Hard limit on points or vectors per answer. */
    public const LIMIT_ELEMENTS = 50;

    /** @var int Hard limit on sketch strokes. */
    public const LIMIT_STROKES = 20;

    /** @var int Hard limit on points per stroke. */
    public const LIMIT_STROKE_POINTS = 400;

    /** @var int Hard limit on region boundaries. */
    public const LIMIT_BOUNDARIES = 10;

    /** @var int Hard limit on shaded seeds. */
    public const LIMIT_SEEDS = 20;

    /** @var int Hard limit on bars. */
    public const LIMIT_BARS = 40;

    /** @var int Largest accepted response in bytes. */
    public const MAX_RESPONSE_BYTES = 65536;

    /** @var definition_parser Parser bound to the variable values. */
    public readonly definition_parser $parser;

    /** @var array Resolved axis settings. */
    public readonly array $axis;

    /** @var array|null Cached parsed layers. */
    private ?array $layers = null;

    /** @var expression|null Cached curve template. */
    private ?expression $template = null;

    /**
     * Constructor.
     *
     * @param string $mode interaction mode
     * @param array $axisconfig stored axis settings
     * @param array $initialstate stored mode settings
     * @param array $gradingconfig stored grading settings
     * @param array $values random variable values
     */
    public function __construct(
        /** @var string Interaction mode. */
        public readonly string $mode,
        /** @var array Stored axis settings. */
        public readonly array $axisconfig,
        /** @var array Stored mode settings. */
        public readonly array $initialstate,
        /** @var array Stored grading settings. */
        public readonly array $gradingconfig,
        /** @var array<string, float> Variable values. */
        public readonly array $values = [],
    ) {
        $this->parser = new definition_parser($values);
        $this->axis = self::resolve_axis($axisconfig);
    }

    /**
     * Turn stored axis settings into numbers, with safe defaults.
     *
     * @param array $config stored settings
     * @return array
     */
    public static function resolve_axis(array $config): array {
        $num = static function ($value, float $default): float {
            if ($value === null || $value === '') {
                return $default;
            }
            try {
                $v = expression_parser::parse((string)$value, [])->evaluate();
                return is_nan($v) ? $default : $v;
            } catch (expression_exception $e) {
                return $default;
            }
        };
        $axis = [
            'xmin' => $num($config['xmin'] ?? null, -10),
            'xmax' => $num($config['xmax'] ?? null, 10),
            'ymin' => $num($config['ymin'] ?? null, -10),
            'ymax' => $num($config['ymax'] ?? null, 10),
            'xstep' => abs($num($config['xstep'] ?? null, 1)),
            'ystep' => abs($num($config['ystep'] ?? null, 1)),
            'xminor' => max(0, min(10, (int)($config['xminor'] ?? 0))),
            'yminor' => max(0, min(10, (int)($config['yminor'] ?? 0))),
            'xscale' => in_array($config['xscale'] ?? '', ['linear', 'log', 'pi'], true) ? $config['xscale'] : 'linear',
            'yscale' => in_array($config['yscale'] ?? '', ['linear', 'log'], true) ? $config['yscale'] : 'linear',
            'xlabel' => (string)($config['xlabel'] ?? ''),
            'ylabel' => (string)($config['ylabel'] ?? ''),
            'snap' => in_array($config['snap'] ?? '', ['grid', 'half', 'free'], true) ? $config['snap'] : 'grid',
            'showtable' => !empty($config['showtable']),
        ];
        if ($axis['xmax'] <= $axis['xmin']) {
            $axis['xmax'] = $axis['xmin'] + 10;
        }
        if ($axis['ymax'] <= $axis['ymin']) {
            $axis['ymax'] = $axis['ymin'] + 10;
        }
        if ($axis['xstep'] <= 0) {
            $axis['xstep'] = ($axis['xmax'] - $axis['xmin']) / 10;
        }
        if ($axis['ystep'] <= 0) {
            $axis['ystep'] = ($axis['ymax'] - $axis['ymin']) / 10;
        }
        // Logarithmic axes need a positive range.
        if ($axis['xscale'] === 'log' && $axis['xmin'] <= 0) {
            $axis['xscale'] = 'linear';
        }
        if ($axis['yscale'] === 'log' && $axis['ymin'] <= 0) {
            $axis['yscale'] = 'linear';
        }
        return $axis;
    }

    /**
     * Width of the x range.
     *
     * @return float
     */
    public function width(): float {
        return $this->axis['xmax'] - $this->axis['xmin'];
    }

    /**
     * Height of the y range.
     *
     * @return float
     */
    public function height(): float {
        return $this->axis['ymax'] - $this->axis['ymin'];
    }

    /**
     * The smaller grid step, used for default tolerances.
     *
     * @return float
     */
    public function unit(): float {
        return min($this->axis['xstep'], $this->axis['ystep']);
    }

    /**
     * Read a grading setting.
     *
     * @param string $name setting name
     * @param float $default default value
     * @return float
     */
    public function grading(string $name, float $default): float {
        $value = $this->gradingconfig[$name] ?? null;
        return ($value === null || $value === '' || !is_numeric($value)) ? $default : (float)$value;
    }

    /**
     * Reference layers, parsed once. Broken layers are skipped (they are validated on save).
     *
     * @return array<int, array>
     */
    public function layers(): array {
        if ($this->layers === null) {
            try {
                $this->layers = $this->parser->layers((string)($this->axisconfig['layers'] ?? ''));
            } catch (expression_exception $e) {
                $this->layers = [];
            }
        }
        return $this->layers;
    }

    /**
     * Curve parameters with numeric settings.
     *
     * @return array<int, array{name: string, min: float, max: float, step: float, value: float, answer: ?float, locked: bool}>
     */
    public function params(): array {
        $params = [];
        foreach ($this->initialstate['params'] ?? [] as $p) {
            $name = (string)($p['name'] ?? '');
            if ($name === '') {
                continue;
            }
            $min = (float)($p['min'] ?? -10);
            $max = (float)($p['max'] ?? 10);
            $step = abs((float)($p['step'] ?? 0));
            $value = (float)($p['value'] ?? 0);
            $answer = (isset($p['answer']) && $p['answer'] !== '' && $p['answer'] !== null) ? (float)$p['answer'] : null;
            $params[] = ['name' => $name, 'min' => min($min, $max), 'max' => max($min, $max), 'step' => $step,
                'value' => max(min($min, $max), min(max($min, $max), $value)), 'answer' => $answer,
                'locked' => !empty($p['locked'])];
        }
        return $params;
    }

    /**
     * Names of the curve parameters.
     *
     * @return string[]
     */
    public function param_names(): array {
        return array_column($this->params(), 'name');
    }

    /**
     * The curve template of a curve question.
     *
     * @return expression|null
     */
    public function template(): ?expression {
        if ($this->template === null && $this->mode === 'curve') {
            try {
                $this->template = $this->parser->function_of_x(
                    (string)($this->initialstate['template'] ?? ''),
                    $this->param_names()
                );
            } catch (expression_exception $e) {
                return null;
            }
        }
        return $this->template;
    }

    /**
     * Bar labels.
     *
     * @return string[]
     */
    public function bar_labels(): array {
        $labels = array_map('trim', explode(',', (string)($this->initialstate['labels'] ?? '')));
        $labels = array_values(array_filter($labels, fn($l) => $l !== ''));
        return array_slice($labels, 0, self::LIMIT_BARS);
    }

    /**
     * Numeric x value of each bar, used for statistics. Defaults to 1, 2, 3 ...
     *
     * @return float[]
     */
    public function bar_xvalues(): array {
        $n = count($this->bar_labels());
        try {
            $values = $this->parser->number_list((string)($this->initialstate['xvalues'] ?? ''));
        } catch (expression_exception $e) {
            $values = [];
        }
        if (count($values) !== $n) {
            $values = [];
            foreach ($this->bar_labels() as $i => $label) {
                $values[] = is_numeric($label) ? (float)$label : (float)($i + 1);
            }
        }
        return $values;
    }

    /**
     * Starting heights of the bars.
     *
     * @return float[]
     */
    public function bar_initial(): array {
        $n = count($this->bar_labels());
        try {
            $values = $this->parser->number_list((string)($this->initialstate['values'] ?? ''));
        } catch (expression_exception $e) {
            $values = [];
        }
        $values = array_slice($values, 0, $n);
        while (count($values) < $n) {
            $values[] = max(0.0, $this->axis['ymin']);
        }
        return $values;
    }

    /**
     * Maximum number of points or vectors a student may place.
     *
     * @return int
     */
    public function max_elements(): int {
        $max = (int)($this->initialstate['maxpoints'] ?? 0);
        return ($max <= 0 || $max > self::LIMIT_ELEMENTS) ? self::LIMIT_ELEMENTS : $max;
    }

    /**
     * Maximum number of region boundaries.
     *
     * @return int
     */
    public function max_boundaries(): int {
        $max = (int)($this->initialstate['maxboundaries'] ?? 0);
        return ($max <= 0 || $max > self::LIMIT_BOUNDARIES) ? self::LIMIT_BOUNDARIES : $max;
    }

    /**
     * Which element tools a points question offers: points, vectors or both.
     *
     * @return string
     */
    public function point_tools(): string {
        $tools = $this->initialstate['pointtools'] ?? 'points';
        return in_array($tools, ['points', 'vectors', 'both'], true) ? $tools : 'points';
    }

    /**
     * The state shown before the student does anything.
     *
     * @return array
     */
    public function initial_state(): array {
        switch ($this->mode) {
            case 'points':
                try {
                    $elements = $this->parser->initial_elements((string)($this->initialstate['initialpoints'] ?? ''));
                } catch (expression_exception $e) {
                    $elements = ['points' => [], 'vectors' => []];
                }
                return $elements;
            case 'curve':
                $params = [];
                foreach ($this->params() as $p) {
                    $params[$p['name']] = $p['value'];
                }
                return ['params' => $params];
            case 'sketch':
                return ['strokes' => []];
            case 'bars':
                return ['bars' => $this->bar_initial()];
            case 'region':
                return ['boundaries' => [], 'shaded' => []];
        }
        return [];
    }

    /**
     * Decode a response string. Anything malformed becomes null.
     *
     * @param string|null $json the raw response
     * @return array|null
     */
    public static function decode(?string $json): ?array {
        if ($json === null || $json === '' || strlen($json) > self::MAX_RESPONSE_BYTES) {
            return null;
        }
        $data = json_decode($json, true, 8);
        return is_array($data) ? $data : null;
    }

    /**
     * Clean a finite number, clamped to a range around the viewport.
     *
     * @param mixed $value the input
     * @param float $min lower bound
     * @param float $max upper bound
     * @return float|null null when not a finite number
     */
    private static function clean($value, float $min, float $max): ?float {
        if (!is_int($value) && !is_float($value) && !(is_string($value) && is_numeric($value))) {
            return null;
        }
        $v = (float)$value;
        if (!is_finite($v)) {
            return null;
        }
        return round(max($min, min($max, $v)), 6);
    }

    /**
     * Clean an x coordinate.
     *
     * @param mixed $v input
     * @return float|null
     */
    private function cx($v): ?float {
        $margin = $this->width() * 0.05;
        return self::clean($v, $this->axis['xmin'] - $margin, $this->axis['xmax'] + $margin);
    }

    /**
     * Clean a y coordinate.
     *
     * @param mixed $v input
     * @return float|null
     */
    private function cy($v): ?float {
        $margin = $this->height() * 0.05;
        return self::clean($v, $this->axis['ymin'] - $margin, $this->axis['ymax'] + $margin);
    }

    /**
     * Turn untrusted input into a valid state for this graph.
     *
     * Limits and locks set by the teacher are enforced here: locked curve
     * parameters are reset to their starting value, extra elements are dropped,
     * and every number is clamped to the viewport.
     *
     * @param array|null $data decoded response
     * @return array
     */
    public function normalise_state(?array $data): array {
        $data = $data ?? [];
        switch ($this->mode) {
            case 'points':
                $tools = $this->point_tools();
                $points = [];
                if ($tools !== 'vectors') {
                    foreach (array_slice((array)($data['points'] ?? []), 0, $this->max_elements()) as $p) {
                        if (is_array($p) && count($p) >= 2) {
                            $x = $this->cx($p[0] ?? null);
                            $y = $this->cy($p[1] ?? null);
                            if ($x !== null && $y !== null) {
                                $points[] = [$x, $y];
                            }
                        }
                    }
                }
                $vectors = [];
                if ($tools !== 'points') {
                    foreach (array_slice((array)($data['vectors'] ?? []), 0, $this->max_elements()) as $v) {
                        if (is_array($v) && count($v) >= 4) {
                            $c = [$this->cx($v[0] ?? null), $this->cy($v[1] ?? null), $this->cx($v[2] ?? null),
                                $this->cy($v[3] ?? null)];
                            if (!in_array(null, $c, true)) {
                                $vectors[] = $c;
                            }
                        }
                    }
                }
                return ['points' => $points, 'vectors' => $vectors];

            case 'curve':
                $params = [];
                $input = (array)($data['params'] ?? []);
                foreach ($this->params() as $p) {
                    $value = $p['locked'] ? null : self::clean($input[$p['name']] ?? null, $p['min'], $p['max']);
                    $params[$p['name']] = $value ?? $p['value'];
                }
                return ['params' => $params];

            case 'sketch':
                $strokes = [];
                foreach (array_slice((array)($data['strokes'] ?? []), 0, self::LIMIT_STROKES) as $stroke) {
                    $clean = [];
                    foreach (array_slice((array)$stroke, 0, self::LIMIT_STROKE_POINTS) as $p) {
                        if (is_array($p) && count($p) >= 2) {
                            $x = $this->cx($p[0] ?? null);
                            $y = $this->cy($p[1] ?? null);
                            if ($x !== null && $y !== null) {
                                $clean[] = [$x, $y];
                            }
                        }
                    }
                    if (count($clean) >= 2) {
                        $strokes[] = $clean;
                    }
                }
                return ['strokes' => $strokes];

            case 'bars':
                $initial = $this->bar_initial();
                $bars = [];
                $input = array_values((array)($data['bars'] ?? []));
                foreach ($initial as $i => $start) {
                    $bars[] = self::clean($input[$i] ?? null, min(0.0, $this->axis['ymin']), $this->axis['ymax']) ?? $start;
                }
                return ['bars' => $bars];

            case 'region':
                $boundaries = [];
                foreach (array_slice((array)($data['boundaries'] ?? []), 0, $this->max_boundaries()) as $b) {
                    if (is_array($b) && count($b) >= 4) {
                        $c = [$this->cx($b[0] ?? null), $this->cy($b[1] ?? null), $this->cx($b[2] ?? null),
                            $this->cy($b[3] ?? null)];
                        if (!in_array(null, $c, true) && ($c[0] != $c[2] || $c[1] != $c[3])) {
                            $c[] = empty($b[4]) ? 0 : 1;
                            $boundaries[] = $c;
                        }
                    }
                }
                $shaded = [];
                foreach (array_slice((array)($data['shaded'] ?? []), 0, self::LIMIT_SEEDS) as $s) {
                    if (is_array($s) && count($s) >= 2) {
                        $x = $this->cx($s[0] ?? null);
                        $y = $this->cy($s[1] ?? null);
                        if ($x !== null && $y !== null) {
                            $shaded[] = [$x, $y];
                        }
                    }
                }
                return ['boundaries' => $boundaries, 'shaded' => $shaded];
        }
        return [];
    }

    /**
     * Whether a normalised state holds an answer that can be graded.
     *
     * @param array $state normalised state
     * @return bool
     */
    public function has_content(array $state): bool {
        return match ($this->mode) {
            'points' => !empty($state['points']) || !empty($state['vectors']),
            'curve' => !empty($state['params']) || $this->template() !== null,
            'sketch' => !empty($state['strokes']),
            'bars' => !empty($state['bars']),
            'region' => !empty($state['shaded']),
            default => false,
        };
    }

    /**
     * Sample x values across an interval, log-spaced on a logarithmic x axis.
     *
     * @param float $from start
     * @param float $to end
     * @param int $n number of samples, at least 2
     * @return float[]
     */
    public function sample_xs(float $from, float $to, int $n): array {
        $n = max(2, $n);
        $xs = [];
        $log = $this->axis['xscale'] === 'log' && $from > 0 && $to > 0;
        for ($i = 0; $i < $n; $i++) {
            $t = $i / ($n - 1);
            $xs[] = $log ? exp(log($from) + $t * (log($to) - log($from))) : $from + $t * ($to - $from);
        }
        return $xs;
    }

    /**
     * Build the student's function from a curve or sketch state.
     *
     * For sketches the strokes are read as functions of x by linear
     * interpolation; where strokes overlap the one drawn last wins, which is
     * what students expect when they redraw part of a curve. Outside every
     * stroke the function is undefined (NAN).
     *
     * @param array $state normalised state
     * @return \Closure|null fn(float $x): float
     */
    public function student_function(array $state): ?\Closure {
        if ($this->mode === 'curve') {
            $template = $this->template();
            if ($template === null) {
                return null;
            }
            $values = $this->values + ($state['params'] ?? []);
            return static fn(float $x): float => $template->at($x, $values);
        }
        if ($this->mode === 'sketch') {
            $strokes = [];
            foreach ($state['strokes'] ?? [] as $stroke) {
                usort($stroke, fn($a, $b) => $a[0] <=> $b[0]);
                $strokes[] = $stroke;
            }
            if (!$strokes) {
                return null;
            }
            return static function (float $x) use ($strokes): float {
                for ($s = count($strokes) - 1; $s >= 0; $s--) {
                    $pts = $strokes[$s];
                    $n = count($pts);
                    if ($x < $pts[0][0] || $x > $pts[$n - 1][0]) {
                        continue;
                    }
                    // Binary search for the segment that contains x.
                    $lo = 0;
                    $hi = $n - 1;
                    while ($hi - $lo > 1) {
                        $mid = intdiv($lo + $hi, 2);
                        if ($pts[$mid][0] <= $x) {
                            $lo = $mid;
                        } else {
                            $hi = $mid;
                        }
                    }
                    $dx = $pts[$hi][0] - $pts[$lo][0];
                    if ($dx <= 0) {
                        return ($pts[$lo][1] + $pts[$hi][1]) / 2;
                    }
                    $t = ($x - $pts[$lo][0]) / $dx;
                    return $pts[$lo][1] + $t * ($pts[$hi][1] - $pts[$lo][1]);
                }
                return NAN;
            };
        }
        return null;
    }

    /**
     * The curve that shift rules compare against: the starting curve of a
     * curve question, or else the first function reference layer.
     *
     * @return \Closure|null fn(float $x): float
     */
    public function reference_function(): ?\Closure {
        if ($this->mode === 'curve' && $this->template() !== null) {
            return $this->student_function($this->initial_state());
        }
        foreach ($this->layers() as $layer) {
            if ($layer['type'] === 'function') {
                $expr = $layer['expr'];
                $values = $this->values;
                return static fn(float $x): float => $expr->at($x, $values);
            }
        }
        return null;
    }

    /**
     * Shaded test for a region state: a point is shaded when it lies on the
     * same side of every student boundary as one of the shaded seeds.
     *
     * @param array $state normalised region state
     * @return \Closure fn(float $x, float $y): bool
     */
    public function region_function(array $state): \Closure {
        $lines = [];
        foreach ($state['boundaries'] ?? [] as $b) {
            // Line through (x1, y1) and (x2, y2) as ax + by + c = 0.
            $a = $b[3] - $b[1];
            $bb = $b[0] - $b[2];
            $c = -($a * $b[0] + $bb * $b[1]);
            $lines[] = [$a, $bb, $c];
        }
        $signature = static function (float $x, float $y) use ($lines): string {
            $sig = '';
            foreach ($lines as [$a, $b, $c]) {
                $sig .= ($a * $x + $b * $y + $c) >= 0 ? '+' : '-';
            }
            return $sig;
        };
        $seeds = [];
        foreach ($state['shaded'] ?? [] as $s) {
            $seeds[$signature($s[0], $s[1])] = true;
        }
        return static fn(float $x, float $y): bool => isset($seeds[$signature($x, $y)]);
    }
}
