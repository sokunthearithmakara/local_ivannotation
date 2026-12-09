<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace local_ivannotation\external;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/webservice/tests/helpers.php');

/**
 * Tests for the local_ivannotation_add web service.
 *
 * @package    local_ivannotation
 * @category   test
 * @copyright  2024 Sokunthearith Makara <sokunthearithmakara@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_ivannotation\external\add
 */
final class add_test extends \externallib_advanced_testcase {
    /**
     * Build a course with one interactivevideo activity.
     *
     * @return array [course, instance, cm, context]
     */
    private function setup_activity(): array {
        $course = $this->getDataGenerator()->create_course();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_interactivevideo');
        $instance = $generator->create_instance(['course' => $course->id]);
        $cm = get_coursemodule_from_instance('interactivevideo', $instance->id, 0, false, MUST_EXIST);
        $context = \context_module::instance($cm->id);
        return [$course, $instance, $cm, $context];
    }

    /**
     * Call the web service the way the AJAX layer does.
     *
     * @param array $data The decoded annotationdata payload.
     * @return array The decoded data of the new item.
     */
    private function call(array $data): array {
        $result = add::execute(json_encode($data));
        $result = \core_external\external_api::clean_returnvalue(add::execute_returns(), $result);
        return json_decode($result['data'], true);
    }

    /**
     * An editing teacher can add a canvas, and only server fields are stored.
     */
    public function test_teacher_can_add_and_extra_fields_are_ignored(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $instance, $cm, $context] = $this->setup_activity();
        [, , , $othercontext] = $this->setup_activity();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $this->setUser($teacher);

        $item = $this->call([
            'contextid' => $context->id,
            'annotationid' => $instance->id,
            'courseid' => 999999,
            'cmid' => 999999,
            'title' => 'Injected title',
            'content' => 'injected',
            'xp' => 500,
            'intg1' => $othercontext->id,
        ]);

        $record = $DB->get_record('interactivevideo_items', ['id' => $item['id']], '*', MUST_EXIST);
        $this->assertEquals($context->id, $record->contextid);
        $this->assertEquals($cm->id, $record->cmid);
        $this->assertEquals($course->id, $record->courseid);
        $this->assertEquals($instance->id, $record->annotationid);
        $this->assertEquals('annotation', $record->type);
        $this->assertEquals(get_string('pluginname', 'local_ivannotation'), $record->title);
        $this->assertEquals('', (string) $record->content);
        $this->assertEquals(0, (int) $record->xp);
        $this->assertNotEquals($othercontext->id, (int) $record->intg1);
    }

    /**
     * A student cannot add a canvas.
     */
    public function test_student_cannot_add(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $instance, , $context] = $this->setup_activity();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->setUser($student);
        $before = $DB->count_records('interactivevideo_items');

        try {
            $this->call(['contextid' => $context->id, 'annotationid' => $instance->id]);
            $this->fail('A student was able to add an annotation canvas.');
        } catch (\required_capability_exception $e) {
            $this->assertEquals('nopermissions', $e->errorcode);
        }
        $this->assertEquals($before, $DB->count_records('interactivevideo_items'));
    }

    /**
     * A user who is not enrolled in the course cannot add a canvas.
     */
    public function test_not_enrolled_user_cannot_add(): void {
        $this->resetAfterTest();
        [, $instance, , $context] = $this->setup_activity();
        $this->setUser($this->getDataGenerator()->create_user());

        $this->expectException(\require_login_exception::class);
        $this->call(['contextid' => $context->id, 'annotationid' => $instance->id]);
    }

    /**
     * A teacher cannot target another activity by passing a mismatched annotationid.
     */
    public function test_mismatched_annotationid_is_rejected(): void {
        $this->resetAfterTest();
        [$course, , , $context] = $this->setup_activity();
        [, $otherinstance] = $this->setup_activity();
        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'editingteacher'));

        $this->expectException(\invalid_parameter_exception::class);
        $this->call(['contextid' => $context->id, 'annotationid' => $otherinstance->id]);
    }

    /**
     * A context that is not an activity context is rejected.
     */
    public function test_course_context_is_rejected(): void {
        $this->resetAfterTest();
        [$course, $instance] = $this->setup_activity();
        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'editingteacher'));

        $this->expectException(\invalid_parameter_exception::class);
        $this->call(['contextid' => \context_course::instance($course->id)->id, 'annotationid' => $instance->id]);
    }
}
