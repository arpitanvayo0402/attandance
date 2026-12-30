// Light / dark theme switch. The server already renders the saved theme (cookie), so there's no flash.
(() => {
  const root = document.documentElement;
  const set = theme => {
    root.classList.add('theme-switching');                         // smooth colour fade
    root.setAttribute('data-theme', theme);
    root.setAttribute('data-bs-theme', theme);
    const meta = document.querySelector('meta[name="theme-color"]');
    if (meta) meta.setAttribute('content', theme === 'dark' ? '#0c0614' : '#f8f5fe');
    document.cookie = 'anvayo_theme=' + theme + ';path=/anvayo;max-age=31536000;SameSite=Lax';
    try { localStorage.setItem('anvayo_theme', theme); } catch (e) {}
    setTimeout(() => root.classList.remove('theme-switching'), 400);
  };
  document.addEventListener('click', e => {
    if (!e.target.closest('[data-theme-toggle]')) return;
    set(root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark');
  });
})();
