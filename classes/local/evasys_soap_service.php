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
 * Evasys SOAP Service Class.
 *
 * @package bookingextension_evasys
 * @author David Ala
 * @copyright 2025 Wunderbyte GmbH
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace bookingextension_evasys\local;

use SoapClient;
use SoapFault;
use SoapHeader;
use mod_booking\event\booking_debug;
use context_system;

/**
 * Serviceclass to handle SOAP calls.
 */
class evasys_soap_service extends SoapClient {
    /**
     * Error code of EvaSys for a survey id it does not know.
     *
     * @var string
     */
    public const ERROR_SURVEY_NOT_FOUND = 'ERR_201';

    /**
     * The fault of the last survey call, null if it did not fail.
     *
     * @var SoapFault|null
     */
    private ?SoapFault $lastfault = null;

    /**
     * Why the client could not be created, e.g. the WSDL could not be loaded. Null if it was created.
     *
     * @var string|null
     */
    private ?string $connectionerror = null;

    /**
     * Message of the last failed call that is not traced otherwise, e.g. GetSubunits.
     *
     * @var string|null
     */
    private ?string $lasterror = null;

    /**
     * URL of the Endpoint.
     *
     * @var string
     */
    private string $endpoint;
    /**
     * Username for Connection
     *
     * @var string
     */
    private string $username;
    /**
     * Password for Connection
     *
     * @var string
     */
    private string $password;

    /**
     * Wsdl Adress.
     *
     * @var string
     */
    private string $wsdl;

    /**
     * Constructor with parent constructor in it. Soapheader is used for authentication.
     *
     * @param string|null $endpoint
     * @param string|null $username
     * @param string|null $password
     * @param string|null $wsdl
     *
     */
    public function __construct(
        ?string $endpoint = null,
        ?string $username = null,
        ?string $password = null,
        ?string $wsdl = null
    ) {
        $this->endpoint = $endpoint ?? get_config('bookingextension_evasys', 'evasysbaseurl');
        $this->username = $username ?? get_config('bookingextension_evasys', 'evasysuser');
        $this->password = $password ?? get_config('bookingextension_evasys', 'evasyspassword');
        $this->wsdl = $wsdl ?? get_config('bookingextension_evasys', 'evasyswsdl');

        $options = [
            'trace'      => true,
            'exceptions' => true,
            'location'   => $this->endpoint,
        ];
        try {
            parent::__construct($this->wsdl, $options);
            $this->set_soap_header();
        } catch (SoapFault $e) {
            $this->connectionerror = $this->format_fault($e);
            debugging('EvaSys SOAP connection failed: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }

    /**
     * Gives the reason the connection failed.
     *
     * A failed client creation wins over the call error, because every call fails after it
     * with a message that hides the cause ("Error finding "uri" property").
     *
     * @return string|null
     */
    public function get_last_error(): ?string {
        return $this->connectionerror ?? $this->lasterror;
    }

    /**
     * Joins the fault message with the explanation EvaSys sends in the fault details.
     *
     * EvaSys sends only a code as message, e.g. "ERR_103", and the text in sDetails.
     *
     * @param SoapFault $fault
     * @return string
     */
    private function format_fault(SoapFault $fault): string {
        $message = $fault->getMessage();
        $details = trim((string) ($fault->detail->tSoapfault->sDetails ?? ''));
        if ($details !== '') {
            $message .= ': ' . $details;
        }
        return $message;
    }

    /**
     * Writes SOAP faults to task output.
     *
     * @param string $operation
     * @param SoapFault $exception
     *
     * @return void
     */
    private function trace_soap_fault(string $operation, SoapFault $exception): void {
        $this->lastfault = $exception;
        mtrace('EvaSys SOAP fault in ' . $operation . ': ' . json_encode($exception));
    }

    /**
     * Tells if the last survey call failed because EvaSys does not know the survey.
     *
     * Refers to the last call of close_survey, delete_survey, send_report or execute_task.
     *
     * @return bool
     */
    public function is_survey_not_found(): bool {
        if (empty($this->lastfault)) {
            return false;
        }
        $messages = [
            (string) ($this->lastfault->faultstring ?? ''),
            (string) ($this->lastfault->detail->tSoapfault->sErrorMessage ?? ''),
        ];
        return in_array(self::ERROR_SURVEY_NOT_FOUND, $messages, true);
    }

    /**
     * Fetches subunits from EvaSys.
     *
     * @return object|null
     *
     */
    public function fetch_subunits() {
        try {
            $response = $this->__soapCall('GetSubunits', []);
            return $response;
        } catch (SoapFault $e) {
            $this->lasterror = $this->format_fault($e);
            return null;
        }
    }
    /**
     * Fetches periods from EvaSys.
     *
     * @return object|null
     *
     */
    public function fetch_periods() {
        try {
            $response = $this->__soapCall('GetAllPeriods', []);
            return $response;
        } catch (SoapFault $e) {
            if (get_config('booking', 'bookingdebugmode')) {
                // If debug mode is enabled, we create a debug message.
                $event = booking_debug::create([
                    'objectid' => $optionid ?? 0,
                    'context' => context_system::instance(),
                    'relateduserid' => $USER->id ?? 0,
                    'other' => [
                        'error' => $e,
                    ],
                ]);
                $event->trigger();
            }
            return null;
        }
    }

    /**
     * Get a Period by ID from Evasys.
     *
     * @param array $args
     *
     * @return object|null
     *
     */
    public function get_period(array $args) {
        try {
            $response = $this->__soapCall('GetPeriod', $args);
            return $response;
        } catch (SoapFault $e) {
            return null;
        }
    }

    /**
     * Fetches Forms from EvaSys.
     *
     * @param array $args
     *
     * @return object|null
     *
     */
    public function fetch_forms(array $args) {
        try {
            $response = $this->__soapCall('GetAllForms', $args);
            return $response;
        } catch (SoapFault $e) {
            return null;
        }
    }

    /**
     * Gets a Form by ID from EvaSys.
     *
     * @param array $args
     *
     * @return object|null
     *
     */
    public function get_form(array $args) {
        try {
            $response = $this->__soapCall('GetForm', $args);
            return $response;
        } catch (SoapFault $e) {
            if (get_config('booking', 'bookingdebugmode')) {
                // If debug mode is enabled, we create a debug message.
                $event = booking_debug::create([
                    'objectid' => $optionid ?? 0,
                    'context' => context_system::instance(),
                    'relateduserid' => $USER->id ?? 0,
                    'other' => [
                        'error' => $e,
                    ],
                ]);
                $event->trigger();
            }
            return null;
        }
    }

    /**
     *
     *
     * @param object $args
     *
     * @return object|null
     *
     */
    public function insert_user(object $args) {
        try {
            $response = $this->__soapCall('InsertUser', ['user' => $args]);
            return $response;
        } catch (SoapFault $e) {
            $this->trace_soap_fault(__FUNCTION__, $e);
            return null;
        }
    }

    /**
     * Insert Course to EvaSys.
     *
     * @param array $args
     *
     * @return object|null
     *
     */
    public function insert_course(array $args) {
        try {
            $response = $this->__soapCall('InsertCourse', ['course' => $args]);
            return $response;
        } catch (SoapFault $e) {
            $this->trace_soap_fault(__FUNCTION__, $e);
            return null;
        }
    }

    /**
     * Updates the Course to EvaSys.
     *
     * @param array $args
     *
     * @return object|null
     *
     */
    public function update_course(array $args) {
        try {
            $response = $this->__soapCall('UpdateCourse', ['course' => $args]);
            return $response;
        } catch (SoapFault $e) {
            $this->trace_soap_fault(__FUNCTION__, $e);
            return null;
        }
    }

    /**
     * Deletes Course in EvaSys.
     *
     * @param array $args
     *
     * @return boolean
     *
     */
    public function delete_course(array $args) {
        try {
            $response = $this->__soapCall('DeleteCourse', $args);
            return $response;
        } catch (SoapFault $e) {
            $this->trace_soap_fault(__FUNCTION__, $e);
            return false;
        }
    }

    /**
     * Insert Survey to EvaSys.
     *
     * @param array $args
     *
     * @return object|null
     *
     */
    public function insert_survey(array $args) {
        try {
            $response = $this->__soapCall('InsertCentralSurvey', $args);
            return $response;
        } catch (SoapFault $e) {
            $this->trace_soap_fault(__FUNCTION__, $e);
            return null;
        }
    }

    /**
     * Delete the survey in EvaSys.
     *
     * @param array $args
     *
     * @return boolean
     *
     */
    public function delete_survey(array $args) {
        $this->lastfault = null;
        try {
            $response = $this->__soapCall('DeleteSurvey', $args);
            return $response;
        } catch (SoapFault $e) {
            $this->trace_soap_fault(__FUNCTION__, $e);
            return false;
        }
    }

    /**
     * Opens Survey for Datacollection.
     *
     * @param array $args
     *
     * @return boolean
     *
     */
    public function open_survey(array $args) {
        try {
            $response = $this->__soapCall('OpenSurvey', $args);
            return $response;
        } catch (SoapFault $e) {
            $this->trace_soap_fault(__FUNCTION__, $e);
            return false;
        }
    }
    /**
     * Closes the Datacollection for the survey.
     *
     * @param array $args
     *
     * @return boolean
     *
     */
    public function close_survey(array $args) {
        $this->lastfault = null;
        try {
            $response = $this->__soapCall('CloseSurvey', $args);
            return $response;
        } catch (SoapFault $e) {
            $this->trace_soap_fault(__FUNCTION__, $e);
            return false;
        }
    }

    /**
     * This call is used to work around the soap API and get the surveyurl.
     *
     * @param array $args
     *
     * @return object|null
     *
     */
    public function get_surveyurl(array $args) {
        try {
            $response = $this->__soapCall('GetPswdsBySurvey', $args);
            return $response;
        } catch (SoapFault $e) {
            $this->trace_soap_fault(__FUNCTION__, $e);
            return null;
        }
    }

    /**
     * Sends a report to instructors.
     *
     * @param array $args
     *
     * @return object|null
     *
     */
    public function send_report(array $args) {
        $this->lastfault = null;
        try {
            $response = $this->__soapCall('SaveTasks', $args);
            return $response;
        } catch (SoapFault $e) {
            $this->trace_soap_fault(__FUNCTION__, $e);
            return null;
        }
    }

    /**
     * Lists Evasys Tasks.
     *
     * @param array $args
     *
     * @return object|null
     *
     */
    public function list_tasks(array $args) {
        try {
            $response = $this->__soapCall('ListTasks', $args);
            return $response;
        } catch (SoapFault $e) {
            $this->trace_soap_fault(__FUNCTION__, $e);
            return null;
        }
    }

    /**
     * Executes Task.
     *
     * @param int $taskid
     *
     * @return object|null
     *
     */
    public function execute_task(int $taskid) {
        $this->lastfault = null;
        try {
            $response = $this->__soapCall('ExecuteTask', ['TaskId' => $taskid]);
            return $response;
        } catch (SoapFault $e) {
            $this->trace_soap_fault(__FUNCTION__, $e);
            return null;
        }
    }
    /**
     * Sets Soapheader for authentication.
     *
     * @return void
     *
     */
    private function set_soap_header() {
        $ns = 'soapserver-v101.wsdl';
        $headerbody = [
            'Ticket'   => '',
            'Login'    => $this->username,
            'Password' => $this->password,
        ];
        $header = new SoapHeader($ns, 'Header', $headerbody);
        $this->__setSoapHeaders($header);
    }
}
