# local_helios_notify

Moodle local plugin for automatic notification of the HELIOS ERP system upon course completion.

**[English](#english) | [Česky](#česky)**

---

## English

### Description

`local_helios_notify` is a Moodle local plugin that automatically notifies the **HELIOS ERP system** whenever a user completes a course in Moodle. Communication is handled via a SOAP web service. The notification is sent asynchronously using Moodle's built-in task scheduler.

### Requirements

- Moodle 4.1 (2022112800) or later
- PHP with cURL extension enabled
- Access to a HELIOS SOAP endpoint
- Custom user profile field 2 (`os_cis`) containing the user's HELIOS identifier

### Installation

1. Copy the plugin folder to `<moodle_root>/local/helios_notify/`
2. Log in to Moodle as administrator and complete the upgrade process
3. Navigate to **Site administration → Plugins → Local plugins → HELIOS Notify** to configure the plugin

### Configuration

All settings are available under **Site administration → Plugins → Local plugins → HELIOS Notify**:

| Setting | Description | Default |
|---|---|---|
| Endpoint | HELIOS SOAP service URL | `https://heliosmaster.dpo.cz/NephriteA1/servicegate.asmx` |
| Profile | HELIOS profile identifier | `H_prog` |
| Username | HELIOS account username | `moodle` |
| Password | HELIOS account password | *(empty)* |
| Function ID | HELIOS function ID for training records | `501537` |

### How It Works

1. A user completes a course in Moodle — the `course_completed` event fires.
2. The event observer queues an asynchronous `notify_helios_task`.
3. Moodle's task scheduler runs the task:
   - Checks whether the notification has already been sent (duplicate prevention).
   - Reads the user's `os_cis` identifier from custom profile field 2.
   - Reads the course `shortname` from the database.
   - Authenticates to HELIOS via SOAP (LogOn) and retrieves a session token.
   - Submits the training record via `ProcessXml`.
   - Logs off from HELIOS (LogOff).
   - Marks the notification as sent using a Moodle user preference.

### Testing

A built-in test page is available at `<moodle_root>/local/helios_notify/test.php`. It allows administrators to manually test SOAP connectivity by submitting a custom `os_cis` and `skol_ref` value and inspecting the raw HELIOS response.

### License

GNU General Public License v2 — see [LICENSE](LICENSE)

---

## Česky

### Popis

`local_helios_notify` je lokální plugin pro Moodle, který automaticky oznamuje systému **HELIOS ERP** dokončení kurzu uživatelem. Komunikace probíhá prostřednictvím SOAP webové služby. Oznámení je odesláno asynchronně pomocí vestavěného plánovače úloh Moodlu.

### Požadavky

- Moodle 4.1 (2022112800) nebo novější
- PHP s povoleným rozšířením cURL
- Přístup ke SOAP endpoint systému HELIOS
- Vlastní profilové pole uživatele č. 2 (`os_cis`) obsahující identifikátor uživatele v systému HELIOS

### Instalace

1. Zkopírujte složku pluginu do `<kořen_moodle>/local/helios_notify/`
2. Přihlaste se do Moodlu jako administrátor a dokončete aktualizaci systému
3. Přejděte do **Správa webu → Pluginy → Lokální pluginy → HELIOS Notify** a nastavte plugin

### Konfigurace

Všechna nastavení jsou dostupná v **Správa webu → Pluginy → Lokální pluginy → HELIOS Notify**:

| Nastavení | Popis | Výchozí hodnota |
|---|---|---|
| Endpoint | URL adresa HELIOS SOAP služby | `https://heliosmaster.dpo.cz/NephriteA1/servicegate.asmx` |
| Profil | Identifikátor profilu v systému HELIOS | `H_prog` |
| Uživatelské jméno | Přihlašovací jméno do systému HELIOS | `moodle` |
| Heslo | Přihlašovací heslo do systému HELIOS | *(prázdné)* |
| ID funkce | ID funkce HELIOS pro evidenci školení | `501537` |

### Jak to funguje

1. Uživatel dokončí kurz v Moodlu — vyvolá se událost `course_completed`.
2. Observer události zařadí do fronty asynchronní úlohu `notify_helios_task`.
3. Plánovač úloh Moodlu úlohu spustí:
   - Ověří, zda již nebylo oznámení odesláno (ochrana před duplicitami).
   - Načte identifikátor `os_cis` uživatele z vlastního profilového pole č. 2.
   - Načte `shortname` kurzu z databáze.
   - Přihlásí se do systému HELIOS přes SOAP (LogOn) a získá session token.
   - Odešle záznam o školení pomocí `ProcessXml`.
   - Odhlásí se ze systému HELIOS (LogOff).
   - Označí oznámení jako odeslané pomocí uživatelských preferencí Moodlu.

### Testování

Vestavěná testovací stránka je dostupná na `<kořen_moodle>/local/helios_notify/test.php`. Umožňuje administrátorům ručně otestovat SOAP připojení zadáním vlastních hodnot `os_cis` a `skol_ref` a zobrazit surovou odpověď systému HELIOS.

### Licence

GNU General Public License v2 — viz [LICENSE](LICENSE)
