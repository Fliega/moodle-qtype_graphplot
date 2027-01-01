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

use qtype_graphplot\math\expression_exception;
use qtype_graphplot\math\expression_parser;

/**
 * Checks the editing form data and names each problem next to its field.
 *
 * The browser shows the same kind of messages while the teacher types; this
 * class is the authority on save.
 *
 * @package    qtype_graphplot
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class validator {
    /** @var int Largest weight that fits into the database. */
    private const MAX_NUMBER = 99999;

    /** @var int Largest tolerance or value of a random variable that fits into the database. */
    private const MAX_VALUE = 999999999;

    /** @var array<string, string> Errors keyed by form element name. */
    private array $errors = [];

    /**
     * Validate form data.
     *
     * @param \stdClass $formdata the submitted data
     * @return array<string, string> errors keyed by form element name
     */
    public static function validate(\stdClass $formdata): array {
        $v = new self();
        $v->run($formdata);
        return $v->errors;
    }

    /**
     * Record an error unless the field already has one.
     *
     * @param string $field element name
     * @param string $key language string key
     * @param mixed $a string parameter
     */
    private function error(string $field, string $key, $a = null): void {
        if (!isset($this->errors[$field])) {
            $this->errors[$field] = get_string($key, 'qtype_graphplot', $a);
        }
    }

    /**
     * Whether a name is a valid identifier for variables and parameters.
     *
     * @param string $name the name
     * @return bool
     */
    public static function valid_name(string $name): bool {
        return (bool)preg_match('/^[A-Za-z][A-Za-z0-9_]{0,31}$/', $name)
            && !expression_parser::is_reserved($name) && !in_array($name, ['x', 'y'], true);
    }

    /**
     * Evaluate a constant expression for an axis field.
     *
     * @param \stdClass $data form data
     * @param string $field field name
     * @return float|null null when invalid (an error is recorded)
     */
    private function constant(\stdClass $data, string $field): ?float {
        $text = trim((string)($data->$field ?? ''));
        try {
            $value = expression_parser::parse($text, [])->evaluate();
            if (is_nan($value)) {
                throw new expression_exception('errorexprundefined', $text);
            }
            return $value;
        } catch (expression_exception $e) {
            $this->error($field, 'errorfield', $e->getMessage());
            return null;
        }
    }

    /**
     * Run all checks.
     *
     * @param \stdClass $data form data
     */
    private function run(\stdClass $data): void {
        $mode = $data->plotmode ?? '';
        if (!in_array($mode, graph::MODES, true)) {
            $this->error('plotmode', 'errorplotmode');
            return;
        }
        $method = $data->gradingmethod ?? '';
        if (!in_array($method, graph::MODE_METHODS[$mode], true)) {
            $this->error('gradingmethod', 'errormethodmode');
        }

        // Axes.
        $xmin = $this->constant($data, 'xmin');
        $xmax = $this->constant($data, 'xmax');
        $ymin = $this->constant($data, 'ymin');
        $ymax = $this->constant($data, 'ymax');
        $xstep = $this->constant($data, 'xstep');
        $ystep = $this->constant($data, 'ystep');
        if ($xmin !== null && $xmax !== null && $xmax <= $xmin) {
            $this->error('xmax', 'errorrange');
        }
        if ($ymin !== null && $ymax !== null && $ymax <= $ymin) {
            $this->error('ymax', 'errorrange');
        }
        foreach (['xstep' => [$xstep, $xmin, $xmax], 'ystep' => [$ystep, $ymin, $ymax]] as $field => [$step, $lo, $hi]) {
            if ($step === null) {
                continue;
            }
            if ($step <= 0) {
                $this->error($field, 'errorstep');
            } else if ($lo !== null && $hi !== null && $hi > $lo && ($hi - $lo) / $step > 200) {
                $this->error($field, 'errortoomanylines', 200);
            }
        }
        if (($data->xscale ?? '') === 'log' && $xmin !== null && $xmin <= 0) {
            $this->error('xmin', 'errorlogpositive');
        }
        if (($data->yscale ?? '') === 'log' && $ymin !== null && $ymin <= 0) {
            $this->error('ymin', 'errorlogpositive');
        }
        if (
            ($data->gridtype ?? '') === 'polar'
            && (($data->xscale ?? 'linear') !== 'linear' || ($data->yscale ?? 'linear') !== 'linear')
        ) {
            $this->error('gridtype', 'errorpolarscale');
        }

        // Random variables.
        $varnames = [];
        foreach ((array)($data->varname ?? []) as $i => $name) {
            $name = trim((string)$name);
            $min = form_mapper::optional_number($data->varmin[$i] ?? null);
            $max = form_mapper::optional_number($data->varmax[$i] ?? null);
            $step = form_mapper::optional_number($data->varstep[$i] ?? null);
            if ($name === '') {
                if ($min !== null || $max !== null) {
                    $this->error("varname[$i]", 'errorvarnamemissing');
                }
                continue;
            }
            if (!self::valid_name($name)) {
                $this->error("varname[$i]", 'errorname', $name);
            } else if (in_array($name, $varnames, true)) {
                $this->error("varname[$i]", 'errorduplicate', $name);
            }
            $varnames[] = $name;
            if ($min === null || $max === null) {
                $this->error("varname[$i]", 'errorvarrange');
            } else if ($max < $min) {
                $this->error("varname[$i]", 'errorvarrange');
            } else if (max(abs($min), abs($max), abs($step ?? 0)) > self::MAX_VALUE) {
                $this->error("varname[$i]", 'errorbetween', ['min' => -self::MAX_VALUE, 'max' => self::MAX_VALUE]);
            }
            if ($step === null || $step <= 0) {
                $this->error("varname[$i]", 'errorvarstep');
            }
        }

        $packed = form_mapper::pack($data);
        $graph = new graph(
            $packed['plotmode'],
            $packed['axisconfig'],
            $packed['initialstate'],
            $packed['gradingconfig'],
            variables::sample_values($packed['vars'])
        );
        $parser = $graph->parser;

        try {
            $parser->layers((string)($data->layers ?? ''));
        } catch (expression_exception $e) {
            $this->error('layers', 'errorfield', $e->getMessage());
        }

        // Mode settings.
        $paramnames = [];
        if ($mode === 'points') {
            try {
                $parser->initial_elements((string)($data->initialpoints ?? ''));
            } catch (expression_exception $e) {
                $this->error('initialpoints', 'errorfield', $e->getMessage());
            }
            $ticked = array_filter(graph::POINT_KINDS, fn($kind) => !empty($data->{'pointtool_' . $kind}));
            $boxes = array_filter(graph::POINT_KINDS, fn($kind) => isset($data->{'pointtool_' . $kind}));
            if ($boxes && !$ticked) {
                $this->error('pointtoolgroup', 'errornotools');
            }
            $max = (int)($data->maxpoints ?? 0);
            if ($max < 0 || $max > graph::LIMIT_ELEMENTS) {
                $this->error('maxpoints', 'errorbetween', ['min' => 0, 'max' => graph::LIMIT_ELEMENTS]);
            }
        } else if ($mode === 'curve') {
            foreach ((array)($data->paramname ?? []) as $i => $name) {
                $name = trim((string)$name);
                if ($name === '') {
                    continue;
                }
                if (!self::valid_name($name)) {
                    $this->error("paramname[$i]", 'errorname', $name);
                } else if (in_array($name, $paramnames, true) || in_array($name, $varnames, true)) {
                    $this->error("paramname[$i]", 'errorduplicate', $name);
                }
                $paramnames[] = $name;
                $min = form_mapper::optional_number($data->parammin[$i] ?? null);
                $max = form_mapper::optional_number($data->parammax[$i] ?? null);
                $value = form_mapper::optional_number($data->paramvalue[$i] ?? null);
                $answer = form_mapper::optional_number($data->paramanswer[$i] ?? null);
                $step = form_mapper::optional_number($data->paramstep[$i] ?? null);
                if ($min === null || $max === null || $max <= $min) {
                    $this->error("paramname[$i]", 'errorparamrange');
                } else {
                    if ($value === null || $value < $min || $value > $max) {
                        $this->error("paramname[$i]", 'errorparamvalue');
                    }
                    if ($answer !== null && ($answer < $min || $answer > $max)) {
                        $this->error("paramname[$i]", 'errorparamanswer');
                    }
                }
                if ($step !== null && $step < 0) {
                    $this->error("paramname[$i]", 'errorstep');
                }
                // These two may stay empty, so a text that is no number has to be told apart from nothing.
                foreach ([[$answer, 'paramanswer'], [$step, 'paramstep']] as [$number, $numfield]) {
                    if ($number === null && trim((string)($data->{$numfield}[$i] ?? '')) !== '') {
                        $this->error("paramname[$i]", 'errornumber', get_string($numfield, 'qtype_graphplot'));
                    }
                }
            }
            if (!$paramnames) {
                $this->error('curvetemplate', 'errornoparams');
            }
            try {
                $parser->function_of_x((string)($data->curvetemplate ?? ''), $paramnames);
            } catch (expression_exception $e) {
                $this->error('curvetemplate', 'errorfield', $e->getMessage());
            }
            foreach (['hparam', 'vparam'] as $field) {
                $name = trim((string)($data->$field ?? ''));
                if ($name !== '' && !in_array($name, $paramnames, true)) {
                    $this->error($field, 'errorunknownparam', $name);
                }
            }
        } else if ($mode === 'bars') {
            $this->check_chart($data, $graph);
        } else if ($mode === 'region') {
            $max = (int)($data->maxboundaries ?? 0);
            if ($max < 1 || $max > graph::LIMIT_BOUNDARIES) {
                $this->error('maxboundaries', 'errorbetween', ['min' => 1, 'max' => graph::LIMIT_BOUNDARIES]);
            }
        }
        $this->check_targets($data, $graph, $method);
        $this->check_grading($data);
    }

    /**
     * Check the settings of a bars question for its chart type.
     *
     * @param \stdClass $data form data
     * @param graph $graph the graph
     */
    private function check_chart(\stdClass $data, graph $graph): void {
        $parser = $graph->parser;
        $chart = $graph->chart();
        if ($chart === 'boxplot') {
            try {
                $values = $parser->number_list((string)($data->barvalues ?? ''));
                if ($values && count($values) !== count(graph::BOX_LABELS)) {
                    $this->error('barvalues', 'errorbarcount', count(graph::BOX_LABELS));
                } else if ($values !== $this->sorted($values)) {
                    $this->error('barvalues', 'errorboxorder');
                }
            } catch (expression_exception $e) {
                $this->error('barvalues', 'errorfield', $e->getMessage());
            }
            return;
        }
        $labels = array_map('trim', explode(',', (string)($data->barlabels ?? '')));
        $labels = array_filter($labels, fn($l) => $l !== '');
        if (!$labels) {
            $this->error('barlabels', 'errornobars');
        } else if (count($labels) > graph::LIMIT_BARS) {
            $this->error('barlabels', 'errorbetween', ['min' => 1, 'max' => graph::LIMIT_BARS]);
        } else if (count(array_unique(array_map('core_text::strtolower', $labels))) !== count($labels)) {
            $this->error('barlabels', 'errorduplicatelabels');
        }
        foreach ($chart === 'pie' ? ['barvalues'] : ['barxvalues', 'barvalues'] as $field) {
            try {
                $list = $parser->number_list((string)($data->$field ?? ''));
                if ($list && count($list) !== count($labels)) {
                    $this->error($field, 'errorbarcount', count($labels));
                } else if ($chart === 'pie' && $list && (min($list) < 0 || array_sum($list) <= 0)) {
                    $this->error($field, 'errorpievalues');
                }
            } catch (expression_exception $e) {
                $this->error($field, 'errorfield', $e->getMessage());
            }
        }
    }

    /**
     * A list sorted in ascending order.
     *
     * @param float[] $values the values
     * @return float[]
     */
    private function sorted(array $values): array {
        sort($values);
        return $values;
    }

    /**
     * Check the answer key.
     *
     * @param \stdClass $data form data
     * @param graph $graph the graph
     * @param string $method grading method
     */
    private function check_targets(\stdClass $data, graph $graph, string $method): void {
        $parser = $graph->parser;
        $allowed = graph::METHOD_TARGETS[$method] ?? [];
        $count = 0;
        $weights = 0.0;
        foreach ((array)($data->targetdef ?? []) as $i => $def) {
            $def = trim((string)$def);
            if ($def === '') {
                continue;
            }
            $count++;
            $type = (string)($data->targettype[$i] ?? '');
            $field = "targetdef[$i]";
            if (!in_array($type, $allowed, true)) {
                $this->error($field, 'errortargettype', implode(', ', $allowed));
                continue;
            }
            try {
                match ($type) {
                    'point' => $parser->point($def),
                    'vector' => $parser->vector($def),
                    'segment' => $parser->segment($def),
                    'ray' => $parser->ray($def),
                    'equation' => $parser->equation($def),
                    'bar' => $parser->bar($def, $graph->bar_labels()),
                    'stat' => $this->check_stat($graph, $def, $field),
                    'region' => $parser->region($def),
                    'rule' => $this->check_rule($graph, $def, $field),
                };
            } catch (expression_exception $e) {
                $this->error($field, 'errorfield', $e->getMessage());
            }
            foreach (['targettol', 'targetouter', 'targetweight'] as $numfield) {
                $raw = $data->{$numfield}[$i] ?? '';
                if (
                    trim((string)$raw) !== '' && (form_mapper::optional_number($raw) === null
                        || form_mapper::optional_number($raw) < 0)
                ) {
                    $this->error("{$numfield}[$i]", 'errornonnegative');
                }
                // The automatic tolerance follows the grid, so it can be large too.
                $number = form_mapper::optional_number($raw)
                    ?? ($numfield === 'targettol' ? target::default_tolerances($type, $graph)[0] : 0);
                $max = $numfield === 'targetweight' ? self::MAX_NUMBER : self::MAX_VALUE;
                if ($number > $max) {
                    $this->error("{$numfield}[$i]", 'errorbetween', ['min' => 0, 'max' => $max]);
                }
            }
            if ($type === 'region') {
                foreach (['targettol', 'targetouter'] as $numfield) {
                    $value = form_mapper::optional_number($data->{$numfield}[$i] ?? null);
                    if ($value !== null && $value > 1) {
                        $this->error("{$numfield}[$i]", 'errorioutolerance');
                    }
                }
            }
            $weight = form_mapper::optional_number($data->targetweight[$i] ?? null);
            $weights += $weight ?? 1.0;
        }
        if ($count === 0) {
            $this->error('targetdef[0]', 'errornotargets');
        } else if ($weights <= 0) {
            $this->error('targetweight[0]', 'errorweights');
        }
    }

    /**
     * Check the grading settings.
     *
     * @param \stdClass $data form data
     */
    private function check_grading(\stdClass $data): void {
        $ranges = ['samples' => [10, 1000], 'mincoverage' => [0, 1], 'angletol' => [0, 180], 'angletolmax' => [0, 180],
            'extrapenalty' => [0, 1], 'iouweight' => [0, 1], 'resolution' => [10, 200]];
        foreach ($ranges as $field => [$min, $max]) {
            $value = form_mapper::optional_number($data->$field ?? null);
            if (trim((string)($data->$field ?? '')) !== '' && ($value === null || $value < $min || $value > $max)) {
                $this->error($field, 'errorbetween', ['min' => $min, 'max' => $max]);
            }
        }
        $boundarytol = trim((string)($data->boundarytol ?? ''));
        if ($boundarytol !== '' && (form_mapper::optional_number($boundarytol) ?? -1) <= 0) {
            $this->error('boundarytol', 'errornonnegative');
        }
        if (!in_array($data->pointdistance ?? 'euclidean', ['euclidean', 'axes'], true)) {
            $this->error('pointdistance', 'errorpointdistance');
        }
    }

    /**
     * Check a statistic, including whether the chart type defines it.
     *
     * @param graph $graph the graph
     * @param string $def statistic text
     * @param string $field element name for errors
     * @return array the parsed statistic
     */
    private function check_stat(graph $graph, string $def, string $field): array {
        $stat = $graph->parser->stat($def);
        if ($graph->chart() === 'pie') {
            $this->error($field, 'errorstatpie');
        } else if ($graph->chart() === 'boxplot' && !in_array($stat['stat'], graph::BOX_STATS, true)) {
            $this->error($field, 'errorstatboxplot', implode(', ', graph::BOX_STATS));
        }
        return $stat;
    }

    /**
     * Check a rule, including whether the mode can grade it.
     *
     * @param graph $graph the graph
     * @param string $def rule text
     * @param string $field element name for errors
     * @return array the parsed rule
     */
    private function check_rule(graph $graph, string $def, string $field): array {
        $rule = $graph->parser->rule($def, $graph->param_names());
        if ($rule['kind'] === 'shift' && $graph->reference_function() === null) {
            $this->error($field, 'errorshiftreference');
        }
        if ($rule['kind'] === 'param' && $graph->mode !== 'curve') {
            $this->error($field, 'errorparamrule');
        }
        return $rule;
    }
}
