(() => {
  const $ = (s, c = document) => c.querySelector(s);
  const $$ = (s, c = document) => [...c.querySelectorAll(s)];
  const fine = matchMedia('(hover:hover)').matches;

  /* ---------- cursor gota + rastro + splat no clique ---------- */
  const cursor = $('.cursor');
  let cx = innerWidth / 2, cy = innerHeight / 2, tx = cx, ty = cy, lastTrail = 0;
  addEventListener('mousemove', e => {
    tx = e.clientX; ty = e.clientY;
    const now = performance.now();
    if (fine && now - lastTrail > 45) {
      lastTrail = now;
      const t = document.createElement('i');
      t.className = 'trail';
      t.style.left = tx + 'px'; t.style.top = ty + 'px';
      const s = 3 + Math.random() * 6;
      t.style.width = t.style.height = s + 'px';
      document.body.appendChild(t);
      setTimeout(() => t.remove(), 800);
    }
  });
  (function loop() {
    cx += (tx - cx) * 0.22; cy += (ty - cy) * 0.22;
    cursor.style.transform = `translate(${cx}px,${cy}px) translate(-50%,-50%)`;
    requestAnimationFrame(loop);
  })();
  $$('a,button,input,summary,[data-tilt]').forEach(el => {
    el.addEventListener('mouseenter', () => cursor.classList.add('hover'));
    el.addEventListener('mouseleave', () => cursor.classList.remove('hover'));
  });

  const splatPaths = [
    'M50 12c7 0 9 12 15 14s14-8 19-3-4 13-1 19 15 5 15 12-12 7-14 13 7 15 2 19-13-3-19 0-6 14-13 14-8-12-14-14-14 8-19 3 4-13 1-19-15-5-15-12 12-7 14-13-7-15-2-19 13 3 19 0 6-14 13-14z',
    'M48 8c10 2 6 18 14 22s20-6 24 4-12 12-10 22 16 14 8 22-18-4-26 2-6 20-16 18-6-18-14-22-20 6-24-4 12-12 10-22-16-14-8-22 18 4 26-2 6-20 16-18z'
  ];
  addEventListener('click', e => {
    if (!fine) return;
    const s = document.createElement('div');
    s.className = 'splat';
    s.style.left = e.clientX + 'px'; s.style.top = e.clientY + 'px';
    s.innerHTML = `<svg viewBox="0 0 100 100"><path d="${splatPaths[Math.random() * 2 | 0]}"/><circle cx="${10 + Math.random() * 15}" cy="${70 + Math.random() * 20}" r="4"/><circle cx="${80 + Math.random() * 12}" cy="${10 + Math.random() * 15}" r="3"/></svg>`;
    $('.splats').appendChild(s);
    setTimeout(() => s.remove(), 1400);
  });

  /* ---------- spotlight que segue o mouse ---------- */
  $$('[data-spot]').forEach(sec => {
    sec.addEventListener('mousemove', e => {
      const r = sec.getBoundingClientRect();
      sec.style.setProperty('--mx', (e.clientX - r.left) + 'px');
      sec.style.setProperty('--my', (e.clientY - r.top) + 'px');
    });
  });
  const foot = $('.foot');
  foot.addEventListener('mousemove', e => {
    const r = foot.getBoundingClientRect();
    foot.style.setProperty('--mx', (e.clientX - r.left) + 'px');
  });

  /* ---------- parallax por mouse (data-depth) ---------- */
  $$('[data-parallax]').forEach(stage => {
    const layers = $$('[data-depth]', stage);
    const scope = stage.closest('section,header') || stage;
    scope.addEventListener('mousemove', e => {
      const r = stage.getBoundingClientRect();
      const x = (e.clientX - (r.left + r.width / 2)) / r.width;
      const y = (e.clientY - (r.top + r.height / 2)) / r.height;
      layers.forEach(l => {
        const d = parseFloat(l.dataset.depth);
        l.style.transform = `translate3d(${-x * d * 40}px,${-y * d * 40}px,0)`;
      });
    });
    scope.addEventListener('mouseleave', () => layers.forEach(l => (l.style.transform = '')));
  });

  /* ---------- tilt 3D ---------- */
  if (fine) $$('[data-tilt]').forEach(el => {
    el.style.transition = 'transform .15s ease-out, box-shadow .3s, border-color .3s, opacity .9s';
    el.addEventListener('mousemove', e => {
      const r = el.getBoundingClientRect();
      const x = (e.clientX - r.left) / r.width - 0.5;
      const y = (e.clientY - r.top) / r.height - 0.5;
      el.style.transform = `perspective(900px) rotateY(${x * 10}deg) rotateX(${-y * 10}deg) translateY(-4px)`;
    });
    el.addEventListener('mouseleave', () => (el.style.transform = ''));
  });

  /* ---------- reveal on scroll ---------- */
  const io = new IntersectionObserver(entries => {
    entries.forEach(en => {
      if (en.isIntersecting) {
        en.target.classList.add('in');
        // também ativa scribbles no título
        io.unobserve(en.target);
      }
    });
  }, { threshold: 0.18 });
  $$('.reveal').forEach((el, i) => {
    el.style.transitionDelay = (i % 3) * 0.08 + 's';
    io.observe(el);
  });
  // hero: destaques entram após o load
  setTimeout(() => $$('.hero mark.hl').forEach(m => m.classList.add('on')), 500);

  /* ---------- link da inscrição (Sympla) ---------- */
  const SYMPLA_URL = '#'; // TODO: colar aqui o link do evento no Sympla
  $$('[data-sympla]').forEach(a => { a.href = SYMPLA_URL; if (SYMPLA_URL !== '#') a.target = '_blank'; });

  /* ---------- animação de scroll: colorindo estampa + traçado costura ---------- */
  const press = $('#press'), canvas = $('.canvas');
  const clamp = (v, a = 0, b = 1) => Math.min(b, Math.max(a, v));
  function onScroll() {
    if (!press || !canvas) return;
    const r = press.getBoundingClientRect();
    // Inicia assim que a dobra entra na tela e completa rapidamente
    const p = clamp((innerHeight * 0.75 - r.top) / (innerHeight * 0.65));
    canvas.style.setProperty('--reveal', (p * 85).toFixed(1) + '%');
    canvas.style.setProperty('--stitch', clamp((p - 0.35) / 0.35).toFixed(2));
  }
  addEventListener('scroll', onScroll, { passive: true });
  addEventListener('resize', onScroll);
  onScroll();
  /* ---------- contagem regressiva até o curso: 07/11/2026 08h (Rio) ---------- */
  const end = new Date('2026-11-07T08:00:00-03:00').getTime();
  const cd = $('[data-countdown]');
  const pad = n => String(n).padStart(2, '0');
  setInterval(function tick() {
    const t = Math.max(0, end - Date.now()) / 1000;
    $('[data-d]', cd).textContent = pad(t / 86400 | 0);
    $('[data-h]', cd).textContent = pad(t % 86400 / 3600 | 0);
    $('[data-m]', cd).textContent = pad(t % 3600 / 60 | 0);
    $('[data-s]', cd).textContent = pad(t % 60 | 0);
    return tick;
  }(), 1000);
  /* ---------- suporte a âncora inicial na URL ---------- */
  if (location.hash) {
    const el = $(location.hash);
    if (el) el.scrollIntoView();
  }
})();
