<?php
/**
 * Vega Logistic Solution — invio della richiesta di preventivo.
 *
 * Riceve il POST del form in contatti.html e lo inoltra via email.
 * Risponde in JSON alle richieste fetch (Accept: application/json),
 * altrimenti reindirizza a contatti.html?esito=ok|errore (funziona anche senza JS).
 */

declare(strict_types=1);

// ---- Configurazione -------------------------------------------------------
const MAIL_TO      = 'info@vegalogisticsolution.com';
const MAIL_FROM    = 'sito@vegalogisticsolution.com';      // mittente tecnico sul dominio
const SUBJECT      = 'Richiesta di preventivo dal sito';
const MIN_SECONDS  = 3;                                    // sotto: probabile bot
const MAX_LEN      = 3000;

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

// ---- Anti-spam ------------------------------------------------------------
$startedMs = (int) ($_POST['t'] ?? 0);
$honeypot  = trim((string) ($_POST['website'] ?? ''));
$tooFast   = $startedMs > 0 && (time() - intdiv($startedMs, 1000)) < MIN_SECONDS;

if ($honeypot !== '' || $tooFast) {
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
    'Tipo di carico'   => oneLine(field('carico')),
    'Ritiro da'        => oneLine(field('origine')),
    'Consegna verso'   => oneLine(field('destinazione')),
    'Volumi'           => oneLine(field('volumi')),
    'Frequenza'        => oneLine(field('frequenza')),
];
$message = field('messaggio', MAX_LEN);
$privacy = ($_POST['privacy'] ?? '') === '1';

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
if (!$privacy) {
    respond(false, 'Serve il consenso al trattamento dei dati.', 422);
}

// ---- Composizione e invio -------------------------------------------------
$lines = [];
foreach ($data as $label => $value) {
    $lines[] = str_pad($label . ':', 17) . ($value !== '' ? $value : '—');
}
$body  = "Nuova richiesta di preventivo dal sito vegalogisticsolution.com\n\n";
$body .= implode("\n", $lines);
$body .= "\n\nDettagli:\n" . ($message !== '' ? $message : '—');
$body .= "\n\n---\nInviata il " . date('d/m/Y H:i') . ' · Consenso privacy: sì';

$subject = '=?UTF-8?B?' . base64_encode(SUBJECT . ' · ' . $data['Azienda']) . '?=';
$headers = implode("\r\n", [
    'From: Sito Vega SRL <' . MAIL_FROM . '>',
    'Reply-To: ' . $data['Email'],
    'MIME-Version: 1.0',
    'Content-Type: text/plain; charset=UTF-8',
    'Content-Transfer-Encoding: 8bit',
]);

$sent = mail(MAIL_TO, $subject, $body, $headers, '-f' . MAIL_FROM);

if (!$sent) {
    error_log('[preventivo] invio mail fallito per ' . $data['Email']);
    respond(false, 'Invio non riuscito.', 500);
}

respond(true, 'Richiesta inviata.');
