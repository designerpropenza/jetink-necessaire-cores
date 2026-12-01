<?php
/**
 * Google Ads pela Data Manager API (events:ingest), com conta de serviço.
 * Conta de serviço do cliente (usuária Padrão na conta de Ads), com chave
 * própria para este servidor, guardada FORA da pasta pública.
 *
 * Normalização do Google é diferente da Meta: telefone em E.164 COM "+",
 * Gmail sem pontos e sem "+sufixo". Não reaproveitar as funções da Meta.
 */

declare(strict_types=1);

const RT_G_CLIQUES = ['gclid', 'gbraid', 'wbraid'];
const RT_G_CLIQUE_DIAS = 90;

function rt_g_configurado(array $cfg): bool
{
    return !empty($cfg['google_customer_id']) && is_file((string) ($cfg['google_sa_arquivo'] ?? ''));
}

// ---------------------------------------------------------------- clique

/** Grava os cookies de clique pela resposta HTTP (90 dias, mesmo IP do site). */
function rt_g_gravar_cliques(array $cfg, array $params): void
{
    foreach (RT_G_CLIQUES as $p) {
        $v = (string) ($params[$p] ?? '');
        if ($v !== '' && preg_match('/^[A-Za-z0-9_\-.~]{10,500}$/', $v)) {
            rt_set_cookie($cfg, '_krob_' . $p, 'GCL.' . time() . '.' . $v, RT_G_CLIQUE_DIAS, false);
            $_COOKIE['_krob_' . $p] = 'GCL.' . time() . '.' . $v;   // vale já nesta requisição
        }
    }
}

function rt_g_ler_gcl(string $v): ?array
{
    return preg_match('/^GCL\.(\d+)\.(.+)$/', $v, $m) ? ['id' => $m[2], 'quando' => (int) $m[1]] : null;
}

/** Clique mais confiável: cookie do servidor, depois os cookies do gtag (_gcl_aw/_gcl_gb). */
function rt_g_clique(array $params): array
{
    $limite = time() - RT_G_CLIQUE_DIAS * 86400;
    $s = ['gclid' => '', 'gbraid' => '', 'wbraid' => '', 'origem' => 'nenhum'];
    foreach (RT_G_CLIQUES as $p) {
        $c = rt_g_ler_gcl((string) ($_COOKIE['_krob_' . $p] ?? ''));
        if ($c && $c['quando'] >= $limite) { $s[$p] = $c['id']; $s['origem'] = 'cookie_servidor'; }
    }
    foreach (RT_G_CLIQUES as $p) {
        if ($s[$p] === '' && !empty($params[$p])) { $s[$p] = (string) $params[$p]; if ($s['origem'] === 'nenhum') $s['origem'] = 'url'; }
    }
    if ($s['gclid'] === '') {
        $aw = rt_g_ler_gcl((string) ($_COOKIE['_gcl_aw'] ?? ''));
        if ($aw && $aw['quando'] >= $limite) { $s['gclid'] = $aw['id']; if ($s['origem'] === 'nenhum') $s['origem'] = 'gcl_aw'; }
    }
    if ($s['gbraid'] === '') {
        $gb = rt_g_ler_gcl((string) ($_COOKIE['_gcl_gb'] ?? ''));
        if ($gb && $gb['quando'] >= $limite) { $s['gbraid'] = $gb['id']; if ($s['origem'] === 'nenhum') $s['origem'] = 'gcl_gb'; }
    }
    return $s;
}

// ---------------------------------------------------------------- normalização Google

function rt_g_email(string $email): string
{
    $v = rt_minusculo(trim($email));
    $a = strrpos($v, '@');
    if ($a === false || $a < 1 || $a === strlen($v) - 1) return '';
    $u = substr($v, 0, $a); $d = substr($v, $a + 1);
    if ($d === 'gmail.com' || $d === 'googlemail.com') $u = str_replace('.', '', explode('+', $u)[0]);
    return $u !== '' ? $u . '@' . $d : '';
}

function rt_g_telefone(string $tel): string
{
    $bruto = trim($tel);
    if ($bruto === '') return '';
    $d = (string) preg_replace('/\D/', '', $bruto);
    if ($bruto[0] === '+') return (strlen($d) >= 8 && strlen($d) <= 15) ? '+' . $d : '';
    $d = ltrim($d, '0');
    $n = strlen($d);
    if (strpos($d, '55') === 0 && ($n === 12 || $n === 13)) return '+' . $d;
    if ($n === 10 || $n === 11) return '+55' . $d;
    return '';
}

// ---------------------------------------------------------------- token (JWT da conta de serviço)

function rt_g_b64url(string $s): string
{
    return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
}

function rt_g_token(array $cfg): string
{
    $cache = dirname((string) $cfg['banco']) . '/rt-google-token.json';
    if (is_file($cache)) {
        $c = json_decode((string) file_get_contents($cache), true);
        if (!empty($c['valor']) && (int) $c['expira'] > time() + 60) return (string) $c['valor'];
    }
    $conta = json_decode((string) file_get_contents((string) $cfg['google_sa_arquivo']), true);
    if (empty($conta['client_email']) || empty($conta['private_key'])) throw new RuntimeException('chave sem client_email ou private_key');

    $agora = time();
    $jwt = rt_g_b64url((string) json_encode(['alg' => 'RS256', 'typ' => 'JWT'])) . '.' . rt_g_b64url((string) json_encode([
        'iss' => $conta['client_email'], 'scope' => 'https://www.googleapis.com/auth/datamanager',
        'aud' => 'https://oauth2.googleapis.com/token', 'iat' => $agora, 'exp' => $agora + 3600,
    ]));
    if (!openssl_sign($jwt, $assinatura, $conta['private_key'], 'sha256WithRSAEncryption')) throw new RuntimeException('openssl_sign falhou');
    $jwt .= '.' . rt_g_b64url($assinatura);

    $ch = curl_init('https://oauth2.googleapis.com/token');
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8,
        CURLOPT_POSTFIELDS => http_build_query(['grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $jwt])]);
    $resp = (string) curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $d = json_decode($resp, true) ?: [];
    if ($status !== 200 || empty($d['access_token'])) throw new RuntimeException('token ' . $status . ': ' . ($d['error'] ?? '') . ' ' . ($d['error_description'] ?? ''));
    @file_put_contents($cache, (string) json_encode(['valor' => $d['access_token'], 'expira' => $agora + (int) ($d['expires_in'] ?? 3600)]), LOCK_EX);
    @chmod($cache, 0600);
    return (string) $d['access_token'];
}

// ---------------------------------------------------------------- envio

/**
 * $tipo: 'lead', 'whatsapp' ou 'compra' ($valor e $moeda so na compra). Manda clique (gclid/gbraid/wbraid) e, se houver,
 * e-mail e telefone em SHA-256. Devolve [ok, http, request_id, msg, campos]. Sem PII.
 */
function rt_g_enviar(array $cfg, string $tipo, string $eventId, array $campos, array $params, bool $validar = false, float $valor = 0.0, string $moeda = 'BRL'): array
{
    $acao = (string) ($cfg['google_acao_' . $tipo] ?? '');
    if (!rt_g_configurado($cfg) || $acao === '') return ['ok' => false, 'http' => 0, 'request_id' => '', 'msg' => 'google não configurado', 'campos' => []];

    $ids = []; $usados = [];
    $em = rt_g_email((string) ($campos['email'] ?? ''));
    if ($em !== '') { $ids[] = ['emailAddress' => hash('sha256', $em)]; $usados[] = 'email'; }
    $ph = rt_g_telefone((string) ($campos['telefone'] ?? ''));
    if ($ph !== '') { $ids[] = ['phoneNumber' => hash('sha256', $ph)]; $usados[] = 'telefone'; }

    $clique = rt_g_clique($params);
    $ad = [];
    foreach (RT_G_CLIQUES as $p) if ($clique[$p] !== '') { $ad[$p] = $clique[$p]; $usados[] = $p; }

    // Sem clique do Google, o contato de WhatsApp não tem como ser atribuído: não envia.
    if (!$ad && ($tipo === 'whatsapp' || !$ids)) return ['ok' => false, 'http' => 0, 'request_id' => '', 'msg' => 'sem clique do Google', 'campos' => $usados];

    $evento = [
        'transactionId' => substr($eventId, 0, 100),
        'eventTimestamp' => gmdate('Y-m-d\TH:i:s\Z'),
        'eventSource' => 'WEB',
    ];
    if ($ad) $evento['adIdentifiers'] = $ad;
    if ($tipo === 'compra' && $valor > 0) { $evento['conversionValue'] = round($valor, 2); $evento['currency'] = $moeda ?: 'BRL'; }
    if ($ids) $evento['userData'] = ['userIdentifiers' => $ids];

    $destino = [
        'operatingAccount' => ['accountType' => 'GOOGLE_ADS', 'accountId' => preg_replace('/\D/', '', (string) $cfg['google_customer_id'])],
        'productDestinationId' => $acao,
    ];
    if (!empty($cfg['google_login_customer_id'])) {
        $destino['loginAccount'] = ['accountType' => 'GOOGLE_ADS', 'accountId' => preg_replace('/\D/', '', (string) $cfg['google_login_customer_id'])];
    }
    $corpo = [
        'destinations' => [$destino], 'encoding' => 'HEX',
        'consent' => ['adUserData' => 'CONSENT_GRANTED', 'adPersonalization' => 'CONSENT_GRANTED'],
        'validateOnly' => $validar || !empty($cfg['google_validate_only']),
        'events' => [$evento],
    ];

    try {
        $token = rt_g_token($cfg);
        $ch = curl_init('https://datamanager.googleapis.com/v1/events:ingest');
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_TIMEOUT => 10,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $token, 'Content-Type: application/json'],
            CURLOPT_POSTFIELDS => (string) json_encode($corpo, JSON_UNESCAPED_SLASHES)]);
        $resp = (string) curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $erro = curl_error($ch);
        curl_close($ch);
        if ($resp === '' && $erro !== '') return ['ok' => false, 'http' => 0, 'request_id' => '', 'msg' => 'curl: ' . $erro, 'campos' => $usados];
        $d = json_decode($resp, true) ?: [];
        if ($status !== 200) {
            $msg = trim(($d['error']['status'] ?? '') . ' ' . ($d['error']['message'] ?? $resp));
            $viol = [];
            foreach ($d['error']['details'] ?? [] as $det) {
                foreach ($det['fieldViolations'] ?? [] as $v) $viol[] = ($v['field'] ?? '') . ': ' . ($v['reason'] ?? '') . ' ' . ($v['description'] ?? '');
            }
            if ($viol) $msg .= ' | ' . implode('; ', $viol);
            error_log('[rt] Google recusou ' . $tipo . ': HTTP ' . $status . ' ' . substr($msg, 0, 300));
            return ['ok' => false, 'http' => $status, 'request_id' => '', 'msg' => substr($msg, 0, 400), 'campos' => $usados];
        }
        $avisos = array_map(function ($w) { return $w['reason'] ?? $w['description'] ?? ''; }, $d['fieldWarnings'] ?? []);
        return ['ok' => true, 'http' => 200, 'request_id' => (string) ($d['requestId'] ?? ''),
                'msg' => ($corpo['validateOnly'] ? 'validateOnly ' : '') . ($avisos ? 'avisos: ' . implode('; ', $avisos) : 'recebido') . ' · clique ' . $clique['origem'],
                'campos' => $usados];
    } catch (Throwable $e) {
        error_log('[rt] Google erro: ' . $e->getMessage());
        return ['ok' => false, 'http' => 0, 'request_id' => '', 'msg' => substr($e->getMessage(), 0, 300), 'campos' => $usados];
    }
}

/** Diagnóstico assíncrono do envio (o 200 do ingest não prova conversão registrada). */
function rt_g_status(array $cfg, string $requestId): array
{
    try {
        $ch = curl_init('https://datamanager.googleapis.com/v1/requestStatus:retrieve?requestId=' . rawurlencode($requestId));
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8, CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . rt_g_token($cfg)]]);
        $resp = (string) curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return ['http' => $status, 'resposta' => json_decode($resp, true) ?: $resp];
    } catch (Throwable $e) {
        return ['http' => 0, 'resposta' => $e->getMessage()];
    }
}

function rt_g_registrar(array $cfg, string $tipo, string $eventId, string $url, array $r): void
{
    try {
        $db = rt_db($cfg);
        if (!$db) return;
        $db->exec('CREATE TABLE IF NOT EXISTS google_envios (id INTEGER PRIMARY KEY, ts INTEGER, tipo TEXT, event_id TEXT, pagina TEXT,
            http INTEGER, request_id TEXT, msg TEXT, campos TEXT)');
        $st = $db->prepare('INSERT INTO google_envios (ts, tipo, event_id, pagina, http, request_id, msg, campos) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        $st->execute([time(), $tipo, $eventId, substr((string) parse_url($url, PHP_URL_PATH), 0, 200), $r['http'], $r['request_id'], $r['msg'], implode(',', $r['campos'])]);
    } catch (Throwable $e) {
        error_log('[rt] google registro: ' . $e->getMessage());
    }
}
