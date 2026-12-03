(() => {
  const tabs = [...document.querySelectorAll('[data-group]')];
  tabs.forEach(tab => tab.addEventListener('click', () => {
    tabs.forEach(item => item.setAttribute('aria-pressed', String(item === tab)));
    document.querySelectorAll('[data-products]').forEach(grid => {
      grid.hidden = grid.dataset.products !== tab.dataset.group;
    });
  }));

  const reducedMotion = matchMedia('(prefers-reduced-motion: reduce)');
  const railGroups = new Map();
  document.querySelectorAll('[data-scroll][aria-controls]').forEach(button => {
    const id = button.getAttribute('aria-controls');
    const rail = id ? document.getElementById(id) : null;
    if (!rail) return;
    if (!railGroups.has(rail)) railGroups.set(rail, []);
    railGroups.get(rail).push(button);
  });

  railGroups.forEach((buttons, rail) => {
    const prevButtons = buttons.filter(btn => Number(btn.dataset.scroll) < 0);
    const nextButtons = buttons.filter(btn => Number(btn.dataset.scroll) > 0);
    const controlsWrap = rail.classList.contains('product-rail') ? buttons[0]?.closest('.rail-controls') : null;

    function updateArrows() {
      const maxScroll = Math.max(0, rail.scrollWidth - rail.clientWidth);
      const fits = maxScroll <= 4;
      prevButtons.forEach(btn => { btn.disabled = fits || rail.scrollLeft <= 2; });
      nextButtons.forEach(btn => { btn.disabled = fits || rail.scrollLeft >= maxScroll - 2; });
      if (controlsWrap) controlsWrap.hidden = fits;
    }

    buttons.forEach(button => button.addEventListener('click', () => {
      rail.scrollBy({
        left: Number(button.dataset.scroll) * rail.clientWidth * 0.8,
        behavior: reducedMotion.matches ? 'instant' : 'smooth',
      });
    }));

    rail.addEventListener('scroll', updateArrows, { passive: true });
    new ResizeObserver(updateArrows).observe(rail);
    updateArrows();
  });
  window.addEventListener('load', () => {
    railGroups.forEach((_, rail) => rail.dispatchEvent(new Event('scroll')));
  });

  function tick(timer) {
    const now = Math.floor(Date.now() / 1000);
    const upcoming = now < Number(timer.dataset.start);
    const seconds = Math.max(0, Number(upcoming ? timer.dataset.start : timer.dataset.end) - now);
    timer.querySelector('span').textContent = upcoming ? 'Bắt đầu sau' : seconds ? 'Kết thúc sau' : 'Đã kết thúc';
    const days = Math.floor(seconds / 86400);
    const clock = [Math.floor(seconds / 3600) % 24, Math.floor(seconds / 60) % 60, seconds % 60];
    timer.querySelector('time').textContent = days + ' ngày ' + clock.map(n => String(n).padStart(2, '0')).join(':');
  }
  const timers = document.querySelectorAll('.countdown');
  timers.forEach(tick);
  setInterval(() => timers.forEach(tick), 1000);
  document.querySelector('[data-coupon]').addEventListener('click', async event => {
    const code = event.currentTarget.dataset.coupon;
    try {
      await navigator.clipboard.writeText(code);
      showToast('Đã sao chép mã ' + code);
    } catch { showToast('Mã giảm giá của bạn là ' + code); }
  });
})();
