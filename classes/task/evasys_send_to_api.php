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

/**
 * Adhoc Task for EvaSys Create and Update Logic.
 *
 * @package bookingextension_evasys
 * @copyright 2025 Wunderbyte GmbH <info@wunderbyte.at>
 * @author David Ala
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace bookingextension_evasys\task;

use bookingextension_evasys\local\evasys_handler;
use mod_booking\booking_option;
use mod_booking\option\fields\courseid;
use mod_booking\singleton_service;


defined('MOODLE_INTERNAL') || die();

global $CFG;

require_once($CFG->dirroot . '/mod/booking/lib.php');

/**
 * Class to handle adhoc Task for communication with the SOAP Server.
 */
class evasys_send_to_api extends \core\task\adhoc_task {
    /**
     * Get task name.
     *
     * @return \lang_string|string
     * @throws \coding_exception
     */
    public function get_name() {
        return get_string('sendtoapi', 'bookingextension_evasys');
    }

    /**
     * Returns the id of the category of the course the booking instance of the option is in.
     * The course of the page the option was saved on is not reliable: for a save in cron
     * or on a site page it is the site course, which has no category.
     *
     * @param int $optionid
     * @param int $fallback category id from the task data, used if the option has no booking instance (template)
     *
     * @return int
     */
    private function get_categoryid(int $optionid, int $fallback): int {
        $settings = singleton_service::get_instance_of_booking_option_settings($optionid);
        if (empty($settings->cmid)) {
            return $fallback;
        }
        [$course] = get_course_and_cm_from_cmid($settings->cmid, 'booking');
        return (int) $course->category;
    }

    /**
     * Execution function.
     *
     * {@inheritdoc}
     * @throws \coding_exception
     * @throws \dml_exception
     * @see \core\task\task_base::execute()
     */
    public function execute() {
        global $DB;
        $taskdata = $this->get_custom_data();
        $updatesurvey = false;
        $updatecourse = false;
        if ($taskdata != null) {
            mtrace($this->get_name() . ' executed.');

            try {
                // Check if all required keys exits in $taskdata.
                $requiredkeys = [
                    'teacherchanges',
                    'namechanges',
                    'relevantchanges',
                    'relevantkeyssurvey',
                    'relevantkeyscourse',
                    'recipients',
                    'data',
                    'courseid',
                ];
                foreach ($requiredkeys as $key) {
                    if (!property_exists($taskdata, $key)) {
                        mtrace($this->get_name() . "Excepted key ({$key}) not found in task data.");
                        return;
                    }
                }
                $data = $taskdata->data;
                $newoption = $taskdata->newoption;
                $relevantkeyssurvey = $taskdata->relevantkeyssurvey;
                $relevankeyscourse = $taskdata->relevantkeyscourse;
                $teacherchanges = $taskdata->teacherchanges;
                $namechanges = $taskdata->namechanges;
                $relevantchanges = $taskdata->relevantchanges;
                $changetasks = $taskdata->changetasks;
                // Not a required key: tasks queued before this key existed still have to run.
                $datechanges = $taskdata->datechanges ?? false;
                // Check if teachers exist otherwise skip the task.
                if (empty($data->teachersforoption)) {
                    mtrace($this->get_name() . ': Skipping task - no teachers assigned.');
                    return;
                }
                // Normalize changed keys so update checks work with array or object payloads.
                $changedkeys = [];
                if (is_array($relevantchanges)) {
                    $changedkeys = array_keys($relevantchanges);
                } else if (is_object($relevantchanges)) {
                    $changedkeys = array_keys((array)$relevantchanges);
                }
                // If by any chance the option is a selflearningcourse and slips through validation, we skip the task.
                if (!empty($newoption->selflearningcourse)) {
                    mtrace($this->get_name() . ': Skipping task - option is a self-learning course.');
                    return;
                }
                // A cron process which has seen the option before keeps its own copy of the option settings.
                // A save in a web request does not reach this copy, so we drop it here.
                // Otherwise the course in EvaSys is built with the old start date and the old custom fields.
                \cache::make('mod_booking', 'bookingoptionsettings')->delete($newoption->id);
                singleton_service::destroy_booking_option_singleton($newoption->id);
                $categoryid = $this->get_categoryid((int) $newoption->id, (int) $taskdata->courseid);
                $evasys = new evasys_handler();
                $lockfactory = \core\lock\lock_config::get_lock_factory('bookingextension_evasys');
                $createcourse = empty($data->evasys_courseidexternal) && !empty($data->evasys_form);
                $course = null;
                $survey = null;
                if ($createcourse) {
                    // Only one task at a time may create or replace course and survey of an option.
                    $lock = $lockfactory->get_lock('updatesurvey_' . $newoption->id, 120);
                    if (!$lock) {
                        throw new \moodle_exception(
                            'Another task is still creating the survey. Retrying later. Optionid: ' . $newoption->id
                        );
                    }
                    try {
                        // The ids in the task data are a snapshot from the moment the option was saved.
                        // Another task may have created the course since then. A second course would be
                        // accepted by EvaSys, so in this case we continue with the update logic.
                        $current = $DB->get_record(
                            'bookingextension_evasys',
                            ['id' => $data->evasys_booking_id],
                            'id, surveyid, courseidinternal, courseidexternal'
                        );
                        if (empty($current)) {
                            mtrace($this->get_name() . ': Skipping task - no EvaSys record found for the option.');
                            return;
                        }
                        if (!empty($current->courseidinternal)) {
                            $createcourse = false;
                            $data->evasys_surveyid = $current->surveyid;
                            $data->evasys_courseidinternal = $current->courseidinternal;
                            $data->evasys_courseidexternal = $current->courseidexternal;
                        } else {
                            $course = $evasys->create_course($data, $newoption, $categoryid);
                            if (empty($course)) {
                                mtrace($this->get_name() . ': On course creation there was no connection to EvaSys');
                                return;
                            }
                            $survey = $evasys->create_survey($course, $data, $newoption);
                            if (empty($survey)) {
                                mtrace($this->get_name() . ': On survey creation there was no connection to EvaSys');
                                return;
                            }
                        }
                    } finally {
                        $lock->release();
                    }
                }
                if ($createcourse) {
                    $taskopen = new evasys_open_survey();
                    $taskclose = new evasys_close_survey();
                    $taskdata = [
                        'surveyid' => $survey->m_nSurveyId,
                        'optionid' => $newoption->id,
                     ];
                      $taskopen->set_custom_data($taskdata);
                      $taskclose->set_custom_data($taskdata);
                      $taskopen->set_next_run_time($data->evasys_starttime);
                      $taskclose->set_next_run_time($data->evasys_endtime);
                      \core\task\manager::reschedule_or_queue_adhoc_task($taskopen);
                      \core\task\manager::reschedule_or_queue_adhoc_task($taskclose);
                } else {
                    if (!empty($data->evasys_confirmdelete)) {
                            // Delete the Survey.
                            $evasys->delete_survey($data->evasys_surveyid);
                            // Afterwards the course.
                            $evasys->delete_course($data->evasys_courseidinternal, $data->evasys_booking_id);
                            booking_option::purge_cache_for_option($newoption->id);
                            return;
                    }
                    // Checks if teachers, option name or dates changed.
                    // If one of them changed we already know we need to update course and survey.
                    if (
                        !empty($teacherchanges)
                        || !empty($namechanges)
                        || !empty($datechanges)
                    ) {
                        $updatesurvey = true;
                    }
                    // Checks if the survey and therefore the course needs to be updated.
                    if (!$updatesurvey) {
                        foreach ($changedkeys as $key) {
                            if (in_array($key, $relevantkeyssurvey, true)) {
                                $updatesurvey = true;
                                break;
                            }
                        }
                        // Checks for the only key where just the course needs to be updated.
                        if (
                            !$updatesurvey
                            && !empty(array_intersect($changedkeys, $relevankeyscourse))
                        ) {
                            $updatecourse = true;
                        }
                    }
                    if ($updatesurvey) {
                        // Only one task at a time may replace the survey of an option.
                        // A second task waits here and then works with the ids the first one stored.
                        $lock = $lockfactory->get_lock('updatesurvey_' . $newoption->id, 120);
                        if (!$lock) {
                            throw new \moodle_exception(
                                'Another task is still updating the survey. Retrying later. Optionid: ' . $newoption->id
                            );
                        }
                        try {
                            $newsurvey = $evasys->update_survey($data, $newoption, $categoryid);
                        } finally {
                            $lock->release();
                        }
                        if (empty($newsurvey)) {
                            // Without a new survey there is nothing to open or close.
                            mtrace($this->get_name() . ': No new survey was created on update, no open/close tasks queued.');
                        } else {
                            $taskopen = new evasys_open_survey();
                            $taskclose = new evasys_close_survey();
                            $taskdata = [
                            'surveyid' => $newsurvey->m_nSurveyId,
                            'optionid' => $newoption->id,
                            ];
                            $taskopen->set_custom_data($taskdata);
                            $taskclose->set_custom_data($taskdata);
                            $taskopen->set_next_run_time($data->evasys_starttime);
                            $taskclose->set_next_run_time($data->evasys_endtime);
                            \core\task\manager::reschedule_or_queue_adhoc_task($taskopen);
                            \core\task\manager::reschedule_or_queue_adhoc_task($taskclose);
                        }
                    }
                    if ($updatecourse) {
                        $evasys->update_course($data, $newoption, $data->evasys_booking_id, $categoryid);
                    }
                }
                if ($changetasks && !$updatesurvey && !empty($data->evasys_courseidexternal)) {
                    $taskopen = new evasys_open_survey();
                    $taskclose = new evasys_close_survey();
                    $taskdata = [
                        'surveyid' => $data->evasys_surveyid,
                        'optionid' => $newoption->id,
                     ];
                      $taskopen->set_custom_data($taskdata);
                      $taskclose->set_custom_data($taskdata);
                      $taskopen->set_next_run_time($data->evasys_starttime);
                      $taskclose->set_next_run_time($data->evasys_endtime);
                      \core\task\manager::reschedule_or_queue_adhoc_task($taskopen);
                      \core\task\manager::reschedule_or_queue_adhoc_task($taskclose);
                }
                booking_option::purge_cache_for_option($newoption->id);
                mtrace($this->get_name() . ": Task done successfully.");
            } catch (\Throwable $e) {
                mtrace($this->get_name() . ": ERROR - " . $e->getMessage());
                throw $e;
            }
        } else {
            mtrace($this->get_name() . ': ERROR - missing taskdata.');
            throw new \coding_exception(
                $this->get_name() . ': ERROR - missing taskdata.'
            );
        }
    }
}
