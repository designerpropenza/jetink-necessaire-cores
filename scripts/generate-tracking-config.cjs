/**
 * Script de Automação de CI/CD Agnóstico (skill trackeamento-gtm)
 *
 * Gera em tempo de build/deploy no GitHub Actions:
 *   1. build/tracking-config/rastreio-config.php (e google-sa.json) fora da pasta pública
 *   2. assets/tracking-env.js com as variáveis públicas do Environment
 *   3. Injeta o GTM_ID (sem prefixo GTM-) nos HTMLs do runner antes do upload FTP
 *
 * Nenhum segredo ou ID específico fica fixo no repositório.
 */

const fs = require('fs');
const path = require('path');

function phpEscape(value) {
  return String(value ?? '')
    .replace(/\\/g, '\\\\')
    .replace(/'/g, "\\'");
}

function envStr(name, fallback = '') {
  const val = String(process.env[name] ?? '').trim();
  return val || fallback;
}

const gtmIdRaw = envStr('GTM_ID', 'GTM-XXXXXXX');
const gtmCode = gtmIdRaw.replace(/^GTM-/i, '');
const gtmId = phpEscape(gtmIdRaw);

const metaPixelId = phpEscape(envStr('META_PIXEL_ID'));
const ga4Id = phpEscape(envStr('GA4_MEASUREMENT_ID'));
const capiToken = phpEscape(envStr('META_CAPI_TOKEN', 'COLE_O_TOKEN_AQUI'));
const testEventCode = phpEscape(envStr('META_TEST_EVENT_CODE'));
const n8nWebhook = phpEscape(envStr('N8N_WEBHOOK_URL', 'COLE_A_URL_DO_WEBHOOK'));
const n8nWebhookMotor = phpEscape(envStr('N8N_WEBHOOK_MOTOR'));
const n8nSegredo = phpEscape(envStr('N8N_SEGREDO'));
const chaveSaude = phpEscape(envStr('CHAVE_SAUDE', 'troque-por-uma-frase-longa-segura'));

const endpointDir = envStr('ENDPOINT_DIR', 'jt').replace(/[^a-zA-Z0-9_-]/g, '') || 'jt';
const cookieSigla = envStr('COOKIE_SIGLA', 'jt').replace(/[^a-zA-Z0-9_]/g, '') || 'jt';
const cookieDominio = phpEscape(envStr('COOKIE_DOMINIO'));
const cookiePrivacidade = phpEscape(envStr('COOKIE_PRIVACIDADE', 'privacidade_site'));
const privacidadeVersao = phpEscape(envStr('PRIVACIDADE_VERSAO', '2026-12-01'));
const categoriaConteudo = phpEscape(envStr('CATEGORIA_CONTEUDO'));

const formId = envStr('FORM_ID', 'lista_vip');
const formName = envStr('FORM_NAME', 'Lista VIP');
const whatsappNumero = envStr('WHATSAPP_NUMERO').replace(/\D/g, '');

// Google Ads (Data Manager API)
const googleCustomerId = phpEscape(envStr('GOOGLE_CUSTOMER_ID'));
const googleLoginCustomerId = phpEscape(envStr('GOOGLE_LOGIN_CUSTOMER_ID'));
const googleAcaoLead = phpEscape(envStr('GOOGLE_ACAO_LEAD'));
const googleAcaoWhatsapp = phpEscape(envStr('GOOGLE_ACAO_WHATSAPP'));
const googleAcaoCompra = phpEscape(envStr('GOOGLE_ACAO_COMPRA'));
const googleSaJson = envStr('GOOGLE_SA_JSON');

// Origens permitidas
const origensRaw = process.env.ORIGENS_PERMITIDAS || '';
const origens = origensRaw
  ? origensRaw.split(',').map((o) => o.trim()).filter(Boolean)
  : [];

const origensPhp = origens.length
  ? origens.map((o) => `        '${phpEscape(o)}',`).join('\n')
  : `        // Configure ORIGENS_PERMITIDAS nas Variables do GitHub Actions\n        'http://localhost:3000',\n        'http://localhost:5173',`;

const configContent = `<?php
/**
 * Configuração do rastreamento (skill trackeamento-gtm)
 * Gerado automaticamente via GitHub Actions (Secrets / Variables)
 */

return [
    // ------------------------------------------------------------ Site & Contêiner
    'gtm_id' => '${gtmId}',
    'dominio_cookie' => '${cookieDominio}',
    'origens' => [
${origensPhp}
    ],
    'ga4_measurement_id' => '${ga4Id}',
    'categoria_conteudo' => '${categoriaConteudo}',

    // ------------------------------------------------------------ Meta Ads (CAPI)
    'pixel_id' => '${metaPixelId}',
    'capi_token' => '${capiToken}',
    'test_event_code' => '${testEventCode}',
    'graph_versao' => 'v21.0',

    // ------------------------------------------------------------ Leads (n8n / CRM)
    'n8n_webhook_lead' => '${n8nWebhook}',
    'n8n_webhook_motor' => '${n8nWebhookMotor}',
    'n8n_segredo' => '${n8nSegredo}',

    // ------------------------------------------------------------ LGPD & Privacidade
    'cookie_privacidade' => '${cookiePrivacidade}',
    'privacidade_versao' => '${privacidadeVersao}',

    // ------------------------------------------------------------ Banco local e Diagnóstico de Saúde
    'banco' => __DIR__ . '/rastreio-dados.sqlite',
    'chave_saude' => '${chaveSaude}',

    // ------------------------------------------------------------ Google Ads (Data Manager API)
    'google_sa_arquivo' => __DIR__ . '/google-sa.json',
    'google_customer_id' => '${googleCustomerId}',
    'google_login_customer_id' => '${googleLoginCustomerId}',
    'google_acao_lead' => '${googleAcaoLead}',
    'google_acao_whatsapp' => '${googleAcaoWhatsapp}',
    'google_acao_compra' => '${googleAcaoCompra}',
    'google_validate_only' => false,
];
`;

const rootDir = path.resolve(__dirname, '..');
const buildConfigDir = path.join(rootDir, 'build', 'tracking-config');

// 1. Gera fora da pasta pública (build/tracking-config/) para upload FTP acima de public_html
fs.mkdirSync(buildConfigDir, { recursive: true });
const configPath = path.join(buildConfigDir, 'rastreio-config.php');
fs.writeFileSync(configPath, configContent.trim() + '\n', 'utf8');
console.log(`✓ [trackeamento-gtm] Gerado: ${configPath}`);

if (googleSaJson.trim()) {
  const saPath = path.join(buildConfigDir, 'google-sa.json');
  fs.writeFileSync(saPath, googleSaJson.trim() + '\n', 'utf8');
  console.log(`✓ [trackeamento-gtm] Gerado: ${saPath}`);
}

// 2. Gera assets/tracking-env.js para o frontend ler configurações públicas do Environment
const trackingEnv = {
  endpointDir,
  cookieSigla,
  cookiePrivacidade: String(process.env.COOKIE_PRIVACIDADE || 'privacidade_site'),
  cookieDominio: String(process.env.COOKIE_DOMINIO || ''),
  formId,
  formName,
  whatsappNumero
};

const trackingEnvPath = path.join(rootDir, 'assets', 'tracking-env.js');
fs.writeFileSync(
  trackingEnvPath,
  `// Gerado automaticamente pelo CI/CD (vars do Environment)\nwindow.__TRACKING_CONFIG__ = ${JSON.stringify(trackingEnv, null, 2)};\n`,
  'utf8'
);
console.log(`✓ [trackeamento-gtm] Atualizado: ${trackingEnvPath}`);

// 3. Injeta GTM_ID nos HTMLs do runner (sem alterar o repositório Git)
const htmlFiles = [
  path.join(rootDir, 'index.html'),
  path.join(rootDir, 'necessaire.html'),
  path.join(rootDir, 'politica-de-privacidade', 'index.html')
];

for (const file of htmlFiles) {
  if (!fs.existsSync(file)) continue;
  let html = fs.readFileSync(file, 'utf8');
  html = html.replace(/__GTM_CODE__/g, gtmCode);
  if (endpointDir !== 'jt') {
    html = html.replace(/\/jt\/l\.php/g, `/${endpointDir}/l.php`);
  }
  fs.writeFileSync(file, html, 'utf8');
  console.log(`✓ [trackeamento-gtm] GTM (${gtmCode}) injetado em: ${path.relative(rootDir, file)}`);
}
