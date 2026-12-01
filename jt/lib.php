<?php
/**
 * Funções do rastreamento. Não tem saída própria; o .htaccess bloqueia
 * acesso direto a este arquivo.
 */

declare(strict_types=1);

const RT_DIAS_COOKIE = 400;
const RT_DIAS_PRIMEIRO_TOQUE = 90;
const RT_LEADS_POR_JANELA = 5;
const RT_JANELA_S = 600;

// ======================================================================
// Configuração
// ======================================================================

function rt_config(): ?array
{
    static $cfg = null;
    if ($cfg !== null) return $cfg ?: null;

    // Procura fora da pasta pública (prioridade) ou na raiz da pasta pública (protegido por .htaccess)
    $caminhos = [
        dirname(__DIR__, 2) . '/rastreio-config.php',
        dirname(__DIR__, 3) . '/rastreio-config.php',
        dirname(__DIR__, 1) . '/rastreio-config.php',
        __DIR__ . '/rastreio-config.php',
    ];
    foreach ($caminhos as $c) {
        if (is_file($c)) {
            $lido = require $c;
            if (is_array($lido)) {
                $cfg = $lido;
                return $cfg;
            }
        }
    }
    error_log('[rt] rastreio-config.php não encontrado fora da pasta pública');
    $cfg = [];
    return null;
}

function rt_token_ok(array $cfg): bool
{
    $t = (string) ($cfg['capi_token'] ?? '');
    return strlen($t) > 40 && strpos($t, 'COLE') === false;
}

// ======================================================================
// Segurança da requisição
// ======================================================================

function rt_hosts(array $cfg): array
{
    $h = [];
    foreach ((array) ($cfg['origens'] ?? []) as $o) {
        $host = parse_url((string) $o, PHP_URL_HOST);
        if ($host) $h[] = strtolower($host);
    }
    return $h;
}

/** CORS para o motor/checkout em subdominio: responde a origem exata, com credenciais. */
function rt_cors(array $cfg): void
{
    $origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
    $origens = array_map('strtolower', (array) ($cfg['origens'] ?? []));
    if ($origin !== '' && in_array(strtolower($origin), $origens, true)) {
        header('Access-Control-Allow-Origin: ' . $origin);
        header('Access-Control-Allow-Credentials: true');
        header('Access-Control-Allow-Methods: POST, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type');
        header('Vary: Origin');
    }
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
        http_response_code(204);
        exit;
    }
}

function rt_origem_ok(array $cfg): bool
{
    $origens = array_map('strtolower', (array) ($cfg['origens'] ?? []));
    $origin = strtolower((string) ($_SERVER['HTTP_ORIGIN'] ?? ''));
    if ($origin !== '') return in_array($origin, $origens, true);

    // Sem Origin (alguns navegadores em POST same-origin): cai para o Referer.
    $ref = (string) ($_SERVER['HTTP_REFERER'] ?? '');
    $host = strtolower((string) parse_url($ref, PHP_URL_HOST));
    return $host !== '' && in_array($host, rt_hosts($cfg), true);
}

function rt_url_do_site(string $url, array $cfg): ?string
{
    $p = parse_url($url);
    if (!$p || empty($p['host']) || !in_array(strtolower($p['host']), rt_hosts($cfg), true)) return null;
    $limpa = 'https://' . strtolower($p['host']) . ($p['path'] ?? '/');
    if (!empty($p['query'])) $limpa .= '?' . $p['query'];
    return substr($limpa, 0, 1000);
}

function rt_params_da_url(string $url): array
{
    $q = (string) parse_url($url, PHP_URL_QUERY);
    parse_str($q, $p);
    $out = [];
    foreach (['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'fbclid', 'gclid', 'gbraid', 'wbraid'] as $k) {
        if (isset($p[$k]) && is_string($p[$k]) && $p[$k] !== '') $out[$k] = substr($p[$k], 0, 255);
    }
    return $out;
}

function rt_ip(): string
{
    $remoto = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    $publico = filter_var($remoto, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
    if ($publico) return $remoto;
    // Atrás de proxy interno: usa o primeiro IP do X-Forwarded-For.
    $xff = explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''));
    $primeiro = trim($xff[0] ?? '');
    return filter_var($primeiro, FILTER_VALIDATE_IP) ? $primeiro : $remoto;
}

// ======================================================================
// Identificação (cookies gravados pelo servidor)
// ======================================================================

function rt_uuid(): string
{
    $b = random_bytes(16);
    $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
    $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
}

function rt_set_cookie(array $cfg, string $nome, string $valor, int $dias, bool $httpOnly): void
{
    $opts = [
        'expires' => time() + $dias * 86400,
        'path' => '/',
        'secure' => true,
        'httponly' => $httpOnly,
        'samesite' => 'Lax',
    ];
    $dom = (string) ($cfg['dominio_cookie'] ?? '');
    if ($dom !== '') $opts['domain'] = $dom;
    setcookie($nome, $valor, $opts);
}

function rt_identificar(array $cfg, array $params, string $url, bool $pode): array
{
    $ms = (string) (int) round(microtime(true) * 1000);

    $eid = (string) ($_COOKIE['_rt_eid'] ?? '');
    if (!preg_match('/^[a-f0-9-]{36}$/', $eid)) $eid = rt_uuid();

    $fbp = (string) ($_COOKIE['_fbp'] ?? '');
    if (!preg_match('/^fb\.\d\.\d{10,13}\.\d+$/', $fbp)) $fbp = 'fb.1.' . $ms . '.' . random_int(1000000000, 2147483647);

    $fbc = (string) ($_COOKIE['_fbc'] ?? '');
    if (!preg_match('/^fb\.\d\.\d{10,13}\..+$/', $fbc)) $fbc = '';
    if (!empty($params['fbclid'])) {
        $sufixo = '.' . $params['fbclid'];
        if ($fbc === '' || substr($fbc, -strlen($sufixo)) !== $sufixo) $fbc = 'fb.1.' . $ms . $sufixo;
    }

    // Primeiro toque: só grava se ainda não existe e a URL traz origem de campanha.
    $ft = rt_ler_primeiro_toque();
    $novoFt = null;
    if (!$ft && array_intersect_key($params, array_flip(['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'fbclid', 'gclid', 'gbraid', 'wbraid']))) {
        $novoFt = [
            's' => $params['utm_source'] ?? '', 'm' => $params['utm_medium'] ?? '',
            'c' => $params['utm_campaign'] ?? '', 't' => $params['utm_term'] ?? '',
            'n' => $params['utm_content'] ?? '',
            'g' => !empty($params['gclid']) || !empty($params['gbraid']) || !empty($params['wbraid']) ? 1 : 0,
            'f' => !empty($params['fbclid']) ? 1 : 0,
            'lp' => substr((string) parse_url($url, PHP_URL_PATH), 0, 200),
            'ts' => time(),
        ];
        $ft = $novoFt;
    }

    if (!$pode) return ['eid' => '', 'fbp' => '', 'fbc' => '', 'ft' => $ft];

    rt_set_cookie($cfg, '_rt_eid', $eid, RT_DIAS_COOKIE, true);
    rt_set_cookie($cfg, '_fbp', $fbp, RT_DIAS_COOKIE, false);
    if ($fbc !== '') rt_set_cookie($cfg, '_fbc', $fbc, RT_DIAS_COOKIE, false);
    if ($novoFt) {
        $b64 = rtrim(strtr(base64_encode((string) json_encode($novoFt)), '+/', '-_'), '=');
        rt_set_cookie($cfg, '_rt_ft', $b64, RT_DIAS_PRIMEIRO_TOQUE, true);
    }
    return ['eid' => $eid, 'fbp' => $fbp, 'fbc' => $fbc, 'ft' => $ft];
}

function rt_ler_primeiro_toque(): ?array
{
    $v = (string) ($_COOKIE['_rt_ft'] ?? '');
    if ($v === '' || strlen($v) > 2000) return null;
    $j = json_decode((string) base64_decode(strtr($v, '-_', '+/')), true);
    return is_array($j) ? $j : null;
}

// ======================================================================
// Resposta rápida: o envio à Meta acontece depois que o navegador já recebeu
// ======================================================================

function rt_responder(string $corpo): void
{
    ignore_user_abort(true);
    header('Content-Length: ' . strlen($corpo));
    header('Connection: close');
    echo $corpo;
    if (function_exists('litespeed_finish_request')) {
        litespeed_finish_request();
    } elseif (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
    } else {
        @ob_end_flush();
        flush();
    }
}

// ======================================================================
// Normalização e hash (correspondência avançada)
// ======================================================================

function rt_minusculo(string $s): string
{
    return function_exists('mb_strtolower') ? mb_strtolower($s, 'UTF-8') : strtolower($s);
}

function rt_sem_acento(string $s): string
{
    // Mapa fixo: não depende de intl/iconv, que variam entre hospedagens.
    return strtr($s, [
        'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a',
        'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
        'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i',
        'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o',
        'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u',
        'ç' => 'c', 'ñ' => 'n',
    ]);
}

function rt_so_letras(string $s): string
{
    return (string) preg_replace('/[^a-z]/', '', rt_sem_acento(rt_minusculo(trim($s))));
}

function rt_norm_email(string $s): string
{
    $e = rt_minusculo(trim($s));
    return filter_var($e, FILTER_VALIDATE_EMAIL) ? $e : '';
}

function rt_norm_telefone(string $s): string
{
    $d = ltrim((string) preg_replace('/\D/', '', $s), '0');
    if (strlen($d) === 10 || strlen($d) === 11) return '55' . $d;      // DDD + número, sem DDI
    if ((strlen($d) === 12 || strlen($d) === 13) && strpos($d, '55') === 0) return $d;
    return strlen($d) >= 8 ? $d : '';
}

function rt_norm_uf(string $s): string
{
    static $ufs = [
        'acre' => 'ac', 'alagoas' => 'al', 'amapa' => 'ap', 'amazonas' => 'am', 'bahia' => 'ba',
        'ceara' => 'ce', 'distritofederal' => 'df', 'espiritosanto' => 'es', 'goias' => 'go',
        'maranhao' => 'ma', 'matogrosso' => 'mt', 'matogrossodosul' => 'ms', 'minasgerais' => 'mg',
        'para' => 'pa', 'paraiba' => 'pb', 'parana' => 'pr', 'pernambuco' => 'pe', 'piaui' => 'pi',
        'riodejaneiro' => 'rj', 'riograndedonorte' => 'rn', 'riograndedosul' => 'rs', 'rondonia' => 'ro',
        'roraima' => 'rr', 'santacatarina' => 'sc', 'saopaulo' => 'sp', 'sergipe' => 'se', 'tocantins' => 'to',
    ];
    $v = rt_so_letras($s);
    if (strlen($v) === 2 && in_array($v, $ufs, true)) return $v;
    return $ufs[$v] ?? '';
}

function rt_hash(string $v): string
{
    return hash('sha256', $v);
}

function rt_texto($v, int $max): string
{
    $s = trim((string) preg_replace('/[\x00-\x1F\x7F]/u', ' ', strip_tags((string) $v)));
    return function_exists('mb_substr') ? mb_substr($s, 0, $max, 'UTF-8') : substr($s, 0, $max);
}

function rt_user_data(array $cookies, array $campos, string $ip, bool $pode): array
{
    $ud = [
        'client_ip_address' => $ip,
        'client_user_agent' => substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 400),
        'country' => [rt_hash('br')],
    ];
    if ($pode) {
        if ($cookies['fbp'] !== '') $ud['fbp'] = $cookies['fbp'];
        if ($cookies['fbc'] !== '') $ud['fbc'] = $cookies['fbc'];
        if ($cookies['eid'] !== '') $ud['external_id'] = [rt_hash($cookies['eid'])];
    }

    $em = rt_norm_email((string) ($campos['email'] ?? ''));
    if ($em !== '') $ud['em'] = [rt_hash($em)];

    $ph = rt_norm_telefone((string) ($campos['telefone'] ?? ''));
    if ($ph !== '') $ud['ph'] = [rt_hash($ph)];

    $partes = preg_split('/\s+/', trim((string) ($campos['nome'] ?? ''))) ?: [];
    $partes = array_values(array_filter(array_map('rt_so_letras', $partes)));
    if (count($partes) >= 1) $ud['fn'] = [rt_hash($partes[0])];
    if (count($partes) >= 2) $ud['ln'] = [rt_hash($partes[count($partes) - 1])];

    $ct = rt_so_letras((string) ($campos['cidade'] ?? ''));
    if ($ct !== '') $ud['ct'] = [rt_hash($ct)];

    $st = rt_norm_uf((string) ($campos['estado'] ?? ''));
    if ($st !== '') $ud['st'] = [rt_hash($st)];

    return $ud;
}

// ======================================================================
// Meta: API de Conversões
// ======================================================================

function rt_enviar_meta(array $cfg, array $evento): array
{
    if (!rt_token_ok($cfg)) return ['ok' => false, 'http' => 0, 'recebidos' => 0, 'msg' => 'token ausente em rastreio-config.php'];
    if (!function_exists('curl_init')) return ['ok' => false, 'http' => 0, 'recebidos' => 0, 'msg' => 'extensão curl indisponível'];

    $versao = (string) ($cfg['graph_versao'] ?? 'v21.0');
    $url = 'https://graph.facebook.com/' . $versao . '/' . rawurlencode((string) $cfg['pixel_id']) . '/events';
    $post = [
        'data' => json_encode([$evento], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        'access_token' => (string) $cfg['capi_token'],
    ];
    if (!empty($cfg['test_event_code'])) $post['test_event_code'] = (string) $cfg['test_event_code'];

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query($post),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_TIMEOUT => 8,
    ]);
    $corpo = curl_exec($ch);
    $http = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $erroCurl = curl_error($ch);
    curl_close($ch);

    if ($corpo === false) return ['ok' => false, 'http' => 0, 'recebidos' => 0, 'msg' => 'curl: ' . $erroCurl];

    $j = json_decode((string) $corpo, true) ?: [];
    $recebidos = (int) ($j['events_received'] ?? 0);
    // A Meta responde 200 e reclama em "messages": registrar, não ignorar.
    $msg = '';
    if (!empty($j['messages'])) $msg = json_encode($j['messages'], JSON_UNESCAPED_UNICODE);
    if (!empty($j['error'])) $msg = (string) ($j['error']['message'] ?? 'erro') . ' (code ' . ($j['error']['code'] ?? '?') . ')';

    $ok = $http === 200 && $recebidos >= 1;
    if (!$ok) error_log('[rt] Meta recusou ' . $evento['event_name'] . ': HTTP ' . $http . ' ' . substr($msg, 0, 300));
    return ['ok' => $ok, 'http' => $http, 'recebidos' => $recebidos, 'msg' => substr($msg, 0, 500)];
}

// ======================================================================
// Banco (SQLite fora da pasta pública). Nada de PII aqui.
// ======================================================================

function rt_db(array $cfg): ?PDO
{
    static $pdo = null;
    if ($pdo) return $pdo;
    $arq = (string) ($cfg['banco'] ?? '');
    if ($arq === '') return null;
    try {
        $pdo = new PDO('sqlite:' . $arq, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('PRAGMA busy_timeout = 3000');
        $pdo->exec('CREATE TABLE IF NOT EXISTS contadores (dia TEXT, ev TEXT, resultado TEXT, n INTEGER, PRIMARY KEY (dia, ev, resultado))');
        $pdo->exec('CREATE TABLE IF NOT EXISTS eventos (id INTEGER PRIMARY KEY, ts INTEGER, ev TEXT, event_id TEXT, pagina TEXT,
            http INTEGER, recebidos INTEGER, msg TEXT, tem_fbp INTEGER, tem_fbc INTEGER, tem_em INTEGER, tem_ph INTEGER)');
        $pdo->exec('CREATE TABLE IF NOT EXISTS leads (id INTEGER PRIMARY KEY, ts INTEGER, event_id TEXT, pagina TEXT, formulario TEXT,
            curso TEXT, toque TEXT, utm_source TEXT, utm_medium TEXT, utm_campaign TEXT, utm_term TEXT, utm_content TEXT,
            tem_fbclid INTEGER, tem_gclid INTEGER, landing TEXT, uf TEXT, tem_email INTEGER, tem_telefone INTEGER)');
        $pdo->exec('CREATE TABLE IF NOT EXISTS rl (ip TEXT, ts INTEGER)');
        if (random_int(1, 200) === 1) {
            $pdo->exec('DELETE FROM eventos WHERE ts < ' . (time() - 90 * 86400));
            $pdo->exec('DELETE FROM rl WHERE ts < ' . (time() - 3600));
        }
        return $pdo;
    } catch (Throwable $e) {
        error_log('[rt] banco: ' . $e->getMessage());
        return null;
    }
}

function rt_contar(array $cfg, string $ev, string $resultado): void
{
    try {
        $db = rt_db($cfg);
        if (!$db) return;
        $st = $db->prepare('INSERT INTO contadores (dia, ev, resultado, n) VALUES (?, ?, ?, 1)
            ON CONFLICT(dia, ev, resultado) DO UPDATE SET n = n + 1');
        $st->execute([date('Y-m-d'), $ev, $resultado]);
    } catch (Throwable $e) {
        error_log('[rt] contar: ' . $e->getMessage());
    }
}

function rt_registrar_evento(array $cfg, string $ev, string $id, string $url, array $resp, array $ud): void
{
    try {
        $db = rt_db($cfg);
        if (!$db) return;
        $st = $db->prepare('INSERT INTO eventos (ts, ev, event_id, pagina, http, recebidos, msg, tem_fbp, tem_fbc, tem_em, tem_ph)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $st->execute([time(), $ev, $id, substr((string) parse_url($url, PHP_URL_PATH), 0, 200), $resp['http'], $resp['recebidos'], $resp['msg'],
            isset($ud['fbp']) ? 1 : 0, isset($ud['fbc']) ? 1 : 0, isset($ud['em']) ? 1 : 0, isset($ud['ph']) ? 1 : 0]);
    } catch (Throwable $e) {
        error_log('[rt] evento: ' . $e->getMessage());
    }
}

function rt_registrar_lead(array $cfg, string $id, string $url, array $campos, array $cookies, array $params, string $curso, string $form): void
{
    try {
        $db = rt_db($cfg);
        if (!$db) return;
        // Atribuição copiada para o lead: primeiro toque se existir, senão a URL atual.
        $ft = $cookies['ft'] ?? null;
        $origem = $ft ? [
            'toque' => 'primeiro', 's' => $ft['s'] ?? '', 'm' => $ft['m'] ?? '', 'c' => $ft['c'] ?? '',
            't' => $ft['t'] ?? '', 'n' => $ft['n'] ?? '', 'f' => (int) ($ft['f'] ?? 0), 'g' => (int) ($ft['g'] ?? 0), 'lp' => $ft['lp'] ?? '',
        ] : [
            'toque' => 'atual', 's' => $params['utm_source'] ?? '', 'm' => $params['utm_medium'] ?? '', 'c' => $params['utm_campaign'] ?? '',
            't' => $params['utm_term'] ?? '', 'n' => $params['utm_content'] ?? '', 'f' => !empty($params['fbclid']) ? 1 : 0,
            'g' => !empty($params['gclid']) ? 1 : 0, 'lp' => (string) parse_url($url, PHP_URL_PATH),
        ];
        if ($origem['f'] === 0 && $cookies['fbc'] !== '') $origem['f'] = 1;

        $st = $db->prepare('INSERT INTO leads (ts, event_id, pagina, formulario, curso, toque, utm_source, utm_medium, utm_campaign,
            utm_term, utm_content, tem_fbclid, tem_gclid, landing, uf, tem_email, tem_telefone)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $st->execute([time(), $id, substr((string) parse_url($url, PHP_URL_PATH), 0, 200), rt_texto($form, 80), rt_texto($curso, 150),
            $origem['toque'], $origem['s'], $origem['m'], $origem['c'], $origem['t'], $origem['n'], $origem['f'], $origem['g'],
            substr((string) $origem['lp'], 0, 200), rt_norm_uf((string) ($campos['estado'] ?? '')),
            rt_norm_email((string) ($campos['email'] ?? '')) !== '' ? 1 : 0,
            rt_norm_telefone((string) ($campos['telefone'] ?? '')) !== '' ? 1 : 0]);
    } catch (Throwable $e) {
        error_log('[rt] lead: ' . $e->getMessage());
    }
}

function rt_limitado(array $cfg, string $ip): bool
{
    try {
        $db = rt_db($cfg);
        if (!$db) return false;
        $h = substr(rt_hash($ip . '|rl'), 0, 16);
        $st = $db->prepare('SELECT COUNT(*) FROM rl WHERE ip = ? AND ts > ?');
        $st->execute([$h, time() - RT_JANELA_S]);
        if ((int) $st->fetchColumn() >= RT_LEADS_POR_JANELA) return true;
        $db->prepare('INSERT INTO rl (ip, ts) VALUES (?, ?)')->execute([$h, time()]);
        return false;
    } catch (Throwable $e) {
        error_log('[rt] limite: ' . $e->getMessage());
        return false;
    }
}
