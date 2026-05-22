<?php
require('../../config.php');
require_login();
require_capability('moodle/site:config', context_system::instance());

$PAGE->set_url(new moodle_url('/local/helios_notify/test.php'));
$PAGE->set_context(context_system::instance());
$PAGE->set_title('Helios – Test SOAP komunikace');
$PAGE->set_heading('Helios – Test SOAP komunikace');

echo $OUTPUT->header();

$os_cis = optional_param('os_cis', '', PARAM_RAW);
$skol_ref = optional_param('skol_ref', '', PARAM_RAW);
$cert_kod = optional_param('cert_kod', '', PARAM_RAW);
$send = optional_param('send', false, PARAM_BOOL);

if ($send && $os_cis && $skol_ref && $cert_kod) {

    echo html_writer::tag('h3', 'Výsledek odeslání');

    // Načtení konfigurace
    $endpoint  = get_config('local_helios_notify','endpoint');
    $profile   = get_config('local_helios_notify','profile');
    $username  = get_config('local_helios_notify','username');
    $password  = get_config('local_helios_notify','password');
    $functionid = get_config('local_helios_notify','functionid');


// --- LOGON ---
$logon_xml = <<<XML
<web:LogOn xmlns:web="http://lcs.cz/webservices/">
    <web:profile>{$profile}</web:profile>
    <web:username>{$username}</web:username>
    <web:password>{$password}</web:password>
    <web:language>CZ</web:language>
    <web:options></web:options>
</web:LogOn>
XML;

$logon_response = local_helios_notify_send_soap(
    $endpoint,
    $logon_xml,
    "http://lcs.cz/webservices/LogOn"
);

echo "<strong>LogOn response:</strong><pre>".htmlspecialchars($logon_response)."</pre>";

// --- TOKEN ---
$token = local_helios_notify_extract_token($logon_response);

echo "<strong>Token:</strong> ".htmlspecialchars($token)."<br><br>";

if ($token) {

    // --- RUN XML ---
    $run_xml =
        '<RUN FUNCTIONID="'.htmlspecialchars($functionid, ENT_XML1, 'UTF-8').'" auditlogDetail="warning">' .
        '<params><rows><row>' .
        '<os_cis>'.htmlspecialchars($os_cis, ENT_XML1, 'UTF-8').'</os_cis>' .
        '<skol_ref>'.htmlspecialchars($skol_ref, ENT_XML1, 'UTF-8').'</skol_ref>' .
        '<cert_kod>'.htmlspecialchars($cert_kod, ENT_XML1, 'UTF-8').'</cert_kod>' .
        '</row></rows></params></RUN>';

    // --- PROCESS XML ---
    $process_xml = <<<XML
<web:ProcessXml xmlns:web="http://lcs.cz/webservices/">
    <web:sessionToken>{$token}</web:sessionToken>
    <web:inputXml><![CDATA[$run_xml]]></web:inputXml>
</web:ProcessXml>
XML;

    $process_response = local_helios_notify_send_soap(
        $endpoint,
        $process_xml,
        "http://lcs.cz/webservices/ProcessXml"
    );

    echo "<strong>ProcessXml response:</strong><pre>".htmlspecialchars($process_response)."</pre>";

    // --- LOGOFF ---
    $logoff_xml = <<<XML
<web:LogOff xmlns:web="http://lcs.cz/webservices/">
    <web:sessionToken>{$token}</web:sessionToken>
</web:LogOff>
XML;

    $logoff_response = local_helios_notify_send_soap(
        $endpoint,
        $logoff_xml,
        "http://lcs.cz/webservices/LogOff"
    );

    echo "<strong>LogOff response:</strong><pre>".htmlspecialchars($logoff_response)."</pre>";
}

}

// FORMULÁŘ
echo '<h3>Testovací odeslání do ERP</h3>';

echo '<form method="post">';
echo 'os_cis: <input type="text" name="os_cis" value="'.htmlspecialchars($os_cis).'" required><br><br>';
echo 'skol_ref: <input type="text" name="skol_ref" value="'.htmlspecialchars($skol_ref).'" required><br><br>';
echo 'cert_kod: <input type="text" name="cert_kod" value="'.htmlspecialchars($cert_kod).'" required><br><br>';
echo '<input type="submit" name="send" value="Odeslat do ERP">';
echo '</form>';

echo $OUTPUT->footer();


// =====================================================
// Funkce SOAP – stejné jako v observer.php
// =====================================================

function local_helios_notify_send_soap($url, $body_xml, $action) {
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
    curl_close($ch);
    return $res;
}


function local_helios_notify_extract_token($xml) {

    if (preg_match('/<LogOnResult[^>]*>(\d+,\d+)<\/LogOnResult>/', $xml, $m)) {
    return $m[1];
    }

    return null;
}