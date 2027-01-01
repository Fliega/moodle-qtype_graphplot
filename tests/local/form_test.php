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

namespace qtype_graphplot\local;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/question/engine/tests/helpers.php');

#[\PHPUnit\Framework\Attributes\CoversClass(form_mapper::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(validator::class)]
/**
 * Tests for packing and validating the editing form data.
 *
 * @package    qtype_graphplot
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qtype_graphplot\local\form_mapper
 * @covers     \qtype_graphplot\local\validator
 */
final class form_test extends \advanced_testcase {
    /**
     * Form data of a test question.
     *
     * @param string $which test question name
     * @return \stdClass
     */
    protected function form(string $which): \stdClass {
        return \test_question_maker::get_question_form_data('graphplot', $which);
    }

    /**
     * All test questions are valid and survive pack then unpack.
     */
    public function test_round_trip_and_valid(): void {
        $this->resetAfterTest();
        foreach (['points', 'curve', 'rules', 'sketch', 'bars', 'region', 'lines', 'boxplot', 'pie'] as $which) {
            $form = $this->form($which);
            $this->assertSame([], validator::validate($form), $which);

            $packed = form_mapper::pack($form);
            $options = (object)[
                'plotmode' => $packed['plotmode'],
                'gradingmethod' => $packed['gradingmethod'],
                'axisconfig' => json_encode($packed['axisconfig']),
                'initialstate' => json_encode($packed['initialstate']),
                'gradingconfig' => json_encode($packed['gradingconfig']),
                'targets' => $packed['targets'],
                'vars' => $packed['vars'],
            ];
            $data = form_mapper::unpack($options);
            $this->assertSame($form->plotmode, $data['plotmode'], $which);
            $this->assertSame($form->gradingmethod, $data['gradingmethod'], $which);
            $this->assertSame($form->targetdef, $data['targetdef'], $which);
            $this->assertSame($form->targettype, $data['targettype'], $which);
            $this->assertSame($form->xmax, $data['xmax'], $which);
            $this->assertEquals(form_mapper::pack((object)array_merge((array)$form, $data)), $packed, $which);
        }
    }

    /**
     * Blank tolerances get defaults for the graph, an inner tolerance above the outer one is raised.
     */
    public function test_pack_defaults(): void {
        $this->resetAfterTest();
        $form = (object)[
            'plotmode' => 'points', 'gradingmethod' => 'curve_sample', 'xstep' => '2', 'ystep' => '2',
            'targettype' => ['point', 'point', 'vector'], 'targetdef' => ['(1, 1)', ' ', '(0, 0) -> (1, 1)'],
            'targettol' => ['', '', '3'], 'targetouter' => ['', '', '1'], 'targetweight' => ['', '', '2'],
            'varname' => ['a', ''], 'varmin' => ['1'], 'varmax' => ['3'], 'varstep' => ['0'],
        ];
        $packed = form_mapper::pack($form);
        $this->assertSame('coordinate', $packed['gradingmethod'], 'Unknown method falls back to the mode default');
        $this->assertCount(2, $packed['targets']);
        $this->assertEquals(0.5, $packed['targets'][0]->tolerance);
        $this->assertSame('{"def":"(1, 1)","outer":2}', $packed['targets'][0]->targetdata);
        $this->assertSame('{"def":"(0, 0) -> (1, 1)","outer":3}', $packed['targets'][1]->targetdata);
        $this->assertEquals(2.0, $packed['targets'][1]->weight);
        $this->assertEquals([(object)['varname' => 'a', 'minval' => 1.0, 'maxval' => 3.0, 'step' => 1.0]], $packed['vars']);
        $this->assertNull(form_mapper::optional_number(' '));
        $this->assertSame('0.25', form_mapper::trim_number('0.2500000000'));
    }

    /**
     * The element checkboxes of the form decide the tools; without them the stored setting does.
     */
    public function test_point_tools(): void {
        $this->resetAfterTest();
        $form = $this->form('points');
        $this->assertSame('point,vector', form_mapper::pack($form)['initialstate']['pointtools'], 'Setting of 0.3 read');
        $form->pointtool_point = 0;
        $form->pointtool_vector = '0';
        $form->pointtool_segment = 1;
        $form->pointtool_ray = '1';
        $packed = form_mapper::pack($form);
        $this->assertSame('segment,ray', $packed['initialstate']['pointtools']);
        $data = form_mapper::unpack((object)['initialstate' => json_encode($packed['initialstate'])]);
        $this->assertSame([0, 0, 1, 1], [$data['pointtool_point'], $data['pointtool_vector'], $data['pointtool_segment'],
            $data['pointtool_ray']]);
    }

    /**
     * Problems in the form data and the field they are reported on.
     *
     * @return array[]
     */
    public static function errors_provider(): array {
        return [
            'method of another mode' => ['points', ['gradingmethod' => 'region'], 'gradingmethod'],
            'empty range' => ['points', ['xmax' => '-5'], 'xmax'],
            'bad axis expression' => ['points', ['ymin' => '2 +'], 'ymin'],
            'log axis below zero' => ['points', ['xscale' => 'log'], 'xmin'],
            'broken layer' => ['sketch', ['layers' => 'sin x'], 'layers'],
            'reserved variable' => ['points', ['varname' => ['pi']], 'varname[0]'],
            'wrong target type' => ['points', ['targettype' => ['equation', 'vector']], 'targetdef[0]'],
            'broken target' => ['points', ['targetdef' => ['(1, 2', '(0, 0) -> (2, 3)']], 'targetdef[0]'],
            'no targets' => ['bars', ['targetdef' => ['', '', '', '']], 'targetdef[0]'],
            'parameter step that is no number' => ['curve', ['paramstep' => ['half', '']], 'paramname[0]'],
            'correct value that can be one or one thousand' => ['curve', ['paramanswer' => ['', '1,000']], 'paramname[1]'],
            'variable too large for the database' => ['points', ['varname' => ['k'], 'varmin' => ['0'], 'varmax' => ['1e12'],
                'varstep' => ['1e11']], 'varname[0]'],
            'automatic tolerance too large for the database' => ['bars', ['ymin' => '0', 'ymax' => '5e13', 'ystep' => '1e13',
                'targettol' => ['', '', '', '']], 'targettol[0]'],
            'tolerance without end' => ['points', ['targettol' => ['1e999', '0.25']], 'targettol[0]'],
            'negative tolerance' => ['points', ['targettol' => ['-1', '0.25']], 'targettol[0]'],
            'no bars' => ['bars', ['barlabels' => ''], 'barlabels'],
            'duplicate parameter' => ['curve', ['paramname' => ['h', 'h']], 'paramname[1]'],
            'unknown rule parameter' => ['rules', ['targetdef' => ['shift right', 'minimum at 2', 'param q < 0']], 'targetdef[2]'],
            'no element ticked' => ['points', ['pointtool_point' => 0, 'pointtool_vector' => 0, 'pointtool_segment' => 0,
                'pointtool_ray' => 0], 'pointtoolgroup'],
            'polar grid on a log axis' => ['lines', ['xscale' => 'log', 'xmin' => '1'], 'gridtype'],
            'unknown distance measure' => ['lines', ['pointdistance' => 'manhattan'], 'pointdistance'],
            'broken segment' => ['lines', ['targetdef' => ['(1, 1) -- (1, 1)', '(0, 0) -> (2, 2)']], 'targetdef[0]'],
            'box plot out of order' => ['boxplot', ['barvalues' => '1, 5, 3, 7, 9'], 'barvalues'],
            'box plot with four values' => ['boxplot', ['barvalues' => '1, 3, 5, 7'], 'barvalues'],
            'statistic a box plot lacks' => ['boxplot', ['targetdef' => ['Min = 2', 'Q1 = 4', 'Median = 5', 'Q3 = 7',
                'Max = 9', 'mean = 5']], 'targetdef[5]'],
            'negative pie slice' => ['pie', ['barvalues' => '50, -10, 60'], 'barvalues'],
            'statistic on a pie' => ['pie', ['targettype' => ['bar', 'bar', 'stat'], 'targetdef' => ['Rent = 50', 'Food = 30',
                'total = 100']], 'targetdef[2]'],
        ];
    }

    /**
     * Invalid form data is reported on the right field.
     *
     * @dataProvider errors_provider
     * @param string $which test question to start from
     * @param array $changes field changes
     * @param string $field the field that must have an error
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('errors_provider')]
    public function test_errors(string $which, array $changes, string $field): void {
        $this->resetAfterTest();
        $form = (object)array_merge((array)$this->form($which), $changes);
        $errors = validator::validate($form);
        $this->assertArrayHasKey($field, $errors, json_encode($errors));
    }

    /**
     * Numbers with a decimal comma are read like those of the student, and not cut at the comma.
     */
    public function test_decimal_comma(): void {
        $this->resetAfterTest();
        $form = $this->form('curve');
        $form->parammin = ['-2,5', '-5'];
        $form->parammax = ['3,5', '5'];
        $form->paramstep = ['0,5', ''];
        $form->paramvalue = [',5', '0'];
        $form->paramanswer = ['1,5', '-1'];
        $form->mincoverage = '0,8';
        $form->targettol[0] = '0,25';
        $form->targetweight[0] = '1,5';
        $this->assertSame([], validator::validate($form));
        $packed = form_mapper::pack($form);
        $param = $packed['initialstate']['params'][0];
        $this->assertSame([-2.5, 3.5, 0.5, 0.5, 1.5], [$param['min'], $param['max'], $param['step'], $param['value'],
            $param['answer']]);
        $this->assertSame('0.8', $packed['gradingconfig']['mincoverage']);
        $this->assertSame([0.25, 1.5], [$packed['targets'][0]->tolerance, $packed['targets'][0]->weight]);
        $expected = ['1,000' => null, '-12,500' => null, '0,125' => 0.125, '1,25' => 1.25, '1,2,3' => null, '1e999' => null];
        foreach ($expected as $text => $number) {
            $this->assertSame($number, form_mapper::optional_number((string)$text), (string)$text);
        }
    }

    /**
     * The automatic tolerance of a graph with large numbers is accepted again when the question is edited.
     */
    public function test_large_numbers_can_be_edited_again(): void {
        $this->resetAfterTest();
        $form = $this->form('bars');
        $form->ymin = '0';
        $form->ymax = '5000000';
        $form->ystep = '1000000';
        $form->targettol = ['', '', '', ''];
        $form->targetouter = ['', '', '', ''];
        $this->assertSame([], validator::validate($form));
        $packed = form_mapper::pack($form);
        $this->assertEquals(250000, $packed['targets'][0]->tolerance);
        $options = (object)['plotmode' => 'bars', 'gradingmethod' => 'stats', 'targets' => $packed['targets'],
            'axisconfig' => json_encode($packed['axisconfig']), 'initialstate' => json_encode($packed['initialstate']),
            'gradingconfig' => json_encode($packed['gradingconfig'])];
        $again = (object)array_merge((array)$form, form_mapper::unpack($options));
        $this->assertSame([], validator::validate($again));
    }

    /**
     * Variable and parameter names.
     */
    public function test_valid_name(): void {
        $this->assertTrue(validator::valid_name('a1'));
        $this->assertTrue(validator::valid_name('slope_2'));
        $this->assertFalse(validator::valid_name('x'));
        $this->assertFalse(validator::valid_name('sin'));
        $this->assertFalse(validator::valid_name('1a'));
        $this->assertFalse(validator::valid_name(str_repeat('a', 33)));
    }

    /**
     * Texts with a comparison sign are kept, tags are not.
     */
    public function test_texts_with_signs(): void {
        $this->resetAfterTest();
        $form = $this->form('bars');
        $form->xlabel = 'p<0.05 <script>alert(1)</script>';
        $form->barlabels = '<18, 18-30, n>30';
        $form->targettype = ['bar', 'bar', 'bar'];
        $form->targetdef = ['<18 = 1', '18-30 = 3', '#3 = 2'];
        $form->targetfeedback = ['Too high if n<30.', '', ''];
        $this->assertSame([], validator::validate($form));
        $packed = form_mapper::pack($form);
        $this->assertSame('p<0.05 alert(1)', $packed['axisconfig']['xlabel']);
        $this->assertSame('<18, 18-30, n>30', $packed['initialstate']['labels']);
        $this->assertSame('Too high if n<30.', $packed['targets'][0]->feedback);
        $this->assertSame('p&lt;0.05 &amp; more', plain_text::format('p<0.05 & <b>more</b>'));
    }

    /**
     * The limit of a rule is the allowed wobble. It has nothing to do with the tolerance.
     */
    public function test_limit_of_a_rule(): void {
        $this->resetAfterTest();
        $form = $this->form('rules');
        $form->targettol[1] = '0.5';
        $form->targetouter[1] = '0.1';
        $this->assertSame(0.1, json_decode(form_mapper::pack($form)['targets'][1]->targetdata, true)['outer']);
        $form->targetweight[1] = '1000000';
        $this->assertArrayHasKey('targetweight[1]', validator::validate($form));
    }
}
