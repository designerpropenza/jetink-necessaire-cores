<?php
/**
 * Endpoint de eventos (skill trackeamento-gtm).
 * ------------------------------------------------------------------
 * Recebe do GTM web (tag "[SRV] Endpoint · eventos") o mesmo evento que o
 * pixel disparou no navegador, com o mesmo event_id, e:
 *  1. grava os cookies de identificação pela resposta HTTP (mesmo IP do site:
 *     o Safari mantém por até 400 dias, contra 7 dias do cookie de JavaScript);
 *  2. repassa à Meta pela API de Conversões (deduplicada com o pixel);
 *  3. repassa ao Google Ads pela Data Manager API (Lead, WhatsApp e compra).
 *
 * Fica no domínio do próprio site (ex.: /hbx/e.php), por isso o bloqueador
 * de anúncios não barra. Os segredos ficam em rastreio-config.php, FORA da
 * pasta pública.
 *
 * Corpo (text/plain com JSON, para não exigir preflight de CORS):
 * {"ev":"Lead","id":"lead_123","url":"https://site/pagina",
 *  "f":{"email":"","telefone":"","nome":""},
 *  "cd":{"value":0,"currency":"BRL","content_ids":[],"content_name":"","transaction_id":""}}
 */

declare(strict_types=1);

require __DIR__ . '/lib.php';
require __DIR__ . '/google.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');
header('X-Robots-Tag: noindex');

$cfg = rt_config();
if (!$cfg) {
    http_response_code(500);
    echo '{"ok":false,"erro":"config"}';
    exit;
}

rt_cors($cfg);

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    echo '{"ok":false}';
    exit;
}
if (!rt_origem_ok($cfg)) {
    http_response_code(403);
    echo '{"ok":false}';
    exit;
}

$in = json_decode((string) file_get_contents('php://input', false, null, 0, 16384), true);
if (!is_array($in)) {
    http_response_code(400);
    echo '{"ok":false}';
    exit;
}

$EVENTOS = ['PageView', 'ViewContent', 'Search', 'Contact', 'Lead', 'InitiateCheckout', 'AddPaymentInfo', 'Purchase'];
$ev = (string) ($in['ev'] ?? '');
$eventId = preg_replace('/[^A-Za-z0-9_.:-]/', '', (string) ($in['id'] ?? ''));
$url = rt_url_do_site((string) ($in['url'] ?? ''), $cfg);

if (!in_array($ev, $EVENTOS, true) || $eventId === '' || strlen($eventId) > 80 || $url === null) {
    http_response_code(400);
    echo '{"ok":false}';
    exit;
}

$ip = rt_ip();
if ($ev === 'Lead' && rt_limitado($cfg, $ip)) {
    http_response_code(429);
    echo '{"ok":false}';
    exit;
}

// ---------------------------------------------------------------- privacidade
// Padrão da agência: legítimo interesse com oposição. Quem desligou "Anúncios"
// (cookie de privacidade com anuncios=0) não é identificado nem enviado.
parse_str((string) ($_COOKIE[(string) ($cfg['cookie_privacidade'] ?? 'privacidade_site')] ?? ''), $pref);
$pode = ($pref['anuncios'] ?? '1') !== '0';

// ---------------------------------------------------------------- identificação
$params = rt_params_da_url($url);
$cookies = rt_identificar($cfg, $params, $url, $pode);
if ($pode) rt_g_gravar_cliques($cfg, $params);

// Resposta ao navegador sai antes dos envios.
rt_responder((string) json_encode(['ok' => true]));

if (!$pode) {
    rt_contar($cfg, $ev, 'oposicao');
    exit;
}

// ---------------------------------------------------------------- dados do evento
$campos = is_array($in['f'] ?? null) ? $in['f'] : [];
$cd = is_array($in['cd'] ?? null) ? $in['cd'] : [];
$custom = [];
$nome = rt_texto($cd['content_name'] ?? '', 150);
if ($nome !== '') $custom['content_name'] = $nome;
if (!empty($cd['content_ids']) && is_array($cd['content_ids'])) {
    $custom['content_ids'] = array_slice(array_map(function ($v) { return rt_texto($v, 80); }, $cd['content_ids']), 0, 10);
    $custom['content_type'] = 'product';
}
$valor = is_numeric($cd['value'] ?? null) ? (float) $cd['value'] : 0.0;
$moeda = preg_match('/^[A-Z]{3}$/', (string) ($cd['currency'] ?? '')) ? (string) $cd['currency'] : 'BRL';
if ($valor > 0 || $ev === 'Purchase') { $custom['value'] = round($valor, 2); $custom['currency'] = $moeda; }
$tx = rt_texto($cd['transaction_id'] ?? '', 100);
if ($tx !== '') $custom['order_id'] = $tx;
if (!empty($cfg['categoria_conteudo']) && in_array($ev, ['ViewContent', 'Lead'], true)) $custom['content_category'] = (string) $cfg['categoria_conteudo'];

$userData = rt_user_data($cookies, $campos, $ip, true);

$evento = [
    'event_name' => $ev,
    'event_time' => time(),
    'event_id' => $eventId,
    'event_source_url' => $url,
    'action_source' => 'website',
    'user_data' => $userData,
];
if ($custom) $evento['custom_data'] = $custom;

$resp = rt_enviar_meta($cfg, $evento);

// ---------------------------------------------------------------- registro (sem dado pessoal)
rt_contar($cfg, $ev, $resp['ok'] ? 'ok' : 'erro');
if ($ev !== 'PageView') rt_registrar_evento($cfg, $ev, $eventId, $url, $resp, $userData);
if ($ev === 'Lead') rt_registrar_lead($cfg, $eventId, $url, $campos, $cookies, $params, $nome, (string) ($cd['content_name'] ?? ''));

// ---------------------------------------------------------------- Google Ads (Data Manager API)
$tipoGoogle = ['Lead' => 'lead', 'Contact' => 'whatsapp', 'Purchase' => 'compra'][$ev] ?? '';
if ($tipoGoogle !== '') {
    $g = rt_g_enviar($cfg, $tipoGoogle, $tx !== '' ? $tx : $eventId, $campos, $params, false, $valor, $moeda);
    if ($g['msg'] !== 'google não configurado') rt_g_registrar($cfg, $tipoGoogle, $eventId, $url, $g);
}
