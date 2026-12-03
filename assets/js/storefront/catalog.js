(() => {
  const catalog = document.querySelector('#catalog');
  const form = document.querySelector('#catalog-filter');
  const field = name => form.elements.namedItem(name);
  const sort = document.querySelector('#catalog-sort');
  const sidebar = document.querySelector('#filter-sheet');
  const filterToggle = document.querySelector('#filter-sheet-toggle');
  const facets = document.querySelector('#technical-filters');
  const grid = document.querySelector('#catalog-grid');
  const status = document.querySelector('#catalog-status');
  const cardTpl = document.getElementById('catalog-card-template').content;
  let current = new URLSearchParams(location.search);
  let request;

  function set(params, key, value) {
    if (value) params.set(key, value);
    else params.delete(key);
  }
  function href(params) {
    const url = new URL(catalog.dataset.endpoint, document.baseURI);
    url.search = params.toString();
    return url;
  }
  function clearAttributes(params) {
    for (const key of [...params.keys()]) if (key.startsWith('attr_')) params.delete(key);
  }
  function categoryLabel(slug) {
    if (!slug) return '';
    const link = sidebar.querySelector(`[data-category="${CSS.escape(slug)}"]`);
    return link ? link.textContent.trim() : slug;
  }
  async function fetchProducts(params, signal) {
    const { data, meta } = await apiFetch(href(params), { signal });
    const options = new Map();
    for (const [code, spec] of Object.entries(data.facets || {})) {
      options.set(code, { name: spec.name, unit: spec.unit, values: spec.values || [] });
    }
    return {
      items: data.items || [],
      meta: {
        page: Number(meta.page || 1),
        totalPages: Number(meta.total_pages || 1),
        total: Number(meta.total || 0),
      },
      facets: options,
    };
  }
  function syncCategoryTree() {
    const activeCat = current.get('category') || '';
    field('category').value = activeCat;
    for (const link of sidebar.querySelectorAll('[data-category]')) {
      if (link.dataset.category === activeCat) {
        link.setAttribute('aria-current', 'true');
        const branch = link.closest('.tree-branch');
        if (branch) branch.open = true;
      } else link.removeAttribute('aria-current');
    }
  }
  function syncControls(includeTextInputs = false) {
    if (includeTextInputs) {
      for (const key of ['q', 'min_price', 'max_price']) {
        const el = field(key);
        if (el && document.activeElement !== el) el.value = current.get(key) || '';
      }
    }
    field('max_price').setCustomValidity('');
    field('brand').value = current.get('brand') || '';
    sort.value = current.get('sort') || 'newest';
    syncCategoryTree();
  }
  function syncFilterBadge() {
    let count = 0;
    for (const [k, v] of current) {
      if (v && k !== 'page' && k !== 'sort') count++;
    }
    catalog.dataset.activeFilters = String(count);
    if (filterToggle) {
      filterToggle.dataset.activeCount = String(count);
      filterToggle.textContent = count > 0 ? `Bộ lọc (${count})` : 'Bộ lọc';
    }
  }
  function renderFacets(options) {
    const focused = facets.contains(document.activeElement) ? document.activeElement.dataset.code : null;
    facets.replaceChildren();
    for (const [code, spec] of options) {
      const label = document.createElement('label');
      label.textContent = spec.name;
      const select = document.createElement('select');
      select.className = 'form-select';
      select.name = 'attr_' + code;
      select.dataset.code = code;
      select.add(new Option('Tất cả', ''));
      for (const value of [...spec.values].sort((a, b) => a.localeCompare(b, 'vi', { numeric: true }))) {
        select.add(new Option([value, spec.unit].filter(Boolean).join(' '), value));
      }
      select.value = current.get('attr_' + code) || '';
      label.append(select);
      facets.append(label);
      if (focused === code) select.focus({ preventScroll: true });
    }
  }
  function renderChips(options) {
    const chips = document.querySelector('#filter-chips');
    chips.replaceChildren();
    for (const [key, value] of current) {
      let title;
      if (key === 'q') title = 'Tên: ' + value;
      if (key === 'category') title = categoryLabel(value);
      if (key === 'brand') title = field('brand').selectedOptions[0]?.textContent || value;
      if (key === 'min_price') title = 'Từ ' + formatVnd(value);
      if (key === 'max_price') title = 'Đến ' + formatVnd(value);
      if (key.startsWith('attr_')) title = (options.get(key.slice(5))?.name || 'Thông số') + ': ' + value;
      if (!title) continue;
      const button = document.createElement('button');
      button.type = 'button';
      button.textContent = title + ' ×';
      button.setAttribute('aria-label', 'Bỏ lọc ' + title);
      button.addEventListener('click', () => {
        if (['q', 'min_price', 'max_price'].includes(key) && field(key)) field(key).value = '';
        change(params => {
          params.delete(key);
          if (key === 'category') clearAttributes(params);
        });
      });
      chips.append(button);
    }
    syncFilterBadge();
  }
  function renderResults({ items, meta }) {
    grid.replaceChildren();
    for (const item of items) {
      const card = cardTpl.firstElementChild.cloneNode(true);
      card.dataset.productId = String(item.id);
      const link = card.querySelector('a');
      const target = new URL(item.url, document.baseURI);
      target.searchParams.set('sku', item.variant.sku);
      link.href = target;
      const img = card.querySelector('img');
      img.src = item.variant.image_url;
      if (/\.(jpe?g)$/i.test(item.variant.image_url)) img.dataset.opaque = '1';
      const brandNode = card.querySelector('.product-brand');
      brandNode.textContent = item.brand_name || item.brand;
      if (item.is_showroom) {
        const srTag = document.createElement('span');
        srTag.className = 'showroom-chip';
        srTag.textContent = 'Showroom';
        brandNode.append(' ', srTag);
      }
      if (item.variant.is_flash_sale) {
        const tag = document.createElement('span');
        tag.className = 'sale-chip';
        tag.textContent = 'Flash Sale';
        brandNode.append(' ', tag);
      }
      card.querySelector('strong').textContent = item.name;
      const isPc = item.product_type === 'prebuilt_pc';
      const totalVar = Number(item.total_variants) || 1;
      const matchVar = Number(item.matching_variants) || 1;
      const metaNode = card.querySelector('.product-card-meta');
      if (metaNode) {
        if (isPc) {
          metaNode.hidden = false;
          metaNode.textContent = matchVar < totalVar
            ? `${matchVar}/${totalVar} cấu hình phù hợp`
            : `${totalVar} cấu hình`;
        } else {
          metaNode.hidden = true;
          metaNode.textContent = '';
        }
      }
      const priceEl = card.querySelector('.price');
      const pricePrefix = (isPc && matchVar > 1) ? 'Từ ' : '';
      priceEl.textContent = pricePrefix + formatVnd(item.variant.price);
      if (item.variant.is_flash_sale && Number(item.variant.original_price) > Number(item.variant.price)) {
        const del = document.createElement('del');
        del.textContent = formatVnd(item.variant.original_price);
        priceEl.append(' ', del);
      }
      grid.append(card);
    }
    status.textContent = meta.total ? meta.total + ' sản phẩm · Trang ' + meta.page + '/' + meta.totalPages : 'Không tìm thấy sản phẩm phù hợp.';
    catalog.dataset.state = meta.total ? 'ready' : 'empty';
    const pages = document.querySelector('#catalog-pages');
    pages.replaceChildren();
    if (meta.totalPages <= 1) return;
    const nav = document.createElement('nav');
    nav.className = 'pager';
    nav.setAttribute('aria-label', 'Phân trang');
    const makePageLink = (pageNum, label, isCurrent = false) => {
      const link = document.createElement('a');
      link.className = 'icon-btn';
      link.textContent = label;
      const params = new URLSearchParams(current);
      set(params, 'page', pageNum > 1 ? String(pageNum) : '');
      link.href = href(params);
      if (isCurrent) link.setAttribute('aria-current', 'page');
      return link;
    };
    const makeEllipsis = () => {
      const span = document.createElement('span');
      span.className = 'pager-ellipsis';
      span.textContent = '…';
      span.setAttribute('aria-hidden', 'true');
      span.style.cssText = 'padding:0 6px;color:var(--text-secondary);align-self:center;font-weight:600';
      return span;
    };
    const total = meta.totalPages;
    const cur = meta.page;
    if (cur > 1) nav.append(makePageLink(cur - 1, '‹'));
    const picks = new Set([1, total]);
    for (let p = Math.max(1, cur - 1); p <= Math.min(total, cur + 1); p++) picks.add(p);
    if (cur <= 3) [2, 3, 4].forEach((p) => p <= total && picks.add(p));
    if (cur >= total - 2) [total - 1, total - 2, total - 3].forEach((p) => p >= 1 && picks.add(p));
    const sorted = [...picks].sort((a, b) => a - b);
    let prev = 0;
    for (const p of sorted) {
      if (prev && p - prev > 1) nav.append(makeEllipsis());
      nav.append(makePageLink(p, String(p), p === cur));
      prev = p;
    }
    if (cur < total) nav.append(makePageLink(cur + 1, '›'));
    pages.append(nav);
  }
  async function refresh() {
    request?.abort();
    const controller = new AbortController();
    request = controller;
    syncControls(false);
    syncFilterBadge();
    catalog.dataset.state = 'loading';
    grid.setAttribute('aria-busy', 'true');
    try {
      const result = await fetchProducts(current, controller.signal);
      if (controller.signal.aborted) return;
      set(current, 'page', result.meta.page > 1 ? String(result.meta.page) : '');
      history.replaceState(null, '', href(current));
      renderFacets(result.facets);
      renderChips(result.facets);
      renderResults(result);
    } catch (error) {
      if (!controller.signal.aborted) {
        grid.replaceChildren();
        document.querySelector('#catalog-pages').replaceChildren();
        catalog.dataset.state = 'error';
        status.textContent = 'Không thể tải sản phẩm. Hãy nhấn Áp dụng để thử lại.';
      }
    } finally { if (!controller.signal.aborted) grid.removeAttribute('aria-busy'); }
  }
  function change(update) {
    const next = new URLSearchParams(current);
    next.delete('page');
    update(next);
    current = next;
    if (href(next).href !== location.href) history.pushState(null, '', href(next));
    refresh();
  }
  form.addEventListener('input', () => field('max_price').setCustomValidity(''));
  form.addEventListener('submit', event => {
    event.preventDefault();
    if (field('min_price').value && field('max_price').value && field('min_price').valueAsNumber > field('max_price').valueAsNumber) {
      field('max_price').setCustomValidity('Giá đến phải lớn hơn hoặc bằng giá từ.');
      field('max_price').reportValidity();
      return;
    }
    change(p => {
      for (const [key, value] of new FormData(form)) {
        const clean = String(value).trim();
        if (key === 'sort') set(p, 'sort', clean === 'newest' ? '' : clean);
        else set(p, key, clean);
      }
    });
    bootstrap.Offcanvas.getInstance(sidebar)?.hide();
  });
  catalog.addEventListener('click', event => {
    if (event.button || event.metaKey || event.ctrlKey || event.altKey || event.shiftKey) return;
    const link = event.target.closest('[data-category], .reset-filter, .pager a');
    if (!link) return;
    event.preventDefault();
    if (link.matches('.reset-filter')) {
      for (const key of ['q', 'min_price', 'max_price']) field(key).value = '';
      change(p => { for (const key of [...p.keys()]) p.delete(key); });
      bootstrap.Offcanvas.getInstance(sidebar)?.hide();
      return;
    }
    if (link.matches('[data-category]')) {
      change(p => {
        set(p, 'category', link.dataset.category);
        clearAttributes(p);
      });
      return;
    }
    change(p => set(p, 'page', new URL(link.href).searchParams.get('page')));
    document.querySelector('#result-title').scrollIntoView({ block: 'start' });
  });
  sort.addEventListener('change', () => change(p => set(p, 'sort', sort.value === 'newest' ? '' : sort.value)));
  sidebar.addEventListener('change', event => {
    const select = event.target;
    if (!select.matches('select')) return;
    change(p => {
      if (select.dataset.code) set(p, 'attr_' + select.dataset.code, select.value);
      if (select.id === 'facet-brand') set(p, 'brand', select.value);
    });
  });
  window.addEventListener('popstate', () => {
    current = new URLSearchParams(location.search);
    for (const key of ['q', 'min_price', 'max_price']) field(key).value = current.get(key) || '';
    refresh();
  });
  for (const key of ['q', 'min_price', 'max_price']) field(key).value = current.get(key) || '';
  refresh();
})();
