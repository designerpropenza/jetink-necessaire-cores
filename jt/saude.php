<?php
/**
 * Saúde do rastreamento. Acesso: /<pasta>/saude.php?k=<chave_saude do rastreio-config.php>
 * Não mostra dado pessoal: só volume, origem e a resposta da Meta.
 *
 * Teste de controle: /<pasta>/saude.php?k=<chave>&teste=1
 *   envia um PageView de teste à Meta. Só funciona com test_event_code
 *   preenchido no rastreio-config.php, para não sujar os dados reais.
 *
 * Teste do Google (sem registrar conversão): &teste_google=lead|whatsapp|compra
 */

declare(strict_types=1);

require __DIR__ . '/lib.php';
require __DIR__ . '/google.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');
header('X-Robots-Tag: noindex');

$cfg = rt_config();
$chave = (string) ($cfg['chave_saude'] ?? '');
$k = (string) ($_GET['k'] ?? '');
if (!$cfg || strlen($chave) < 16 || !hash_equals($chave, $k)) {
    http_response_code(404);
    echo '{}';
    exit;
}

$saida = [
    'verificacoes' => [
        'php' => PHP_VERSION,
        'curl' => function_exists('curl_init'),
        'pdo_sqlite' => in_array('sqlite', PDO::getAvailableDrivers(), true),
        'resposta_rapida' => function_exists('litespeed_finish_request') || function_exists('fastcgi_finish_request'),
        'pixel_id' => (string) ($cfg['pixel_id'] ?? ''),
        'token_configurado' => rt_token_ok($cfg),
        'modo_teste_ativo' => !empty($cfg['test_event_code']),
        'privacidade' => 'legitimo (cookie ' . (string) ($cfg['cookie_privacidade'] ?? 'privacidade_site') . ')',
        'gtm_id' => (string) ($cfg['gtm_id'] ?? ''),
        'gtm_em_cache' => (function () use ($cfg) {
            $c = strtoupper(preg_replace('/^GTM-/i', '', (string) ($cfg['gtm_id'] ?? '')));
            $f = dirname((string) ($cfg['banco'] ?? '')) . '/rt-gtm-' . $c . '.js';
            return is_file($f) ? date('Y-m-d H:i:s', (int) filemtime($f)) : 'ainda não carregado';
        })(),
        'origens' => (array) ($cfg['origens'] ?? []),
        'banco_gravavel' => rt_db($cfg) !== null,
        'google_configurado' => rt_g_configurado($cfg),
        'google_acoes' => ['lead' => (string) ($cfg['google_acao_lead'] ?? ''), 'whatsapp' => (string) ($cfg['google_acao_whatsapp'] ?? ''),
                           'compra' => (string) ($cfg['google_acao_compra'] ?? '')],
        'openssl' => function_exists('openssl_sign'),
    ],
];

// Teste de controle do Google: validateOnly (prova token, permissão e ID da ação SEM registrar conversão).
if (!empty($_GET['teste_google'])) {
    $tipo = in_array($_GET['teste_google'], ['lead', 'whatsapp', 'compra'], true) ? (string) $_GET['teste_google'] : 'lead';
    $saida['teste_google'] = rt_g_enviar($cfg, $tipo, 'saude-' . rt_uuid(), ['email' => 'teste.rastreio@example.com'], ['gclid' => 'TesteDeValidacao123456'], true, 100.0, 'BRL');
}
// Diagnóstico assíncrono de um envio real: &google_status=<request_id>
if (!empty($_GET['google_status'])) {
    $saida['google_status'] = rt_g_status($cfg, preg_replace('/[^A-Za-z0-9_-]/', '', (string) $_GET['google_status']));
}

if (!empty($_GET['teste'])) {
    if (empty($cfg['test_event_code'])) {
        $saida['teste'] = 'recusado: preencha test_event_code no rastreio-config.php antes de testar';
    } else {
        $ev = [
            'event_name' => 'PageView',
            'event_time' => time(),
            'event_id' => 'saude-' . rt_uuid(),
            'event_source_url' => 'https://' . (rt_hosts($cfg)[0] ?? 'localhost') . '/saude',
            'action_source' => 'website',
            'user_data' => [
                'client_ip_address' => rt_ip(),
                'client_user_agent' => substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? 'saude'), 0, 400),
                'external_id' => [rt_hash('teste-de-controle')],
            ],
        ];
        $saida['teste'] = rt_enviar_meta($cfg, $ev);
    }
}

$db = rt_db($cfg);
if ($db) {
    $q = $db->prepare('SELECT dia, ev, resultado, n FROM contadores WHERE dia >= ? ORDER BY dia DESC, ev');
    $q->execute([date('Y-m-d', time() - 6 * 86400)]);
    $saida['contadores_7_dias'] = $q->fetchAll(PDO::FETCH_ASSOC);

    $saida['ultimos_eventos'] = $db->query('SELECT datetime(ts, "unixepoch", "-3 hours") AS quando, ev, pagina, http, recebidos,
        msg, tem_fbp, tem_fbc, tem_em, tem_ph FROM eventos ORDER BY id DESC LIMIT 20')->fetchAll(PDO::FETCH_ASSOC);

    $saida['ultimos_leads'] = $db->query('SELECT datetime(ts, "unixepoch", "-3 hours") AS quando, pagina, formulario, curso, toque,
        utm_source, utm_campaign, tem_fbclid, tem_gclid, landing, uf, tem_email, tem_telefone FROM leads ORDER BY id DESC LIMIT 20')
        ->fetchAll(PDO::FETCH_ASSOC);

    try {
        $saida['ultimos_google'] = $db->query('SELECT datetime(ts, "unixepoch", "-3 hours") AS quando, tipo, pagina, http, request_id, msg, campos
            FROM google_envios ORDER BY id DESC LIMIT 20')->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        $saida['ultimos_google'] = [];
    }

    $r = $db->query('SELECT COUNT(*) AS total, SUM(recebidos >= 1) AS aceitos FROM eventos WHERE ts > ' . (time() - 7 * 86400))->fetch(PDO::FETCH_ASSOC);
    $total = (int) ($r['total'] ?? 0);
    $saida['aceitos_pela_meta_7d'] = $total ? round(100 * (int) $r['aceitos'] / $total, 1) . '%' : 'sem eventos ainda';
}

echo json_encode($saida, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
