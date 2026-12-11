<?php
/**
 * Vega Logistic Solution — pulizia periodica del limite di invii del modulo.
 *
 * Da eseguire con un cron job di SiteGround ogni 15 minuti (Site Tools → Dev → Cron Jobs):
 *   php /home/customer/www/vegalogisticsolution.com/public_html/cron/pulizia-limiti.php
 * (il percorso esatto è quello mostrato da Site Tools per public_html).
 *
 * Così ogni orario registrato viene eliminato al più tardi 24 ore e 15 minuti dopo l'invio,
 * anche se nessuno usa più il modulo. Dal browser lo script non è raggiungibile (.htaccess + controllo CLI).
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/lib/limite-invii.php';

$removed = pruneRateLimits();
fwrite(STDOUT, 'Pulizia completata: ' . $removed . " impronte scadute eliminate.\n");
