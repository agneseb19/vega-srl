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
const MAX_BODY     = 20000;                                // byte massimi della richiesta
const MAX_LINKS    = 2;                                    // link ammessi nel messaggio

// Limite di invii per indirizzo IP (finestra in secondi => invii massimi)
const RATE_LIMITS  = [600 => 3, 86400 => 10];
// Cartella dei contatori: fuori da public_html se possibile (vedi rateLimitDir)
const RATE_DIR     = 'vega-preventivo-limiti';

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

// ---- Limite di invii per indirizzo IP -------------------------------------
/** Cartella dei contatori: accanto a public_html se scrivibile, altrimenti la temp di sistema. */
function rateLimitDir(): ?string
{
    foreach ([dirname(__DIR__), sys_get_temp_dir()] as $base) {
        $dir = rtrim($base, '/') . '/' . RATE_DIR;
        if (is_dir($dir) || (is_writable($base) && @mkdir($dir, 0700))) {
            return is_writable($dir) ? $dir : null;
        }
    }
    return null;
}

/**
 * Registra l'invio e dice se l'IP ha superato i limiti.
 * Salva solo un'impronta (hash) dell'IP e gli orari degli invii, mai i dati del modulo.
 */
function rateLimited(string $ip): bool
{
    $dir = rateLimitDir();
    if ($dir === null) {
        error_log('[preventivo] cartella del limite di invii non scrivibile');
        return false;   // meglio ricevere una richiesta in più che perderne una vera
    }

    $now    = time();
    $window = max(array_keys(RATE_LIMITS));
    $file   = $dir . '/' . hash('sha256', $ip . '|' . __FILE__) . '.json';

    $handle = @fopen($file, 'c+');
    if ($handle === false) {
        return false;
    }
    flock($handle, LOCK_EX);
    $stamps = json_decode((string) stream_get_contents($handle), true);
    $stamps = array_values(array_filter(is_array($stamps) ? $stamps : [], fn ($t) => is_int($t) && $t > $now - $window));

    $blocked = false;
    foreach (RATE_LIMITS as $seconds => $max) {
        $recent = count(array_filter($stamps, fn ($t) => $t > $now - $seconds));
        if ($recent >= $max) {
            $blocked = true;
        }
    }
    if (!$blocked) {
        $stamps[] = $now;
    }

    ftruncate($handle, 0);
    rewind($handle);
    fwrite($handle, json_encode($stamps));
    flock($handle, LOCK_UN);
    fclose($handle);

    // Pulizia occasionale dei contatori scaduti
    if (random_int(1, 50) === 1) {
        foreach (glob($dir . '/*.json') ?: [] as $old) {
            if (filemtime($old) < $now - $window) {
                @unlink($old);
            }
        }
    }

    return $blocked;
}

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
