<?php
/**
 * Carregador do GTM pelo domínio próprio (skill trackeamento-gtm).
 * ------------------------------------------------------------------
 * O snippet do site chama /<pasta>/l.php?c=XXXXXXX (o ID do contêiner sem o
 * "GTM-") em vez de www.googletagmanager.com/gtm.js. Este arquivo busca o
 * gtm.js no Google, guarda 10 minutos em cache (fora da pasta pública) e
 * entrega como se fosse do próprio site. Bloqueadores que barram o domínio
 * do Google deixam passar.
 *
 * Modo de visualização do GTM (gtm_auth, gtm_preview, gtm_debug): repassa sem
 * cache, para o Tag Assistant funcionar normalmente.
 * Se o Google não responder, devolve a última cópia boa; sem cópia, redireciona
 * para o endereço original (o site nunca fica sem GTM).
 */

declare(strict_types=1);

require __DIR__ . '/lib.php';

$cfg = rt_config();
$permitido = strtoupper(preg_replace('/^GTM-/i', '', (string) ($cfg['gtm_id'] ?? '')));
$c = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) ($_GET['c'] ?? '')));

if (!$cfg || $permitido === '' || $c !== $permitido) {
    http_response_code(404);
    exit;
}

$extra = [];
foreach (['gtm_auth', 'gtm_preview', 'gtm_debug', 'gtm_cookies_win'] as $k) {
    if (isset($_GET[$k]) && is_string($_GET[$k]) && preg_match('/^[A-Za-z0-9_\-]{1,100}$/', $_GET[$k])) $extra[$k] = $_GET[$k];
}
$preview = !empty($extra);
$origem = 'https://www.googletagmanager.com/gtm.js?' . http_build_query(['id' => 'GTM-' . $c] + $extra);

$cache = dirname((string) ($cfg['banco'] ?? (dirname(__DIR__, 2) . '/x'))) . '/rt-gtm-' . $c . '.js';
$ttl = 600;

function rt_l_buscar(string $url): ?string
{
    if (!function_exists('curl_init')) return null;
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_TIMEOUT => 6,
        CURLOPT_ENCODING => '', CURLOPT_USERAGENT => (string) ($_SERVER['HTTP_USER_AGENT'] ?? 'Mozilla/5.0')]);
    $corpo = curl_exec($ch);
    $http = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ($http === 200 && is_string($corpo) && strlen($corpo) > 1000) ? $corpo : null;
}

$js = null;
if (!$preview && is_file($cache) && filemtime($cache) > time() - $ttl) {
    $js = (string) file_get_contents($cache);
} else {
    $js = rt_l_buscar($origem);
    if ($js !== null && !$preview) @file_put_contents($cache, $js, LOCK_EX);
    if ($js === null && is_file($cache)) $js = (string) file_get_contents($cache);
}

if ($js === null) {
    header('Location: ' . $origem, true, 302);
    exit;
}

header('Content-Type: application/javascript; charset=utf-8');
header('Cache-Control: ' . ($preview ? 'no-store' : 'public, max-age=300'));
header('X-Robots-Tag: noindex');
echo $js;
