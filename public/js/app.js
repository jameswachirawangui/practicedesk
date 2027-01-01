// Small helpers only. Every page works from the server; this makes the forms quicker to use.
const $ = (s, el = document) => el.querySelector(s), $$ = (s, el = document) => [...el.querySelectorAll(s)];
const num = (v) => { const n = parseFloat(String(v).replace(',', '.')); return Number.isFinite(n) ? n : 0; };
const show = (n) => String(Math.round(n * 100) / 100);

// ---- Timesheet
const time = $('#time');
if (time) {
  const table = $('.sheet', time), body = $('tbody', table), status = $('#saved'), submit = $('#submit'), error = $('#time-error');
  let timer, dirty = false, saving = null, version = 0, offer = null;

  const rows = () => $$('tr[data-line]', body);
  const totals = () => {
    const day = Array(7).fill(0);
    rows().forEach((r) => {
      const h = $$('.h input', r).map((i, n) => { const v = num(i.value); i.classList.toggle('has', v > 0); day[n] += v; return v; });
      $('.total', r).textContent = show(h.reduce((a, b) => a + b, 0)) || '';
    });
    day.forEach((d, n) => { $$(`[data-total="${n}"]`, time).forEach((c) => { c.textContent = d ? show(d) : '–'; }); });
    const all = show(day.reduce((a, b) => a + b, 0));
    $$('[data-total=all]', time).forEach((c) => { c.textContent = all; });
    $('#empty').hidden = rows().length > 0;
  };
  // Accept 1:30 as well as 1.5, and round to the quarter hour.
  const tidy = (i) => {
    const m = i.value.trim().match(/^(\d{1,2}):([0-5]\d)$/);
    const v = m ? +m[1] + +m[2] / 60 : num(i.value);
    i.value = v > 0 ? show(Math.round(v * 4) / 4) : '';
  };
  const save = async () => {
    clearTimeout(timer);
    // Suggested hours are never saved until the person agrees to them.
    if (offer) { status.textContent = 'Not saved yet'; return false; }
    if (saving) { await saving; if (!dirty) return true; }
    const mine = version;
    const lines = rows().map((r) => ({
      phase_id: r.dataset.phase || null, internal: r.dataset.internal || null, note: $('.noted', r).value,
      hours: $$('.h input', r).map((i) => { tidy(i); return i.value === '' ? null : i.value; }),
    }));
    status.textContent = 'Saving…';
    saving = fetch(time.dataset.save, {
      method: 'PUT', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': $('meta[name=csrf-token]').content },
      body: JSON.stringify({ week: time.dataset.week, lines }),
    }).then(async (r) => {
      const d = await r.json().catch(() => ({}));
      if (!r.ok) throw new Error(r.status === 419 || r.status === 401 ? 'You have been signed out. Open this page again in a new tab, sign in, then save.' : Object.values(d.errors || {})[0]?.[0] || 'Your time was not saved. Check your connection and try again.');
      if (mine === version) dirty = false;
      status.textContent = dirty ? 'Not saved yet' : 'Saved';
      error.hidden = true;
      return true;
    }).catch((e) => {
      status.textContent = 'Not saved';
      error.textContent = e instanceof TypeError ? 'Your time was not saved. Check your connection and try again.' : e.message;
      error.hidden = false;
      return false;
    }).finally(() => { saving = null; });
    return saving;
  };
  const changed = () => { dirty = true; version++; status.textContent = 'Not saved yet'; clearTimeout(timer); timer = setTimeout(save, 1200); totals(); };

  if (!time.hasAttribute('data-locked')) {
    body.addEventListener('input', (e) => { e.target.classList.remove('offered'); changed(); });
    body.addEventListener('change', (e) => { if (e.target.closest('.h')) { tidy(e.target); totals(); } });
    // Up, down and Enter move between lines, as in a spreadsheet.
    body.addEventListener('keydown', (e) => {
      const cell = e.target.closest('.h');
      if (!cell || !['ArrowUp', 'ArrowDown', 'Enter'].includes(e.key)) return;
      e.preventDefault();
      const all = rows(), at = all.indexOf(cell.closest('tr')) + (e.key === 'ArrowUp' ? -1 : 1), n = $$('.h', cell.parentNode).indexOf(cell);
      const next = all[at] && $$('.h input', all[at])[n];
      if (next) { next.focus(); next.select(); }
    });
    body.addEventListener('click', (e) => {
      const x = e.target.closest('.x');
      if (!x) return;
      x.closest('tr').remove(); changed(); $('#add').focus();
    });
    const find = (phase, internal) => rows().find((r) => r.dataset.phase === phase && r.dataset.internal === internal);
    const addRow = (phase, internal, title, detail) => {
      const row = $('#line').content.firstElementChild.cloneNode(true);
      row.dataset.phase = phase; row.dataset.internal = internal;
      $('.t', row).textContent = title; $('.sub', row).textContent = detail;
      $$('input', row).forEach((i) => { if (i.dataset.name) i.setAttribute('aria-label', `${i.dataset.name}, ${title}, ${detail}`); });
      $('.x', row).setAttribute('aria-label', `Remove ${title}, ${detail}`);
      body.append(row);
      return row;
    };
    $('#add').addEventListener('change', (e) => {
      const o = e.target.selectedOptions[0];
      if (!o.value) return;
      const [phase, internal] = [o.dataset.phase || '', o.dataset.internal || ''];
      const row = find(phase, internal) || addRow(phase, internal, o.dataset.title, o.dataset.detail);
      e.target.value = ''; totals();
      ($$('.h input', row).find((i) => i.offsetParent) || $('.noted', row)).focus();
    });
    // ---- Hours suggested from a description
    const go = $('#tell-go'), box = $('#offer');
    const settle = () => {
      $$('.offered', time).forEach((i) => i.classList.remove('offered'));
      offer = null; box.hidden = true; go.disabled = false;
    };
    go?.addEventListener('click', async () => {
      const say = $('#tell-status'), text = $('#tell').value.trim();
      if (text.length < 5) { say.textContent = 'Write what you did first.'; $('#tell').focus(); return; }
      go.disabled = true; error.hidden = true; say.textContent = 'Reading your week. This can take a few seconds.';
      let d;
      try {
        const r = await fetch(go.dataset.url, {
          method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': $('meta[name=csrf-token]').content },
          body: JSON.stringify({ week: time.dataset.week, text }),
        });
        d = await r.json().catch(() => ({}));
        if (!r.ok) throw new Error(r.status === 429 ? 'That was a lot of tries. Wait a minute and try again.' : r.status === 419 || r.status === 401 ? 'You have been signed out. Sign in again in a new tab.' : Object.values(d.errors || {})[0]?.[0] || d.message || 'The AI service could not do this now. Fill in the hours by hand.');
      } catch (e) {
        say.textContent = e instanceof TypeError ? 'Check your connection and try again.' : e.message;
        go.disabled = false; return;
      }
      say.textContent = 'Nothing is saved until you agree.';
      offer = { added: [], cells: [], notes: [] };
      const points = [];
      let filled = 0;
      d.lines.forEach((l) => {
        const phase = l.phase_id ? String(l.phase_id) : '', internal = l.internal || '';
        let row = find(phase, internal);
        if (!row) { row = addRow(phase, internal, l.title, l.detail); offer.added.push(row); }
        $$('.h input', row).forEach((i, n) => {
          if (!l.hours[n]) return;
          // Hours the person typed are never replaced.
          if (num(i.value) > 0) { if (num(i.value) !== l.hours[n]) points.push(`${i.dataset.name}, ${l.title}: kept your ${i.value} hours, not the suggested ${show(l.hours[n])}.`); return; }
          offer.cells.push(i); i.value = show(l.hours[n]); i.classList.add('offered'); filled += l.hours[n];
          $(`.days [data-day="${n}"]`, time).classList.add('offered');
        });
        const note = $('.noted', row);
        if (l.note && !note.value) { note.value = l.note; offer.notes.push([note, l.note]); }
      });
      points.push(...d.assumptions.map((t) => `Check this: ${t}`), ...d.unclear.map((t) => `Not filled in: ${t}`));
      $('strong', box).textContent = filled ? `${show(filled)} hours suggested, shown with dashed borders. Check each one.` : 'No hours to suggest.';
      $('ul', box).replaceChildren(...points.map((t) => { const li = document.createElement('li'); li.textContent = t; return li; }));
      $('#offer-keep').hidden = !filled; $('#offer-undo').textContent = filled ? 'Undo' : 'Close';
      box.hidden = false; totals(); clearTimeout(timer); box.focus(); box.scrollIntoView({ block: 'nearest' });
    });
    $('#offer-keep')?.addEventListener('click', () => { settle(); $('#tell').value = ''; $('.tell').open = false; changed(); save(); });
    $('#offer-undo')?.addEventListener('click', () => {
      // Anything the person changed themselves stays.
      offer.cells.forEach((i) => { if (i.classList.contains('offered')) i.value = ''; });
      offer.notes.forEach(([n, was]) => { if (n.value === was) n.value = ''; });
      offer.added.forEach((r) => { if (!$$('.h input', r).some((i) => num(i.value) > 0)) r.remove(); });
      settle(); totals(); if (dirty) changed(); $('#tell').focus();
    });

    submit?.addEventListener('submit', async (e) => {
      e.preventDefault();
      if (offer) { error.textContent = 'Keep or undo the suggested hours before you submit.'; error.hidden = false; box.focus(); return; }
      const b = $('button', submit); b.disabled = true;
      if (await save()) submit.submit(); else b.disabled = false;
    });
    addEventListener('beforeunload', (e) => { if (dirty) e.preventDefault(); });
  }
  $$('.days button', time).forEach((b) => b.addEventListener('click', () => {
    table.dataset.day = b.dataset.day;
    $$('.days button', time).forEach((o) => o.setAttribute('aria-pressed', o === b));
  }));
  totals();
}

// ---- Engagement form: phases follow the chosen service, and hours can be shared out from a total
const plan = $('#plan');
if (plan) {
  const list = $('#phases'), tpl = $('#phase'), service = $('#service_line_id'), total = $('#plan-total'), services = JSON.parse(plan.dataset.services);
  const sum = () => { $('#plan-sum').textContent = show($$('.hours', list).reduce((a, i) => a + num(i.value), 0)); };
  const add = (name = '', hours = '') => {
    const row = tpl.content.firstElementChild.cloneNode(true), n = Date.now() + Math.floor(Math.random() * 1e6);
    $$('input', row).forEach((i) => { i.name = `phases[${n}][${i.dataset.field}]`; });
    $('[data-field=name]', row).value = name; $('.hours', row).value = hours; list.append(row); sum(); return row;
  };
  const share = () => {
    const chosen = services[service.value], t = num(total.value);
    if (!chosen) return;
    // Phases that already have time on them stay; only empty new ones are replaced.
    $$('.phase', list).forEach((r) => { if (!$('[data-id]', r)) r.remove(); });
    if ($$('.phase', list).length) return;
    let left = t;
    chosen.forEach((p, i) => { const h = i === chosen.length - 1 ? left : Math.round(t * p.share / 100 * 4) / 4; left = Math.round((left - h) * 4) / 4; add(p.name, t ? show(h) : ''); });
  };
  service.addEventListener('change', share);
  total?.addEventListener('input', share);
  list.addEventListener('input', sum);
  list.addEventListener('click', (e) => { const x = e.target.closest('.x'); if (x) { x.closest('.phase').remove(); sum(); } });
  $('#add-phase').addEventListener('click', () => $('input[data-field=name]', add()).focus());
  sum();
}

// ---- Settings: add and remove rows
$$('[data-rows]').forEach((box) => {
  $('[data-add]', box).addEventListener('click', () => {
    const row = $('template', box).content.firstElementChild.cloneNode(true), n = Date.now();
    $$('[data-field]', row).forEach((i) => { i.name = `${box.dataset.rows}[${n}][${i.dataset.field}]`; });
    $('[data-list]', box).append(row); $('input:not([type=hidden])', row).focus();
  });
  box.addEventListener('click', (e) => { const x = e.target.closest('.x'); if (x) x.closest('[data-row]').remove(); });
});
$$('input[type=range]').forEach((r) => r.addEventListener('input', () => { r.nextElementSibling.textContent = `${r.value}%`; }));
$$('select[data-go]').forEach((s) => s.addEventListener('change', () => s.form.submit()));
$$('[data-copy]').forEach((b) => b.addEventListener('click', async () => {
  const i = $(b.dataset.copy);
  try { await navigator.clipboard.writeText(i.value); b.textContent = 'Copied'; } catch { i.select(); b.textContent = 'Press Ctrl+C to copy'; }
}));
