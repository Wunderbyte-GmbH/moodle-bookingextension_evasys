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
 * This file contains language strings for the subplugin.
 *
 * @package     bookingextension_evasys
 * @copyright   2025 Wunderbyte GmbH
 * @author      Bernhard Fischer-Sengseis
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

$string['cachedef_evasysforms'] = 'Formulare von EvaSys';
$string['closesurvey'] = 'bookingextension_evays: close survey for data collection (adhoc task)';
$string['conditionselectorganizersinbo_desc'] = 'Wählen Sie zusätzliche Berichtsempfänger:innen aus einer Buchungsoption aus.';
$string['confirmdelete'] = 'Löschen bestätigen';
$string['datepast'] = 'Der Startzeitpunkt der Evaluation darf nicht in der Vergangenheit liegen.';
$string['delete'] = 'Wollen Sie alle Daten für die Evaluation in EvaSys löschen?';
$string['evaluationactive'] = 'Evaluierung kann nicht gelöscht werden, da sie bereits läuft ist';
$string['evaluationdurationafterend'] = 'Ende des Evaluierungszeitraums (Stunden nach Veranstaltungsende)';
$string['evaluationdurationbeforestart'] = 'Beginn des Evaluierungszeitraums (Stunden vor Veranstaltungsende)';
$string['evasys'] = 'EvaSys';
$string['evasysbaseurl'] = 'Basis-URL für EvaSys-Verbindung';
$string['evasysbaseurl_desc'] = 'Die URL wird für die Verbindung zu EvaSys verwendet.';
$string['evasyscategoryfieldoption'] = 'Customfield für die EvaSys-Kurs-ID';
$string['evasyscategoryfieldoption_desc'] = 'Wählen Sie ein Customfield aus, in dem für jede Buchungsoption die EvaSys-ID gespeichert wird.';
$string['evasyscategoryfielduser'] = 'Nutzerprofilfeld für die EvaSys-ID';
$string['evasyscategoryfielduser_desc'] = 'Wählen Sie ein Nutzerprofilfeld aus, in dem für jede:n Nutzer:in die EvaSys-ID gespeichert wird.';
$string['evasysconnectiondetails'] = '<div class="alert alert-warning" role="alert"><strong>Fehlerdetails</strong><br>EvaSys-Fehler: {$a->error}<br>WSDL: {$a->wsdl}<br>Endpoint: {$a->endpoint}<br>WSDL-Downloadtest: {$a->wsdlcheck}</div>';
$string['evasyscustomfield1'] = 'EvaSys Kurs benutzerdefiniertes Feld Slot 1';
$string['evasyscustomfield1_desc'] = 'Benutzerdefiniertes Buchungsoptionsfeld auswählen als EvaSys Kurs benutzerdefiniertes Feld';
$string['evasyscustomfield2'] = 'EvaSys Kurs benutzerdefiniertes Feld Slot 2';
$string['evasyscustomfield2_desc'] = 'Benutzerdefiniertes Buchungsoptionsfeld auswählen als EvaSys Kurs benutzerdefiniertes Feld';
$string['evasyscustomfield3'] = 'EvaSys Kurs benutzerdefiniertes Feld Slot 3';
$string['evasyscustomfield3_desc'] = 'Benutzerdefiniertes Buchungsoptionsfeld auswählen als EvaSys Kurs benutzerdefiniertes Feld';
$string['evasyscustomfield4'] = 'EvaSys Kurs benutzerdefiniertes Feld Slot 4';
$string['evasyscustomfield4_desc'] = 'Benutzerdefiniertes Buchungsoptionsfeld auswählen als EvaSys Kurs benutzerdefiniertes Feld';
$string['evasyscustomfield5'] = 'EvaSys Kurs benutzerdefiniertes Feld Slot 5';
$string['evasyscustomfield5_desc'] = 'Daten der zusätzliche Trainer:innen auswählen als EvaSys Kurs benutzerdefiniertes Feld';
$string['evasysdescription'] = 'Evaluierungen werden erst angelegt, wenn Daten hinzugefügt wurden, Trainer*innen festgelegt wurden und alle Felder nach Auswahl des Fragebogens befüllt wurden';
$string['evasysevaluationendtime'] = 'Ende des Evaluierungszeitraums';
$string['evasysevaluationstarttime'] = 'Beginn des Evaluierungszeitraums';
$string['evasysheader'] = 'Evaluierung';
$string['evasyslinkforqr'] = 'Link zum QR-Code der EvaSys Umfrage';
$string['evasysnoerrormessage'] = 'Keine Fehlermeldung erhalten';
$string['evasysnotreachable'] = 'Der EvaSys-Server ist nicht erreichbar.';
$string['evasyspassword'] = 'Passwort';
$string['evasyspassword_desc'] = 'Passwort für die EvaSys-Verbindung';
$string['evasysperiods'] = 'Semester';
$string['evasysperiods_desc'] = 'Wählen Sie Semester für EvaSys aus.';
$string['evasysqrcode'] = 'Wir freuen uns über Ihr Feedback!';
$string['evasysqrcode_col'] = 'QR-Code Download evasys Evaluierung';
$string['evasyssettings'] = 'EvaSys <span class="badge bg-success text-light"><i class="fa fa-cogs" aria-hidden="true"></i> PRO</span>';
$string['evasyssettings_desc'] = 'Einstellungen für EvaSys';
$string['evasyssettingswarning'] = '<div class="alert alert-danger" role="alert">Verbindung zu EvaSys konnte nicht hergestellt werden. Die Fehlerdetails unten zeigen die Ursache, z. B. einen nicht erreichbaren Server, ein ungültiges Zertifikat oder falsche Zugangsdaten.</div>';
$string['evasyssubunits'] = 'Untereinheiten';
$string['evasyssubunits_desc'] = 'Wählen Sie die Untereinheiten für die Evaluation aus.';
$string['evasyssurveycreated'] = 'EvaSys Umfrage erstellt';
$string['evasyssurveycreated_desc'] = 'Eine Umfrage für die Buchungsoption mit der ID: {$a->optionid} wurde erstellt';
$string['evasyssurveylink'] = 'Link zur Umfrage';
$string['evasyssurveyurl'] = 'Link zur EvaSys Umfrage';
$string['evasysuser'] = 'Benutzername';
$string['evasysuser_desc'] = 'Benutzername für die EvaSys-Verbindung';
$string['evasyswarning'] = '<div class="alert alert-danger" role="alert">Notiz für Admins: Alle Anforderungen für eine Umfrage sind erfüllt, es wurde aber keine in evasys angelegt. Bitte an Wunderbyte wenden.</div>';
$string['evasyswsdl'] = 'WSDL-URL für EvaSys-Verbindung';
$string['evasyswsdl_desc'] = 'URL der EvaSys-SOAP-WSDL, z. B. https://example.org/evasys/services/soapserver-v101.wsdl';
$string['fieldsvalidation'] = 'Nicht alle Pflichtfelder wurden ausgewählt.';
$string['includeqrinoptionview'] = 'QR-Code der Evaluation in Buchungsbeschreibung anzeigen';
$string['includeqrinoptionview_desc'] = 'Zeigt den QR-Code zur EvaSys-Evaluation in der Buchungsbeschreibung an. „Admins, Trainer:innen und gebuchte Benutzer:innen können den Code sehen.“';
$string['nothingtoselect'] = 'Keine Auswahl möglich';
$string['notifyparticipants'] = 'Soll zum Veranstaltungsende eine optionale Benachrichtigung mit Aufruf zur Evaluierung an alle Teilnehmer*innen verschickt werden? Wenn ja, bitte Checkbox ankreuzen';
$string['opensurvey'] = 'bookingextension_evays: open survey for data collection (adhoc task)';
$string['otherreportrecipients'] = 'Weitere Berichtsempfänger*innen';
$string['pluginname'] = 'Booking-Erweiterung: EvaSys';
$string['questionaire'] = 'Auswahl des Fragebogens';
$string['questionaire_help'] = 'Mehr Infos zu den Formularen finden Sie <a href="https://qs.univie.ac.at/urise" target="_blank">hier</a>.';
$string['rolereportrecipients'] = 'Rolleneinschränkung für weitere Berichtsempfänger:innen';
$string['rolereportrecipients_desc'] = 'Definieren Sie die Rolleneinschränkung für weitere Berichtsempfänger:innen.';
$string['rulechoosemode'] = 'Aktivierungszeitpunkt: ';
$string['ruleevasysevaluationtime'] = 'EvaSys Regel für Teilnehmer:innen';
$string['ruleevasysevaluationtime_desc'] = 'Wählen Sie, ob die Regel bei der Startzeit oder der Endzeit der Evaluation ausgelöst werden soll.';
$string['selectorganizersinbo'] = 'Wähle EvaSys weitere Berichtsempfänger:innen';
$string['selflearningcourse'] = 'Es kann keine Evaluierung durchgeführt werden, wenn es sich um einen Selbstlernkurs handelt.';
$string['sendreportforpastsurveys'] = 'Berichte für alle vergangenen Umfragen senden';
$string['sendreportforpastsurveys_desc'] = 'Versendet Berichte manuell für alle EvaSys-Einträge mit vorhandener Umfrage-ID und einem Endzeitpunkt in der Vergangenheit.';
$string['sendreportforpastsurveys_result'] = '{$a->total} vergangene Umfragen verarbeitet. Berichte gesendet: {$a->sent}. Fehlgeschlagen: {$a->failed}.';
$string['sendtoapi'] = 'bookingextension_evays: send to api (adhoc task)';
$string['setcourseendtime'] = 'Bei Auswahl dieses Zeitmodus muss ein Kursende festgelegt werden, das in der Zukunft liegt.';
$string['timemode'] = 'Auswahl des Evaluierungszeitraums';
$string['timemodeduration'] = 'Evaluierungszeitraum anhand der Kursendzeit definieren';
$string['timemodestart'] = 'Evaluierungszeitraum mit Start- und Enddatum definieren';
$string['useevasys'] = 'EvaSys Evaluation verwenden';
$string['useevasys_desc'] = 'EvaSys Evaluation kann verwendet werden. ';
