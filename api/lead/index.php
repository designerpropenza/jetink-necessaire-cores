<?php
/**
 * Recebe os leads da página (formulário da Lista VIP Necessaire C.O.R.E.S),
 * devolve o lead_id e encaminha ao webhook do n8n.
 *
 * Nunca trava o usuário: se o n8n não responder, o lead fica guardado em
 * leads-pendentes.jsonl (fora da pasta pública) e a página segue normalmente.
 */

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');
header('X-Robots-Tag: noindex');

function lead_config(): ?array
{
    foreach ([dirname(__DIR__, 3) . '/rastreio-config.php', dirname(__DIR__, 2) . '/rastreio-config.php'] as $c) {
        if (is_file($c)) {
            $cfg = require $c;
            if (is_array($cfg)) {
                $cfg['_dir'] = dirname($c);
                return $cfg;
            }
        }
    }
    return null;
}

function lead_uuid(): string
{
    $b = random_bytes(16);
    $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
    $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
}

function txt($v, int $max = 300): string
{
    return mb_substr(trim(strip_tags((string) $v)), 0, $max);
}

$cfg = lead_config();
if (!$cfg) {
    http_response_code(500);
    echo '{"ok":false,"erro":"config"}';
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    echo '{"ok":false}';
    exit;
}

// Só aceita chamadas da própria página.
$origin = strtolower((string) ($_SERVER['HTTP_ORIGIN'] ?? ''));
$origens = array_map('strtolower', (array) ($cfg['origens'] ?? []));
if ($origin !== '' && !empty($origens) && !in_array($origin, $origens, true)) {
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

// Campo isca contra robôs: humano não preenche.
if (!empty($in['website'])) {
    echo json_encode(['ok' => true, 'lead_id' => lead_uuid()]);
    exit;
}

// Verificação server-side do Cloudflare Turnstile (obrigatória).
$turnstileToken = (string) ($in['cf-turnstile-response'] ?? $in['cf_turnstile_response'] ?? '');
$turnstileSecret = trim((string) ($cfg['turnstile_secret'] ?? ''));
$turnstileHosts = array_values(array_filter(array_map(
    'strtolower',
    (array) ($cfg['turnstile_hostnames'] ?? array_map(
        static fn($o) => (string) parse_url((string) $o, PHP_URL_HOST),
        (array) ($cfg['origens'] ?? [])
    ))
), static fn($h) => $h !== '' && $h !== 'localhost' && $h !== '127.0.0.1'));

if (
    $turnstileSecret === '' ||
    $turnstileToken === '' ||
    strlen($turnstileToken) > 2048 ||
    empty($turnstileHosts)
) {
    http_response_code(403);
    echo '{"ok":false,"erro":"turnstile"}';
    exit;
}

$svPayload = http_build_query([
    'secret' => $turnstileSecret,
    'response' => $turnstileToken,
    'remoteip' => (string) ($_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? ''),
]);
$svCh = curl_init('https://challenges.cloudflare.com/turnstile/v0/siteverify');
curl_setopt_array($svCh, [
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => $svPayload,
    CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CONNECTTIMEOUT => 5,
    CURLOPT_TIMEOUT => 10,
]);
$svRaw = curl_exec($svCh);
$svHttp = (int) curl_getinfo($svCh, CURLINFO_HTTP_CODE);
curl_close($svCh);
$sv = is_string($svRaw) ? json_decode($svRaw, true) : null;

if (
    $svHttp !== 200 ||
    !is_array($sv) ||
    empty($sv['success']) ||
    ($sv['action'] ?? '') !== 'lista_vip' ||
    !in_array(strtolower((string) ($sv['hostname'] ?? '')), $turnstileHosts, true)
) {
    http_response_code(403);
    echo '{"ok":false,"erro":"turnstile"}';
    exit;
}

$email = strtolower(txt($in['email'] ?? '', 200));
$telefone = preg_replace('/\D/', '', (string) ($in['telefone'] ?? ''));
$nome = txt($in['nome'] ?? '', 150);
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($telefone) < 10 || mb_strlen($nome) < 3) {
    http_response_code(422);
    echo '{"ok":false,"erro":"dados"}';
    exit;
}

// Preferência de privacidade (gravada pelo /jt/p.php). Lead sempre segue para o
// atendimento; quem desligou "anúncios" não leva identificadores de anúncio.
$priv = [];
parse_str((string) ($_COOKIE[(string) ($cfg['cookie_privacidade'] ?? '')] ?? ''), $priv);
$anuncios = isset($priv['anuncios']) ? (int) $priv['anuncios'] : 1;
$medicao = isset($priv['medicao']) ? (int) $priv['medicao'] : 1;

$ga = (string) ($_COOKIE['_ga'] ?? '');
$gaClientId = ($medicao && preg_match('/^GA\d\.\d\.(\d+\.\d+)$/', $ga, $m)) ? $m[1] : '';

$partes = preg_split('/\s+/', $nome, 2);
$leadId = lead_uuid();

$formIdRaw = preg_replace('/[^a-z0-9_]/', '', strtolower((string) ($in['form_id'] ?? 'lista_vip')));
$formId = $formIdRaw !== '' ? substr($formIdRaw, 0, 40) : 'lista_vip';

$lead = [
    'lead_id' => $leadId,
    'form_id' => $formId,
    'form_name' => txt($in['form_name'] ?? '', 80),
    'nome_completo' => $nome,
    'nome' => $partes[0] ?? '',
    'sobrenome' => $partes[1] ?? '',
    'email' => $email,
    'telefone' => $telefone,
    'cidade' => txt($in['cidade'] ?? '', 120),
    'estado' => txt($in['estado'] ?? '', 10),
    'revenda' => txt($in['revenda'] ?? '', 150),
    'tempo_uso' => txt($in['tempo_uso'] ?? '', 80),
    'value' => (float) ($in['value'] ?? 0),
    'currency' => 'BRL',
    'page_url' => txt($in['page_url'] ?? '', 500),
    'landing_page' => txt($in['landing_page'] ?? '', 500),
    'referrer' => txt($in['referrer'] ?? '', 500),
    'utm_source' => txt($in['utm_source'] ?? '', 150),
    'utm_medium' => txt($in['utm_medium'] ?? '', 150),
    'utm_campaign' => txt($in['utm_campaign'] ?? '', 200),
    'utm_term' => txt($in['utm_term'] ?? '', 200),
    'utm_content' => txt($in['utm_content'] ?? '', 200),
    'gclid' => txt($in['gclid'] ?? '', 300),
    'gbraid' => txt($in['gbraid'] ?? '', 300),
    'wbraid' => txt($in['wbraid'] ?? '', 300),
    'fbclid' => txt($in['fbclid'] ?? '', 300),
    'fbp' => $anuncios ? txt($_COOKIE['_fbp'] ?? ($in['fbp'] ?? ''), 200) : '',
    'fbc' => $anuncios ? txt($_COOKIE['_fbc'] ?? ($in['fbc'] ?? ''), 300) : '',
    'ga_client_id' => $gaClientId,
    'external_id' => $anuncios ? txt($_COOKIE['_rt_eid'] ?? '', 64) : '',
    'event_id' => 'lead_' . $leadId,
    'anuncios' => $anuncios,
    'user_agent' => txt($_SERVER['HTTP_USER_AGENT'] ?? '', 400),
    'ip_address' => (string) ($_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? ''),
    'timestamp' => txt($in['timestamp'] ?? '', 40),
    'server_timestamp' => date('c'),
    'origem_site' => txt($_SERVER['HTTP_HOST'] ?? '', 150),
];

$url = (string) ($cfg['n8n_webhook_lead'] ?? '');
$enviado = false;
if (preg_match('#^https://#', $url)) {
    $headers = ['Content-Type: application/json'];
    $segredo = (string) ($cfg['n8n_segredo'] ?? '');
    if ($segredo !== '') {
        $headers[] = 'X-Webhook-Secret: ' . $segredo;
    }
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($lead, JSON_UNESCAPED_UNICODE),
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_TIMEOUT => 6,
    ]);
    curl_exec($ch);
    $http = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $enviado = $http >= 200 && $http < 300;
}

if (!$enviado) {
    // Reserva fora da pasta pública para reenviar depois.
    @file_put_contents($cfg['_dir'] . '/leads-pendentes.jsonl', json_encode($lead, JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND | LOCK_EX);
    error_log('[lead] webhook do n8n não respondeu; lead ' . $leadId . ' guardado em leads-pendentes.jsonl');
}

echo json_encode(['ok' => true, 'lead_id' => $leadId, 'encaminhado' => $enviado]);
