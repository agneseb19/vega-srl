<?php
/**
 * Vega Logistic Solution — invio della richiesta di preventivo.
 *
 * Riceve il POST del form in contatti.html e lo inoltra via email con mail() di SiteGround
 * alla casella aziendale su Google Workspace. Compatibile con PHP 8.1–8.4.
 * Risponde in JSON alle richieste fetch (Accept: application/json),
 * altrimenti reindirizza a contatti.html?esito=ok|errore (funziona anche senza JS).
 */

declare(strict_types=1);

date_default_timezone_set('Europe/Rome');   // orario della richiesta nell'email, indipendente dal server

// ---- Configurazione -------------------------------------------------------
// Interruttore del modulo: false = nessun invio, risposta di errore (il JS aggiunge i recapiti).
// Va usato insieme al blocco "modulo-sospeso" in contatti.html.
const MODULO_ATTIVO = true;

const MAIL_TO      = 'info@vegalogisticsolution.com';
const MAIL_FROM    = 'sito@vegalogisticsolution.com';      // mittente tecnico sul dominio
const SUBJECT      = 'Richiesta di preventivo dal sito';
const MIN_SECONDS  = 3;                                    // sotto: probabile bot
const MAX_LEN      = 3000;
const MAX_BODY     = 20000;                                // byte massimi della richiesta
const MAX_LINKS    = 2;                                    // link ammessi nel messaggio


// Valori ammessi per le scelte del modulo (devono coincidere con contatti.html)
const ALLOWED = [
    'servizio'  => ['Trasporto merci per conto terzi', 'Distribuzione e consegna merci', 'Consegne programmate',
                    "Trasporto dedicato all'azienda", 'Soluzione personalizzata', 'Non so ancora'],
    'merce'     => ['Colli e pacchi', 'Merce su pallet', 'Prodotti sanitari', 'Merce varia', 'Altro'],
    'frequenza' => ['', 'Una tantum', 'Settimanale', 'Più volte a settimana', 'Giornaliera'],
];

// ---- Risposta -------------------------------------------------------------
$wantsJson = str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json');

function respond(bool $ok, string $message, int $status = 200): never
{
    global $wantsJson;
    if ($wantsJson) {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => $ok, 'message' => $message], JSON_UNESCAPED_UNICODE);
    } else {
        header('Location: contatti.html?esito=' . ($ok ? 'ok' : 'errore') . '#preventivo', true, 303);
    }
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    respond(false, 'Metodo non consentito.', 405);
}

if (!MODULO_ATTIVO) {
    respond(false, 'Il modulo di preventivo è temporaneamente sospeso.', 503);
}

// ---- Controlli sulla richiesta --------------------------------------------
if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > MAX_BODY) {
    respond(false, 'Richiesta troppo grande.', 413);
}

// Il modulo si invia solo da questo sito: se il browser dichiara un'origine, deve essere la nostra.
$origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
$host   = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
if ($origin !== '' && $origin !== 'null' && strtolower((string) parse_url($origin, PHP_URL_HOST)) !== preg_replace('/:\d+$/', '', $host)) {
    respond(false, 'Richiesta non consentita.', 403);
}

// ---- Anti-spam ------------------------------------------------------------
// "t" lo scrive il JavaScript all'apertura del modulo; senza JavaScript arriva vuoto ed è accettato.
$startedRaw = trim((string) ($_POST['t'] ?? ''));
$honeypot   = trim((string) ($_POST['website'] ?? ''));
$timeIsOdd  = false;

if ($startedRaw !== '') {
    if (!ctype_digit($startedRaw)) {
        $timeIsOdd = true;
    } else {
        $elapsed   = time() - intdiv((int) $startedRaw, 1000);
        $timeIsOdd = $elapsed < MIN_SECONDS || $elapsed > 86400;   // troppo veloce, nel futuro o vecchio di giorni
    }
}

if ($honeypot !== '' || $timeIsOdd) {
    // Ai bot rispondiamo "ok" senza inviare nulla.
    respond(true, 'Richiesta inviata.');
}

// ---- Lettura e pulizia dei campi -----------------------------------------
function field(string $key, int $max = 200): string
{
    $value = trim((string) ($_POST[$key] ?? ''));
    $value = str_replace(["\r", "\0"], '', $value);
    return mb_substr($value, 0, $max);
}

function oneLine(string $value): string
{
    return preg_replace('/\s+/', ' ', $value) ?? '';
}

$data = [
    'Azienda'          => oneLine(field('azienda')),
    'Referente'        => oneLine(field('nome')),
    'Email'            => oneLine(field('email')),
    'Telefono'         => oneLine(field('telefono', 40)),
    'Servizio'         => oneLine(field('servizio')),
    'Tipo di merce'    => oneLine(field('merce')),
    'Ritiro da'        => oneLine(field('origine')),
    'Consegna verso'   => oneLine(field('destinazione')),
    'Frequenza'        => oneLine(field('frequenza')),
];
$message = field('messaggio', MAX_LEN);

// ---- Validazione ----------------------------------------------------------
$required = ['Azienda', 'Referente', 'Email', 'Servizio', 'Tipo di merce'];
foreach ($required as $key) {
    if ($data[$key] === '') {
        respond(false, 'Compila tutti i campi obbligatori.', 422);
    }
}
if (!filter_var($data['Email'], FILTER_VALIDATE_EMAIL)) {
    respond(false, "L'indirizzo email non è valido.", 422);
}
if ($data['Telefono'] !== '' && !preg_match('/^[0-9+()\s.\/-]{6,25}$/', $data['Telefono'])) {
    respond(false, 'Il numero di telefono non è valido.', 422);
}

// Scelte fuori elenco: il modulo non le può produrre, quindi è un invio automatico.
foreach (['servizio' => 'Servizio', 'merce' => 'Tipo di merce', 'frequenza' => 'Frequenza'] as $field => $label) {
    if (!in_array($data[$label], ALLOWED[$field], true)) {
        respond(true, 'Richiesta inviata.');
    }
}

// Link nei campi brevi o troppi link nel messaggio: tipico dello spam.
$linkPattern = '~(https?://|www\.|\[url|<a\s)~i';
foreach (['Azienda', 'Referente', 'Telefono', 'Ritiro da', 'Consegna verso'] as $label) {
    if (preg_match($linkPattern, $data[$label])) {
        respond(true, 'Richiesta inviata.');
    }
}
if (preg_match_all($linkPattern, $message) > MAX_LINKS) {
    respond(true, 'Richiesta inviata.');
}

// ---- Limite di invii per indirizzo IP (lib/limite-invii.php) ----------
require __DIR__ . '/lib/limite-invii.php';

if (rateLimited((string) ($_SERVER['REMOTE_ADDR'] ?? ''))) {
    respond(false, 'Troppe richieste in poco tempo.', 429);
}

// ---- Composizione e invio -------------------------------------------------
$lines = [];
foreach ($data as $label => $value) {
    $lines[] = str_pad($label . ':', 17) . ($value !== '' ? $value : '—');
}
$body  = "Nuova richiesta di preventivo dal sito vegalogisticsolution.com\n\n";
$body .= implode("\n", $lines);
$body .= "\n\nDettagli:\n" . ($message !== '' ? $message : '—');
$body .= "\n\n---\nInviata il " . date('d/m/Y H:i') . ' · Informativa privacy mostrata nel modulo';

$subject = '=?UTF-8?B?' . base64_encode(SUBJECT . ' · ' . $data['Azienda']) . '?=';
$headers = implode("\r\n", [
    'From: Sito Vega SRL <' . MAIL_FROM . '>',
    'Reply-To: ' . $data['Email'],
    'MIME-Version: 1.0',
    'Content-Type: text/plain; charset=UTF-8',
    'Content-Transfer-Encoding: quoted-printable',   // righe entro 76 caratteri anche con messaggi lunghi
]);

$sent = mail(MAIL_TO, $subject, quoted_printable_encode($body), $headers, '-f' . MAIL_FROM);

if (!$sent) {
    error_log('[preventivo] invio mail fallito');   // senza dati personali nei log
    respond(false, 'Invio non riuscito.', 500);
}

respond(true, 'Richiesta inviata.');
