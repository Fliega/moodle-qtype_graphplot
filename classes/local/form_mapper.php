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

/**
 * Converts between the flat editing form fields and the stored JSON settings.
 *
 * The same mapping serves the editing form, the test data generator and the
 * Moodle XML format, so all of them store questions the same way.
 *
 * @package    qtype_graphplot
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class form_mapper {
    /** @var array<string, string> Form field => axisconfig key. */
    public const AXIS_FIELDS = [
        'xmin' => 'xmin', 'xmax' => 'xmax', 'ymin' => 'ymin', 'ymax' => 'ymax', 'xstep' => 'xstep', 'ystep' => 'ystep',
        'xminor' => 'xminor', 'yminor' => 'yminor', 'xscale' => 'xscale', 'yscale' => 'yscale', 'xlabel' => 'xlabel',
        'ylabel' => 'ylabel', 'snapmode' => 'snap', 'showtable' => 'showtable', 'layers' => 'layers', 'gridtype' => 'grid',
    ];

    /** @var array<string, string> Form field => initialstate key. */
    public const STATE_FIELDS = [
        'pointtools' => 'pointtools', 'maxpoints' => 'maxpoints', 'initialpoints' => 'initialpoints',
        'curvetemplate' => 'template', 'hparam' => 'hparam', 'vparam' => 'vparam',
        'barlabels' => 'labels', 'barxvalues' => 'xvalues', 'barvalues' => 'values', 'barchart' => 'chart',
        'maxboundaries' => 'maxboundaries',
    ];

    /** @var string[] Grading settings, same name in form and JSON. */
    public const GRADING_FIELDS = ['samples', 'mincoverage', 'angletol', 'angletolmax', 'extrapenalty', 'iouweight',
        'resolution', 'boundarytol', 'pointdistance'];

    /** @var string[] Texts that are shown to people. */
    private const TEXT_FIELDS = ['xlabel', 'ylabel', 'barlabels'];

    /** @var string[] Integer settings. */
    private const INT_FIELDS = ['xminor', 'yminor', 'showtable', 'maxpoints', 'maxboundaries'];

    /**
     * Default form values for a new question.
     *
     * @return array<string, mixed>
     */
    public static function defaults(): array {
        return [
            'plotmode' => 'points', 'gradingmethod' => 'coordinate',
            'xmin' => '-10', 'xmax' => '10', 'ymin' => '-10', 'ymax' => '10', 'xstep' => '1', 'ystep' => '1',
            'xminor' => 0, 'yminor' => 0, 'xscale' => 'linear', 'yscale' => 'linear', 'xlabel' => 'x', 'ylabel' => 'y',
            'snapmode' => get_config('qtype_graphplot', 'defaultsnap') ?: 'grid', 'showtable' => 1, 'layers' => '',
            'gridtype' => 'cartesian',
            'pointtools' => 'point', 'maxpoints' => 0, 'initialpoints' => '',
            'curvetemplate' => '', 'hparam' => '', 'vparam' => '',
            'barlabels' => '', 'barxvalues' => '', 'barvalues' => '', 'barchart' => 'bars', 'maxboundaries' => 4,
            'samples' => (string)(get_config('qtype_graphplot', 'defaultsamples') ?: 100), 'mincoverage' => '0.9',
            'angletol' => '5', 'angletolmax' => '15', 'extrapenalty' => '0.1', 'iouweight' => '0.7',
            'resolution' => (string)(get_config('qtype_graphplot', 'regionresolution') ?: 60), 'boundarytol' => '',
            'pointdistance' => 'euclidean',
        ];
    }

    /**
     * Pack form data into the stored structure.
     *
     * @param \stdClass $formdata data from the editing form (or generator)
     * @return array{plotmode: string, gradingmethod: string, axisconfig: array, initialstate: array,
     *               gradingconfig: array, targets: \stdClass[], vars: \stdClass[]}
     */
    public static function pack(\stdClass $formdata): array {
        $defaults = self::defaults();
        $get = static function (string $name) use ($formdata, $defaults) {
            $value = $formdata->$name ?? $defaults[$name] ?? '';
            if (in_array($name, self::INT_FIELDS, true)) {
                return (int)$value;
            }
            if (!is_string($value)) {
                return $value;
            }
            return in_array($name, self::TEXT_FIELDS, true) ? plain_text::clean(trim($value)) : trim($value);
        };
        $plotmode = in_array($formdata->plotmode ?? '', graph::MODES, true) ? $formdata->plotmode : 'points';
        $methods = graph::MODE_METHODS[$plotmode];
        $gradingmethod = in_array($formdata->gradingmethod ?? '', $methods, true) ? $formdata->gradingmethod : $methods[0];

        $axis = [];
        foreach (self::AXIS_FIELDS as $field => $key) {
            $axis[$key] = $get($field);
        }
        $state = [];
        foreach (self::STATE_FIELDS as $field => $key) {
            $state[$key] = $get($field);
        }
        $state['pointtools'] = implode(',', self::pack_tools($formdata, (string)$get('pointtools')));
        $state['params'] = [];
        foreach ((array)($formdata->paramname ?? []) as $i => $name) {
            $name = trim((string)$name);
            if ($name === '') {
                continue;
            }
            $state['params'][] = [
                'name' => $name,
                'min' => self::optional_number($formdata->parammin[$i] ?? null) ?? -10.0,
                'max' => self::optional_number($formdata->parammax[$i] ?? null) ?? 10.0,
                'step' => self::optional_number($formdata->paramstep[$i] ?? null) ?? 0.0,
                'value' => self::optional_number($formdata->paramvalue[$i] ?? null) ?? 0.0,
                'answer' => self::optional_number($formdata->paramanswer[$i] ?? null),
                'locked' => !empty($formdata->paramlocked[$i]) ? 1 : 0,
            ];
        }
        $grading = [];
        foreach (self::GRADING_FIELDS as $field) {
            $grading[$field] = (string)$get($field);
            if (str_contains($grading[$field], ',') && self::optional_number($grading[$field]) !== null) {
                $grading[$field] = self::trim_number(self::optional_number($grading[$field]));
            }
        }

        $vars = [];
        foreach ((array)($formdata->varname ?? []) as $i => $name) {
            $name = trim((string)$name);
            if ($name === '') {
                continue;
            }
            $vars[] = (object)[
                'varname' => $name,
                'minval' => self::optional_number($formdata->varmin[$i] ?? null) ?? 0.0,
                'maxval' => self::optional_number($formdata->varmax[$i] ?? null) ?? 0.0,
                'step' => self::optional_number($formdata->varstep[$i] ?? null) ?: 1.0,
            ];
        }

        $graph = new graph($plotmode, $axis, $state, $grading, variables::sample_values($vars));
        $targets = [];
        foreach ((array)($formdata->targetdef ?? []) as $i => $def) {
            $def = trim((string)$def);
            if ($def === '') {
                continue;
            }
            $type = (string)($formdata->targettype[$i] ?? 'point');
            [$deftol, $defouter] = target::default_tolerances($type, $graph);
            $tol = self::optional_number($formdata->targettol[$i] ?? null) ?? $deftol;
            $outer = self::optional_number($formdata->targetouter[$i] ?? null) ?? $defouter;
            if (!in_array($type, ['region', 'rule'], true) && $outer < $tol) {
                $outer = $tol;
            }
            $weight = self::optional_number($formdata->targetweight[$i] ?? null) ?? 1.0;
            $targets[] = (object)[
                'sortorder' => count($targets),
                'elementtype' => $type,
                'targetdata' => json_encode(['def' => $def, 'outer' => $outer]),
                'tolerance' => $tol,
                'weight' => $weight,
                'feedback' => plain_text::clean(trim((string)($formdata->targetfeedback[$i] ?? ''))),
            ];
        }

        return ['plotmode' => $plotmode, 'gradingmethod' => $gradingmethod, 'axisconfig' => $axis,
            'initialstate' => $state, 'gradingconfig' => $grading, 'targets' => $targets, 'vars' => $vars];
    }

    /**
     * The tools ticked in the editing form, or else those of the "pointtools" field.
     *
     * @param \stdClass $formdata form data
     * @param string $fallback value of the "pointtools" field
     * @return string[]
     */
    public static function pack_tools(\stdClass $formdata, string $fallback): array {
        $ticked = [];
        $present = false;
        foreach (graph::POINT_KINDS as $kind) {
            $field = 'pointtool_' . $kind;
            if (isset($formdata->$field)) {
                $present = true;
                if (!empty($formdata->$field)) {
                    $ticked[] = $kind;
                }
            }
        }
        return graph::parse_tools($present ? implode(',', $ticked) : $fallback);
    }

    /**
     * A number from an optional form field, or null when it is blank or no number.
     *
     * @param mixed $value form value
     * @return float|null
     */
    public static function optional_number($value): ?float {
        $text = trim((string)$value);
        // With a decimal comma, as in the fields of the student. "1,000" can be one or one thousand, so it is not read.
        if (preg_match('/^[+-]?\d*,\d+$/', $text) && !preg_match('/^[+-]?[1-9]\d{0,2},\d{3}$/', $text)) {
            $text = str_replace(',', '.', $text);
        }
        return is_numeric($text) && is_finite((float)$text) ? (float)$text : null;
    }

    /**
     * Unpack stored options into form field values.
     *
     * @param \stdClass $options question options as loaded by get_question_options()
     * @return array<string, mixed>
     */
    public static function unpack(\stdClass $options): array {
        $axis = json_decode($options->axisconfig ?? '', true) ?: [];
        $state = json_decode($options->initialstate ?? '', true) ?: [];
        $grading = json_decode($options->gradingconfig ?? '', true) ?: [];
        $data = self::defaults();
        $data['plotmode'] = $options->plotmode ?? 'points';
        $data['gradingmethod'] = $options->gradingmethod ?? 'coordinate';
        foreach (self::AXIS_FIELDS as $field => $key) {
            if (array_key_exists($key, $axis)) {
                $data[$field] = $axis[$key];
            }
        }
        foreach (self::STATE_FIELDS as $field => $key) {
            if (array_key_exists($key, $state)) {
                $data[$field] = $state[$key];
            }
        }
        foreach (self::GRADING_FIELDS as $field) {
            if (array_key_exists($field, $grading)) {
                $data[$field] = $grading[$field];
            }
        }
        $tools = graph::parse_tools((string)($state['pointtools'] ?? ''));
        foreach (graph::POINT_KINDS as $kind) {
            $data['pointtool_' . $kind] = in_array($kind, $tools, true) ? 1 : 0;
        }
        foreach (array_values($state['params'] ?? []) as $i => $p) {
            $data['paramname'][$i] = $p['name'] ?? '';
            $data['parammin'][$i] = $p['min'] ?? '';
            $data['parammax'][$i] = $p['max'] ?? '';
            $data['paramstep'][$i] = $p['step'] ?? '';
            $data['paramvalue'][$i] = $p['value'] ?? '';
            $data['paramanswer'][$i] = $p['answer'] ?? '';
            $data['paramlocked'][$i] = $p['locked'] ?? 0;
        }
        foreach (array_values($options->targets ?? []) as $i => $t) {
            $td = json_decode($t->targetdata ?? '', true) ?: [];
            $data['targettype'][$i] = $t->elementtype;
            $data['targetdef'][$i] = $td['def'] ?? '';
            $data['targettol'][$i] = self::trim_number($t->tolerance);
            $data['targetouter'][$i] = isset($td['outer']) ? self::trim_number($td['outer']) : '';
            $data['targetweight'][$i] = self::trim_number($t->weight);
            $data['targetfeedback'][$i] = $t->feedback ?? '';
        }
        foreach (array_values($options->vars ?? []) as $i => $v) {
            $data['varname'][$i] = $v->varname;
            $data['varmin'][$i] = self::trim_number($v->minval);
            $data['varmax'][$i] = self::trim_number($v->maxval);
            $data['varstep'][$i] = self::trim_number($v->step);
        }
        return $data;
    }

    /**
     * Show a stored decimal without padding zeros ("0.2500000000" becomes "0.25").
     *
     * @param mixed $value stored value
     * @return string
     */
    public static function trim_number($value): string {
        return variables::format((float)$value);
    }
}
