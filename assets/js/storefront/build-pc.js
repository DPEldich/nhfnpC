(() => {
  const root = document.getElementById('studio-app');
  if (!root) return;
  const compat = globalThis.BuildCompat;
  if (!compat) return;

  const config = JSON.parse(root.dataset.studio);
  const { parts, multiple, saved } = config;
  const el = id => document.getElementById(id);
  const picker = el('componentPickerModal');
  const pickerDialog = picker.querySelector('.picker-dialog');
  const compatDetails = el('compatibility');
  const compatList = el('compat-list');
  const nameField = el('build-name');
  const select = el('saved-build');
  const notice = el('build-notice');
  const printBtn = el('print-build');
  const quotePrompt = el('quote-save-prompt');
  const conflictBox = el('cta-conflict');
  const conflictText = el('cta-conflict-text');
  const conflictLink = el('cta-conflict-link');

  const money = compat.formatMoney;
  const labels = {
    danger: 'Có xung đột',
    warning: 'Cần xác minh',
    success: 'Tương thích',
    pending: 'Chờ chọn linh kiện',
  };
  const slotLabels = Object.create(null);
  root.querySelectorAll('[data-slot]').forEach(row => {
    slotLabels[row.dataset.slot] = row.querySelector('h3')?.textContent?.trim() || row.dataset.slot;
  });

  const mobileQuery = matchMedia('(max-width: 760px)');
  let items = {};
  let current = null;
  let activeSlot = '';
  let busy = false;
  let dirty = false;

  function sameItems(a, b) {
    const keysA = Object.keys(a || {});
    const keysB = Object.keys(b || {});
    if (keysA.length !== keysB.length) return false;
    return keysA.every(key => Number(a[key]) === Number(b[key]));
  }

  function isDraftDirty() {
    if (!current) {
      return nameField.value !== 'Cấu hình của tôi' || Object.keys(items).length > 0;
    }
    return nameField.value !== String(current.name ?? '') || !sameItems(items, current.items);
  }

  function node(tag, text, className) {
    const element = document.createElement(tag);
    if (text != null) element.textContent = text;
    if (className) element.className = className;
    return element;
  }

  function button(label, action, accessible = label, cls = 'soft-button') {
    const b = node('button', label, cls);
    b.type = 'button';
    b.setAttribute('aria-label', accessible);
    b.addEventListener('click', action);
    return b;
  }

  function image(part) {
    const img = node('img');
    img.src = part.image;
    img.alt = '';
    if (/\.(jpe?g)$/i.test(part.image)) img.dataset.opaque = '1';
    return img;
  }

  function isVisibleControl(target) {
    if (!(target instanceof HTMLElement) || !target.isConnected) return false;
    if (target.closest('[hidden]')) return false;
    const closedDetails = target.closest('details:not([open])');
    if (closedDetails) {
      const summary = closedDetails.querySelector(':scope > summary');
      if (!summary || !summary.contains(target)) return false;
    }
    return target.getClientRects().length > 0;
  }

  function focusVisible(target, scrollBlock = 'nearest') {
    if (!isVisibleControl(target)) return false;
    const reduceMotion = matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (scrollBlock) {
      target.scrollIntoView({ behavior: reduceMotion ? 'auto' : 'smooth', block: scrollBlock });
    }
    target.focus({ preventScroll: Boolean(scrollBlock) });
    return true;
  }

  function syncConflictLinkVisibility() {
    if (!conflictLink) return;
    const hasConflict = !conflictBox.hidden;
    conflictLink.hidden = !hasConflict || (compatDetails.open && !mobileQuery.matches);
  }

  function edit(part, qty) {
    if (!multiple.includes(part.slot)) {
      for (const id of Object.keys(items)) {
        if (parts[id]?.slot === part.slot) delete items[id];
      }
    }
    if (qty > 0) items[part.id] = qty;
    else delete items[part.id];
    dirty = isDraftDirty();
    notice.textContent = '';
    render();
  }

  function renderRow(row) {
    const list = row.querySelector('.slot-selection');
    list.replaceChildren();
    const slot = row.dataset.slot;
    const slotLabel = slotLabels[slot] || slot;
    const trigger = row.querySelector('.picker-trigger');
    let hasSelection = false;

    for (const [id, qty] of Object.entries(items)) {
      const part = parts[id];
      if (!part || part.slot !== slot) continue;
      hasSelection = true;
      const line = node('div', null, 'selected-part');
      line.dataset.variantId = String(part.id);
      const info = node('div', null, 'part-info');
      info.append(node('strong', part.name), node('small', part.sku + ' · ' + money(part.price)));
      const controls = node('div', null, 'part-controls');
      if (multiple.includes(slot)) {
        const minus = button('−', () => edit(part, qty - 1), 'Giảm ' + part.sku);
        minus.dataset.qtyStep = 'minus';
        controls.append(minus, node('span', String(qty)));
        const plus = button('+', () => edit(part, qty + 1), 'Tăng ' + part.sku);
        plus.dataset.qtyStep = 'plus';
        plus.disabled = qty >= 999;
        controls.append(plus);
      } else {
        controls.append(button('Bỏ', () => edit(part, 0), 'Bỏ ' + part.sku, 'soft-button danger-soft-button'));
      }
      line.append(image(part), info, controls);
      list.append(line);
    }

    const actionLabel = !hasSelection ? 'Chọn' : multiple.includes(slot) ? '+ Thêm' : 'Đổi';
    const ariaVerb = !hasSelection ? 'Chọn ' : multiple.includes(slot) ? 'Thêm ' : 'Đổi ';
    trigger.textContent = actionLabel;
    trigger.setAttribute('aria-label', ariaVerb + slotLabel);
  }

  function renderManager() {
    const hasItems = Object.keys(items).length > 0;
    const canPrint = Boolean(current && hasItems && !dirty && !busy);
    el('cart-build').disabled = busy || !hasItems;
    el('save-build').disabled = busy || !hasItems;
    el('delete-build').hidden = !current;
    el('delete-build').disabled = busy;
    if (printBtn) {
      printBtn.hidden = !current;
      if (!current) {
        printBtn.removeAttribute('href');
        printBtn.removeAttribute('tabindex');
        printBtn.removeAttribute('role');
        printBtn.removeAttribute('aria-disabled');
        printBtn.removeAttribute('aria-describedby');
      } else if (canPrint) {
        printBtn.href = config.quote + '?build=' + encodeURIComponent(current.id);
        printBtn.removeAttribute('tabindex');
        printBtn.removeAttribute('role');
        printBtn.removeAttribute('aria-disabled');
        printBtn.removeAttribute('aria-describedby');
      } else {
        printBtn.removeAttribute('href');
        printBtn.setAttribute('aria-disabled', 'true');
        printBtn.setAttribute('role', 'link');
        printBtn.setAttribute('tabindex', '0');
        printBtn.setAttribute('aria-describedby', 'quote-save-prompt');
      }
    }
    if (quotePrompt) {
      if (current && !busy && (!hasItems || dirty)) {
        quotePrompt.textContent = !hasItems
          ? 'Cấu hình đang trống. Hãy chọn ít nhất một linh kiện và lưu trước khi in báo giá.'
          : 'Cấu hình đã thay đổi. Hãy lưu cấu hình trước khi in báo giá.';
        quotePrompt.hidden = false;
      } else {
        quotePrompt.textContent = '';
        quotePrompt.hidden = true;
      }
    }
  }

  function render() {
    root.querySelectorAll('[data-slot]').forEach(renderRow);
    const entries = Object.entries(items);
    el('build-count').textContent = entries.reduce((sum, [, qty]) => sum + qty, 0);
    el('build-total').textContent = money(entries.reduce((sum, [id, qty]) => sum + (Number(parts[id]?.price) || 0) * qty, 0));
    renderManager();

    const { level, issues, tdp, watts, meterTdp, powerText } = compat.checkBuild(parts, items);
    el('compat-state').textContent = labels[level];
    el('compat-state').dataset.level = level;

    compatList.replaceChildren(...issues.map(issue => {
      const li = node('li', null, 'compat-issue-item');
      li.dataset.level = issue.level;
      if (issue.ruleId) li.dataset.ruleId = issue.ruleId;
      const row = node('div', null, 'compat-issue-row');
      row.append(node('span', issue.message, 'compat-issue-text'));
      if (issue.level === 'danger' && issue.ruleId) {
        const fixBtn = button(
          'Xem cách sửa',
          () => openFixModal(issue.ruleId, fixBtn),
          'Xem cách sửa: ' + issue.message,
          'soft-button compat-fix-btn'
        );
        fixBtn.dataset.ruleId = issue.ruleId;
        row.append(fixBtn);
      }
      li.append(row);
      return li;
    }));

    const dangerIssues = issues.filter(i => i.level === 'danger');
    if (entries.length && dangerIssues.length) {
      conflictText.textContent = 'Xung đột (' + dangerIssues.length + '): ' + dangerIssues.map(i => i.message).join(' ');
      conflictBox.hidden = false;
      el('cart-build').dataset.conflict = 'true';
    } else {
      conflictText.textContent = '';
      conflictBox.hidden = true;
      delete el('cart-build').dataset.conflict;
    }
    syncConflictLinkVisibility();

    el('power-text').textContent = powerText;
    const meter = el('power-meter');
    meter.max = watts || 1;
    meter.value = meterTdp !== null && watts ? Math.min(meterTdp, watts) : 0;
    meter.dataset.level = tdp !== null && watts ? (watts >= tdp + 150 ? 'success' : 'warning') : 'pending';
  }

  const pickerBody = picker.querySelector('.picker-body');
  const pickerTopbar = el('picker-topbar');
  const fixHeader = el('picker-fix-header');
  const fixFooter = el('picker-fix-footer');
  const fixIssueMessage = el('fix-issue-message');
  const fixIssueMeta = el('fix-issue-meta');
  const fixDirectionsEl = el('fix-directions');
  const fixLineWrap = el('fix-line-wrap');
  const fixLineSelect = el('fix-line-select');
  const fixTargetSummary = el('fix-target-summary');
  const fixSwitchManual = el('fix-switch-manual');
  const fixModalNotice = el('fix-modal-notice');

  const searchInput = el('picker-search');
  const searchClear = el('picker-search-clear');
  const filterToggle = el('picker-filter-toggle');
  const pickerCount = el('picker-count');
  const pickerClear = el('picker-clear');
  const filtersEl = el('picker-filters');
  const resultsPane = el('picker-results-pane');
  const pickerItems = el('picker-items');

  const slotFilters = Object.create(null);
  let slotParts = [];
  let priceMinInput = null;
  let priceMaxInput = null;
  let rangeHintEl = null;
  let mobileFiltersOpen = false;

  let pickerMode = 'manual';
  let pendingFixOpen = null;
  let manualOpener = null;
  let switchedFromFix = false;
  const fixState = {
    ruleId: '',
    directionId: '',
    lineId: '',
    targetSlot: '',
    opener: null,
    pendingAction: '',
    appliedSlot: '',
    pendingReturnTarget: null,
  };

  // NFD leaves đ/Đ intact, so fold them explicitly before stripping combining marks.
  function foldVi(value) {
    return String(value ?? '')
      .normalize('NFD')
      .replace(/[\u0300-\u036f]/g, '')
      .replace(/[đĐ]/g, 'd')
      .toLowerCase()
      .trim();
  }

  // Guard against false, 0, and '0' from serialized PHP spec flags.
  function isFilterable(flag) {
    return flag === true || flag === 1 || flag === '1' || String(flag).toLowerCase() === 'true';
  }

  function nonEmptyValues(spec) {
    if (!spec || !Array.isArray(spec.values)) return [];
    return spec.values.map(v => String(v ?? '').trim()).filter(v => v !== '');
  }

  function getSlotState(slot) {
    return (slotFilters[slot] ??= {
      query: '',
      brands: new Set(),
      minPrice: '',
      maxPrice: '',
      minBadInput: false,
      maxBadInput: false,
      specs: Object.create(null),
    });
  }

  function collectSlotFilterMeta(partsList) {
    const brandSet = new Set();
    const eavMap = Object.create(null);
    let minPrice = Infinity;
    let maxPrice = -Infinity;

    for (const part of partsList) {
      const price = Number(part.price);
      if (Number.isFinite(price)) {
        if (price < minPrice) minPrice = price;
        if (price > maxPrice) maxPrice = price;
      }
      const brand = String(part.brand ?? '').trim();
      if (brand !== '') brandSet.add(brand);

      if (!part.specs || typeof part.specs !== 'object') continue;
      for (const [code, spec] of Object.entries(part.specs)) {
        if (!spec || !isFilterable(spec.filterable)) continue;
        const vals = nonEmptyValues(spec);
        if (!vals.length) continue;
        const group = (eavMap[code] ??= {
          code,
          name: String(spec.name || code).trim(),
          unit: String(spec.unit || '').trim(),
          values: new Set(),
        });
        for (const v of vals) group.values.add(v);
      }
    }

    const brands = Array.from(brandSet).sort((a, b) => a.localeCompare(b, 'vi', { sensitivity: 'base' }));
    const eavGroups = Object.values(eavMap)
      .filter(g => g.values.size > 0)
      .map(g => ({
        ...g,
        values: Array.from(g.values).sort((a, b) => a.localeCompare(b, 'vi', { numeric: true, sensitivity: 'base' })),
      }));

    return {
      brands,
      eavGroups,
      hasPriceBounds: Number.isFinite(minPrice) && Number.isFinite(maxPrice),
      minPrice,
      maxPrice,
    };
  }

  function evaluatePriceFilter(state) {
    const minRaw = state.minPrice.trim();
    const maxRaw = state.maxPrice.trim();
    const minVal = minRaw === '' ? null : Number(minRaw);
    const maxVal = maxRaw === '' ? null : Number(maxRaw);
    const minInvalid = state.minBadInput || (minVal !== null && (!Number.isFinite(minVal) || minVal < 0));
    const maxInvalid = state.maxBadInput || (maxVal !== null && (!Number.isFinite(maxVal) || maxVal < 0));

    if (minInvalid || maxInvalid) {
      return {
        active: true, valid: false, minInvalid, maxInvalid, min: null, max: null,
        hint: 'Giá không hợp lệ (cần lớn hơn hoặc bằng 0 ₫). Đang tạm bỏ qua lọc theo giá.',
      };
    }
    if (minVal !== null && maxVal !== null && minVal > maxVal) {
      return {
        active: true, valid: false, minInvalid: true, maxInvalid: true, min: null, max: null,
        hint: 'Giá từ đang lớn hơn Giá đến. Đang tạm bỏ qua lọc theo giá.',
      };
    }
    return {
      active: minVal !== null || maxVal !== null, valid: true,
      minInvalid: false, maxInvalid: false, min: minVal, max: maxVal, hint: '',
    };
  }

  function matchesSlotFilters(part, state, priceState) {
    const foldedQuery = foldVi(state.query);
    if (foldedQuery !== '') {
      const haystack = [part.name, part.version, part.sku].map(foldVi).join(' ');
      const tokens = foldedQuery.split(/\s+/).filter(Boolean);
      if (!tokens.every(token => haystack.includes(token))) return false;
    }

    if (state.brands.size > 0) {
      const brand = String(part.brand ?? '').trim();
      if (!state.brands.has(brand)) return false;
    }

    if (priceState.valid && priceState.active) {
      const price = Number(part.price);
      if (!Number.isFinite(price)) return false;
      if (priceState.min !== null && price < priceState.min) return false;
      if (priceState.max !== null && price > priceState.max) return false;
    }

    for (const [code, selected] of Object.entries(state.specs)) {
      if (!selected.size) continue;
      const spec = part.specs?.[code];
      if (!spec || !isFilterable(spec.filterable)) return false;
      const skuValues = nonEmptyValues(spec);
      if (!skuValues.some(val => selected.has(val))) return false;
    }

    return true;
  }

  function buildCheckGroup(title, values, isChecked, onChange, unit = '') {
    const group = node('details', null, 'picker-filter-group');
    group.open = true;
    const summary = node('summary', null, 'picker-filter-summary');
    summary.append(node('span', unit ? title + ' (' + unit + ')' : title));
    const list = node('div', null, 'picker-check-list');

    for (const val of values) {
      const label = node('label', null, 'picker-check');
      const cb = node('input', null, 'form-check-input');
      cb.type = 'checkbox';
      cb.value = val;
      cb.checked = isChecked(val);
      cb.addEventListener('change', () => onChange(val, cb.checked));
      label.append(cb, node('span', unit ? val + ' ' + unit : val));
      list.append(label);
    }

    group.append(summary, list);
    return group;
  }

  function buildFilterSidebar(partsList, state) {
    filtersEl.replaceChildren();
    priceMinInput = null;
    priceMaxInput = null;
    rangeHintEl = null;

    if (!partsList.length) {
      filtersEl.append(node('p', 'Chưa có bộ lọc cho mục này.', 'picker-filter-empty'));
      return;
    }

    const meta = collectSlotFilterMeta(partsList);
    const priceGroup = node('section', null, 'picker-filter-group');
    priceGroup.append(node('h3', 'Khoảng giá', 'picker-filter-heading'));
    if (meta.hasPriceBounds) {
      const boundsText = meta.minPrice === meta.maxPrice
        ? 'Giá hiện có: ' + money(meta.minPrice)
        : 'Giá hiện có: ' + money(meta.minPrice) + ' – ' + money(meta.maxPrice);
      priceGroup.append(node('p', boundsText, 'picker-price-bounds'));
    }

    const priceInputs = node('div', null, 'picker-price-inputs');
    const makePriceField = (id, labelText, initialValue, placeholder, onInput) => {
      const wrap = node('label', null, 'picker-price-field');
      wrap.htmlFor = id;
      const input = node('input', null, 'form-control');
      input.id = id;
      input.type = 'number';
      input.min = '0';
      input.step = '1';
      input.inputMode = 'numeric';
      input.placeholder = placeholder;
      input.value = initialValue;
      input.addEventListener('input', () => onInput(input));
      wrap.append(node('span', labelText), input);
      return { wrap, input };
    };

    const minPlaceholder = meta.hasPriceBounds ? String(Math.floor(meta.minPrice)) : '0';
    const maxPlaceholder = meta.hasPriceBounds ? String(Math.ceil(meta.maxPrice)) : '0';
    const minField = makePriceField('picker-price-min', 'Từ (₫)', state.minPrice, minPlaceholder, input => {
      state.minPrice = input.value;
      state.minBadInput = Boolean(input.validity?.badInput);
      renderResults();
    });
    const maxField = makePriceField('picker-price-max', 'Đến (₫)', state.maxPrice, maxPlaceholder, input => {
      state.maxPrice = input.value;
      state.maxBadInput = Boolean(input.validity?.badInput);
      renderResults();
    });
    priceMinInput = minField.input;
    priceMaxInput = maxField.input;
    priceInputs.append(minField.wrap, maxField.wrap);

    rangeHintEl = node('p', '', 'picker-range-hint');
    rangeHintEl.id = 'picker-range-hint';
    rangeHintEl.setAttribute('role', 'status');
    rangeHintEl.hidden = true;

    priceGroup.append(priceInputs, rangeHintEl);
    filtersEl.append(priceGroup);

    if (meta.brands.length) {
      filtersEl.append(buildCheckGroup(
        'Thương hiệu',
        meta.brands,
        val => state.brands.has(val),
        (val, checked) => {
          if (checked) state.brands.add(val);
          else state.brands.delete(val);
          renderResults();
        }
      ));
    }

    for (const group of meta.eavGroups) {
      filtersEl.append(buildCheckGroup(
        group.name,
        group.values,
        val => Boolean(state.specs[group.code]?.has(val)),
        (val, checked) => {
          const set = (state.specs[group.code] ??= new Set());
          if (checked) set.add(val);
          else {
            set.delete(val);
            if (!set.size) delete state.specs[group.code];
          }
          renderResults();
        },
        group.unit
      ));
    }
  }

  function resetActiveFilters() {
    if (pickerMode !== 'manual' || !activeSlot) return;
    const state = getSlotState(activeSlot);
    state.query = '';
    state.brands.clear();
    state.minPrice = '';
    state.maxPrice = '';
    state.minBadInput = false;
    state.maxBadInput = false;
    state.specs = Object.create(null);

    searchInput.value = '';
    if (priceMinInput) priceMinInput.value = '';
    if (priceMaxInput) priceMaxInput.value = '';
    filtersEl.querySelectorAll('input[type="checkbox"]').forEach(cb => { cb.checked = false; });

    renderResults();
    searchInput.focus();
  }

  // Only replace results & status text so focus stays in search/filter controls.
  function renderResults() {
    if (pickerMode !== 'manual' || !activeSlot) return;
    const state = getSlotState(activeSlot);
    const priceState = evaluatePriceFilter(state);
    const filtered = slotParts.filter(part => matchesSlotFilters(part, state, priceState));

    if (rangeHintEl) {
      rangeHintEl.textContent = priceState.hint;
      rangeHintEl.hidden = !priceState.hint;
    }
    if (priceMinInput) {
      if (priceState.minInvalid) priceMinInput.setAttribute('aria-invalid', 'true');
      else priceMinInput.removeAttribute('aria-invalid');
    }
    if (priceMaxInput) {
      if (priceState.maxInvalid) priceMaxInput.setAttribute('aria-invalid', 'true');
      else priceMaxInput.removeAttribute('aria-invalid');
    }

    searchClear.hidden = state.query === '';

    const activeFilterCount = state.brands.size
      + Object.values(state.specs).reduce((sum, set) => sum + set.size, 0)
      + (priceState.active ? 1 : 0);
    filterToggle.textContent = activeFilterCount ? 'Bộ lọc (' + activeFilterCount + ')' : 'Bộ lọc';

    const hasAnyActive = state.query !== '' || activeFilterCount > 0;
    pickerClear.disabled = !hasAnyActive;

    pickerCount.textContent = slotParts.length
      ? filtered.length + ' / ' + slotParts.length + ' linh kiện'
      : '0 linh kiện';

    pickerItems.replaceChildren();
    if (!slotParts.length) {
      const empty = node('div', null, 'picker-empty-state');
      empty.append(node('p', 'Chưa có linh kiện thuộc khe này trong danh mục.'));
      pickerItems.append(empty);
    } else if (!filtered.length) {
      const empty = node('div', null, 'picker-empty-state');
      empty.append(
        node('p', 'Không tìm thấy linh kiện phù hợp với từ khóa hoặc bộ lọc hiện tại.'),
        button('Xóa tìm kiếm và bộ lọc', resetActiveFilters, 'Xóa tìm kiếm và bộ lọc')
      );
      pickerItems.append(empty);
    } else {
      for (const part of filtered) {
        const card = node('article', null, 'picker-part');
        const info = node('div', null, 'part-info');
        const subtitle = [part.brand, part.version, part.sku].filter(v => String(v ?? '').trim() !== '').join(' · ');
        info.append(node('h3', part.name), node('small', subtitle));
        const specs = Object.values(part.specs || {})
          .map(s => {
            const vals = nonEmptyValues(s);
            return vals.length ? s.name + ': ' + vals.join(', ') + (s.unit ? ' ' + s.unit : '') : '';
          })
          .filter(Boolean);
        if (specs.length) info.append(node('small', specs.join(' · ')));
        info.append(node('strong', money(part.price)), node('small', 'Tồn kho: ' + part.stock));
        const pick = button('Chọn', () => {
          edit(part, multiple.includes(activeSlot) ? (items[part.id] || 0) + 1 : 1);
          bootstrap.Modal.getOrCreateInstance(picker).hide();
        }, 'Chọn ' + part.sku);
        pick.disabled = part.stock < 1 || (items[part.id] || 0) >= 999;
        card.append(image(part), info, pick);
        pickerItems.append(card);
      }
    }

    resultsPane.scrollTop = 0;
  }

  function enterManualMode(slot, focusSearch = false) {
    pickerMode = 'manual';
    activeSlot = slot;
    pickerDialog.classList.remove('is-fix-mode');
    fixHeader.hidden = true;
    fixFooter.hidden = true;
    fixModalNotice.hidden = true;
    fixModalNotice.textContent = '';
    pickerTopbar.hidden = false;
    filtersEl.hidden = false;

    const slotLabel = slotLabels[slot] || slot;
    el('picker-title').textContent = 'Chọn ' + slotLabel.toLowerCase();
    slotParts = Object.values(parts).filter(p => p.slot === activeSlot);
    const state = getSlotState(activeSlot);
    if (state.minBadInput && state.minPrice === '') state.minBadInput = false;
    if (state.maxBadInput && state.maxPrice === '') state.maxBadInput = false;
    searchInput.value = state.query;
    mobileFiltersOpen = false;
    filterToggle.setAttribute('aria-expanded', 'false');
    filtersEl.classList.remove('is-open');
    buildFilterSidebar(slotParts, state);
    renderResults();
    filtersEl.scrollTop = 0;
    pickerBody.scrollTop = 0;
    if (focusSearch) searchInput.focus();
  }

  function switchFixToManual(slot) {
    if (!slot) return;
    switchedFromFix = true;
    manualOpener = root.querySelector('[data-slot="' + CSS.escape(slot) + '"] .picker-trigger');
    enterManualMode(slot, true);
  }

  function jumpToSlotQuantity(slot, preferredVariantId) {
    fixState.pendingAction = 'manual-slot';
    fixState.appliedSlot = slot;
    const slotRow = root.querySelector('[data-slot="' + CSS.escape(slot) + '"]');
    let target = null;
    if (slotRow && preferredVariantId) {
      target = slotRow.querySelector('[data-variant-id="' + CSS.escape(String(preferredVariantId)) + '"] [data-qty-step="minus"]');
    }
    if (!target && slotRow) {
      target = slotRow.querySelector('[data-qty-step="minus"]') || slotRow.querySelector('.picker-trigger');
    }
    fixState.pendingReturnTarget = target;
    bootstrap.Modal.getOrCreateInstance(picker).hide();
  }

  function applyFixSuggestion(ruleId, directionId, replaceId, candidateId) {
    const result = compat.verifyAndApplyCandidate(parts, items, {
      ruleId,
      directionId,
      replaceId,
      candidateId,
      slotLabels,
    });
    if (!result.ok) {
      fixModalNotice.textContent = result.reason;
      fixModalNotice.hidden = false;
      renderFixView();
      return;
    }

    items = result.nextItems;
    dirty = isDraftDirty();
    notice.textContent = result.message;
    fixState.pendingAction = 'applied';
    fixState.appliedSlot = result.targetSlot;
    render();
    bootstrap.Modal.getOrCreateInstance(picker).hide();
  }

  function buildStatusBlock(item) {
    const wrap = node('div', null, 'fix-status-block');
    const pill = node('span', null, 'status-pill');

    if (item.remainingRedIssues.length > 0) {
      pill.classList.add('status-danger');
      pill.textContent = 'Còn ' + item.remainingRedIssues.length + ' xung đột khác';
    } else if (item.buildLevel === 'warning') {
      pill.classList.add('status-warning');
      pill.textContent = 'Cần xác minh';
    } else if (item.buildLevel === 'success' && item.complete) {
      pill.classList.add('status-success');
      pill.textContent = 'Tương thích đầy đủ';
    } else {
      pill.classList.add('status-neutral');
      pill.textContent = 'Hết xung đột · Chưa đủ linh kiện';
    }
    wrap.append(pill);

    if (item.remainingRedIssues.length > 0) {
      wrap.append(node('p', 'Còn xung đột: ' + item.remainingRedIssues.map(r => r.message).join(' '), 'fix-remaining-reds'));
    }

    if (item.relevantWarnings.length > 0) {
      const warnList = node('ul', null, 'fix-warnings');
      for (const w of item.relevantWarnings) {
        const li = node('li', (w.isNew ? 'Cảnh báo mới: ' : 'Lưu ý: ') + w.message);
        warnList.append(li);
      }
      wrap.append(warnList);
    }

    return wrap;
  }

  function renderFixCandidateCard(item, rule, direction) {
    const candidate = item.candidate;
    const card = node('article', null, 'picker-part fix-candidate');
    card.dataset.sku = candidate.sku;

    const info = node('div', null, 'part-info fix-candidate-info');
    const subtitle = [candidate.brand, candidate.version, candidate.sku, 'Tồn kho: ' + candidate.stock]
      .filter(v => String(v ?? '').trim() !== '')
      .join(' · ');
    info.append(node('h3', candidate.name), node('small', subtitle, 'fix-candidate-sub'));
    info.append(node('p', item.reason, 'fix-reason'));

    const pricing = node('div', null, 'fix-pricing');
    const priceLabel = item.preserveQty > 1
      ? money(candidate.price) + ' × ' + item.preserveQty
      : money(candidate.price);
    pricing.append(
      node('strong', priceLabel, 'fix-unit-price'),
      node('span', 'Chênh lệch: ' + compat.formatDelta(item.priceDelta), 'fix-delta-pill'),
      node('span', 'Tổng mới: ' + money(item.newTotal), 'fix-new-total')
    );
    info.append(pricing);
    info.append(buildStatusBlock(item));

    const applyBtn = button(
      'Áp dụng gợi ý',
      () => applyFixSuggestion(rule.id, direction.id, item.replaceId, candidate.id),
      'Áp dụng gợi ý: đổi sang ' + candidate.sku,
      'btn-apple fix-apply-btn'
    );

    card.append(image(candidate), info, applyBtn);
    return card;
  }

  function renderM2ManualPanel(direction) {
    const panel = node('div', null, 'fix-manual-panel');
    panel.append(node('h3', 'Điều chỉnh số lượng ổ SSD M.2'));
    const limitText = direction.m2Limit !== null && direction.m2Limit !== undefined
      ? direction.m2Limit + ' khe M.2'
      : 'số khe M.2 hạn chế';
    panel.append(node(
      'p',
      'Bo mạch chủ hiện tại hỗ trợ tối đa ' + limitText + '. Cấu hình đang chọn ' + (direction.m2CurrentCount || 0) + ' ổ SSD M.2. Hãy giảm số lượng ổ M.2 hoặc chuyển sang SSD SATA để giữ nguyên bo mạch chủ.'
    ));

    if (direction.ssdLines?.length) {
      const list = node('div', null, 'fix-ssd-list');
      for (const line of direction.ssdLines) {
        const part = parts[line.id];
        if (!part) continue;
        const row = node('div', null, 'fix-ssd-item');
        const info = node('div', null, 'part-info');
        info.append(
          node('strong', part.name),
          node('small', part.sku + ' · ' + line.interfaces.join(', ') + ' · SL: ' + line.qty)
        );
        row.append(image(part), info);
        list.append(row);
      }
      panel.append(list);
    }

    const actions = node('div', null, 'fix-manual-actions');
    const firstM2Id = direction.ssdLines?.[0]?.id || '';
    const gotoBtn = button(
      'Đi tới khe Ổ SSD để chỉnh số lượng',
      () => jumpToSlotQuantity('ssd', firstM2Id),
      'Đi tới khe Ổ SSD để chỉnh số lượng',
      'btn-apple'
    );
    const manualSsdBtn = button(
      'Chọn ' + (slotLabels.ssd || 'Ổ SSD') + ' thủ công',
      () => switchFixToManual('ssd'),
      'Chọn ' + (slotLabels.ssd || 'Ổ SSD') + ' thủ công',
      'soft-button'
    );
    actions.append(gotoBtn, manualSsdBtn);
    panel.append(actions);
    return panel;
  }

  function renderFixEmptyState(repair, activeDirection) {
    const empty = node('div', null, 'picker-empty-state fix-empty-state');
    const slotLabel = slotLabels[activeDirection.targetSlot] || activeDirection.targetSlot;
    empty.append(node(
      'p',
      'Chưa có linh kiện thay thế còn hàng trong khe ' + slotLabel + ' giải quyết được xung đột này mà không phát sinh xung đột mới hoặc thiếu thông số đối chiếu.'
    ));
    if (repair.directions.length > 1) {
      empty.append(node(
        'small',
        'Bạn có thể chuyển sang hướng thay thế khác ở phía trên hoặc chọn linh kiện thủ công.'
      ));
    }

    const actions = node('div', null, 'fix-empty-actions');
    if (activeDirection.targetSlot === 'ram') {
      actions.append(button(
        'Đi tới khe ' + slotLabel + ' để chỉnh số lượng',
        () => jumpToSlotQuantity('ram', fixState.lineId),
        'Đi tới khe ' + slotLabel + ' để chỉnh số lượng',
        'soft-button'
      ));
    }
    actions.append(button(
      'Chọn ' + slotLabel + ' thủ công',
      () => switchFixToManual(activeDirection.targetSlot),
      'Chọn ' + slotLabel + ' thủ công',
      'soft-button'
    ));
    empty.append(actions);
    return empty;
  }

  function syncDirectionButtons(directions, activeId) {
    const existing = Array.from(fixDirectionsEl.children);
    const sameOrder = existing.length === directions.length
      && directions.every((dir, idx) => existing[idx]?.dataset.directionId === dir.id);

    if (sameOrder) {
      directions.forEach((dir, idx) => {
        const btn = existing[idx];
        btn._fixDir = dir;
        btn.textContent = dir.label;
        btn.setAttribute('aria-label', dir.label);
        btn.setAttribute('aria-pressed', String(dir.id === activeId));
      });
      return false;
    }

    fixDirectionsEl.replaceChildren(...directions.map(dir => {
      const btn = node('button', dir.label, 'fix-direction-btn');
      btn.type = 'button';
      btn.dataset.directionId = dir.id;
      btn._fixDir = dir;
      btn.setAttribute('aria-label', dir.label);
      btn.setAttribute('aria-pressed', String(dir.id === activeId));
      return btn;
    }));
    return true;
  }

  function syncLineOptions(lines, activeLineId) {
    const existing = Array.from(fixLineSelect.options);
    const labels = lines.map(line => ({
      value: line.id,
      text: line.sku + ' · SL: ' + line.qty + ' (' + line.metric + ')',
    }));
    const sameOptions = existing.length === labels.length
      && labels.every((item, idx) => existing[idx]?.value === item.value && existing[idx]?.text === item.text);

    if (!sameOptions) {
      fixLineSelect.replaceChildren(...labels.map(item => new Option(item.text, item.value)));
    }
    fixLineSelect.value = activeLineId;
  }

  function renderFixView() {
    if (pickerMode !== 'fix') return;
    const prevActive = document.activeElement;
    const wasInDirections = prevActive instanceof HTMLElement && fixDirectionsEl.contains(prevActive);
    const prevDirectionId = wasInDirections ? (prevActive.dataset.directionId || '') : '';
    const wasInLineSelect = prevActive === fixLineSelect;
    const wasInResults = prevActive instanceof HTMLElement && pickerItems.contains(prevActive);

    const repair = compat.getRepairOptions(parts, items, fixState.ruleId, {
      slotLabels,
      directionId: fixState.directionId,
      lineId: fixState.lineId,
    });

    if (!repair.rule || !repair.activeDirection) {
      fixIssueMessage.textContent = 'Xung đột này không còn tồn tại trong cấu hình hiện tại.';
      fixIssueMeta.textContent = '';
      fixDirectionsEl.replaceChildren();
      fixLineWrap.hidden = true;
      fixLineSelect.replaceChildren();
      fixTargetSummary.textContent = '';
      fixSwitchManual.hidden = true;
      const empty = node('div', null, 'picker-empty-state fix-empty-state');
      empty.append(node('p', 'Cấu hình hiện tại không còn xung đột cần sửa cho mục này.'));
      pickerItems.replaceChildren(empty);
      if (wasInDirections || wasInLineSelect || (wasInResults && !prevActive.isConnected)) {
        const fallback = !fixModalNotice.hidden
          ? fixModalNotice
          : fixFooter.querySelector('[data-bs-dismiss="modal"]');
        if (fallback === fixModalNotice) fixModalNotice.tabIndex = -1;
        if (fallback && isVisibleControl(fallback)) fallback.focus({ preventScroll: true });
      }
      return;
    }

    const activeDirection = repair.activeDirection;
    fixState.directionId = activeDirection.id;
    fixState.lineId = activeDirection.activeLineId || '';
    fixState.targetSlot = activeDirection.targetSlot;

    fixIssueMessage.textContent = repair.rule.message;
    fixIssueMeta.textContent = 'Linh kiện liên quan: ' + (repair.rule.skus || []).join(' · ');

    const directionsRebuilt = syncDirectionButtons(repair.directions, activeDirection.id);

    if (activeDirection.mode === 'replace' && Array.isArray(activeDirection.lines) && activeDirection.lines.length > 1) {
      fixLineWrap.hidden = false;
      syncLineOptions(activeDirection.lines, fixState.lineId);
    } else {
      fixLineWrap.hidden = true;
      fixLineSelect.replaceChildren();
    }

    const targetSlotLabel = slotLabels[activeDirection.targetSlot] || activeDirection.targetSlot;
    fixSwitchManual.textContent = 'Chọn ' + targetSlotLabel + ' thủ công';
    fixSwitchManual.hidden = false;

    if (activeDirection.mode === 'manual_qty') {
      const boardPart = parts[repair.rule.participants.mainboard];
      fixTargetSummary.textContent = 'Giữ bo mạch chủ ' + (boardPart?.sku || '') + ' (' + (activeDirection.m2Limit ?? '?') + ' khe M.2)';
      pickerItems.replaceChildren(renderM2ManualPanel(activeDirection));
    } else {
      const oldPart = parts[fixState.lineId];
      const oldQty = items[fixState.lineId] || 1;
      fixTargetSummary.textContent = oldPart
        ? 'Đang thay: ' + oldPart.sku + ' · ' + oldPart.name + (oldQty > 1 ? ' (SL: ' + oldQty + ')' : '')
        : '';

      if (!repair.candidates.length) {
        pickerItems.replaceChildren(renderFixEmptyState(repair, activeDirection));
      } else {
        pickerItems.replaceChildren(...repair.candidates.map(item => renderFixCandidateCard(item, repair.rule, activeDirection)));
      }
    }

    resultsPane.scrollTop = 0;

    if (wasInDirections && (directionsRebuilt || !prevActive.isConnected || document.activeElement !== prevActive)) {
      const dirBtn = (prevDirectionId && fixDirectionsEl.querySelector('[data-direction-id="' + CSS.escape(prevDirectionId) + '"]'))
        || fixDirectionsEl.querySelector('[aria-pressed="true"]');
      if (dirBtn && isVisibleControl(dirBtn)) dirBtn.focus({ preventScroll: true });
    } else if (wasInLineSelect && !fixLineWrap.hidden && document.activeElement !== fixLineSelect) {
      if (isVisibleControl(fixLineSelect)) fixLineSelect.focus({ preventScroll: true });
    } else if (wasInResults && !prevActive.isConnected) {
      const fallback = (!fixModalNotice.hidden && isVisibleControl(fixModalNotice))
        ? fixModalNotice
        : fixDirectionsEl.querySelector('[aria-pressed="true"]');
      if (fallback === fixModalNotice) fixModalNotice.tabIndex = -1;
      if (fallback && isVisibleControl(fallback)) fallback.focus({ preventScroll: true });
    }
  }

  function enterFixMode(ruleId, opener) {
    pickerMode = 'fix';
    activeSlot = '';
    switchedFromFix = false;
    fixState.ruleId = ruleId;
    fixState.directionId = '';
    fixState.lineId = '';
    fixState.targetSlot = '';
    fixState.opener = opener || null;
    fixState.pendingAction = '';
    fixState.appliedSlot = '';
    fixState.pendingReturnTarget = null;

    pickerDialog.classList.add('is-fix-mode');
    pickerTopbar.hidden = true;
    filtersEl.hidden = true;
    filtersEl.classList.remove('is-open');
    fixHeader.hidden = false;
    fixFooter.hidden = false;
    fixModalNotice.hidden = true;
    fixModalNotice.textContent = '';

    el('picker-title').textContent = 'Gợi ý sửa xung đột';
    renderFixView();
    pickerBody.scrollTop = 0;
    resultsPane.scrollTop = 0;
  }

  function openFixModal(ruleId, opener) {
    pendingFixOpen = { ruleId, opener };
    bootstrap.Modal.getOrCreateInstance(picker).show();
  }

  fixDirectionsEl.addEventListener('click', event => {
    const btn = event.target.closest('.fix-direction-btn');
    if (!btn || !fixDirectionsEl.contains(btn) || pickerMode !== 'fix') return;
    const dir = btn._fixDir;
    if (!dir) return;
    fixState.directionId = dir.id;
    fixState.lineId = dir.activeLineId || '';
    fixModalNotice.hidden = true;
    fixModalNotice.textContent = '';
    renderFixView();
  });

  fixLineSelect.addEventListener('change', () => {
    if (pickerMode !== 'fix') return;
    fixState.lineId = fixLineSelect.value;
    fixModalNotice.hidden = true;
    fixModalNotice.textContent = '';
    renderFixView();
  });

  fixSwitchManual.addEventListener('click', () => {
    if (pickerMode !== 'fix' || !fixState.targetSlot) return;
    switchFixToManual(fixState.targetSlot);
  });

  conflictLink?.addEventListener('click', event => {
    event.preventDefault();
    compatDetails.open = true;
    syncConflictLinkVisibility();
    const firstDanger = compatList.querySelector('li[data-level="danger"]');
    const target = firstDanger?.querySelector('.compat-fix-btn') || firstDanger || compatDetails.querySelector(':scope > summary');
    if (target) {
      if (target === firstDanger && !target.hasAttribute('tabindex')) target.setAttribute('tabindex', '-1');
      focusVisible(target, 'center');
    }
  });

  compatDetails.addEventListener('toggle', syncConflictLinkVisibility);
  mobileQuery.addEventListener('change', syncConflictLinkVisibility);

  searchInput.addEventListener('keydown', event => {
    // Prevent Chrome's native Escape clear on input[type="search"] while letting Escape bubble to Bootstrap modal.
    if (event.key === 'Escape') event.preventDefault();
  });
  searchInput.addEventListener('input', () => {
    if (pickerMode !== 'manual' || !activeSlot) return;
    getSlotState(activeSlot).query = searchInput.value;
    renderResults();
  });
  searchClear.addEventListener('click', () => {
    if (pickerMode !== 'manual' || !activeSlot) return;
    getSlotState(activeSlot).query = '';
    searchInput.value = '';
    renderResults();
    searchInput.focus();
  });
  pickerClear.addEventListener('click', resetActiveFilters);
  filterToggle.addEventListener('click', () => {
    mobileFiltersOpen = !mobileFiltersOpen;
    filterToggle.setAttribute('aria-expanded', String(mobileFiltersOpen));
    filtersEl.classList.toggle('is-open', mobileFiltersOpen);
  });

  picker.addEventListener('show.bs.modal', event => {
    const row = event.relatedTarget?.closest('[data-slot]');
    if (row) {
      pendingFixOpen = null;
      switchedFromFix = false;
      manualOpener = event.relatedTarget;
      enterManualMode(row.dataset.slot, false);
      return;
    }
    if (pendingFixOpen) {
      const { ruleId, opener } = pendingFixOpen;
      pendingFixOpen = null;
      enterFixMode(ruleId, opener);
    }
  });

  picker.addEventListener('hidden.bs.modal', () => {
    if (pickerMode === 'fix') {
      let target = null;
      if (fixState.pendingAction === 'manual-slot') {
        target = isVisibleControl(fixState.pendingReturnTarget)
          ? fixState.pendingReturnTarget
          : root.querySelector('[data-slot="' + CSS.escape(fixState.appliedSlot) + '"] .picker-trigger');
      } else if (fixState.pendingAction === 'applied') {
        const sameRuleBtn = compatList.querySelector('.compat-fix-btn[data-rule-id="' + CSS.escape(fixState.ruleId) + '"]');
        const nextFixBtn = compatDetails.open ? compatList.querySelector('.compat-fix-btn') : null;
        const summary = compatDetails.querySelector(':scope > summary');
        const slotTrigger = root.querySelector('[data-slot="' + CSS.escape(fixState.appliedSlot) + '"] .picker-trigger');
        target = [sameRuleBtn, nextFixBtn, summary, slotTrigger].find(isVisibleControl) || null;
      } else {
        const sameRuleBtn = compatList.querySelector('.compat-fix-btn[data-rule-id="' + CSS.escape(fixState.ruleId) + '"]');
        const summary = compatDetails.querySelector(':scope > summary');
        target = [fixState.opener, sameRuleBtn, summary].find(isVisibleControl) || null;
      }

      const action = fixState.pendingAction;
      pickerDialog.classList.remove('is-fix-mode');
      fixHeader.hidden = true;
      fixFooter.hidden = true;
      pickerTopbar.hidden = false;
      filtersEl.hidden = false;
      pickerMode = 'manual';
      fixState.pendingAction = '';
      fixState.pendingReturnTarget = null;
      fixState.opener = null;

      if (target) focusVisible(target, action === 'manual-slot' ? 'center' : 'nearest');
      return;
    }

    if (switchedFromFix) {
      switchedFromFix = false;
      if (isVisibleControl(manualOpener)) manualOpener.focus({ preventScroll: true });
    }
  });

  function load(build) {
    current = build || null;
    items = { ...current?.items };
    nameField.value = current?.name || 'Cấu hình của tôi';
    select.replaceChildren(new Option('Cấu hình mới', ''), ...saved.map(b => new Option(b.name, b.id)));
    select.value = current?.id || '';
    dirty = false;
    render();
  }

  nameField.addEventListener('input', () => {
    dirty = isDraftDirty();
    renderManager();
  });

  select.addEventListener('change', () => {
    if (dirty && !window.confirm('Bỏ thay đổi chưa lưu và chuyển cấu hình?')) {
      select.value = current?.id || '';
      return;
    }
    load(saved.find(b => b.id === select.value));
    notice.textContent = '';
  });

  const handoff = 'nhfnpc-build-login:' + location.pathname;
  function login() {
    sessionStorage.setItem(handoff, JSON.stringify({ items, name: nameField.value }));
    location.assign(config.login);
  }

  async function submit(action) {
    if (busy) return;
    if (action === 'cart') {
      const check = compat.checkBuild(parts, items);
      if (check.level === 'danger') {
        const reasons = check.issues.filter(i => i.level === 'danger').map(i => '• ' + i.message).join('\n');
        if (!window.confirm('Cấu hình đang có xung đột:\n' + reasons + '\n\nBạn vẫn muốn thêm các linh kiện rời này vào giỏ hàng?')) return;
      }
    }
    if (!config.owner) return login();
    if (action === 'delete' && !window.confirm('Xóa cấu hình “' + current.name + '”?')) return;
    busy = true;
    root.inert = true;
    render();
    try {
      const { data } = await apiFetch(location.pathname, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action, items, name: nameField.value, id: current?.id || '', revision: current?.revision }),
      });
      if (action === 'cart') return location.assign(data.redirect);
      const index = saved.findIndex(b => b.id === current?.id);
      if (index >= 0) saved.splice(index, 1);
      if (data) saved.push(data);
      load(data);
      notice.textContent = data ? 'Đã lưu cấu hình.' : 'Đã xóa cấu hình.';
    } catch (error) {
      if (error.status === 401) return login();
      notice.textContent = error.message;
      notice.scrollIntoView({ block: 'center' });
    } finally {
      busy = false;
      root.inert = false;
      render();
    }
  }

  for (const action of ['save', 'delete', 'cart']) {
    el(action + '-build').addEventListener('click', () => submit(action));
  }

  const requested = new URLSearchParams(location.search).get('build');
  load(saved.find(b => b.id === requested) || (!requested && saved[0]));

  if (config.owner && sessionStorage.getItem(handoff)) {
    try {
      const draft = JSON.parse(sessionStorage.getItem(handoff));
      load(null);
      items = Object.fromEntries(Object.entries(draft.items).filter(([id, qty]) => parts[id] && Number.isInteger(qty) && qty > 0 && qty <= 999));
      nameField.value = draft.name;
      dirty = true;
      notice.textContent = 'Đã khôi phục cấu hình. Bạn có thể lưu hoặc thêm linh kiện vào giỏ.';
      render();
    } finally {
      sessionStorage.removeItem(handoff);
    }
  }

  const studioBar = el('studio-bar');
  if (studioBar && typeof ResizeObserver !== 'undefined') {
    new ResizeObserver(() => {
      document.documentElement.style.setProperty('--studio-bar-h', Math.ceil(studioBar.getBoundingClientRect().height) + 'px');
    }).observe(studioBar);
  }

  compatDetails.open = !mobileQuery.matches;
  syncConflictLinkVisibility();
})();
