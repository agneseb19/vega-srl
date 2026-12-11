<?php
/**
 * Vega Logistic Solution — limite di invii del modulo per indirizzo IP.
 *
 * Usato da preventivo.php (a ogni invio) e da cron/pulizia-limiti.php (ogni 15 minuti su SiteGround).
 * Per ogni IP salva un file <hash>.json con i soli orari degli invii (timestamp Unix):
 * mai l'indirizzo IP in chiaro, mai i dati del modulo.
 * Gli orari più vecchi di 24 ore vengono eliminati; un file senza orari viene cancellato.
 * L'informativa privacy (privacy.html#dati) descrive questo comportamento: se cambia, va aggiornata.
 */

declare(strict_types=1);

// Finestra in secondi => invii massimi nella finestra
const RATE_LIMITS = [600 => 3, 86400 => 10];
// Cartella dei contatori, accanto a public_html (fuori dal sito pubblico)
const RATE_DIR    = 'vega-preventivo-limiti';

/** Cartella dei contatori: accanto alla cartella del sito se scrivibile, altrimenti la temp di sistema. */
function rateLimitDir(): ?string
{
    $siteRoot = dirname(__DIR__);   // public_html
    foreach ([dirname($siteRoot), sys_get_temp_dir()] as $base) {
        $dir = rtrim($base, '/') . '/' . RATE_DIR;
        if (is_dir($dir) || (is_writable($base) && @mkdir($dir, 0700))) {
            return is_writable($dir) ? $dir : null;
        }
    }
    return null;
}

function rateWindow(): int
{
    return max(array_keys(RATE_LIMITS));
}

/**
 * Apre il file di un IP con lock esclusivo, passa a $update gli orari ancora validi
 * e salva quelli che restituisce; se non ne restano, cancella il file.
 *
 * @param callable(list<int>): array{0: list<int>, 1: mixed} $update
 */
function withStamps(string $file, callable $update): mixed
{
    $handle = @fopen($file, 'c+');
    if ($handle === false) {
        return null;
    }
    flock($handle, LOCK_EX);

    $cutoff = time() - rateWindow();
    $stamps = json_decode((string) stream_get_contents($handle), true);
    $stamps = array_values(array_filter(is_array($stamps) ? $stamps : [], fn ($t) => is_int($t) && $t > $cutoff));

    [$stamps, $result] = $update($stamps);

    if ($stamps === []) {
        @unlink($file);
    } else {
        ftruncate($handle, 0);
        rewind($handle);
        fwrite($handle, json_encode($stamps));
    }
    flock($handle, LOCK_UN);
    fclose($handle);

    return $result;
}

/** Elimina da tutti i file gli orari più vecchi di 24 ore e i file rimasti vuoti. Restituisce i file cancellati. */
function pruneRateLimits(): int
{
    $dir = rateLimitDir();
    if ($dir === null) {
        return 0;
    }
    $removed = 0;
    foreach (glob($dir . '/*.json') ?: [] as $file) {
        withStamps($file, fn (array $stamps) => [$stamps, null]);
        if (!file_exists($file)) {
            $removed++;
        }
    }
    return $removed;
}

/** Registra l'invio e dice se l'IP ha superato i limiti. */
function rateLimited(string $ip): bool
{
    $dir = rateLimitDir();
    if ($dir === null) {
        error_log('[preventivo] cartella del limite di invii non scrivibile');
        return false;   // meglio ricevere una richiesta in più che perderne una vera
    }

    $file = $dir . '/' . hash('sha256', $ip . '|' . __FILE__) . '.json';
    $now  = time();

    $blocked = withStamps($file, function (array $stamps) use ($now): array {
        foreach (RATE_LIMITS as $seconds => $max) {
            if (count(array_filter($stamps, fn ($t) => $t > $now - $seconds)) >= $max) {
                return [$stamps, true];
            }
        }
        $stamps[] = $now;
        return [$stamps, false];
    });

    pruneRateLimits();

    return $blocked === true;
}
