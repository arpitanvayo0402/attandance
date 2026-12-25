// Move every modal to <body>. Page content has a fade-in animation, which creates a stacking
// context; a modal left inside it renders *under* Bootstrap's backdrop and can't be clicked.
document.querySelectorAll('.modal').forEach(m => { if (m.parentElement !== document.body) document.body.appendChild(m); });

// Confirmation prompts
document.querySelectorAll('[data-confirm]').forEach(el => el.addEventListener('click', e => {
  if (!confirm(el.dataset.confirm || 'Are you sure?')) e.preventDefault();
}));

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
