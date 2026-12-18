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
 * Evasys Handler Class.
 *
 * @package bookingextension_evasys
 * @author David Ala
 * @copyright 2025 Wunderbyte GmbH
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace bookingextension_evasys\local;

use bookingextension_evasys\event\evasys_surveycreated;
use cache;
use context_course;
use bookingextension_evasys\local\evasys_helper_service;
use context_coursecat;
use context_module;
use core_course_category;
use curl;
use mod_booking\singleton_service;
use stdClass;

defined('MOODLE_INTERNAL') || die();
require_once($CFG->dirroot . '/user/lib.php');
require_once($CFG->dirroot . "/user/profile/lib.php");


/**
 * Class for handling logic of Evasys.
 */
class evasys_handler {
    /**
     * Reason the last connection to EvaSys failed, null if it did not fail.
     *
     * @var string|null
     */
    private ?string $lasterror = null;

    /**
     * Creates the EvaSys SOAP client.
     *
     * @return object
     */
    protected function create_soap_client() {
        global $CFG;

        if (defined('PHPUNIT_TEST') && PHPUNIT_TEST) {
            require_once($CFG->dirroot . '/mod/booking/bookingextension/evasys/tests/fixtures/evasys_soap_service_mock.php');
            return new \bookingextension_evasys\tests\fixtures\evasys_soap_service_mock();
        }

        return new evasys_soap_service();
    }

    /**
     * Saves option form.
     *
     * @param object $formdata
     * @param object $option
     *
     * @return void
     *
     */
    public function save_form(object &$formdata, object &$option) {
        global $DB;
        $helper = new evasys_helper_service();
        $insertdata = $helper->map_form_to_record($formdata, $option);
        if (empty($formdata->evasys_booking_id)) {
            $existing = $DB->get_record('bookingextension_evasys', ['optionid' => $option->id]);
            if ($existing) {
                $insertdata->id = $existing->id;
                $formdata->evasys_booking_id = $existing->id;
                $DB->update_record('bookingextension_evasys', $insertdata);
            } else {
                $returnid = $DB->insert_record('bookingextension_evasys', $insertdata, true, false);
                // Returning ID so we can update record later for internal and external courseid.
                $formdata->evasys_booking_id = $returnid;
            }
        } else {
            $DB->update_record('bookingextension_evasys', $insertdata);
        }
    }

    /**
     * Load for optionformfield.
     *
     * @param object $data
     * @param object $settings
     *
     * @return void
     *
     */
    public function load_form(object &$data, object $settings) {
        $helper = new evasys_helper_service();
        if ((empty($settings->subpluginssettings['evasys']->id))) {
            return;
        }
        $helper->map_record_to_form($data, $settings->subpluginssettings['evasys']);
    }

    /**
     * Fetches periods and create array for Settings.
     *
     * @return array
     *
     */
    public function get_periods_for_settings() {
        $soap = $this->create_soap_client();
        $helper = new evasys_helper_service();
        $periods = $soap->fetch_periods();
        if (!isset($periods)) {
            return [];
        }
        $list = $periods->Periods;
        $periodoptions = $helper->transform_return_to_array($list, 'm_nPeriodId', 'm_sTitel');
        $periodoptions = array_reverse($periodoptions, true);
        $encodedperiods = [];
        foreach ($periodoptions as $id => $label) {
            $encodedkey = $id . '-' . base64_encode($label);
            $encodedperiods[$encodedkey] = $label;
        }
        return $encodedperiods;
    }

    /**
     * Feteches periods for the query.
     *
     * @param string $query
     *
     * @return array
     *
     */
    public function get_periods_for_query(string $query) {
        $soap = $this->create_soap_client();
        $helper = new evasys_helper_service();
        $periods = $soap->fetch_periods();
        $listforarray = $periods->Periods;
        $periodoptions = $helper->transform_return_to_array($listforarray, 'm_nPeriodId', 'm_sTitel');
        $periodoptions = array_reverse($periodoptions, true);
        foreach ($periodoptions as $key => $value) {
            if (stripos($value, $query) !== false) {
                $list[$key] = $value;
            }
        }
        $formattedlist = [];
        foreach ($list as $id => $name) {
            $formattedlist[] = [
                'id' => $id . '-' . base64_encode($name),
                'name' => $name,
            ];
        }
        return [
                'warnings' => count($formattedlist) > 100 ? get_string('toomanyuserstoshow', 'core', '> 100') : '',
                'list' => count($formattedlist) > 100 ? [] : $formattedlist,
        ];
    }

    /**
     * Fetches all the forms for the query.
     *
     * @param string $query
     *
     * @return array
     *
     */
    public function get_forms_for_query(string $query) {
        $cache = $this->cached_forms();
        $forms = $cache[0];
        foreach ($forms as $key => $value) {
            if (
                empty($query)
                || stripos($value, $query) !== false
            ) {
                $list[$key] = $value;
            }
        }
        $formattedlist = [];
        foreach ($list as $id => $name) {
            $formattedlist[] = [
                'id' => $id . '-' . base64_encode($name),
                'name' => $name,
            ];
        }
        return [
                'warnings' => count($formattedlist) > 100 ? get_string('toomanyuserstoshow', 'core', '> 100') : '',
                'list' => count($formattedlist) > 100 ? [] : $formattedlist,
        ];
    }

    /**
     * Feteches forms and creates array for Settings.
     *
     * @return array
     *
     */
    public function get_allforms() {
        $soap = $this->create_soap_client();
        $helper = new evasys_helper_service();
        $subunitconfig = get_config('bookingextension_evasys', 'evasyssubunits');
        $subunitid = reset(explode('-', $subunitconfig));
        $args = $helper->set_args_fetch_forms($subunitid);
        $forms = $soap->fetch_forms($args);
        if (!isset($forms)) {
            return [];
        }
        $list = $forms->SimpleForms;
        $formoptions = [];
        foreach ($list as $element) {
            $formoptions[$element->ID] = $element->Name;
        }
        return $formoptions;
    }

    /**
     * Fetches all users with manager role from DB.
     *
     * @return array
     *
     */
    public function get_recipients() {
        global $DB;
        $roleid = get_config('bookingextension_evasys', 'rolereportrecipients');
        if (empty($roleid)) {
            return [];
        }
        $sql = "SELECT DISTINCT u.*
          FROM {role_assignments} ra
          JOIN {user} u ON u.id = ra.userid
         WHERE ra.roleid = :roleid";

        $params = ['roleid' => $roleid];
        $users = $DB->get_records_sql($sql, $params);
        foreach ($users as $user) {
            $useroptions[$user->id] = "$user->firstname $user->lastname (ID: $user->id) | $user->email";
        }
        return $useroptions ?? [];
    }

    /**
     * Fetches subunits and creates array for Settings.
     *
     * @return array
     *
     */
    public function get_subunits() {
        $soap = $this->create_soap_client();
        $helper = new evasys_helper_service();
        $subunits = $soap->fetch_subunits();
        if (!isset($subunits)) {
            if ($soap instanceof evasys_soap_service) {
                $this->lasterror = $soap->get_last_error();
            }
            return [];
        }
        $list = $subunits->Units;
        $subunitoptions = $helper->transform_return_to_array($list, 'm_nId', 'm_sName');
        $encodedsubunitoptions = [];
        foreach ($subunitoptions as $id => $label) {
            $encodedkey = $id . '-' . base64_encode($label);
            $encodedsubunitoptions[$encodedkey] = $label;
        }
        return $encodedsubunitoptions;
    }

    /**
     * Gives the reason the last connection to EvaSys failed.
     *
     * @return string|null
     */
    public function get_last_error(): ?string {
        return $this->lasterror;
    }

    /**
     * Downloads the WSDL with curl to tell why it cannot be loaded.
     *
     * SoapClient only reports "failed to load external entity", curl names the cause,
     * e.g. an expired or untrusted certificate, a timeout or an unknown host.
     *
     * @return string The curl error, or the HTTP status if the download worked.
     */
    public function check_wsdl_download(): string {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');

        $wsdl = (string) get_config('bookingextension_evasys', 'evasyswsdl');
        if (empty($wsdl)) {
            return '-';
        }
        $curl = new curl();
        // Moodle's curl does not verify the certificate by default, SoapClient does.
        $curl->setopt([
            'CURLOPT_SSL_VERIFYPEER' => true,
            'CURLOPT_CONNECTTIMEOUT' => 5,
            'CURLOPT_TIMEOUT' => 10,
        ]);
        $curl->get($wsdl);
        if ($curl->get_errno()) {
            return (string) $curl->error;
        }
        $info = $curl->get_info();
        return 'HTTP ' . ($info['http_code'] ?? 0);
    }

    /**
     * Saves user in Evasys.
     *
     * @param object $user
     * @return void
     *
     */
    public function save_user(object $user) {
        global $CFG;
        $helper = new evasys_helper_service();
        $userdata = $helper->set_args_insert_user(
            $user->id,
            $user->firstname,
            $user->lastname,
            $user->adress ?? "",
            $user->email,
            (int) $user->phone1
        );
        $soap = $this->create_soap_client();
        $response = $soap->insert_user($userdata);
        if (isset($response)) {
            $value = [$response->m_sExternalId, $response->m_nId];
            $insert = implode(',', $value);
            $fieldshortname = get_config('bookingextension_evasys', 'evasyscategoryfielduser');
            profile_save_custom_fields($user->id, [$fieldshortname => $insert]);
        }
    }

    /**
     * Saves survey in Evasys and Surveyid to DB.
     *
     * @param array $args
     * @param int $id
     *
     * @return object
     *
     */
    public function save_survey(array $args, int $id) {
        global $DB;
        $soap = $this->create_soap_client();
        $response = $soap->insert_survey($args);
        if (isset($response)) {
            $data = [
                'id' => $id,
                'surveyid' => $response->m_nSurveyId,
            ];
            $DB->update_record('bookingextension_evasys', $data);
        }
        return $response;
    }

    /**
     * Deletes Survey in Evasys and DB.
     *
     * @param int $surveyid
     *
     * @return boolean
     *
     */
    public function delete_survey(int $surveyid) {
        $helper = new evasys_helper_service();
        $args = $helper->set_args_delete_survey($surveyid);
        $soap = $this->create_soap_client();
        $response = $soap->delete_survey($args);
        return $response;
    }

    /**
     * Opens Survey for Data collection.
     *
     * @param int $surveyid
     *
     * @return boolean
     *
     */
    public function open_survey(int $surveyid) {
        $helper = new evasys_helper_service();
        $args = $helper->set_args_open_survey($surveyid);
        $soap = $this->create_soap_client();
        $response = $soap->open_survey($args);
        return $response;
    }

    /**
     * Close Survey temporary for Data collection.
     *
     * @param int $surveyid
     *
     * @return boolean
     *
     */
    public function close_survey(int $surveyid) {
        $helper = new evasys_helper_service();
        $args = $helper->set_args_close_survey($surveyid);
        $soap = $this->create_soap_client();
        $response = $soap->close_survey($args);
        return $response;
    }

    /**
     * Update Logic for the Survey in Evasys.
     *
     * @param object $data
     * @param object $option
     * @param int $moodlecourseid
     *
     * @return object | null
     *
     */
    public function update_survey(object $data, object $option, int $moodlecourseid) {
        global $DB;
        // The ids in the task data are a snapshot from the moment the option was saved.
        // Another task may have replaced survey and course since then, so we use the current ids.
        $record = $DB->get_record(
            'bookingextension_evasys',
            ['id' => $data->evasys_booking_id],
            'id, surveyid, courseidinternal'
        );
        if (empty($record)) {
            mtrace('EvaSys update_survey: no EvaSys record found for option ' . $option->id . ', nothing to update.');
            return null;
        }
        // All calls use the same client, it knows why the last call failed.
        $soap = $this->create_soap_client();
        $helper = new evasys_helper_service();
        // Every step stores its result right away. A retry of the task continues where the last run stopped.
        if (!empty($record->surveyid)) {
            $this->remove_survey_for_update($soap, $helper, (int) $record->surveyid, $data, $option);
            $DB->set_field('bookingextension_evasys', 'surveyid', null, ['id' => $record->id]);
        }
        if (!empty($record->courseidinternal)) {
            $args = $helper->set_args_delete_course((int) $record->courseidinternal);
            if (!$soap->delete_course($args)) {
                // EvaSys accepts a second course with the same external id if the main instructor differs.
                // So we must not create a new course as long as the old one still exists.
                throw new \moodle_exception(
                    'EvaSys update_survey: course ' . $record->courseidinternal . ' could not be deleted, '
                    . 'no new course and survey created. Retrying later. Optionid: ' . $option->id
                );
            }
            $DB->set_field('bookingextension_evasys', 'courseidinternal', null, ['id' => $record->id]);
        }
        $course = $this->create_course($data, $option, $moodlecourseid);
        if (empty($course)) {
            throw new \moodle_exception(
                'EvaSys update_survey: the new course could not be created. Retrying later. Optionid: ' . $option->id
            );
        }
        $argsnewsurvey = $helper->set_args_insert_survey(
            $course->m_nUserId,
            $course->m_nCourseId,
            (int) $data->evasys_form,
            $course->m_nPeriodId
        );
        $survey = $this->save_survey($argsnewsurvey, $data->evasys_booking_id);
        if (empty($survey)) {
            throw new \moodle_exception(
                'EvaSys update_survey: the new survey could not be created. Retrying later. Optionid: ' . $option->id
            );
        }
        $this->close_survey($survey->m_nSurveyId);
        $surveyurl = $this->get_surveyurl($data->evasys_booking_id, $survey->m_nSurveyId);
        $qrcode = $this->get_qrcode($data->evasys_booking_id, $surveyurl->OnlineCodes->m_sDirectOnlineLink);
        $settings = singleton_service::get_instance_of_booking_option_settings($option->id);
        $context = context_module::instance($settings->cmid);
        $event = evasys_surveycreated::create([
            'objectid' => $option->id,
            'context' => $context,
        ]);
        $event->trigger();
        return $survey;
    }

    /**
     * Removes the current survey in EvaSys before it is replaced.
     *
     * A survey which already started gets closed and its report is sent first.
     * A survey EvaSys does not know anymore counts as removed.
     *
     * @param object $soap
     * @param evasys_helper_service $helper
     * @param int $surveyid
     * @param object $data
     * @param object $option
     *
     * @return void
     * @throws \moodle_exception if the survey could not be removed, nothing is deleted then
     *
     */
    private function remove_survey_for_update(
        object $soap,
        evasys_helper_service $helper,
        int $surveyid,
        object $data,
        object $option
    ): void {
        $ids = 'Surveyid: ' . $surveyid . ' Optionid: ' . $option->id;
        // After a change of the dates, the survey ran in the old evaluation window, not in the new one.
        if (($data->evasys_oldstarttime ?? $data->evasys_starttime) < time()) {
            if (!$soap->close_survey($helper->set_args_close_survey($surveyid))) {
                if ($soap->is_survey_not_found()) {
                    mtrace('EvaSys update_survey: survey does not exist in EvaSys anymore, creating a new one. ' . $ids);
                    return;
                }
                throw new \moodle_exception('EvaSys update_survey: survey could not be closed. Retrying later. ' . $ids);
            }
            $report = $soap->send_report($helper->set_args_send_report($surveyid));
            $taskid = $this->get_report_taskid($report);
            if ($taskid === null) {
                // Without the report the results of the survey would be lost, so we do not delete it.
                throw new \moodle_exception(
                    'EvaSys update_survey: no task to send the report was created, survey is not replaced. Retrying later. '
                    . $ids
                );
            }
            $soap->execute_task($taskid);
            if (!$helper->wait_for_task($soap, $helper, $surveyid)) {
                throw new \moodle_exception(
                    'Task to send report for update survey did not finish in time. Retrying Survey is not updated so far. '
                    . $ids
                );
            }
        }
        if (!$soap->delete_survey($helper->set_args_delete_survey($surveyid))) {
            if ($soap->is_survey_not_found()) {
                mtrace('EvaSys update_survey: survey does not exist in EvaSys anymore, creating a new one. ' . $ids);
                return;
            }
            throw new \moodle_exception('EvaSys update_survey: survey could not be deleted. Retrying later. ' . $ids);
        }
    }

    /**
     * Reads the id of the task to send the report from the answer of EvaSys.
     *
     * @param mixed $report
     *
     * @return int|null null if EvaSys created no task
     *
     */
    private function get_report_taskid($report): ?int {
        $task = $report->TaskList->SendResultsToInstructorsTask ?? null;
        // More than one task comes as a list.
        if (is_array($task)) {
            $task = reset($task);
        }
        if (empty($task->TaskId)) {
            return null;
        }
        return (int) $task->TaskId;
    }

    /**
     * Creates the survey, surveyurl and QR-code for EvaSys.
     *
     * @param object $courseresponse
     * @param object $data
     * @param object $option
     *
     * @return object|null
     *
     */
    public function create_survey(object $courseresponse, object $data, object $option) {
        $helper = new evasys_helper_service();
        $argssurvey = $helper->set_args_insert_survey(
            $courseresponse->m_nUserId,
            $courseresponse->m_nCourseId,
            (int)$data->evasys_form,
            $courseresponse->m_nPeriodId,
        );

        $id = $data->evasys_booking_id;
        $survey = $this->save_survey($argssurvey, $id);
        if (empty($survey)) {
            return $survey;
        }
        $this->close_survey($survey->m_nSurveyId);
        $surveyurl = $this->get_surveyurl($id, $survey->m_nSurveyId);
        $qrcode = $this->get_qrcode($id, $surveyurl->OnlineCodes->m_sDirectOnlineLink);
        $settings = singleton_service::get_instance_of_booking_option_settings($option->id);
        $context = context_module::instance($settings->cmid);
        $event = evasys_surveycreated::create([
            'objectid' => $option->id,
            'context' => $context,
        ]);
        $event->trigger();
        return $survey;
    }

    /**
     * Aggregates Data for Course.
     *
     * @param object $data
     * @param object $option
     * @param int $moodlecourseid
     * @param int $evasyscourseid
     *
     * @return array
     *
     */
    public function aggregate_data_for_course_save($data, $option, $moodlecourseid, $evasyscourseid = null) {
        $userfieldshortname = get_config('bookingextension_evasys', 'evasyscategoryfielduser');
        $helper = new evasys_helper_service();
        // Gets all the Teachers and looks if they already exist in Evasys.
        foreach ($data->teachersforoption as $teacherid) {
            $teacher = singleton_service::get_instance_of_user($teacherid, true);
            $teachers[$teacherid] = $teacher;
            if (empty($teacher->profile[$userfieldshortname])) {
                $this->save_user($teacher);
                singleton_service::destroy_user($teacherid);
                $teacher = singleton_service::get_instance_of_user($teacherid, true);
                $teachers[$teacherid] = $teacher;
            } else {
                continue;
            }
        }
        // Gets all the other report recipients and looks if they already exist in Evasys.
        foreach ($data->evasys_other_report_recipients as $recipientid) {
            $recipient = singleton_service::get_instance_of_user($recipientid, true);
            $recipients[$recipientid] = $recipient;
            if (empty($recipient->profile[$userfieldshortname])) {
                $this->save_user($recipient);
                singleton_service::destroy_user($recipientid);
                $recipient = singleton_service::get_instance_of_user($recipientid, true);
                $recipients[$recipientid] = $recipient;
            } else {
                continue;
            }
        }
        // Sort Teachers alphabetically.
        usort($teachers, function ($a, $b) {
                $lastnamecomparison = strcmp($a->lastname, $b->lastname);
                // Fallback if both have the same Lastname.
            if ($lastnamecomparison !== 0) {
                return $lastnamecomparison;
            }
            return strcmp($a->firstname, $b->firstname);
        });

        $userfieldvalue = array_shift($teachers)->profile[$userfieldshortname];
        // Set User ID for Course insert to Evasys.
        $parts = explode(',', $userfieldvalue);
        if (!empty($parts)) {
            $internalid = end($parts);
        } else {
            $internalid = (int) $userfieldvalue;
        }
        // Make JSON for Customfields. 1-4 are bookingoption customfields, 5 is secondary teachers details.
        $count = 1;
        $customfieldvaluescollected = [];
        $aggregatedcustomfields = [
            get_config('bookingextension_evasys', 'evasyscustomfield1'),
            get_config('bookingextension_evasys', 'evasyscustomfield2'),
         ];
        $settings = singleton_service::get_instance_of_booking_option_settings($option->id);
        foreach ($aggregatedcustomfields as $customfield) {
            $customfieldvalues = $settings->customfields[$customfield] ?? [];
            $valuescollected = [];
            foreach ($customfieldvalues as $value) {
                $valuescollected[] = $value;
            }
            $customfieldvaluescollected[$count] = implode(',', $valuescollected);
            $count++;
        }
        $category = core_course_category::get((int) $moodlecourseid, IGNORE_MISSING);
        switch (get_config('bookingextension_evasys', 'evasyscustomfield5')) {
            case 'fullname':
                 $teachernames = [];
                foreach ($teachers as $teacher) {
                    $names = $teacher->firstname . ' ' . $teacher->lastname;
                    $teachernames[] = $names;
                }
                $customfield5 = implode(',', $teachernames);
                if (!empty($customfield5)) {
                    $customfield5 = ", " . $customfield5;
                }
                break;
            default:
                $customfield5 = "";
        }
        $coursecustomfield = [
                '1' => $category->id ?? '',
                '2' => $category->get_formatted_name() ?? "",
                '3' => date('d.m.Y', $settings->coursestarttime),
                '4' => $customfieldvaluescollected[1],
                '5' => $customfield5,
         ];
         $customfields = json_encode($coursecustomfield, JSON_UNESCAPED_UNICODE);

         // Merge the rest of the teachers with recipients so they get an Evasys Report.
         $secondaryinstructors = array_merge($teachers ?? [], $recipients ?? []);
         $secondaryinstructorsinsert = $helper->set_secondaryinstructors_for_save($secondaryinstructors);
        if (!empty($data->evasysperiods)) {
             $perioddata = explode('-', $data->evasysperiods);
             $periodid = reset($perioddata);
        } else {
             $periodid = get_config('bookingextension_evasys', 'evasysperiods');
        }
         $coursedata = $helper->set_args_insert_course(
             $option->text,
             (int) $option->id,
             (int) $internalid,
             (int) $periodid,
             $secondaryinstructorsinsert,
             $customfields,
             $evasyscourseid,
         );
        return $coursedata;
    }

    /**
     * Creates a Course in EvaSys.
     *
     * @param object $data
     * @param object $option
     * @param int $moodlecourseid
     *
     * @return object|null
     *
     */
    public function create_course(object $data, object $option, $moodlecourseid) {
        global $DB;
        $coursedata = $this->aggregate_data_for_course_save($data, $option, $moodlecourseid);
        $soap = $this->create_soap_client();
        $response = $soap->insert_course($coursedata);
        if (!empty($response)) {
            $dataobject = (object)[
                'id' => $data->evasys_booking_id,
                'courseidinternal' => $response->m_nCourseId,
                'courseidexternal' => $response->m_sExternalId,
            ];
            $DB->update_record('bookingextension_evasys', $dataobject);
        }
        return $response;
    }

    /**
     * Deletes a Course in EvaSys.
     *
     * @param int $internalid
     * @param int $tableid
     *
     * @return boolean
     *
     */
    public function delete_course(int $internalid, int $tableid) {
        global $DB;
        $helper = new evasys_helper_service();
        $argscourse = $helper->set_args_delete_course($internalid);
        $soap = $this->create_soap_client();
        $response = $soap->delete_course($argscourse);
        if (!empty($response)) {
            $DB->delete_records('bookingextension_evasys', ['id' => $tableid]);
        }
        return $response;
    }

    /**
     * Updates Course in EvaSys.
     *
     * @param object $data
     * @param object $newoption
     * @param int $tableid
     * @param int $moodlecourseid
     *
     * @return object|null
     *
     */
    public function update_course(object $data, object $newoption, int $tableid, int $moodlecourseid) {
        global $DB;
        // EvaSys identifies the course by its own internal id, not by the id of our record.
        // We read it from the DB, as another task may have replaced the course since the option was saved.
        $courseidinternal = $DB->get_field('bookingextension_evasys', 'courseidinternal', ['id' => $tableid]);
        if (empty($courseidinternal)) {
            mtrace('EvaSys update_course: no current course found for option ' . $newoption->id . ', nothing to update.');
            return null;
        }
        $coursedata = $this->aggregate_data_for_course_save($data, $newoption, $moodlecourseid, (int) $courseidinternal);
        $soap = $this->create_soap_client();
        $response = $soap->update_course($coursedata);
        return $response;
    }

    /**
     * Gets the QR Code for Survey and saves it to DB.
     *
     * @param int $id
     * @param string $url
     *
     * @return string
     *
     */
    public function get_qrcode(int $id, string $url) {
        global $DB;
        $qrurl = 'https://api.qrserver.com/v1/create-qr-code/?size=150x150&data=' .
        rawurlencode($url);
        $dataobject = (object) [
            'id' => $id,
            'qrurl' => $qrurl,
        ];
        $DB->update_record('bookingextension_evasys', $dataobject);
        return $qrurl;
    }

    /**
     * Gets the survey and saves it to DB.
     *
     * @param int $id
     * @param int $surveyid
     *
     * @return object|null
     *
     */
    public function get_surveyurl(int $id, int $surveyid) {
        global $DB;
        $helper = new evasys_helper_service();
        $soap = $this->create_soap_client();
        $args = $helper->set_args_get_surveyurl($surveyid);
        $response = $soap->get_surveyurl($args);
        if (!empty($response)) {
            $dataobject = (object) [
            'id' => $id,
            'surveyurl' => $response->OnlineCodes->m_sDirectOnlineLink,
            ];
            $DB->update_record('bookingextension_evasys', $dataobject);
        }
        return $response;
    }

    /**
     * Get's cached Forms.
     *
     * @return array
     *
     */
    public function cached_forms() {
        $cache = cache::make('bookingextension_evasys', 'evasysforms');
        $cachedforms = $cache->get('cachedforms');

        if (empty($cachedforms)) {
            $allforms = $this->get_allforms();
            $soap = $this->create_soap_client();
            $helper = new evasys_helper_service();
            $formswithtitle = [];
            foreach ($allforms as $key => $value) {
                $args = $helper->set_args_get_form($key);
                $response = $soap->get_form($args);
                $formswithtitle[$response->FormId] = $response->FormTitle;
            }
            $timecreated = time();
            $cachedata = [$formswithtitle, $timecreated];
            $cache->set('cachedforms', $cachedata);
            $cachedforms = $cachedata;
        }
        return $cachedforms;
    }
    /**
     * Sends a report for a survey to the specified recipients.
     *
     * @param int $surveyid
     *
     * @return object|null
     *
     */
    public function send_report(int $surveyid) {
        $helper = new evasys_helper_service();
        $args = $helper->set_args_send_report($surveyid);
        $soap = $this->create_soap_client();
        $response = $soap->send_report($args);
        return $response;
    }

    /**
     * Executes task
     *
     * @param int $taskid
     *
     * @return object|null
     *
     */
    public function execute_task(int $taskid) {
        $soap = $this->create_soap_client();
        $response = $soap->execute_task($taskid);
        return $response;
    }
}
