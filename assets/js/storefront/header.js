(() => {
  const buttons = [...document.querySelectorAll('[data-curtain]')];
  const shade = document.querySelector('.curtain-shade');
  const field = document.getElementById('live-search');
  const clearBtn = document.getElementById('search-clear');
  const advancedLink = document.getElementById('search-advanced');
  const results = document.getElementById('search-results');
  const status = document.getElementById('search-status');
  let active = null;
  let timer;
  let request;
  function syncSearchUi() {
    const q = field.value.trim();
    if (clearBtn) clearBtn.hidden = field.value.length === 0;
    if (advancedLink) {
      const target = new URL(advancedLink.dataset.baseHref || advancedLink.href, document.baseURI);
      if (q) target.searchParams.set('q', q);
      else target.searchParams.delete('q');
      advancedLink.href = target;
    }
  }
  function resetSearch() {
    clearTimeout(timer);
    request?.abort();
    status.textContent = '';
    results.replaceChildren();
  }
  function close(restoreFocus = true) {
    if (!active) return;
    const trigger = active;
    active = null;
    document.getElementById(trigger.dataset.curtain).hidden = true;
    trigger.setAttribute('aria-expanded', 'false');
    shade.hidden = true;
    resetSearch();
    field.value = '';
    syncSearchUi();
    if (restoreFocus) trigger.focus();
  }
  buttons.forEach(button => button.addEventListener('click', () => {
    const toggleOff = active === button;
    close(false);
    if (toggleOff) return;
    active = button;
    const panel = document.getElementById(button.dataset.curtain);
    panel.hidden = false;
    button.setAttribute('aria-expanded', 'true');
    shade.hidden = false;
    if (panel.contains(field)) field.focus();
    else panel.querySelector('a')?.focus();
  }));
  shade.addEventListener('click', () => close());
  document.querySelector('[data-close-curtain]').addEventListener('click', () => close());
  clearBtn?.addEventListener('click', () => {
    field.value = '';
    resetSearch();
    syncSearchUi();
    field.focus();
  });
  field.addEventListener('keydown', event => {
    if (event.key === 'Enter' && field.value.trim() && advancedLink) {
      event.preventDefault();
      location.assign(advancedLink.href);
    }
  });
  document.addEventListener('keydown', event => {
    if (event.key === 'Escape' && active) {
      event.preventDefault();
      close(true);
    }
  });
  document.addEventListener('focusin', event => {
    if (active && !event.target.closest('.site-header')) close(false);
  });
  document.addEventListener('click', event => {
    if (event.target.closest('[data-preview], [data-bs-toggle="offcanvas"], .site-header a')) close(false);
  });
  const drawer = document.getElementById('mobile-nav');
  drawer.addEventListener('click', event => {
    if (event.target.closest('a')) bootstrap.Offcanvas.getInstance(drawer)?.hide();
  });
  window.matchMedia('(max-width: 991px)').addEventListener('change', () => close(false));
  field.addEventListener('input', () => {
    resetSearch();
    syncSearchUi();
    const query = field.value.trim();
    if (!query) return;
    const controller = new AbortController();
    request = controller;
    timer = setTimeout(async () => {
      const endpoint = new URL(field.dataset.endpoint, document.baseURI);
      endpoint.searchParams.set('q', query);
      try {
        const { data } = await apiFetch(endpoint, { signal: controller.signal });
        if (controller.signal.aborted) return;
        status.textContent = data.items.length ? data.items.length + ' sản phẩm' : 'Không tìm thấy sản phẩm.';
        for (const item of data.items) {
          const link = document.createElement('a');
          link.className = 'search-result text-reset';
          link.href = item.url;
          const img = document.createElement('img');
          img.src = item.image_url;
          img.alt = '';
          if (/\.(jpe?g)$/i.test(item.image_url)) img.dataset.opaque = '1';
          const text = document.createElement('span');
          text.textContent = item.name;
          const price = document.createElement('small');
          const isPc = item.product_type === 'prebuilt_pc';
          const matchVar = Number(item.matching_variants) || 1;
          const totalVar = Number(item.total_variants) || matchVar;
          const parts = [((isPc && matchVar > 1) ? 'Từ ' : '') + formatVnd(item.price)];
          if (isPc) {
            parts.push(matchVar < totalVar ? `${matchVar}/${totalVar} cấu hình phù hợp` : `${totalVar} cấu hình`);
          }
          if (item.is_showroom) parts.push('Trưng bày');
          if (item.is_flash_sale) parts.push('Flash Sale');
          price.textContent = parts.join(' · ');
          text.append(price);
          link.append(img, text);
          results.append(link);
        }
      } catch (error) {
        if (!controller.signal.aborted) status.textContent = 'Không thể tải kết quả. Hãy thử lại.';
      }
    }, 120);
  });
})();
