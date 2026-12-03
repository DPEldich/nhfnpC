(() => {
  const root = document.documentElement;
  const button = document.querySelector('[data-theme-switch]');
  function describe() {
    button?.setAttribute('aria-label', root.dataset.bsTheme === 'dark' ? 'Chuyển sang giao diện sáng' : 'Chuyển sang giao diện tối');
  }
  button?.addEventListener('click', () => {
    root.dataset.bsTheme = root.dataset.bsTheme === 'dark' ? 'light' : 'dark';
    try { localStorage.setItem('nhfnpc-theme', root.dataset.bsTheme); } catch {}
    describe();
  });
  describe();

  document.addEventListener('click', event => {
    const toggle = event.target.closest('[data-password-toggle]');
    if (!toggle) return;
    const input = document.getElementById(toggle.getAttribute('aria-controls'));
    if (!input) return;
    const show = input.type === 'password';
    input.type = show ? 'text' : 'password';
    toggle.textContent = show ? 'Ẩn' : 'Hiện';
    toggle.setAttribute('aria-pressed', String(show));
    const labelText = (input.labels?.[0]?.textContent || 'mật khẩu').trim().toLowerCase();
    toggle.setAttribute('aria-label', (show ? 'Ẩn ' : 'Hiện ') + labelText);
  });

  const scrollNodes = new Set();
  function updateScrollState(el) {
    const overflow = el.scrollWidth - el.clientWidth > 2;
    const canLeft = overflow && el.scrollLeft > 2;
    const canRight = overflow && el.scrollLeft + el.clientWidth < el.scrollWidth - 2;
    if (canLeft) el.dataset.overflowLeft = 'true';
    else el.removeAttribute('data-overflow-left');
    if (canRight) el.dataset.overflowRight = 'true';
    else el.removeAttribute('data-overflow-right');
    if (el.classList.contains('table-responsive')) {
      if (overflow) {
        if (!el.hasAttribute('tabindex')) el.setAttribute('tabindex', '0');
        if (!el.hasAttribute('aria-label')) {
          const title = el.closest('section, .report-panel, .retail-panel')?.querySelector('h2, h3')?.textContent?.trim();
          el.setAttribute('aria-label', title ? 'Bảng ' + title : 'Bảng dữ liệu cuộn ngang');
        }
      } else if (el.getAttribute('tabindex') === '0') {
        el.removeAttribute('tabindex');
      }
      let hint = el.nextElementSibling?.classList.contains('scroll-hint') ? el.nextElementSibling : null;
      if (overflow && !hint) {
        hint = document.createElement('p');
        hint.className = 'scroll-hint';
        hint.setAttribute('aria-hidden', 'true');
        hint.textContent = '↔ Vuốt ngang hoặc dùng phím mũi tên để xem đủ cột';
        el.after(hint);
      }
      if (hint && hint.hidden !== !overflow) hint.hidden = !overflow;
    }
  }
  function bindScrollNode(el) {
    if (scrollNodes.has(el)) return;
    scrollNodes.add(el);
    el.addEventListener('scroll', () => updateScrollState(el), { passive: true });
    if (typeof ResizeObserver !== 'undefined') new ResizeObserver(() => updateScrollState(el)).observe(el);
    updateScrollState(el);
  }
  function scanScrollNodes(scope = document) {
    scope.querySelectorAll?.('.table-responsive, .account-menu').forEach(bindScrollNode);
  }

  const mediaSelector = '.product-photo img, .category-tile img, .sale-card img, .news-card img, .news-art img, .gallery-main img, .gallery-strip img, .pos-grid img, .selected-part img, .picker-part img, .product-summary img, .editor-photo img, .bag-row img, .mini-line img, .search-result img, .device-image, #thumb-preview';
  let probeCanvas;
  function inspectImage(img) {
    if (!img.complete || !img.naturalWidth) return;
    if (/\.(jpe?g)(\?|$)/i.test(img.currentSrc || img.src)) {
      img.dataset.opaque = '1';
      return;
    }
    try {
      probeCanvas ||= document.createElement('canvas');
      probeCanvas.width = 2;
      probeCanvas.height = 2;
      const ctx = probeCanvas.getContext('2d', { willReadFrequently: true });
      const w = img.naturalWidth, h = img.naturalHeight;
      ctx.clearRect(0, 0, 2, 2);
      ctx.drawImage(img, 0, 0, 1, 1, 0, 0, 1, 1);
      ctx.drawImage(img, w - 1, 0, 1, 1, 1, 0, 1, 1);
      ctx.drawImage(img, 0, h - 1, 1, 1, 0, 1, 1, 1);
      ctx.drawImage(img, w - 1, h - 1, 1, 1, 1, 1, 1, 1);
      const d = ctx.getImageData(0, 0, 2, 2).data;
      let whiteCorners = 0, transparentCorners = 0;
      for (let i = 0; i < 16; i += 4) {
        if (d[i + 3] < 245) transparentCorners++;
        else if (d[i] >= 238 && d[i + 1] >= 238 && d[i + 2] >= 238) whiteCorners++;
      }
      if (transparentCorners > 0) delete img.dataset.opaque;
      else if (whiteCorners >= 3) img.dataset.opaque = '1';
    } catch {}
  }
  function bindMedia(img) {
    if (img.dataset.mediaBound) return;
    img.dataset.mediaBound = '1';
    img.addEventListener('load', () => inspectImage(img));
    if (img.complete) inspectImage(img);
  }
  function scanMedia(scope = document) {
    if (scope.matches?.(mediaSelector)) bindMedia(scope);
    scope.querySelectorAll?.(mediaSelector).forEach(bindMedia);
  }

  scanScrollNodes();
  scanMedia();
  window.addEventListener('resize', () => scrollNodes.forEach(updateScrollState), { passive: true });
  new MutationObserver(mutations => {
    for (const m of mutations) {
      if (m.type === 'attributes' && m.target instanceof HTMLImageElement) inspectImage(m.target);
      for (const node of m.addedNodes) {
        if (node instanceof Element) {
          scanScrollNodes(node);
          scanMedia(node);
        }
      }
    }
    scrollNodes.forEach(updateScrollState);
  }).observe(document.body, { childList: true, subtree: true, attributes: true, attributeFilter: ['src', 'hidden'] });
})();
