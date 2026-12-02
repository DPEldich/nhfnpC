(() => {
  const root = document.documentElement;
  const button = document.querySelector('[data-theme-switch]');
  if (!button) return;
  function describe() {
    button.setAttribute('aria-label', root.dataset.bsTheme === 'dark' ? 'Chuyển sang giao diện sáng' : 'Chuyển sang giao diện tối');
  }
  button.addEventListener('click', () => {
    root.dataset.bsTheme = root.dataset.bsTheme === 'dark' ? 'light' : 'dark';
    try { localStorage.setItem('nhfnpc-theme', root.dataset.bsTheme); } catch {}
    describe();
  });
  describe();
})();
