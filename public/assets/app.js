(() => {
  const peso = n => '₱' + Math.round(n).toLocaleString('en-PH');
  const reduce = matchMedia('(prefers-reduced-motion: reduce)').matches;

  // Count-up for peso figures (landing + dashboard)
  document.querySelectorAll('[data-peso]').forEach(el => {
    const end = parseFloat(el.dataset.peso);
    if (reduce || isNaN(end)) { el.textContent = peso(end); return; }
    const t0 = performance.now(), dur = 900;
    const tick = t => {
      const p = Math.min((t - t0) / dur, 1);
      el.textContent = peso(end * (1 - Math.pow(1 - p, 3)));
      if (p < 1) requestAnimationFrame(tick);
    };
    requestAnimationFrame(tick);
  });

  // Show/hide password
  document.querySelectorAll('[data-toggle-pw]').forEach(btn => btn.addEventListener('click', () => {
    const input = btn.parentElement.querySelector('input');
    const show = input.type === 'password';
    input.type = show ? 'text' : 'password';
    btn.textContent = show ? 'Hide' : 'Show';
  }));

  // Password strength meter
  const pw = document.querySelector('[data-strength]');
  if (pw) {
    const bar = document.querySelector('[data-meter] i'), txt = document.querySelector('[data-meter-text]');
    const levels = [['Too short', '#c8372d', 15], ['Weak', '#c8372d', 35], ['Okay', '#e0a800', 60], ['Good', '#F5B81C', 80], ['Strong', '#d9a112', 100]];
    pw.addEventListener('input', () => {
      const v = pw.value;
      let s = v.length >= 8 ? 1 : 0;
      if (v.length >= 12) s++;
      if (/[A-Z]/.test(v) && /[a-z]/.test(v)) s++;
      if (/\d/.test(v) && /[^A-Za-z0-9]/.test(v)) s++;
      const [label, color, w] = levels[v.length ? s : 0];
      bar.style.width = (v.length ? w : 0) + '%'; bar.style.background = color;
      txt.textContent = v.length ? label : 'At least 8 characters';
    });
  }

  // Inline validation for forms
  document.querySelectorAll('[data-validate]').forEach(f => {
    f.querySelectorAll('input').forEach(i => i.addEventListener('blur', () => i.classList.toggle('bad', !i.checkValidity())));
  });

  // Onboarding wizard
  const wiz = document.querySelector('[data-wizard]');
  if (wiz) {
    const steps = [...wiz.querySelectorAll('[data-step]')];
    const bar = wiz.querySelector('.progress i');
    const next = wiz.querySelector('[data-next]'), back = wiz.querySelector('[data-back]');
    let i = 0;
    const show = n => {
      i = n;
      steps.forEach((s, k) => s.classList.toggle('on', k === i));
      wiz.classList.toggle('last', i === steps.length - 1);
      back.hidden = i === 0;
      bar.style.width = ((i + 1) / steps.length * 100) + '%';
      steps[i].querySelector('legend').scrollIntoView({ block: 'nearest' });
    };
    next.addEventListener('click', () => {
      const bad = [...steps[i].querySelectorAll('input')].find(el => !el.checkValidity());
      if (bad) { bad.reportValidity(); return; }
      if (i === 0 && !wiz.querySelector('[name=situation]:checked')) { wiz.querySelector('[name=situation]').reportValidity(); return; }
      show(i + 1);
    });
    back.addEventListener('click', () => show(i - 1));
    wiz.addEventListener('keydown', e => { if (e.key === 'Enter' && e.target.tagName === 'INPUT' && !wiz.classList.contains('last')) { e.preventDefault(); next.click(); } });
    show(0);

    // Budget slider + live receipt
    const num = wiz.querySelector('#budget'), range = wiz.querySelector('#budget-range');
    const out = k => wiz.querySelector(`[data-out=${k}]`);
    const update = v => { out('day').textContent = peso(v / 7); out('meal').textContent = peso(v / 21); };
    if (num.value) { range.value = num.value; update(+num.value); } else { range.value = 1500; update(0); }
    range.addEventListener('input', () => { num.value = range.value; update(+range.value); });
    num.addEventListener('input', () => { range.value = num.value || 0; update(+num.value || 0); });
  }
})();

// Planner + recipe page
(() => {
  const peso = n => '₱' + Math.round(n).toLocaleString('en-PH');
  const fmt = q => {
    let w = Math.floor(q), f = q - w, best = ['', 0], bd = f;
    [[.25, '¼'], [1 / 3, '⅓'], [.5, '½'], [2 / 3, '⅔'], [.75, '¾']].forEach(([v, s]) => { if (Math.abs(f - v) < bd) { bd = Math.abs(f - v); best = [s, v]; } });
    if (Math.abs(1 - f) < bd) { w++; best = ['', 0]; }
    return (w || '') + best[0] || '¼';
  };

  // People steppers
  document.querySelectorAll('[data-stepper]').forEach(s => {
    const input = s.querySelector('input');
    s.querySelectorAll('button').forEach(b => b.addEventListener('click', () => {
      input.value = Math.max(+input.min, Math.min(+input.max, (+input.value || 1) + +b.dataset.d));
      input.dispatchEvent(new Event('input', { bubbles: true }));
    }));
  });

  // Planner: live per-meal hint and the 50-peso floor
  const pl = document.querySelector('[data-planner]');
  if (pl) {
    const amt = pl.querySelector('[name=amount]'), hint = pl.querySelector('[data-permeal]'), min = +pl.dataset.min;
    const div = { meal: 1, day: 3, week: 21 };
    const upd = () => {
      const per = (+amt.value || 0) / div[pl.querySelector('[name=period]:checked').value];
      hint.textContent = per < min ? `PesoPlate starts at ${peso(min)} per meal.` : `That is ${peso(per)} per meal for everyone eating.`;
      hint.style.color = per < min ? 'var(--red)' : '';
    };
    pl.addEventListener('input', upd); upd();
  }

  // Recipe page: rescale amounts and costs live
  const rec = document.querySelector('[data-recipe]');
  if (rec) {
    const base = +rec.dataset.base, rice = +rec.dataset.rice, input = rec.querySelector('[data-stepper] input');
    const upd = () => {
      const n = Math.max(1, +input.value || 1), f = n / base;
      let total = 0;
      rec.querySelectorAll('.ings li').forEach(li => {
        const q = +li.dataset.qty, c = +li.dataset.cost; total += c * f;
        li.querySelector('.t').textContent = q > 0 ? [fmt(q * f), li.dataset.unit, li.dataset.name].filter(Boolean).join(' ') : li.dataset.name + ' (to taste)';
        li.querySelector('.c').textContent = c > 0 ? peso(c * f) : '';
      });
      rec.querySelector('[data-total]').textContent = peso(total);
      rec.querySelector('[data-withrice]').textContent = peso(total + rice * n);
      rec.querySelector('[data-each]').textContent = peso((total + rice * n) / n);
    };
    input.addEventListener('input', upd);
  }
})();

// Prices page: live search, category and region filters, report dialog
(() => {
  const root = document.querySelector('[data-prices]'); if (!root) return;
  const q = root.querySelector('#q'), region = root.querySelector('#region'), shown = root.querySelector('#shown');
  const rows = [...root.querySelectorAll('.prow')];
  const run = () => {
    const t = q.value.trim().toLowerCase(), cat = root.querySelector('[name=cat]:checked').value, reg = region.value;
    let n = 0;
    rows.forEach(r => {
      const ok = (!t || r.dataset.text.includes(t)) && (!cat || r.dataset.cat === cat) && (!reg || r.dataset.region === 'ALL' || r.dataset.region === reg);
      r.hidden = !ok; if (ok) n++;
    });
    shown.textContent = n ? `${n} product${n === 1 ? '' : 's'}` : 'No products match. Try a shorter search or another category.';
  };
  root.addEventListener('input', run); root.addEventListener('change', run); run();
  const dlg = document.getElementById('report');
  root.querySelectorAll('[data-report]').forEach(b => b.addEventListener('click', () => {
    document.getElementById('rpid').value = b.dataset.report;
    document.getElementById('rlabel').textContent = b.dataset.label;
    dlg.showModal();
  }));
  const rc = document.getElementById('rcancel'); if (rc) rc.addEventListener('click', () => dlg.close());
})();
