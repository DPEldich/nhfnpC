(() => {
  const catalog = document.querySelector('#catalog');
  const form = document.querySelector('#catalog-filter');
  const field = name => form.elements.namedItem(name);
  const sort = document.querySelector('#catalog-sort');
  const sidebar = document.querySelector('#filter-sheet');
  const facets = document.querySelector('#technical-filters');
  const grid = document.querySelector('#catalog-grid');
  const status = document.querySelector('#catalog-status');
  const perPage = Number(catalog.dataset.perPage);
  const cards = document.getElementById('catalog-cards').content;
  const mainFacets = ['socket', 'ram_type', 'vram_gb', 'connection_type', 'storage_interface'];
  let current = new URLSearchParams(location.search);
  let request;

  function normalized(text) {
    return text.normalize('NFD').replace(/\p{M}/gu, '').replace(/[đĐ]/g, 'd').toLocaleLowerCase('vi');
  }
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
  function availableFacets(products, category) {
    const options = new Map();
    for (const product of products) {
      for (const variant of product.variants) {
        for (const [code, spec] of Object.entries(variant.attributes)) {
          if (!category && !mainFacets.includes(code)) continue;
          if (!options.has(code)) options.set(code, { name: spec.name, unit: spec.unit, values: new Set() });
          for (const value of spec.values) options.get(code).values.add(value);
        }
      }
    }
    return options;
  }
  // The mock endpoint supplies public SKU data. The view consumes items and page metadata only.
  async function fetchProducts(params, signal) {
    const { data } = await apiFetch(href(params), { signal });
    const category = params.get('category');
    const scope = data.items;
    const query = normalized(params.get('q') || '');
    const attributes = [...params].filter(([key]) => key.startsWith('attr_'));
    const matches = [];
    for (const product of scope) {
      if (params.has('brand') && product.brand !== params.get('brand')) continue;
      if (!normalized(product.name).includes(query)) continue;
      const variants = product.variants.filter(v =>
        (!params.has('min_price') || v.price >= Number(params.get('min_price'))) &&
        (!params.has('max_price') || v.price <= Number(params.get('max_price'))) &&
        attributes.every(([key, value]) => v.attributes[key.slice(5)]?.values.includes(value))
      );
      if (!variants.length) continue;
      const variant = variants.find(v => v.is_default) || variants[0];
      matches.push({ ...product, variant });
    }
    matches.sort((a, b) => {
      const diff = a.variant.price - b.variant.price;
      if (params.get('sort') === 'price_asc' && diff) return diff;
      if (params.get('sort') === 'price_desc' && diff) return -diff;
      return b.created_at.localeCompare(a.created_at) || b.id - a.id;
    });
    const totalPages = Math.max(1, Math.ceil(matches.length / perPage));
    const page = Math.min(totalPages, Math.max(1, parseInt(params.get('page'), 10) || 1));
    return {
      items: matches.slice((page - 1) * perPage, page * perPage),
      meta: { page, totalPages, total: matches.length }, facets: availableFacets(scope, category)
    };
  }
  function syncControls() {
    for (const key of ['q', 'category', 'brand', 'min_price', 'max_price']) field(key).value = current.get(key) || '';
    field('max_price').setCustomValidity('');
    sort.value = current.get('sort') || 'newest';
    document.querySelector('#facet-brand').value = field('brand').value;
    const preset = document.querySelector('#price-preset');
    const range = [field('min_price').value, field('max_price').value].join(',');
    preset.value = range === ',' ? '' : [...preset.options].some(o => o.value === range) ? range : 'custom';
    for (const link of sidebar.querySelectorAll('[data-category]')) {
      if (link.dataset.category === field('category').value) {
        link.setAttribute('aria-current', 'true');
        const branch = link.closest('.tree-branch');
        if (branch) branch.open = true;
      }
      else link.removeAttribute('aria-current');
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
      select.dataset.code = code;
      select.add(new Option('Tất cả', ''));
      for (const value of [...spec.values].sort((a,b) => a.localeCompare(b,'vi',{numeric:true}))) {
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
      if (['category','brand'].includes(key)) title = field(key).selectedOptions[0]?.textContent || value;
      if (key === 'min_price') title = 'Từ ' + formatVnd(value);
      if (key === 'max_price') title = 'Đến ' + formatVnd(value);
      if (key.startsWith('attr_')) title = (options.get(key.slice(5))?.name || 'Thông số') + ': ' + value;
      if (!title) continue;
      const button = document.createElement('button');
      button.textContent = title + ' ×';
      button.setAttribute('aria-label', 'Bỏ lọc ' + title);
      button.addEventListener('click', () => change(params => {
        params.delete(key);
        if (key === 'category') clearAttributes(params);
      }));
      chips.append(button);
    }
  }
  function renderResults({items, meta}) {
    grid.replaceChildren();
    for (const item of items) {
      const card = cards.querySelector('[data-product-id="' + item.id + '"]').cloneNode(true);
      const link = card.querySelector('a');
      const target = new URL(link.getAttribute('href'), document.baseURI);
      target.searchParams.set('sku', item.variant.sku);
      link.href = target;
      card.querySelector('img').src = item.variant.image_url;
      card.querySelector('.price').textContent = formatVnd(item.variant.price);
      grid.append(card);
    }
    status.textContent = meta.total ? meta.total + ' sản phẩm · Trang ' + meta.page + '/' + meta.totalPages : 'Không tìm thấy sản phẩm phù hợp.';
    const pages = document.querySelector('#catalog-pages');
    pages.replaceChildren();
    if (meta.totalPages <= 1) return;
    const nav = document.querySelector('#catalog-pager').content.cloneNode(true);
    for (const link of nav.querySelectorAll('a')) {
      const page = Number(link.textContent);
      if (page > meta.totalPages) { link.remove(); continue; }
      const params = new URLSearchParams(current);
      set(params, 'page', page > 1 ? String(page) : '');
      link.href = href(params);
      if (page === meta.page) link.setAttribute('aria-current', 'page');
      else link.removeAttribute('aria-current');
    }
    pages.append(nav);
  }
  async function refresh() {
    request?.abort();
    const controller = new AbortController();
    request = controller;
    syncControls();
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
      if ((p.get('category') || '') !== field('category').value) clearAttributes(p);
      for (const [key,value] of new FormData(form)) set(p, key, value.trim());
    });
  });
  catalog.addEventListener('click', event => {
    if (event.button || event.metaKey || event.ctrlKey || event.altKey || event.shiftKey) return;
    const link = event.target.closest('[data-category], .reset-filter, .pager a');
    if (!link) return;
    event.preventDefault();
    change(p => {
      if (link.matches('.reset-filter')) for (const key of [...p.keys()]) p.delete(key);
      else if (link.matches('[data-category]')) { set(p, 'category', link.dataset.category); clearAttributes(p); }
      else set(p, 'page', new URL(link.href).searchParams.get('page'));
    });
    if (link.closest('.pager')) document.querySelector('#result-title').scrollIntoView({block:'start'});
  });
  sort.addEventListener('change', () => change(p => set(p, 'sort', sort.value === 'newest' ? '' : sort.value)));
  sidebar.addEventListener('change', event => {
    const select = event.target;
    change(p => {
      if (select.dataset.code) set(p, 'attr_' + select.dataset.code, select.value);
      if (select.id === 'facet-brand') set(p, 'brand', select.value);
      if (select.id === 'price-preset') {
        const [min, max] = select.value.split(',');
        set(p, 'min_price', min); set(p, 'max_price', max);
      }
    });
  });
  window.addEventListener('popstate', () => { current = new URLSearchParams(location.search); refresh(); });
  refresh();
})();
