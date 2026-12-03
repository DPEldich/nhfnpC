(() => {
  const tabs = [...document.querySelectorAll('[data-group]')];
  tabs.forEach(tab => tab.addEventListener('click', () => {
    tabs.forEach(item => item.setAttribute('aria-pressed', String(item === tab)));
    document.querySelectorAll('[data-products]').forEach(grid => {
      grid.hidden = grid.dataset.products !== tab.dataset.group;
    });
  }));

  const rail = document.getElementById('category-rail');
  const arrows = [...document.querySelectorAll('[data-scroll]')];
  function updateArrows() {
    arrows[0].disabled = rail.scrollLeft < 1;
    arrows[1].disabled = rail.scrollLeft >= rail.scrollWidth - rail.clientWidth - 1;
  }
  arrows.forEach(button => button.addEventListener('click', () => {
    rail.scrollBy({ left: Number(button.dataset.scroll) * rail.clientWidth * .8,
      behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth' });
  }));
  rail.addEventListener('scroll', updateArrows, { passive: true });
  new ResizeObserver(updateArrows).observe(rail);
  updateArrows();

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
