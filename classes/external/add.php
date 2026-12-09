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

use external_function_parameters;
use external_single_structure;
use external_api;
use external_value;

defined('MOODLE_INTERNAL') || die;

require_once($CFG->libdir . '/externallib.php');
/**
 * Class add
 *
 * @package    local_ivannotation
 * @copyright  2024 Sokunthearith Makara <sokunthearithmakara@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class add extends external_api {
    /**
     * Describes the parameters for local_ivannotation_add
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'annotationdata' => new external_value(PARAM_TEXT, 'JSON with the contextid and annotationid of the activity'),
        ]);
    }

    /**
     * Implementation of web service local_ivannotation_add
     *
     * Only the activity context and the interactive video instance id are taken from the client.
     * Every other field is set on the server, so the caller cannot write arbitrary columns.
     *
     * @param string $annotationdata JSON with the contextid and annotationid of the activity
     * @return array
     */
    public static function execute($annotationdata) {
        global $DB;
        // Parameter validation.
        $params = self::validate_parameters(self::execute_parameters(), [
            'annotationdata' => $annotationdata,
        ]);

        $input = json_decode($params['annotationdata'], true);
        $contextid = clean_param($input['contextid'] ?? 0, PARAM_INT);
        $annotationid = clean_param($input['annotationid'] ?? 0, PARAM_INT);

        $context = \context::instance_by_id($contextid, MUST_EXIST);
        if ($context->contextlevel != CONTEXT_MODULE) {
            throw new \invalid_parameter_exception('contextid must be an activity context');
        }
        self::validate_context($context);
        require_capability('mod/interactivevideo:edit', $context);

        $cm = get_coursemodule_from_id('interactivevideo', $context->instanceid, 0, false, MUST_EXIST);
        if ($cm->instance != $annotationid) {
            throw new \invalid_parameter_exception('annotationid does not match the activity context');
        }

        $data = [];
        $defaults = $DB->get_record(
            'interactivevideo_defaults',
            ['courseid' => $cm->course, 'type' => 'annotation'],
            '*',
            IGNORE_MISSING
        );
        if ($defaults) {
            $protected = ['id', 'courseid', 'type', 'timestamp', 'content', 'timecreated', 'timemodified'];
            foreach ($defaults as $key => $value) {
                if (!in_array($key, $protected)) {
                    $data[$key] = $value;
                }
            }
        } else {
            $data['hascompletion'] = 0;
            $data['advanced'] = json_encode([
                'visiblebeforecompleted' => '1',
                'visibleaftercompleted' => null,
                'clickablebeforecompleted' => '1',
                'clickableaftercompleted' => null,
                'replaybehavior' => '1',
            ]);
        }
        $data['title'] = get_string('pluginname', 'local_ivannotation');
        $data['contextid'] = $context->id;
        $data['cmid'] = $cm->id;
        $data['courseid'] = $cm->course;
        $data['annotationid'] = $cm->instance;
        $data['timestamp'] = -1; // Default timestamp for analytics.
        $data['type'] = 'annotation';
        $data['content'] = ''; // Default content for annotation.
        $data['timecreated'] = time();
        $data['timemodified'] = $data['timecreated'];
        $data['id'] = $DB->insert_record('interactivevideo_items', (object)$data);
        $data['formattedtitle'] = get_string('pluginname', 'local_ivannotation');
        return [
            'data' => json_encode($data),
        ];
    }

    /**
     * Describes the return value for local_ivannotation_add
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'data' => new external_value(PARAM_TEXT, 'The data of the annotation'),
        ]);
    }
}
