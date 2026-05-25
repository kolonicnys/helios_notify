<?php
namespace local_helios_notify\task;
defined('MOODLE_INTERNAL') || die();

class notify_helios_task extends \core\task\adhoc_task {

    public function execute(): void {
        $data     = $this->get_custom_data();
        $userid   = (int)$data->userid;
        $courseid = (int)$data->courseid;

        $prefkey = 'local_helios_notify_sent_' . $userid . '_' . $courseid;

        if (get_user_preferences($prefkey, 0, $userid)) {
            mtrace("HELIOS_NOTIFY: already sent (userid={$userid}, courseid={$courseid}) -> skip");
            return;
        }

        $ok = $this->send_to_helios($userid, $courseid);

        if ($ok) {
            set_user_preference($prefkey, 1, $userid);
            mtrace("HELIOS_NOTIFY: completed (userid={$userid}, courseid={$courseid})");
        } else {
            // Výjimka způsobí, že Moodle označí task jako selhání a automaticky ho zopakuje
            throw new \moodle_exception('helios_soap_failed', 'local_helios_notify',
                '', "userid={$userid}, courseid={$courseid}");
        }
    }

    private function send_to_helios(int $userid, int $courseid): bool {
        global $DB;

        $os_cis = $DB->get_field('user_info_data', 'data',
            ['userid' => $userid, 'fieldid' => 2], IGNORE_MISSING);

        if (empty($os_cis)) {
            mtrace("HELIOS_NOTIFY: ERROR -> os_cis empty");
            return false;
        }

        $course = $DB->get_record('course', ['id' => $courseid], '*', IGNORE_MISSING);
        if (!$course) {
            mtrace("HELIOS_NOTIFY: ERROR -> course not found (id={$courseid})");
            return false;
        }

        $skol_ref   = (string)$course->shortname;
        $endpoint   = (string)get_config('local_helios_notify', 'endpoint');
        $profile    = (string)get_config('local_helios_notify', 'profile');
        $username   = (string)get_config('local_helios_notify', 'username');
        $password   = (string)get_config('local_helios_notify', 'password');
        $functionid = (string)get_config('local_helios_notify', 'functionid');

        if (!$endpoint || !$username || !$password || !$functionid) {
            mtrace("HELIOS_NOTIFY: ERROR -> missing SOAP configuration");
            return false;
        }

        // LogOn
        $logon_xml = <<<XML
<web:LogOn xmlns:web="http://lcs.cz/webservices/">
    <web:profile>{$profile}</web:profile>
    <web:username>{$username}</web:username>
    <web:password>{$password}</web:password>
    <web:language>CZ</web:language>
    <web:options></web:options>
</web:LogOn>
XML;

        $logon_response = $this->send_soap($endpoint, $logon_xml, 'http://lcs.cz/webservices/LogOn');
        $token = $this->extract_token($logon_response);

        if (empty($token)) {
            mtrace("HELIOS_NOTIFY: ERROR -> token not extracted");
            return false;
        }

        // ProcessXml
        $run_xml =
            '<RUN FUNCTIONID="' . htmlspecialchars($functionid, ENT_XML1, 'UTF-8') . '" auditlogDetail="warning">' .
            '<params><rows><row>' .
            '<os_cis>'  . htmlspecialchars($os_cis,    ENT_XML1, 'UTF-8') . '</os_cis>' .
            '<skol_ref>' . htmlspecialchars($skol_ref,  ENT_XML1, 'UTF-8') . '</skol_ref>' .
            '<cert_kod>moodle ' . $userid . ' ' . $courseid . '</cert_kod>' .
            '</row></rows></params></RUN>';

        $process_xml = <<<XML
<web:ProcessXml xmlns:web="http://lcs.cz/webservices/">
    <web:sessionToken>{$token}</web:sessionToken>
    <web:inputXml><![CDATA[$run_xml]]></web:inputXml>
</web:ProcessXml>
XML;

        $process_response = $this->send_soap($endpoint, $process_xml, 'http://lcs.cz/webservices/ProcessXml');

        // LogOff – vždy, i při chybě ProcessXml
        $logoff_xml = <<<XML
<web:LogOff xmlns:web="http://lcs.cz/webservices/">
    <web:sessionToken>{$token}</web:sessionToken>
</web:LogOff>
XML;

        $this->send_soap($endpoint, $logoff_xml, 'http://lcs.cz/webservices/LogOff');

        if (!$this->is_process_ok($process_response)) {
            mtrace("HELIOS_NOTIFY: ProcessXml FAILED, response=" . $process_response);
            return false;
        }

        return true;
    }

    private function is_process_ok(string $response): bool {
        if (empty($response)) {
            return false;
        }

        if (stripos($response, '<soap:Fault>') !== false || stripos($response, '<faultcode>') !== false) {
            return false;
        }

        // Obsah ProcessXmlResult může být HTML-enkódovaný nebo CDATA
        if (!preg_match('/<ProcessXmlResult[^>]*>(.*?)<\/ProcessXmlResult>/s', $response, $m)) {
            mtrace("HELIOS_NOTIFY: cannot parse ProcessXmlResult");
            return false;
        }

        $inner = html_entity_decode($m[1], ENT_XML1 | ENT_HTML5, 'UTF-8');

        // HELIOS vrací <RUNRESULT STATE="SUCCESS" ...>
        if (preg_match('/<RUNRESULT\b[^>]*\bSTATE="([^"]+)"/i', $inner, $state)) {
            return strtoupper($state[1]) === 'SUCCESS';
        }

        mtrace("HELIOS_NOTIFY: RUNRESULT STATE not found in ProcessXml response");
        return false;
    }

    private function send_soap(string $url, string $body_xml, string $action): string {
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
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);

        $res = curl_exec($ch);

        if ($res === false) {
            mtrace("HELIOS_NOTIFY: SOAP CURL ERROR=" . curl_error($ch));
        }

        curl_close($ch);
        return (string)$res;
    }

    private function extract_token(string $xml): ?string {
        if (preg_match('/<LogOnResult[^>]*>(\d+,\d+)<\/LogOnResult>/', $xml, $m)) {
            return $m[1];
        }
        mtrace("HELIOS_NOTIFY: token not found in logon response");
        return null;
    }
}
