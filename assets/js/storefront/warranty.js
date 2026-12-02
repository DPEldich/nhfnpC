(() => {
  const toggle = document.querySelector('[data-show-secret]');
  if (!toggle) return;
  const secret = document.getElementById(toggle.getAttribute('aria-controls'));
  toggle.hidden = false;
  toggle.addEventListener('click', () => {
    const reveal = secret.type === 'password';
    secret.type = reveal ? 'text' : 'password';
    toggle.textContent = reveal ? 'Ẩn' : 'Hiện';
    toggle.setAttribute('aria-pressed', String(reveal));
  });
})();
