<?php
/**
 * Preferências de privacidade (legítimo interesse com oposição).
 * Grava o cookie de privacidade PELO SERVIDOR: cookie gravado por JavaScript
 * morre em 7 dias no Safari, e a oposição da pessoa se perderia.
 *
 * Chamado pelo aviso ("Entendi") e pelo botão "Salvar" do bloco "Suas preferências".
 * Corpo: {"medicao":1|0, "anuncios":1|0, "origem":"entendi"|"preferencias"}
 * Depois da resposta, o site envia ao dataLayer {event:'privacidade_atualizada'}.
 * Quando uma categoria é desligada, expira também os cookies dela
 * (inclusive os HttpOnly, que o navegador não consegue apagar sozinho).
 */

declare(strict_types=1);

require __DIR__ . '/lib.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');
header('X-Robots-Tag: noindex');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    echo '{"ok":false,"error":"method_not_allowed"}';
    exit;
}

$cfg = rt_config();
if ($cfg) rt_cors($cfg);
if (!$cfg || !rt_origem_ok($cfg)) {
    http_response_code(403);
    echo '{"ok":false}';
    exit;
}

$in = json_decode((string) file_get_contents('php://input', false, null, 0, 2048), true);
if (!is_array($in)) $in = [];
$medicao = !empty($in['medicao']) ? 1 : 0;
$anuncios = !empty($in['anuncios']) ? 1 : 0;
$origem = ($in['origem'] ?? '') === 'entendi' ? 'entendi' : 'preferencias';
$versao = (string) ($cfg['privacidade_versao'] ?? date('Y-m-d'));
$dominio = (string) ($cfg['dominio_cookie'] ?? '');

$valor = 'v=' . $versao . '&medicao=' . $medicao . '&anuncios=' . $anuncios;
$cookiePriv = (string) ($cfg['cookie_privacidade'] ?? 'privacidade_site');
header('Set-Cookie: ' . $cookiePriv . '=' . $valor . '; Max-Age=31536000; Path=/' . ($dominio ? '; Domain=' . $dominio : '') . '; Secure; SameSite=Lax', false);

function rt_expirar(string $nome, string $dominio): void
{
    // Nas duas variações: com domínio (.cliente.com.br) e só no host.
    header('Set-Cookie: ' . $nome . '=; Max-Age=0; Path=/' . ($dominio ? '; Domain=' . $dominio : '') . '; Secure; SameSite=Lax', false);
    header('Set-Cookie: ' . $nome . '=; Max-Age=0; Path=/; Secure; SameSite=Lax', false);
}

if (!$anuncios) {
    foreach (['_fbp', '_fbc', '_rt_eid', '_rt_ft', '_rt_gclid', '_rt_gbraid', '_rt_wbraid', '_gcl_au', '_gcl_aw', '_gcl_gb', '_gcl_dc'] as $c) {
        rt_expirar($c, $dominio);
    }
}
if (!$medicao) {
    $ga = preg_replace('/^G-/', '', (string) ($cfg['ga4_measurement_id'] ?? ''));
    foreach (array_filter(['_ga', $ga ? '_ga_' . $ga : '', '_clck', '_clsk']) as $c) {
        rt_expirar($c, $dominio);
    }
}

// Registro anônimo das mudanças: prova de que a oposição foi atendida. Sem IP, sem dado pessoal.
try {
    $db = rt_db($cfg);
    if ($db) {
        $db->exec('CREATE TABLE IF NOT EXISTS preferencias (id INTEGER PRIMARY KEY, ts INTEGER, medicao INTEGER, anuncios INTEGER, versao TEXT, origem TEXT)');
        $db->prepare('INSERT INTO preferencias (ts, medicao, anuncios, versao, origem) VALUES (?, ?, ?, ?, ?)')
           ->execute([time(), $medicao, $anuncios, $versao, $origem]);
    }
} catch (Throwable $e) {
    error_log('[rt] preferencias: ' . $e->getMessage());
}

echo json_encode(['ok' => true, 'medicao' => $medicao, 'anuncios' => $anuncios]);
