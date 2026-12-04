(() => {
  const peso = n => '₱' + Math.round(n).toLocaleString('en-PH');
  const reduce = matchMedia('(prefers-reduced-motion: reduce)').matches;

  // Peso figures are shown as-is (no count-up animation).
  document.querySelectorAll('[data-peso]').forEach(el => {
    const end = parseFloat(el.dataset.peso);
    if (!isNaN(end)) el.textContent = peso(end);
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

  // Planner: live per-meal hint, the 50-peso floor, and apply changes as soon as they are made
  const pl = document.querySelector('[data-planner]');
  if (pl) {
    const amt = pl.querySelector('[name=amount]'), hint = pl.querySelector('[data-permeal]'), min = +pl.dataset.min;
    const ppl = pl.querySelector('[name=people]'), pLabel = pl.querySelector('[data-people-label]'), pSub = pl.querySelector('[data-people-sub]');
    const div = { meal: 1, day: 3, week: 21 };
    const upd = () => {
      const per = (+amt.value || 0) / div[pl.querySelector('[name=period]:checked').value];
      hint.innerHTML = per < min ? `PesoPlate starts at ${peso(min)} per meal.` : `Equiv. to <b>${peso(per)}</b> per meal`;
      hint.style.color = per < min ? 'var(--red)' : '';
      if (ppl && pLabel) { const n = +ppl.value || 1; pLabel.textContent = `Good for ${n}`; pSub.textContent = `${n} ${n === 1 ? 'person' : 'people'} sharing`; }
    };
    let timer;
    const apply = (wait = 350) => { clearTimeout(timer); timer = setTimeout(() => pl.requestSubmit ? pl.requestSubmit() : pl.submit(), wait); };
    pl.addEventListener('input', e => { upd(); if (e.target.name === 'people') apply(600); });
    pl.addEventListener('change', e => { if (e.target.name !== 'people') apply(); });
    pl.querySelectorAll('[data-amt]').forEach(b => b.addEventListener('click', () => { amt.value = b.dataset.amt; upd(); apply(0); }));
    upd();
  }

  // Recipe page: people and budget are applied on the server (so the budget trimming is always in step with the planner)
  const rf = document.querySelector('[data-recipe-form]');
  if (rf) {
    let t;
    rf.addEventListener('input', () => { clearTimeout(t); t = setTimeout(() => rf.requestSubmit ? rf.requestSubmit() : rf.submit(), 600); });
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

// Feed page (kept in its own block so the Prices early-return above cannot skip it)
(() => {
  // ---------- Feed ----------
  const feed = document.getElementById('feed-posts');
  if (feed) {
    const setOn = (btn, on) => { btn.classList.toggle('on', on); btn.setAttribute('aria-pressed', on); };
    const count = (post, key, n) => { const el = post.querySelector(`[data-count=${key}]`); if (el) el.textContent = n; };

    feed.addEventListener('click', e => {
      const b = e.target.closest('[data-focus-comment]');
      if (b) feed.querySelector(`[data-comment-input="${b.dataset.focusComment}"]`).focus();
    });

    feed.addEventListener('submit', async e => {
      const form = e.target.closest('form[data-ajax]');
      if (!form) return;
      e.preventDefault();
      const kind = form.dataset.ajax, post = form.closest('.fb-post'), btn = form.querySelector('button');
      if (btn) btn.disabled = true;
      try {
        const r = await fetch(form.action, { method: 'POST', body: new FormData(form), headers: { 'X-Requested-With': 'fetch' } });
        const d = await r.json();
        if (!d.ok) throw new Error('failed');
        if (kind === 'like') { setOn(btn, d.on); count(post, 'likes', d.likes); }
        else if (kind === 'made') { setOn(btn, d.on); count(post, 'made', d.made); }
        else if (kind === 'save') { setOn(btn, d.on); }
        else if (kind === 'follow') {
          feed.querySelectorAll(`.follow-btn[data-author="${btn.dataset.author}"]`).forEach(x => setOn(x, d.on));
        } else if (kind === 'comment') {
          post.querySelector('[data-comments]').insertAdjacentHTML('beforeend', d.html);
          form.reset();
          count(post, 'comments', d.count);
          post.querySelector('[data-plural]').textContent = d.count === 1 ? '' : 's';
        } else if (kind === 'delete_comment') {
          form.closest('.cmt').remove();
          count(post, 'comments', d.count);
          post.querySelector('[data-plural]').textContent = d.count === 1 ? '' : 's';
        } else if (kind === 'delete_post') {
          post.remove();
        }
      } catch (err) {
        form.removeAttribute('data-ajax'); form.submit(); return; // fall back to a normal page post
      }
      if (btn) btn.disabled = false;
    });
  }
})();

// ---------- Grocery: live filter, in-place add / check / remove, toast ----------
(() => {
  const root = document.querySelector('[data-grocery]'); if (!root) return;
  const q = root.querySelector('#gq'), none = root.querySelector('#gr-none');
  const cards = [...root.querySelectorAll('.gr-prod')];
  const filter = () => {
    const t = q.value.trim().toLowerCase(), c = root.querySelector('[name=gcat]:checked').value;
    let n = 0;
    cards.forEach(el => { const ok = (!t || el.dataset.text.includes(t)) && (!c || el.dataset.cat === c); el.hidden = !ok; if (ok) n++; });
    none.hidden = n > 0;
  };
  root.addEventListener('input', e => { if (e.target === q) filter(); });
  root.addEventListener('change', e => { if (e.target.name === 'gcat') filter(); });
  filter();

  const toast = msg => {
    const t = document.createElement('div');
    t.className = 'toast'; t.setAttribute('role', 'status'); t.textContent = msg;
    document.body.appendChild(t);
    setTimeout(() => t.classList.add('out'), 1800); setTimeout(() => t.remove(), 2300);
  };
  // Re-fetch the page and swap in the fresh list panel, button counts and header badges. Filters and scroll stay put.
  const refresh = async () => {
    const focusId = document.activeElement && document.activeElement.id;
    const doc = new DOMParser().parseFromString(await (await fetch(location.href)).text(), 'text/html');
    const side = doc.querySelector('#gr-side'); if (side) root.querySelector('#gr-side').replaceWith(side);
    doc.querySelectorAll('.gr-add[data-ing]').forEach(nb => {
      const ob = root.querySelector('.gr-add[data-ing="' + nb.dataset.ing + '"]');
      if (ob) ob.querySelector('.lbl').textContent = nb.querySelector('.lbl').textContent;
    });
    const oldBadges = document.querySelectorAll('.sn-badge, .tn-badge');
    doc.querySelectorAll('.sn-badge, .tn-badge').forEach((b, i) => { if (oldBadges[i]) oldBadges[i].textContent = b.textContent; });
    if (focusId) { const el = document.getElementById(focusId); if (el) el.focus(); }
  };
  root.addEventListener('submit', async e => {
    const f = e.target.closest('form[data-ajax]'); if (!f) return;
    e.preventDefault();
    try {
      const r = await fetch(f.getAttribute('action') || location.href, { method: 'POST', body: new FormData(f), headers: { 'X-Requested-With': 'fetch' } });
      if (!r.ok) throw new Error(r.status);
      if (f.dataset.toast) toast(f.dataset.toast);
      await refresh();
    } catch (err) { f.submit(); }
  });
  root.addEventListener('change', e => { if (e.target.matches('[data-autosubmit]')) e.target.form.requestSubmit(); });
})();

// ---------- Create page: Post / Recipe tabs, photo picker, ingredient rows ----------
(() => {
  const root = document.querySelector('[data-np]'); if (!root) return;
  const peso = n => '₱' + (Math.round(n * 100) / 100).toLocaleString('en-PH', { maximumFractionDigits: 2 });

  // Tabs switch in place; the links still work as normal pages without JavaScript.
  const tabs = [...root.querySelectorAll('[data-tab]')], panels = [...root.querySelectorAll('[data-panel]')];
  const show = name => {
    tabs.forEach(t => t.setAttribute('aria-selected', t.dataset.tab === name));
    panels.forEach(p => { p.hidden = p.dataset.panel !== name; });
  };
  tabs.forEach(t => t.addEventListener('click', e => {
    e.preventDefault(); show(t.dataset.tab);
    try { history.replaceState(null, '', t.getAttribute('href')); } catch (_) {}
  }));

  // Photo: add, preview, change or remove
  const post = root.querySelector('[data-panel=post]');
  if (post) {
    const file = post.querySelector('#np-photo'), add = post.querySelector('.np-addphoto'), picked = post.querySelector('[data-picked]');
    const img = post.querySelector('[data-preview-img]');
    let blob = null;
    const clear = () => { file.value = ''; if (blob) { URL.revokeObjectURL(blob); blob = null; } picked.hidden = true; add.hidden = false; };
    post.querySelectorAll('[data-upload]').forEach(b => b.addEventListener('click', () => file.click()));
    file.addEventListener('change', () => {
      const f = file.files[0]; if (!f) { clear(); return; }
      if (blob) URL.revokeObjectURL(blob);
      blob = URL.createObjectURL(f); img.src = blob; picked.hidden = false; add.hidden = true;
    });
    post.querySelector('[data-remove-photo]').addEventListener('click', clear);

    // Meal search: type to find a recipe, tap it to fill in headline, servings and cost
    const q = post.querySelector('[data-meal-search]'), list = post.querySelector('[data-meal-results]');
    let meals = []; try { meals = JSON.parse(q.dataset.meals || '[]'); } catch (_) {}
    const close = () => { list.hidden = true; q.setAttribute('aria-expanded', 'false'); };
    const render = () => {
      const t = q.value.trim().toLowerCase();
      const hits = meals.filter(m => !t || m.t.toLowerCase().includes(t)).slice(0, 6);
      list.innerHTML = '';
      if (!hits.length) { const li = document.createElement('li'); li.className = 'none'; li.textContent = 'No recipe found. Just type your own headline below.'; list.appendChild(li); }
      hits.forEach(m => {
        const li = document.createElement('li'), b = document.createElement('button');
        b.type = 'button'; b.setAttribute('role', 'option');
        b.innerHTML = '<span></span><small></small>'; b.firstChild.textContent = m.t;
        b.lastChild.textContent = `${peso(m.c)} · ${m.s} serving${m.s === 1 ? '' : 's'}`;
        b.addEventListener('click', () => {
          const set = (n, v) => { const el = post.querySelector(`[name=${n}]`); if (el) el.value = v; };
          set('title', m.t); set('servings', m.s); set('cost_total', m.c);
          q.value = m.t; close();
        });
        li.appendChild(b); list.appendChild(li);
      });
      list.hidden = false; q.setAttribute('aria-expanded', 'true');
    };
    q.addEventListener('input', render); q.addEventListener('focus', render);
    q.addEventListener('keydown', e => { if (e.key === 'Escape') close(); if (e.key === 'Enter') e.preventDefault(); });
    document.addEventListener('click', e => { if (!e.target.closest('.np-find')) close(); });
  }

  // Recipe: add / remove ingredient rows and show a running cost estimate
  const rb = root.querySelector('[data-recipe-builder]');
  if (rb) {
    const list = rb.querySelector('[data-ing-list]'), tpl = rb.querySelector('[data-ing-template]'), out = rb.querySelector('[data-estimate]');
    const serv = rb.querySelector('[data-servings]');
    const update = () => {
      const rows = [...list.children];
      rows.forEach(r => { r.querySelector('[data-rm-ing]').hidden = rows.length < 2; });
      let total = 0, n = 0;
      rows.forEach(r => {
        const o = r.querySelector('select').selectedOptions[0], q = parseFloat(r.querySelector('input').value);
        if (o && o.dataset.price && q > 0) { total += parseFloat(o.dataset.price) * q; n++; }
      });
      const s = Math.max(1, parseInt(serv.value, 10) || 1);
      out.textContent = n ? `Estimated cost ${peso(total)} · ${peso(total / s)} per serving` : '';
    };
    rb.querySelector('[data-add-ing]').addEventListener('click', () => { list.appendChild(tpl.content.cloneNode(true)); update(); list.lastElementChild.querySelector('select').focus(); });
    list.addEventListener('click', e => { const b = e.target.closest('[data-rm-ing]'); if (b && list.children.length > 1) { b.closest('.np-ing').remove(); update(); } });
    rb.addEventListener('input', update); rb.addEventListener('change', update);
    update();
  }
})();

// ---------- Edit profile: preview a newly chosen cover / profile photo ----------
(() => {
  document.querySelectorAll('[data-pf-file]').forEach(inp => inp.addEventListener('change', () => {
    const f = inp.files[0]; if (!f) return;
    const box = document.querySelector(`[data-pf-preview="${inp.dataset.pfFile}"]`); if (!box) return;
    const url = URL.createObjectURL(f);
    if (inp.dataset.pfFile === 'cover') { box.classList.add('has-img'); box.innerHTML = ''; const i = new Image(); i.src = url; i.alt = 'New cover photo'; box.appendChild(i); }
    else { box.innerHTML = ''; const i = new Image(); i.src = url; i.alt = 'New profile photo'; i.className = 'avatar pf-avatar'; box.appendChild(i); }
  }));
})();

// ---------- Header dropdowns: notifications + messages ----------
(() => {
  const panel = document.getElementById('hd-panel');
  const btns = [...document.querySelectorAll('.hd-ic')];
  if (!panel || !btns.length) return;
  let open = null, token = 0;

  const close = () => {
    panel.hidden = true; panel.innerHTML = '';
    btns.forEach(b => b.setAttribute('aria-expanded', 'false'));
    open = null;
  };
  const place = btn => {
    const r = btn.getBoundingClientRect(), w = Math.min(380, window.innerWidth - 16);
    panel.style.width = w + 'px';
    panel.style.top = (r.bottom + 8) + 'px';
    panel.style.left = Math.max(8, Math.min(window.innerWidth - w - 8, r.right - w)) + 'px';
  };
  const show = async btn => {
    const type = btn.dataset.panel, mine = ++token;
    open = type;
    btns.forEach(b => b.setAttribute('aria-expanded', String(b.dataset.panel === type)));
    panel.hidden = false; place(btn);
    panel.innerHTML = '<p class="hd-empty">Loading…</p>';
    try {
      const res = await fetch('/panel.php?type=' + encodeURIComponent(type), { credentials: 'same-origin' });
      if (!res.ok) throw new Error(res.status);
      const html = await res.text();
      if (mine !== token) return;
      panel.innerHTML = html;
      if (type === 'notifs') document.querySelectorAll('[data-badge="notifs"]').forEach(x => { x.hidden = true; });
    } catch (e) {
      if (mine === token) panel.innerHTML = '<p class="hd-empty">Could not load. Try again.</p>';
    }
  };

  btns.forEach(b => b.addEventListener('click', e => {
    e.stopPropagation();
    if (open === b.dataset.panel && !panel.hidden) close(); else show(b);
  }));
  document.addEventListener('click', e => { if (!panel.hidden && !panel.contains(e.target)) close(); });
  document.addEventListener('keydown', e => { if (e.key === 'Escape' && !panel.hidden) close(); });
  window.addEventListener('resize', close);
})();
