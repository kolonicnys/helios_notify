<?php
namespace local_helios_notify;
defined('MOODLE_INTERNAL') || die();

class observer {

    // Dokončení kurzu
    public static function course_completed(\core\event\course_completed $event) {

        $userid   = (int)$event->relateduserid;
        $courseid = (int)$event->courseid;

        error_log("HELIOS_NOTIFY: course_completed triggered (userid={$userid}, courseid={$courseid})");

        if (!$userid || !$courseid) {
            error_log("HELIOS_NOTIFY: missing userid or courseid -> abort");
            return true;
        }

        self::send_once_for_user_course($userid, $courseid);

        return true;
    }
    

    
    // Odeslání informace od ukončení kurzu a spuštění funkce v Helios ERP
    private static function send_once_for_user_course(int $userid, int $courseid): void {

        $prefkey = 'local_helios_notify_sent_'.$courseid;

        error_log("HELIOS_NOTIFY: checking idempotence key {$prefkey} for userid={$userid}");

        if (get_user_preferences($prefkey, 0, $userid)) {
            error_log("HELIOS_NOTIFY: already sent -> skipping (userid={$userid}, courseid={$courseid})");
            return;
        }

        $ok = self::send_to_helios_by_user_course($userid, $courseid);

        if ($ok) {
            error_log("HELIOS_NOTIFY: SOAP sent successfully -> storing user_preference");
            set_user_preference($prefkey, 1, $userid);
        } else {
            error_log("HELIOS_NOTIFY: SOAP FAILED -> NOT storing user_preference");
        }
    }


    // Data pro servicegate Helios
    private static function send_to_helios_by_user_course(int $userid, int $courseid): bool {
        global $DB;

        // 1) os_cis
        $os_cis = $DB->get_field('user_info_data', 'data',
            ['userid'=>$userid, 'fieldid'=>2], IGNORE_MISSING);

        if (empty($os_cis)) {
            error_log("HELIOS_NOTIFY: ERROR -> os_cis EMPTY, cannot send");
            return false;
        }

        // 2) kurz
        $course = $DB->get_record('course', ['id'=>$courseid], '*', IGNORE_MISSING);
        if (!$course) {
            error_log("HELIOS_NOTIFY: ERROR -> course not found (id={$courseid})");
            return false;
        }

        $skol_ref = (string)$course->shortname;
        error_log("HELIOS_NOTIFY: os_cis={$os_cis}, skol_ref={$skol_ref}");

        // 3) konfigurace
        $endpoint   = (string)get_config('local_helios_notify','endpoint');
        $profile    = (string)get_config('local_helios_notify','profile');
        $username   = (string)get_config('local_helios_notify','username');
        $password   = (string)get_config('local_helios_notify','password');
        $functionid = (string)get_config('local_helios_notify','functionid');

        if (!$endpoint || !$username || !$password || !$functionid) {
            error_log("HELIOS_NOTIFY: ERROR -> missing configuration for SOAP");
            return false;
        }

        // 4) LOGON
        error_log("HELIOS_NOTIFY: sending LOGON SOAP…");

        $logon_xml = <<<XML
<web:LogOn xmlns:web="http://lcs.cz/webservices/">
    <web:profile>{$profile}</web:profile>
    <web:username>{$username}</web:username>
    <web:password>{$password}</web:password>
    <web:language>CZ</web:language>
    <web:options></web:options>
</web:LogOn>
XML;

        $logon_response = self::send_soap(
            $endpoint,
            $logon_xml,
            "http://lcs.cz/webservices/LogOn"
        );

        $token = self::extract_token($logon_response);
        if (empty($token)) {
            error_log("HELIOS_NOTIFY: ERROR -> token NOT extracted");
            return false;
        }

        error_log("HELIOS_NOTIFY: LOGON OK, token={$token}");

        // 5) RUN
        $run_xml =
            '<RUN FUNCTIONID="'.$functionid.'" auditlogDetail="warning">'.
            '<params><rows><row>'.
            '<os_cis>'.$os_cis.'</os_cis>'.
            '<skol_ref>'.$skol_ref.'</skol_ref>'.
            '<cert_kod>'.'moodle '.$userid.' '.$courseid.'</cert_kod>'.
            '</row></rows></params>'.
            '</RUN>';

        error_log("HELIOS_NOTIFY: sending PROCESS SOAP…");

        $process_xml = <<<XML
<web:ProcessXml xmlns:web="http://lcs.cz/webservices/">
    <web:sessionToken>{$token}</web:sessionToken>
    <web:inputXml><![CDATA[$run_xml]]></web:inputXml>
</web:ProcessXml>
XML;

        self::send_soap(
            $endpoint,
            $process_xml,
            "http://lcs.cz/webservices/ProcessXml"
        );

        // 6) LOGOFF
        error_log("HELIOS_NOTIFY: sending LOGOFF SOAP…");

        $logoff_xml = <<<XML
<web:LogOff xmlns:web="http://lcs.cz/webservices/">
    <web:sessionToken>{$token}</web:sessionToken>
</web:LogOff>
XML;

        self::send_soap(
            $endpoint,
            $logoff_xml,
            "http://lcs.cz/webservices/LogOff"
        );

        error_log("HELIOS_NOTIFY: SOAP sequence COMPLETED");

        return true;
    }


    // Odeslání SOAP do servicegate helios
    private static function send_soap(string $url, string $body_xml, string $action): string {

        $envelope = <<<XML
<soapenv:Envelope xmlns:soapenv="http://schemas.xmlsoap.org/soap/envelope/">
  <soapenv:Header/>
  <soapenv:Body>
    {$body_xml}
  </soapenv:Body>
</soapenv:Envelope>
XML;

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $envelope);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            "Content-Type: text/xml; charset=UTF-8",
            "Accept: text/xml",
            "SOAPAction: \"{$action}\"",
            "Connection: Keep-Alive"
        ]);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);

        $res = curl_exec($ch);

        if ($res === false) {
            error_log("HELIOS_NOTIFY: SOAP CURL ERROR=".curl_error($ch));
        }

        curl_close($ch);
        return (string)$res;
    }


    private static function extract_token(string $xml): ?string {

        if (preg_match('/<LogOnResult[^>]*>(\d+,\d+)<\/LogOnResult>/', $xml, $m)) {
            return $m[1];
        }

        error_log("HELIOS_NOTIFY: ERROR token not found in logon XML");
        return null;
    }
}
