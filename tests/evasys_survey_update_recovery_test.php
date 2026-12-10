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
 * Tests that the update of a survey recovers from a survey missing in EvaSys and from failed steps.
 *
 * @package bookingextension_evasys
 * @copyright 2026 Wunderbyte GmbH
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace bookingextension_evasys;

use advanced_testcase;
use bookingextension_evasys\task\evasys_send_to_api;
use bookingextension_evasys\tests\fixtures\evasys_soap_service_mock;
use context_module;
use mod_booking\form\option_form;
use mod_booking\singleton_service;
use mod_booking_generator;
use stdClass;
use tool_mocktesttime\time_mock;

defined('MOODLE_INTERNAL') || die();
global $CFG;
require_once($CFG->dirroot . '/mod/booking/bookingextension/evasys/tests/fixtures/evasys_soap_service_mock.php');

/**
 * Tests the recovery of the survey update: missing survey, failed course deletion, missing report task.
 */
final class evasys_survey_update_recovery_test extends advanced_testcase {
    /**
     * Tests set up.
     *
     * @return void
     */
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        time_mock::init();
        time_mock::set_mock_time(strtotime('now'));
        singleton_service::destroy_instance();
        evasys_soap_service_mock::reset_mock_state();
    }

    /**
     * Mandatory clean-up after each test.
     *
     * @return void
     */
    public function tearDown(): void {
        parent::tearDown();
        /** @var mod_booking_generator $plugingenerator */
        $plugingenerator = self::getDataGenerator()->get_plugin_generator('mod_booking');
        $plugingenerator->teardown();
    }

    /**
     * Creates a booking setup and a connected booking option.
     *
     * @return array
     */
    private function create_option_setup(): array {
        $this->setAdminUser();
        $basetime = time_mock::get_mock_time() ?: time();

        $teacher = $this->getDataGenerator()->create_user();
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $this->getDataGenerator()->enrol_user($teacher->id, $course->id, 'editingteacher');

        $booking = $this->getDataGenerator()->create_module('booking', [
            'name' => 'EvaSys Update Case',
            'eventtype' => 'Update test',
            'bookedtext' => ['text' => 'booked'],
            'waitingtext' => ['text' => 'waiting'],
            'notifyemail' => ['text' => 'notify'],
            'statuschangetext' => ['text' => 'status'],
            'deletedtext' => ['text' => 'deleted'],
            'pollurltext' => ['text' => 'poll'],
            'pollurlteacherstext' => ['text' => 'pollteachers'],
            'notificationtext' => ['text' => 'notification'],
            'userleave' => ['text' => 'leave'],
            'tags' => '',
            'course' => $course->id,
            'bookingmanager' => $teacher->username,
            'showviews' => ['mybooking,myoptions,optionsiamresponsiblefor,showall,showactive,myinstitution'],
        ]);

        /** @var mod_booking_generator $plugingenerator */
        $plugingenerator = self::getDataGenerator()->get_plugin_generator('mod_booking');

        $record = new stdClass();
        $record->bookingid = $booking->id;
        $record->text = 'Option with survey';
        $record->importing = 1;
        $record->chooseorcreatecourse = 1;
        $record->courseid = $course->id;
        $record->description = 'Update test option';
        $record->coursestarttime = $basetime + (2 * DAYSECS);
        $record->courseendtime = $basetime + (3 * DAYSECS);
        $record->optiondateid_0 = '0';
        $record->daystonotify_0 = '0';
        $record->coursestarttime_0 = $basetime + (2 * DAYSECS);
        $record->courseendtime_0 = $basetime + (3 * DAYSECS);
        $record->teachersforoption = $teacher->username;

        $option = $plugingenerator->create_option($record);
        singleton_service::destroy_booking_option_singleton($option->id);

        return [$course, $booking, $option, $teacher];
    }

    /**
     * Submits the option form with an EvaSys form selected, like a user saving the option.
     *
     * @param stdClass $option
     * @param stdClass $booking
     * @param stdClass $teacher
     * @return void
     */
    private function submit_option_form(stdClass $option, stdClass $booking, stdClass $teacher): void {
        $settings = singleton_service::get_instance_of_booking_option_settings($option->id);
        $evasyssubplugin = $settings->subpluginssettings['evasys'] ?? (object) [];

        $postdata = (object) [
            'id' => $option->id,
            'cmid' => $option->cmid,
            'bookingid' => $booking->id,
            'text' => 'Option with survey',
            'description' => 'Update test option',
            'evasys_form' => 510,
            'evasys_durationbeforestart' => (int) ($evasyssubplugin->durationbeforestart ?? -7200),
            'evasys_durationafterend' => (int) ($evasyssubplugin->durationafterend ?? 7200),
            'evasys_starttime' => (int) ($evasyssubplugin->starttime ?? 0),
            'evasys_endtime' => (int) ($evasyssubplugin->endtime ?? 0),
            'evasys_other_report_recipients' => [],
            'evasys_notifyparticipants' => (int) ($evasyssubplugin->notifyparticipants ?? 0),
            'evasysperiods' => $evasyssubplugin->periods ?? get_config('bookingextension_evasys', 'evasysperiods') ?? '',
            'evasys_timemode' => (int) ($evasyssubplugin->timemode ?? 0),
            'evasys_confirmdelete' => 0,
            'evasys_delete' => 0,
            'evasys_booking_id' => (int) ($evasyssubplugin->id ?? 0),
            'evasys_courseidexternal' => (string) ($evasyssubplugin->courseidexternal ?? ''),
            'evasys_courseidinternal' => (int) ($evasyssubplugin->courseidinternal ?? 0),
            'evasys_surveyid' => (int) ($evasyssubplugin->surveyid ?? 0),
            'teachersforoption' => [$teacher->id],
            'optionid' => $option->id,
        ];

        $context = context_module::instance($option->cmid);
        $form = $this->getMockBuilder(option_form::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['get_data', 'get_context_for_dynamic_submission'])
            ->getMock();

        $form->method('get_data')->willReturn($postdata);
        $form->method('get_context_for_dynamic_submission')->willReturn($context);
        // The constructor is disabled, so the form does not know the cmid it is submitted with.
        // Without it, the option would be saved in the system context instead of the module context.
        $ajaxformdata = new \ReflectionProperty(\moodleform::class, '_ajaxformdata');
        $ajaxformdata->setValue($form, ['cmid' => $context->instanceid]);
        $form->process_dynamic_submission();
    }

    /**
     * Builds a task for a teacher change the way the option form queues it.
     *
     * @param stdClass $option
     * @param stdClass $snapshot the bookingextension_evasys record at the time the option was saved
     * @param array $oldteachers
     * @param array $newteachers
     * @param int $starttime start of the survey
     * @param int $categoryid
     * @return evasys_send_to_api
     */
    private function build_task(
        stdClass $option,
        stdClass $snapshot,
        array $oldteachers,
        array $newteachers,
        int $starttime,
        int $categoryid
    ): evasys_send_to_api {
        $task = new evasys_send_to_api();
        $task->set_custom_data([
            'teacherchanges' => [
                'changes' => [
                    'fieldname' => 'teachers',
                    'oldvalue' => $oldteachers,
                    'newvalue' => $newteachers,
                    'formkey' => 'teachersforoption',
                ],
            ],
            'namechanges' => null,
            'relevantchanges' => [],
            'newoption' => [
                'id' => $option->id,
                'text' => $option->text,
                'selflearningcourse' => 0,
            ],
            'relevantkeyssurvey' => ['evasys_form', 'evasysperiods'],
            'relevantkeyscourse' => ['evasys_other_report_recipients'],
            'recipients' => [],
            'data' => [
                'evasys_form' => $snapshot->formid,
                'evasys_surveyid' => $snapshot->surveyid,
                'evasys_courseidexternal' => $snapshot->courseidexternal,
                'evasys_courseidinternal' => $snapshot->courseidinternal,
                'evasys_booking_id' => $snapshot->id,
                'teachersforoption' => $newteachers,
                'evasys_other_report_recipients' => [],
                'evasys_starttime' => $starttime,
                'evasys_endtime' => $starttime + DAYSECS,
                'evasys_confirmdelete' => 0,
            ],
            'courseid' => $categoryid,
            'changetasks' => false,
        ]);
        return $task;
    }

    /**
     * Creates an option with a survey in EvaSys and returns what the tests need.
     *
     * @return array option, record of the survey, first teacher, second teacher, category id
     */
    private function create_option_with_survey(): array {
        global $DB;
        $this->preventResetByRollback();
        [$course, $booking, $option, $teacher] = $this->create_option_setup();
        $teacher2 = $this->getDataGenerator()->create_user();

        $this->submit_option_form($option, $booking, $teacher);
        ob_start();
        $this->runAdhocTasks();
        ob_end_clean();
        $original = $DB->get_record('bookingextension_evasys', ['optionid' => $option->id], '*', MUST_EXIST);
        $this->assertArrayHasKey((int) $original->surveyid, evasys_soap_service_mock::get_surveys());
        $this->assertArrayHasKey((int) $original->courseidinternal, evasys_soap_service_mock::get_courses());
        evasys_soap_service_mock::reset_calls();

        return [$option, $original, $teacher, $teacher2, (int) $course->category];
    }

    /**
     * Asserts that the option has exactly one new survey and one new course, in EvaSys and in our record.
     *
     * @param stdClass $original the record before the update
     * @return void
     */
    private function assert_survey_and_course_replaced(stdClass $original): void {
        global $DB;
        $after = $DB->get_record('bookingextension_evasys', ['id' => $original->id], '*', MUST_EXIST);
        $this->assertNotEmpty($after->surveyid);
        $this->assertNotEmpty($after->courseidinternal);
        $this->assertNotEquals($original->surveyid, $after->surveyid);
        $this->assertNotEquals($original->courseidinternal, $after->courseidinternal);
        $courses = evasys_soap_service_mock::get_courses();
        $this->assertEquals([(int) $after->surveyid], array_keys(evasys_soap_service_mock::get_surveys()));
        $this->assertEquals([(int) $after->courseidinternal], array_keys($courses));
        // The teacher change arrived in EvaSys: one main and one secondary instructor.
        $this->assertCount(1, $courses[(int) $after->courseidinternal]['m_aoSecondaryInstructors']);
    }

    /**
     * The survey of a running evaluation does not exist in EvaSys anymore.
     * There is nothing to close and no report to send, the task creates a new course and survey.
     *
     * @covers \bookingextension_evasys\task\evasys_send_to_api::execute
     * @covers \bookingextension_evasys\local\evasys_handler::update_survey
     * @return void
     */
    public function test_missing_survey_of_started_option_is_replaced(): void {
        [$option, $original, $teacher, $teacher2, $categoryid] = $this->create_option_with_survey();
        evasys_soap_service_mock::remove_survey((int) $original->surveyid);

        $task = $this->build_task(
            $option,
            $original,
            [$teacher->id],
            [$teacher->id, $teacher2->id],
            time() - HOURSECS,
            $categoryid
        );
        ob_start();
        $task->execute();
        $output = ob_get_clean();

        $this->assertStringContainsString('does not exist in EvaSys anymore', $output);
        $this->assertStringContainsString('Task done successfully', $output);
        $calls = evasys_soap_service_mock::get_calls();
        $this->assertNotContains('SaveTasks', $calls);
        $this->assertNotContains('ExecuteTask', $calls);
        $this->assertNotContains('DeleteSurvey', $calls);
        $this->assert_survey_and_course_replaced($original);
    }

    /**
     * The survey of an evaluation which has not started yet does not exist in EvaSys anymore.
     * The deletion finds no survey, the task creates a new course and survey.
     *
     * @covers \bookingextension_evasys\task\evasys_send_to_api::execute
     * @covers \bookingextension_evasys\local\evasys_handler::update_survey
     * @return void
     */
    public function test_missing_survey_of_future_option_is_replaced(): void {
        [$option, $original, $teacher, $teacher2, $categoryid] = $this->create_option_with_survey();
        evasys_soap_service_mock::remove_survey((int) $original->surveyid);

        $task = $this->build_task(
            $option,
            $original,
            [$teacher->id],
            [$teacher->id, $teacher2->id],
            time() + DAYSECS,
            $categoryid
        );
        ob_start();
        $task->execute();
        $output = ob_get_clean();

        $this->assertStringContainsString('does not exist in EvaSys anymore', $output);
        $this->assertStringContainsString('Task done successfully', $output);
        $calls = evasys_soap_service_mock::get_calls();
        $this->assertNotContains('CloseSurvey', array_slice($calls, 0, array_search('DeleteSurvey', $calls)));
        $this->assert_survey_and_course_replaced($original);
    }

    /**
     * The deletion of the course fails after the survey was deleted. The task fails and our record
     * does not point to the deleted survey anymore. The next run continues with the course.
     *
     * @covers \bookingextension_evasys\task\evasys_send_to_api::execute
     * @covers \bookingextension_evasys\local\evasys_handler::update_survey
     * @return void
     */
    public function test_retry_after_failed_course_deletion_continues(): void {
        global $DB;
        [$option, $original, $teacher, $teacher2, $categoryid] = $this->create_option_with_survey();
        evasys_soap_service_mock::set_fail_delete_course(true);

        $task = $this->build_task(
            $option,
            $original,
            [$teacher->id],
            [$teacher->id, $teacher2->id],
            time() + DAYSECS,
            $categoryid
        );
        ob_start();
        try {
            $task->execute();
            $this->fail('The task has to fail if the course could not be deleted.');
        } catch (\moodle_exception $e) {
            $this->assertStringContainsString('could not be deleted', $e->getMessage());
        } finally {
            ob_end_clean();
        }

        // The survey is gone in EvaSys and in our record, the course is still there.
        $between = $DB->get_record('bookingextension_evasys', ['id' => $original->id], '*', MUST_EXIST);
        $this->assertEmpty($between->surveyid);
        $this->assertEquals($original->courseidinternal, $between->courseidinternal);
        $this->assertEmpty(evasys_soap_service_mock::get_surveys());

        // The retry runs with the same task data.
        evasys_soap_service_mock::set_fail_delete_course(false);
        evasys_soap_service_mock::reset_calls();
        ob_start();
        $task->execute();
        $output = ob_get_clean();

        $this->assertStringContainsString('Task done successfully', $output);
        $calls = evasys_soap_service_mock::get_calls();
        $this->assertNotContains('DeleteSurvey', $calls);
        $this->assertContains('DeleteCourse', $calls);
        $this->assert_survey_and_course_replaced($original);
    }

    /**
     * The survey is running and exists, but EvaSys creates no task to send the report.
     * The results would be lost with the survey, so the task fails and deletes nothing.
     *
     * @covers \bookingextension_evasys\task\evasys_send_to_api::execute
     * @covers \bookingextension_evasys\local\evasys_handler::update_survey
     * @return void
     */
    public function test_missing_report_task_keeps_survey(): void {
        global $DB;
        [$option, $original, $teacher, $teacher2, $categoryid] = $this->create_option_with_survey();
        evasys_soap_service_mock::set_fail_save_tasks(true);

        $task = $this->build_task(
            $option,
            $original,
            [$teacher->id],
            [$teacher->id, $teacher2->id],
            time() - HOURSECS,
            $categoryid
        );
        ob_start();
        try {
            $task->execute();
            $this->fail('The task has to fail if no report task was created.');
        } catch (\moodle_exception $e) {
            $this->assertStringContainsString('no task to send the report was created', $e->getMessage());
        } finally {
            ob_end_clean();
        }

        $calls = evasys_soap_service_mock::get_calls();
        $this->assertNotContains('ExecuteTask', $calls);
        $this->assertNotContains('DeleteSurvey', $calls);
        $this->assertNotContains('DeleteCourse', $calls);
        $this->assertEquals([(int) $original->surveyid], array_keys(evasys_soap_service_mock::get_surveys()));
        $this->assertEquals([(int) $original->courseidinternal], array_keys(evasys_soap_service_mock::get_courses()));
        $after = $DB->get_record('bookingextension_evasys', ['id' => $original->id], '*', MUST_EXIST);
        $this->assertEquals($original->surveyid, $after->surveyid);
        $this->assertEquals($original->courseidinternal, $after->courseidinternal);
    }
}
