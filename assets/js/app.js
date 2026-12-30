// Move every modal to <body>. Page content has a fade-in animation, which creates a stacking
// context; a modal left inside it renders *under* Bootstrap's backdrop and can't be clicked.
document.querySelectorAll('.modal').forEach(m => { if (m.parentElement !== document.body) document.body.appendChild(m); });

// Themed confirmation pop-up (replaces the browser's "localhost says" box).
// Use on a <form> or a link/button:  data-confirm="message"  [data-confirm-title] [data-confirm-ok] [data-confirm-tone="danger"] [data-confirm-icon]
(() => {
  const modalEl = document.getElementById('confirmModal'); if (!modalEl) return;
  let pending = null;
  const open = d => {
    const danger = (d.confirmTone || 'danger') === 'danger';
    modalEl.classList.toggle('tone-danger', danger); modalEl.classList.toggle('tone-info', !danger);
    modalEl.querySelector('[data-cf-title]').textContent = d.confirmTitle || 'Are you sure?';
    modalEl.querySelector('[data-cf-text]').textContent  = d.confirm || "This action can't be undone.";
    modalEl.querySelector('[data-cf-icon]').className = 'bi bi-' + (d.confirmIcon || (danger ? 'trash3-fill' : 'question-circle-fill'));
    const ok = modalEl.querySelector('[data-cf-ok]');
    ok.querySelector('span').textContent = d.confirmOk || (danger ? 'Delete' : 'Confirm');
    ok.querySelector('i').className = 'bi bi-' + (danger ? 'trash3' : 'check-lg');
    ok.disabled = false;
    bootstrap.Modal.getOrCreateInstance(modalEl).show();
  };
  // Forms
  document.addEventListener('submit', e => {
    const f = e.target;
    if (!(f instanceof HTMLFormElement) || !f.hasAttribute('data-confirm') || f.dataset.confirmed === '1') return;
    if (!window.bootstrap) return;               // no Bootstrap → just submit
    e.preventDefault(); e.stopImmediatePropagation();
    pending = { form: f, submitter: e.submitter || null };
    open(f.dataset);
  }, true);
  // Links / buttons that aren't inside a confirming form
  document.addEventListener('click', e => {
    const el = e.target.closest('a[data-confirm],button[data-confirm]:not([type=submit])'); if (!el || !window.bootstrap) return;
    e.preventDefault(); pending = { link: el }; open(el.dataset);
  });
  modalEl.querySelector('[data-cf-ok]').addEventListener('click', e => {
    if (!pending) return;
    e.currentTarget.disabled = true;
    e.currentTarget.querySelector('span').textContent = 'Working…';
    const p = pending; pending = null;
    if (p.form) {
      p.form.dataset.confirmed = '1';
      if (p.form.requestSubmit) p.form.requestSubmit(p.submitter && p.submitter.form === p.form ? p.submitter : undefined); else p.form.submit();
    } else if (p.link) {
      if (p.link.href) window.location.href = p.link.href; else { p.link.removeAttribute('data-confirm'); p.link.click(); }
    }
  });
  modalEl.addEventListener('shown.bs.modal', () => {
    modalEl.querySelector('[data-cf-cancel]').focus();   // safe default: Enter cancels
    // When opened on top of another pop-up (e.g. the photo pop-up), keep it in front
    const drops = document.querySelectorAll('.modal-backdrop');
    if (drops.length > 1) { drops[drops.length - 1].style.zIndex = 1065; modalEl.style.zIndex = 1070; }
  });
  modalEl.addEventListener('hidden.bs.modal', () => { pending = null; modalEl.style.zIndex = ''; });
})();

// Mobile sidebar
document.querySelectorAll('[data-nav-toggle]').forEach(btn =>
  btn.addEventListener('click', () => document.body.classList.toggle('nav-open')));
document.querySelectorAll('[data-nav-close]').forEach(el =>
  el.addEventListener('click', () => document.body.classList.remove('nav-open')));

// Live clock
const clocks = document.querySelectorAll('[data-live-clock]');
if (clocks.length) {
  const tick = () => {
    const t = new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', second: '2-digit' });
    clocks.forEach(c => c.textContent = t);
  };
  tick();
  setInterval(tick, 1000);
}

// Live "worked so far" counter (sign-out pop-up)
document.querySelectorAll('[data-worked-since]').forEach(el => {
  const since = Number(el.dataset.workedSince);
  const tick = () => {
    const m = Math.max(0, Math.round((Date.now() - since) / 60000));
    el.textContent = Math.floor(m / 60) + 'h ' + String(m % 60).padStart(2, '0') + 'm';
  };
  tick();
  setInterval(tick, 30000);
});

// Colour task status selects to match their value
document.querySelectorAll('.status-select').forEach(sel => {
  const paint = () => {
    sel.classList.remove('s-pending', 's-in_progress', 's-completed');
    sel.classList.add('s-' + sel.value);
  };
  paint();
  sel.addEventListener('change', paint);
});

// Auto-dismiss success messages (errors stay until closed)
setTimeout(() => document.querySelectorAll('.alert-success.alert-dismissible').forEach(a => {
  if (window.bootstrap) bootstrap.Alert.getOrCreateInstance(a).close();
}), 5000);

// Bootstrap tooltips (attendance register cells)
window.addEventListener('load', () => {
  if (window.bootstrap) document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(el => new bootstrap.Tooltip(el));
});

// Live "email already in use" check (Employees / Administrators forms)
document.querySelectorAll('[data-email-check]').forEach(input => {
  const form = input.form;
  const holder = input.closest('.input-icon') || input;
  const msg = document.createElement('div');
  msg.className = 'email-feedback';
  msg.setAttribute('role', 'alert');
  holder.after(msg);
  const submitBtn = form.querySelector('button:not([type="button"])');
  let timer, seq = 0;

  const setState = (inUse, text) => {
    input.dataset.inUse = inUse ? '1' : '';
    input.classList.toggle('is-invalid', inUse);
    msg.innerHTML = inUse ? '<i class="bi bi-exclamation-circle-fill"></i> ' + text : '';
    if (submitBtn) submitBtn.disabled = inUse;
  };
  const check = async () => {
    const value = input.value.trim();
    if (!value || !input.checkValidity()) { setState(false, ''); return; }
    const except = form.elements['id'] ? form.elements['id'].value : '';
    const mine = ++seq;
    try {
      const res = await fetch('/anvayo/admin/check_email.php?email=' + encodeURIComponent(value) + '&except=' + encodeURIComponent(except), { credentials: 'same-origin' });
      const data = await res.json();
      if (mine === seq) setState(!!data.inUse, data.message || '');
    } catch (e) { /* network error: the server still checks on save */ }
  };

  input.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(check, 400); });
  input.addEventListener('blur', check);
  form.addEventListener('submit', e => { if (input.dataset.inUse === '1') { e.preventDefault(); input.focus(); } });
  // Edit pop-ups are refilled on open: reset any previous warning
  const modal = input.closest('.modal');
  if (modal) modal.addEventListener('shown.bs.modal', () => { setState(false, ''); });
  if (input.value) check(); // re-check a value restored after a failed submit
});

// Open pop-ups marked data-auto-show (e.g. shift summary after check-out)
window.addEventListener('load', () => {
  if (window.bootstrap) document.querySelectorAll('.modal[data-auto-show]').forEach(m => bootstrap.Modal.getOrCreateInstance(m).show());
});

// Show / hide password buttons (admin forms). The Profile page has its own handler, so only [data-pw-toggle] is used here.
document.addEventListener('click', e => {
  const btn = e.target.closest('[data-pw-toggle]'); if (!btn) return;
  const input = btn.parentElement.querySelector('input'), show = input.type === 'password';
  input.type = show ? 'text' : 'password';
  btn.innerHTML = `<i class="bi bi-eye${show ? '-slash' : ''}"></i>`;
  btn.title = show ? 'Hide password' : 'Show password';
  btn.setAttribute('aria-label', btn.title);
  input.focus();
});
// Hide any revealed password again whenever a pop-up opens or a form is submitted
const hidePasswords = root => root.querySelectorAll('[data-pw-toggle]').forEach(btn => {
  const input = btn.parentElement.querySelector('input'); if (input) input.type = 'password';
  btn.innerHTML = '<i class="bi bi-eye"></i>'; btn.title = 'Show password'; btn.setAttribute('aria-label', btn.title);
});
document.addEventListener('show.bs.modal', e => hidePasswords(e.target));
document.addEventListener('submit', e => hidePasswords(e.target));

// Website-style headings: the last word of each page title gets the lavender gradient ("…your <school.>")
document.querySelectorAll('.page-heading h1').forEach(h => {
  if (h.querySelector('.hl')) return;
  const text = h.textContent.trim(), i = text.lastIndexOf(' ');
  const span = document.createElement('span'); span.className = 'hl'; span.textContent = i < 0 ? text : text.slice(i + 1);
  h.textContent = i < 0 ? '' : text.slice(0, i + 1);
  h.appendChild(span);
});

// ---------- Lists: instant search + filter chips ----------
document.querySelectorAll('[data-list-tools]').forEach(box => {
  const panel = box.closest('.panel'), table = panel && panel.querySelector('table');
  if (!table || !table.tBodies[0]) return;
  const rows = [...table.tBodies[0].rows].filter(r => r.hasAttribute('data-status'));
  const input = box.querySelector('[data-lt-search]'), result = box.querySelector('[data-lt-result]');
  const chips = [...box.querySelectorAll('[data-lt-filter]')];
  if (!rows.length) { box.hidden = true; return; }               // nothing to search yet
  const matchFilter = (r, f) => f === 'all' || r.dataset.status === f || (' ' + (r.dataset.flags || '') + ' ').includes(' ' + f + ' ');
  chips.forEach(c => { c.querySelector('[data-lt-count]').textContent = rows.filter(r => matchFilter(r, c.dataset.ltFilter)).length; });
  // a filter with nothing in it is pointless as a starting point → fall back to "All"
  let filter = box.dataset.start || 'all';
  if (!rows.some(r => matchFilter(r, filter))) filter = 'all';
  const cols = table.tHead ? table.tHead.rows[0].cells.length : 1;
  const none = document.createElement('tr'); none.className = 'lt-none'; none.hidden = true;
  none.innerHTML = `<td colspan="${cols}" class="empty-state"><i class="bi bi-search"></i><strong>No matches</strong><span data-lt-none-text></span><div class="mt-2"><button type="button" class="btn btn-sm btn-light" data-lt-clear>Clear search & filter</button></div></td>`;
  table.tBodies[0].appendChild(none);
  const apply = () => {
    const q = input.value.trim().toLowerCase();
    let shown = 0;
    rows.forEach(r => { const ok = matchFilter(r, filter) && (!q || r.textContent.toLowerCase().includes(q)); r.hidden = !ok; if (ok) shown++; });
    chips.forEach(c => { const on = c.dataset.ltFilter === filter; c.classList.toggle('active', on); c.setAttribute('aria-pressed', on); });
    none.hidden = shown > 0;
    none.querySelector('[data-lt-none-text]').textContent = q ? `Nothing matches "${input.value.trim()}".` : 'Nothing in this filter.';
    result.textContent = (q || filter !== 'all') ? `Showing ${shown} of ${rows.length}` : '';
  };
  input.addEventListener('input', apply);
  input.addEventListener('keydown', e => { if (e.key === 'Escape') { input.value = ''; apply(); } });
  chips.forEach(c => c.addEventListener('click', () => { filter = c.dataset.ltFilter; apply(); }));
  none.querySelector('[data-lt-clear]').addEventListener('click', () => { input.value = ''; filter = 'all'; apply(); input.focus(); });
  apply();
});

// ---------- Every form: one click only, with visible "Saving…" feedback ----------
document.addEventListener('submit', e => {
  if (e.defaultPrevented) return;                                  // a page script is handling this form itself
  const form = e.target; if (form.hasAttribute('data-no-busy')) return;
  const btn = e.submitter || form.querySelector('button[type=submit],button:not([type])');
  if (!btn || btn.dataset.busy) return;
  const text = btn.dataset.busyText || ((form.method || 'get').toLowerCase() === 'get' ? 'Loading…' : 'Saving…');
  setTimeout(() => {                                               // after the browser has read the clicked button's value
    btn.dataset.busy = '1'; btn.dataset.label = btn.innerHTML; btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span>' + (btn.classList.contains('btn-icon') ? '' : ' ' + text);
  }, 0);
});
window.addEventListener('pageshow', e => {                         // coming "Back" to a page: re-enable its buttons
  if (!e.persisted) return;
  document.querySelectorAll('button[data-busy]').forEach(b => { b.disabled = false; b.innerHTML = b.dataset.label; delete b.dataset.busy; });
});

// ---------- Leave form: end date can't be before start; live day count ----------
document.querySelectorAll('[data-leave-summary]').forEach(box => {
  const form = box.closest('form'), from = form.elements['start_date'], to = form.elements['end_date'];
  const fmt = d => d.toLocaleDateString(undefined, { weekday: 'short', day: 'numeric', month: 'short' });
  const update = () => {
    if (from.value) { to.min = from.value; if (to.value && to.value < from.value) to.value = from.value; }
    if (!from.value || !to.value) { box.hidden = true; return; }
    const a = new Date(from.value + 'T00:00:00'), b = new Date(to.value + 'T00:00:00');
    let days = 0, working = 0;
    for (let d = new Date(a); d <= b; d.setDate(d.getDate() + 1)) { days++; if (d.getDay() !== 0) working++; }
    box.hidden = false;
    box.innerHTML = `<i class="bi bi-calendar-range"></i><div><strong>${days} day${days > 1 ? 's' : ''}</strong> · ${working} working day${working === 1 ? '' : 's'}`
      + `<small>${fmt(a)}${days > 1 ? ' → ' + fmt(b) : ''}${days !== working ? ' · Sundays are weekly offs' : ''}</small></div>`;
  };
  from.addEventListener('change', update); to.addEventListener('change', update); update();
});

// ---------- Editing a task: bring the form into view ----------
const editBanner = document.querySelector('[data-edit-banner]');
if (editBanner) {
  const f = editBanner.closest('.panel');
  if (window.innerWidth < 992) f.scrollIntoView({ behavior: 'smooth', block: 'start' });
  const title = f.querySelector('input[name=title]'); if (title) { title.focus(); title.setSelectionRange(title.value.length, title.value.length); }
}
