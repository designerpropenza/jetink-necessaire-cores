/**
 * Configurações públicas de rastreamento (skill trackeamento-gtm).
 * Em CI/CD (GitHub Actions), este arquivo é sobrescrito por
 * scripts/generate-tracking-config.cjs a partir das Variables do Environment.
 */
window.__TRACKING_CONFIG__ = {
  endpointDir: 'jt',
  cookieSigla: 'jt',
  cookiePrivacidade: 'jetink_privacidade',
  cookieDominio: '.jetink.com.br',
  formId: 'lista_vip',
  formName: 'Lista VIP Necessaire CORES',
  whatsappNumero: '5521997152353'
};
