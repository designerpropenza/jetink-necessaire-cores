/**
 * NECESSAIRE C.O.R.E.S JETINK — INTERACTION & CONVERSION ENGINE
 * - Single-step unified lead capture with continuous autosave
 * - Sequential scroll reveals for Dobra 3 (Passo 1 -> Passo 2 -> Passo 3)
 * - WhatsApp phone mask & real-time validation
 * - UTM parameter parsing
 * - Meta Pixel & GA4 event dispatch
 * - Mobile sticky CTA scroll trigger
 * - Smooth scroll & inline success state
 */

(() => {
  'use strict';

  // Helper selectors
  const $ = (selector, context = document) => context.querySelector(selector);
  const $$ = (selector, context = document) => [...context.querySelectorAll(selector)];

  // Form & Stepper Elements
  const form = $('#antecipacao-form');
  const formCardContainer = $('#form-card-container');
  const leadFormState = $('#lead-form-state');
  const leadSuccessState = $('#lead-success-state');
  const confirmedWhatsappEl = $('#confirmed-whatsapp');
  const confirmedRegiaoEl = $('#confirmed-regiao');
  const mobileStickyBar = $('#mobile-sticky-bar');

  // Stepper panels & controls
  const step1Panel = $('#form-step-1');
  const step2Panel = $('#form-step-2');
  const btnGotoStep2 = $('#btn-goto-step-2');
  const btnBackStep1 = $('#btn-back-step-1');
  const formProgressFill = $('#form-progress-fill');
  const stepBadge = $('#step-badge');
  const stepPct = $('#step-pct');

  // Input Fields
  const inputNome = $('#campo-nome');
  const inputEmail = $('#campo-email');
  const inputWhatsapp = $('#campo-whatsapp');
  const inputCidade = $('#campo-cidade');
  const selectEstado = $('#campo-estado');
  const inputRevenda = $('#campo-revenda');
  const inputConsentimento = $('#campo-consentimento');

  // Cloudflare Turnstile token handler (render explícito ao abrir Etapa 2)
  let turnstileToken = null;
  let turnstileWidgetId = null;

  window.onTurnstileSuccess = function(token) {
    turnstileToken = token;
    const errTurnstile = $('#err-turnstile');
    if (errTurnstile) errTurnstile.style.display = 'none';
  };
  window.onTurnstileExpired = function() {
    turnstileToken = null;
  };

  function ensureTurnstileRendered(attempt = 0) {
    const el = $('.cf-turnstile');
    if (!el || turnstileWidgetId !== null) return;
    if (step2Panel && step2Panel.classList.contains('is-hidden')) return;
    if (!window.turnstile) {
      if (attempt < 30) {
        setTimeout(() => ensureTurnstileRendered(attempt + 1), 150);
      }
      return;
    }
    turnstileWidgetId = window.turnstile.render(el, {
      sitekey: el.getAttribute('data-sitekey'),
      action: el.getAttribute('data-action') || 'lista_vip',
      theme: el.getAttribute('data-theme') || 'dark',
      callback: (token) => window.onTurnstileSuccess(token),
      'expired-callback': () => window.onTurnstileExpired()
    });
  }

  /* -------------------------------------------------------------
     RASTREAMENTO PADRÃO (GTM + dataLayer + /api/lead + LGPD)
     ------------------------------------------------------------- */
  const TRACKING_CFG = window.__TRACKING_CONFIG__ || {
    endpointDir: 'jt',
    cookieSigla: 'jt',
    cookiePrivacidade: 'jetink_privacidade',
    cookieDominio: '.jetink.com.br',
    formId: 'lista_vip',
    formName: 'Lista VIP Necessaire CORES'
  };

  const COOKIE_ORIGEM = `${TRACKING_CFG.cookieSigla || 'jt'}_origem`;
  const PARAMS_ORIGEM = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'gclid', 'gbraid', 'wbraid', 'fbclid'];

  function lerCookie(nome) {
    const m = document.cookie.match(new RegExp('(?:^|; )' + nome.replace(/[.$?*|{}()[\]\\/+^]/g, '\\$&') + '=([^;]*)'));
    return m ? decodeURIComponent(m[1]) : '';
  }

  function gravarCookie(nome, valor, dias) {
    const exp = new Date(Date.now() + dias * 864e5).toUTCString();
    const dom = TRACKING_CFG.cookieDominio ? `; domain=${TRACKING_CFG.cookieDominio}` : '';
    const sec = location.protocol === 'https:' ? '; Secure' : '';
    document.cookie = `${nome}=${encodeURIComponent(valor)}; expires=${exp}; path=/${dom}; SameSite=Lax${sec}`;
  }

  function lerOrigem() {
    try {
      const v = lerCookie(COOKIE_ORIGEM);
      return v ? JSON.parse(decodeURIComponent(escape(atob(v)))) : {};
    } catch (e) { return {}; }
  }

  function capturarOrigem() {
    try {
      const q = new URLSearchParams(window.location.search);
      const novos = {};
      PARAMS_ORIGEM.forEach((p) => { if (q.get(p)) novos[p] = q.get(p).slice(0, 300); });
      const atual = lerOrigem();
      if (Object.keys(novos).length || !atual.landing_page) {
        const dados = {
          ...novos,
          landing_page: window.location.href.split('#')[0].slice(0, 500),
          referrer: (document.referrer || '').slice(0, 500),
          ts: new Date().toISOString()
        };
        gravarCookie(COOKIE_ORIGEM, btoa(unescape(encodeURIComponent(JSON.stringify(dados)))), 90);
      }
    } catch (e) {}
  }

  function dl(dados) {
    window.dataLayer = window.dataLayer || [];
    window.dataLayer.push(dados);
  }

  capturarOrigem();
  dl({ event: 'page_view', page_path: location.pathname, tipo_pagina: 'lp' });

  async function enviarLead(payload) {
    const origem = lerOrigem();
    const corpo = {
      form_id: TRACKING_CFG.formId || 'lista_vip',
      form_name: TRACKING_CFG.formName || 'Lista VIP Necessaire CORES',
      nome: payload.nome,
      email: payload.email,
      telefone: (payload.whatsapp || '').replace(/\D/g, ''),
      cidade: payload.cidade,
      estado: payload.estado,
      revenda: payload.revenda,
      tempo_uso: payload.tempo_uso,
      value: 0,
      page_url: window.location.href.split('#')[0],
      landing_page: origem.landing_page || '',
      referrer: origem.referrer || document.referrer || '',
      utm_source: origem.utm_source || payload.utm_source || '',
      utm_medium: origem.utm_medium || payload.utm_medium || '',
      utm_campaign: origem.utm_campaign || payload.utm_campaign || '',
      utm_term: origem.utm_term || payload.utm_term || '',
      utm_content: origem.utm_content || payload.utm_content || '',
      gclid: origem.gclid || '',
      gbraid: origem.gbraid || '',
      wbraid: origem.wbraid || '',
      fbclid: origem.fbclid || '',
      fbp: lerCookie('_fbp'),
      fbc: lerCookie('_fbc'),
      website: payload.website || '',
      'cf-turnstile-response': payload.cf_turnstile_response || '',
      timestamp: payload.submitted_at || new Date().toISOString()
    };

    const envio = fetch('/api/lead', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(corpo),
      credentials: 'same-origin',
      keepalive: true
    }).then(async (r) => {
      const data = await r.json().catch(() => ({}));
      return { status: r.status, ...data };
    }).catch(() => ({}));

    const limite = new Promise((ok) => setTimeout(() => ok({}), 2500));
    const resp = await Promise.race([envio, limite]);
    if (window.turnstile && turnstileWidgetId !== null) {
      try { window.turnstile.reset(turnstileWidgetId); } catch (_) {}
      turnstileToken = null;
    }
    if (resp.status === 403 && resp.erro === 'turnstile') {
      return { ok: false, erro: 'turnstile' };
    }
    return {
      ok: true,
      lead_id: resp.lead_id || ('web_' + Date.now() + '_' + Math.random().toString(36).slice(2, 8))
    };
  }

  /* -------------------------------------------------------------
     1. CAPTURA DE UTMS & REFERRER
     ------------------------------------------------------------- */
  const urlParams = new URLSearchParams(window.location.search);
  const utmFields = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content'];

  utmFields.forEach(field => {
    const val = urlParams.get(field);
    const input = $(`#${field}`);
    if (input && val) {
      input.value = val;
    }
  });

  const referrerInput = $('#referrer');
  if (referrerInput) {
    referrerInput.value = document.referrer || 'direto';
  }

  const submissionDateInput = $('#submission_date');
  if (submissionDateInput) {
    submissionDateInput.value = new Date().toISOString();
  }

  /* -------------------------------------------------------------
     2. MÁSCARA AUTOMÁTICA DE WHATSAPP / TELEFONE
     ------------------------------------------------------------- */
  if (inputWhatsapp) {
    inputWhatsapp.addEventListener('input', (e) => {
      let v = e.target.value.replace(/\D/g, '');
      if (v.length > 11) v = v.slice(0, 11);

      if (v.length > 10) {
        // Formato Celular: (XX) XXXXX-XXXX
        v = v.replace(/^(\d{2})(\d{5})(\d{4})$/, '($1) $2-$3');
      } else if (v.length > 6) {
        v = v.replace(/^(\d{2})(\d{4})(\d{0,4})$/, '($1) $2-$3');
      } else if (v.length > 2) {
        v = v.replace(/^(\d{2})(\d{0,5})$/, '($1) $2');
      } else if (v.length > 0) {
        v = v.replace(/^(\d*)$/, '($1');
      }
      e.target.value = v;
      clearError(inputWhatsapp, '#err-whatsapp');
    });
  }

  /* -------------------------------------------------------------
     3. VALIDAÇÃO DE CAMPOS
     ------------------------------------------------------------- */
  const isValidEmail = (email) => {
    return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email.trim());
  };

  const isValidPhone = (phone) => {
    const digits = phone.replace(/\D/g, '');
    return digits.length >= 10 && digits.length <= 11;
  };

  const showError = (inputEl, errorSelector) => {
    const group = inputEl.closest('.input-group') || inputEl.parentElement;
    group.classList.add('has-error');
    const errText = $(errorSelector);
    if (errText) errText.style.display = 'block';
  };

  const clearError = (inputEl, errorSelector) => {
    const group = inputEl.closest('.input-group') || inputEl.parentElement;
    group.classList.remove('has-error');
    const errText = $(errorSelector);
    if (errText) errText.style.display = 'none';
  };

  [inputNome, inputEmail, inputCidade, inputRevenda].forEach(input => {
    if (input) {
      input.addEventListener('input', () => {
        if (input === inputNome) clearError(inputNome, '#err-nome');
        if (input === inputEmail) clearError(inputEmail, '#err-email');
        if (input === inputCidade) clearError(inputCidade, '#err-cidade');
      });
    }
  });

  if (selectEstado) {
    selectEstado.addEventListener('change', () => {
      clearError(selectEstado, '#err-estado');
    });
  }

  $$('input[name="tempo_uso"]').forEach(radio => {
    radio.addEventListener('change', () => {
      clearError($('#err-tempo'), '#err-tempo');
    });
  });

  if (inputConsentimento) {
    inputConsentimento.addEventListener('change', () => {
      clearError(inputConsentimento, '#err-consentimento');
    });
  }

  /* -------------------------------------------------------------
     5. NAVEGAÇÃO DO FORMULÁRIO EM 2 PASSOS (WIZARD)
     ------------------------------------------------------------- */
  function validateStep1() {
    let isValid = true;

    // Valida Nome
    if (!inputNome.value.trim()) {
      showError(inputNome, '#err-nome');
      isValid = false;
    } else {
      clearError(inputNome, '#err-nome');
    }

    // Valida Email
    if (!isValidEmail(inputEmail.value)) {
      showError(inputEmail, '#err-email');
      isValid = false;
    } else {
      clearError(inputEmail, '#err-email');
    }

    // Valida WhatsApp
    if (!isValidPhone(inputWhatsapp.value)) {
      showError(inputWhatsapp, '#err-whatsapp');
      isValid = false;
    } else {
      clearError(inputWhatsapp, '#err-whatsapp');
    }

    return isValid;
  }

  function validateStep2() {
    let isValid = true;

    // Valida Cidade
    if (!inputCidade.value.trim()) {
      showError(inputCidade, '#err-cidade');
      isValid = false;
    } else {
      clearError(inputCidade, '#err-cidade');
    }

    // Valida Estado
    if (!selectEstado.value) {
      showError(selectEstado, '#err-estado');
      isValid = false;
    } else {
      clearError(selectEstado, '#err-estado');
    }

    // Valida Tempo de uso
    const tempoChecked = $('input[name="tempo_uso"]:checked');
    if (!tempoChecked) {
      showError($('#err-tempo'), '#err-tempo');
      isValid = false;
    } else {
      clearError($('#err-tempo'), '#err-tempo');
    }

    // Valida Consentimento LGPD
    if (!inputConsentimento.checked) {
      showError(inputConsentimento, '#err-consentimento');
      isValid = false;
    } else {
      clearError(inputConsentimento, '#err-consentimento');
    }

    // Valida Cloudflare Turnstile anti-bot
    const errTurnstile = $('#err-turnstile');
    const cfTurnstileEl = $('.cf-turnstile');
    if (cfTurnstileEl) {
      const cfInput = $('[name="cf-turnstile-response"]');
      const token = turnstileToken || (cfInput ? cfInput.value : null);
      if (!token) {
        if (errTurnstile) errTurnstile.style.display = 'block';
        isValid = false;
      } else {
        if (errTurnstile) errTurnstile.style.display = 'none';
      }
    }

    // Fallback gracioso para reCAPTCHA caso ainda exista em alguma tela
    const errRecaptcha = $('#err-recaptcha');
    if (typeof window.grecaptcha !== 'undefined' && typeof window.grecaptcha.getResponse === 'function') {
      try {
        const recaptchaResp = window.grecaptcha.getResponse();
        const recaptchaWidget = $('.g-recaptcha');
        const siteKey = recaptchaWidget ? recaptchaWidget.getAttribute('data-sitekey') : '';
        if (siteKey && !siteKey.includes('SUA_CHAVE_AQUI') && !recaptchaResp) {
          if (errRecaptcha) errRecaptcha.style.display = 'block';
          isValid = false;
        } else {
          if (errRecaptcha) errRecaptcha.style.display = 'none';
        }
      } catch (e) {}
    }

    return isValid;
  }

  // Avançar para Etapa 2
  if (btnGotoStep2) {
    btnGotoStep2.addEventListener('click', () => {
      if (!validateStep1()) return;

      // Transição visual para a etapa 2
      step1Panel.classList.add('is-hidden');
      step2Panel.classList.remove('is-hidden');
      ensureTurnstileRendered();

      // Atualiza barra de progresso para 100%
      if (formProgressFill) formProgressFill.style.width = '100%';
      if (stepBadge) stepBadge.textContent = 'Etapa 2 de 2: Preferências & Região';
      if (stepPct) stepPct.textContent = '100%';

      // Mantém foco suave na dobra
      formCardContainer.scrollIntoView({ behavior: 'smooth', block: 'start' });
    });
  }

  // Voltar para Etapa 1
  if (btnBackStep1) {
    btnBackStep1.addEventListener('click', () => {
      step2Panel.classList.add('is-hidden');
      step1Panel.classList.remove('is-hidden');

      // Atualiza barra de progresso para 50%
      if (formProgressFill) formProgressFill.style.width = '50%';
      if (stepBadge) stepBadge.textContent = 'Etapa 1 de 2: Seus dados de contato';
      if (stepPct) stepPct.textContent = '50% concluído';

      formCardContainer.scrollIntoView({ behavior: 'smooth', block: 'start' });
    });
  }

  /* -------------------------------------------------------------
     6. SUBMISSÃO DO FORMULÁRIO (ETAPA FINAL 2 DE 2)
     ------------------------------------------------------------- */
  if (form) {
    form.addEventListener('submit', async (e) => {
      e.preventDefault();

      if (!validateStep1()) {
        step2Panel.classList.add('is-hidden');
        step1Panel.classList.remove('is-hidden');
        if (formProgressFill) formProgressFill.style.width = '50%';
        if (stepBadge) stepBadge.textContent = 'Etapa 1 de 2: Seus dados de contato';
        if (stepPct) stepPct.textContent = '50% concluído';
        return;
      }

      if (!validateStep2()) return;

      const tempoChecked = $('input[name="tempo_uso"]:checked');

      const honeypotInput = $('#campo-website');

      // Monta objeto com todos os campos estruturados
      const leadPayload = {
        nome: inputNome.value.trim(),
        email: inputEmail.value.trim(),
        whatsapp: inputWhatsapp.value.trim(),
        cidade: inputCidade.value.trim(),
        estado: selectEstado.value,
        revenda: inputRevenda.value.trim() || 'Não informada / Ainda não compra',
        tempo_uso: tempoChecked ? tempoChecked.value : '',
        consentimento: true,
        website: honeypotInput ? honeypotInput.value : '',
        cf_turnstile_response: turnstileToken || ($('[name="cf-turnstile-response"]') ? $('[name="cf-turnstile-response"]').value : ''),
        utm_source: $('#utm_source') ? $('#utm_source').value : '',
        utm_medium: $('#utm_medium') ? $('#utm_medium').value : '',
        utm_campaign: $('#utm_campaign') ? $('#utm_campaign').value : '',
        utm_term: $('#utm_term') ? $('#utm_term').value : '',
        utm_content: $('#utm_content') ? $('#utm_content').value : '',
        referrer: $('#referrer') ? $('#referrer').value : '',
        submitted_at: new Date().toISOString()
      };

      // Envia para /api/lead (n8n) e aguarda o lead_id do servidor (máx. 2,5s)
      const envioResp = await enviarLead(leadPayload);
      if (!envioResp.ok) {
        const errTurnstile = $('#err-turnstile');
        if (errTurnstile) errTurnstile.style.display = 'block';
        return;
      }
      const leadId = envioResp.lead_id;
      const origem = lerOrigem();
      const partesNome = leadPayload.nome.split(/\s+/);
      const formId = TRACKING_CFG.formId || 'lista_vip';
      const telDigits = leadPayload.whatsapp.replace(/\D/g, '');

      // Empurra evento padrão no dataLayer (GTM envia para GA4, Meta e /jt/e.php)
      dl({
        event: `lead_${formId}`,
        lead_id: leadId,
        event_id: `lead_${leadId}`,
        nome_completo: leadPayload.nome,
        nome: partesNome[0] || '',
        sobrenome: partesNome.slice(1).join(' '),
        email: leadPayload.email.toLowerCase(),
        telefone: telDigits.startsWith('55') ? telDigits : `55${telDigits}`,
        cidade: leadPayload.cidade,
        estado: leadPayload.estado,
        revenda: leadPayload.revenda,
        tempo_uso: leadPayload.tempo_uso,
        utm_source: origem.utm_source || leadPayload.utm_source || '',
        utm_medium: origem.utm_medium || leadPayload.utm_medium || '',
        utm_campaign: origem.utm_campaign || leadPayload.utm_campaign || '',
        utm_term: origem.utm_term || leadPayload.utm_term || '',
        utm_content: origem.utm_content || leadPayload.utm_content || ''
      });

      // Atualiza tela de sucesso com os dados reais
      if (confirmedWhatsappEl) confirmedWhatsappEl.textContent = leadPayload.whatsapp;
      if (confirmedRegiaoEl) confirmedRegiaoEl.textContent = `${leadPayload.cidade} / ${leadPayload.estado}`;

      // In-place replacement: esconde formulário e revela confirmação
      leadFormState.classList.add('is-hidden');
      leadSuccessState.classList.remove('is-hidden');

      // Centraliza a confirmação no campo de visão
      formCardContainer.scrollIntoView({ behavior: 'smooth', block: 'center' });
    });
  }

  /* -------------------------------------------------------------
     6. ANIMAÇÕES FLUIDAS & SCROLL REVEAL (INTERSECTION OBSERVER)
     ------------------------------------------------------------- */
  const stepsSection = $('#como-funciona');
  const scrollSteps = $$('.scroll-step');

  if ('IntersectionObserver' in window) {
    // Revela os 3 passos sequencialmente com efeito cascata fluido
    if (stepsSection && scrollSteps.length) {
      const stepsObserver = new IntersectionObserver((entries, obs) => {
        entries.forEach(entry => {
          if (entry.isIntersecting) {
            scrollSteps.forEach((step, idx) => {
              setTimeout(() => {
                step.classList.add('is-revealed');
              }, idx * 160);
            });
            obs.unobserve(entry.target);
          }
        });
      }, { threshold: 0.15, rootMargin: '0px 0px -50px 0px' });

      stepsObserver.observe(stepsSection);
    }

    // Observer individual para cada elemento animável (Dobra 1, Dobra 2, Dobra 3, Dobra 4)
    const revealObserver = new IntersectionObserver((entries, obs) => {
      entries.forEach(entry => {
        if (entry.isIntersecting) {
          entry.target.classList.add('is-revealed');
          obs.unobserve(entry.target);
        }
      });
    }, { threshold: 0.12, rootMargin: '0px 0px -40px 0px' });

    $$('.reveal-on-scroll, .anim-enter, .feature-card, .scroll-step, .alert-banner, .form-card-wrapper').forEach(el => {
      revealObserver.observe(el);
    });
  } else {
    // Fallback gracioso para navegadores sem IntersectionObserver
    scrollSteps.forEach(s => s.classList.add('is-revealed'));
    $$('.reveal-on-scroll, .anim-enter, .feature-card').forEach(el => el.classList.add('is-revealed'));
  }

  /* -------------------------------------------------------------
     7. SCROLL SUAVE PARA OS BOTÕES CTA
     ------------------------------------------------------------- */
  $$('.js-scroll-to-form').forEach(btn => {
    btn.addEventListener('click', (e) => {
      e.preventDefault();
      const target = $('#dobra-form');
      if (target) {
        target.scrollIntoView({ behavior: 'smooth', block: 'start' });
        setTimeout(() => {
          if (inputNome && !inputNome.value) {
            inputNome.focus();
          }
        }, 500);
      }
    });
  });

  /* -------------------------------------------------------------
     8. BOTÃO FIXO NO RODAPÉ NO CELULAR (STICKY BOTTOM BAR)
     ------------------------------------------------------------- */
  const heroSection = $('#hero');
  if (heroSection && mobileStickyBar) {
    const observer = new IntersectionObserver((entries) => {
      entries.forEach(entry => {
        if (entry.isIntersecting) {
          mobileStickyBar.classList.remove('is-visible');
        } else {
          const formRect = formCardContainer.getBoundingClientRect();
          const inFormView = formRect.top < window.innerHeight && formRect.bottom > 0;
          if (inFormView) {
            mobileStickyBar.classList.remove('is-visible');
          } else {
            mobileStickyBar.classList.add('is-visible');
          }
        }
      });
    }, { threshold: 0.15 });

    observer.observe(heroSection);

    window.addEventListener('scroll', () => {
      if (formCardContainer) {
        const formRect = formCardContainer.getBoundingClientRect();
        if (formRect.top <= window.innerHeight * 0.8 && formRect.bottom >= 0) {
          mobileStickyBar.classList.remove('is-visible');
        } else {
          const heroRect = heroSection.getBoundingClientRect();
          if (heroRect.bottom < 50) {
            mobileStickyBar.classList.add('is-visible');
          }
        }
      }
    }, { passive: true });
  }

  /* -------------------------------------------------------------
     9. PLAYER FACADE PARA YOUTUBE SHORTS (ALTA PERFORMANCE & ZERO LAG)
     ------------------------------------------------------------- */
  const shortsFacade = $('#shorts-facade');
  const shortsBox = $('#shorts-video-box');
  if (shortsFacade && shortsBox) {
    const loadAndPlayShorts = () => {
      shortsBox.innerHTML = `
        <iframe 
          src="https://www.youtube-nocookie.com/embed/D4nRhC1eVAg?autoplay=1&rel=0&modestbranding=1&playsinline=1" 
          title="Necessaire C.O.R.E.S Jetink - Demonstração em Vídeo" 
          allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" 
          allowfullscreen
          style="position:absolute; inset:0; width:100%; height:100%; border:0; border-radius:inherit;"
        ></iframe>
      `;
    };

    shortsFacade.addEventListener('click', loadAndPlayShorts);
    shortsFacade.addEventListener('keydown', (e) => {
      if (e.key === 'Enter' || e.key === ' ') {
        e.preventDefault();
        loadAndPlayShorts();
      }
    });
  }

  /* -------------------------------------------------------------
     10. CLIQUE WHATSAPP & AVISO DE PRIVACIDADE (LGPD)
     ------------------------------------------------------------- */
  $$('a[href*="wa.me"], a[href*="api.whatsapp.com"]').forEach((link) => {
    link.addEventListener('click', () => {
      dl({
        event: 'clique_whatsapp',
        cta: link.dataset.cta || 'whatsapp',
        href: link.href
      });
    });
  });

  const avisoPriv = $('#aviso-privacidade');
  const btnEntendi = $('#btn-privacy-entendi');
  const cookiePrivNome = TRACKING_CFG.cookiePrivacidade || 'jetink_privacidade';

  if (avisoPriv && !lerCookie(cookiePrivNome)) {
    avisoPriv.classList.remove('is-hidden');
  }

  if (btnEntendi && avisoPriv) {
    btnEntendi.addEventListener('click', async () => {
      avisoPriv.classList.add('is-hidden');
      try {
        await fetch(`/${TRACKING_CFG.endpointDir || 'jt'}/p.php`, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          credentials: 'same-origin',
          body: JSON.stringify({ medicao: 1, anuncios: 1, origem: 'entendi' })
        });
      } catch (e) {}
      dl({ event: 'privacidade_atualizada' });
    });
  }

})();
