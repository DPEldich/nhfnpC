// Compare effective SKU attributes (including multi-valued EAV support lists).
function checkBuild(parts, items) {
  const issues = [];
  const report = (level, message) => {
    if (!issues.some(issue => issue.message === message)) issues.push({ level, message });
  };
  const groups = {};
  let unavailableCount = 0;
  Object.entries(items).forEach(([id, qty]) => {
    const part = parts[id];
    if (!part) {
      unavailableCount++;
      return;
    }
    (groups[part.slot] ??= []).push({ part, qty });
  });
  const single = slot => groups[slot]?.[0]?.part;
  const cpu = single('cpu'), board = single('mainboard'), gpu = single('vga');
  const cooler = single('cooler'), box = single('case'), psu = single('psu');
  const values = (part, key) => part?.specs[key]?.values || [];
  const number = (part, key) => {
    const v = values(part, key)[0];
    return v != null && v !== '' && Number.isFinite(Number(v)) ? Number(v) : null;
  };
  const missing = () => report('warning', 'Một số linh kiện thiếu thông số để đối chiếu.');
  function supports(a, keyA, b, keyB, label) {
    if (!a || !b) return;
    const selected = values(a, keyA)[0], supported = values(b, keyB);
    if (!selected || !supported.length) return missing();
    if (!supported.includes(selected)) report('danger', label + ' (' + selected + ' / ' + supported.join(', ') + ').');
  }
  function limit(actual, maximum, label, unit = '') {
    if (actual === null || maximum === null) return missing();
    if (actual > maximum) report('danger', label + ' (' + actual + unit + ' > ' + maximum + unit + ').');
  }
  supports(cpu, 'socket', board, 'socket', 'Socket CPU và bo mạch chủ khác nhau');
  supports(cpu, 'socket', cooler, 'supported_socket', 'Tản nhiệt không hỗ trợ socket CPU');
  supports(board, 'form_factor', box, 'supported_form_factor', 'Vỏ máy không hỗ trợ kích cỡ bo mạch chủ');
  if (gpu && box) limit(number(gpu, 'gpu_length_mm'), number(box, 'gpu_max_length_mm'), 'Card đồ họa quá dài', ' mm');
  if (cooler && box) limit(number(cooler, 'cooler_height_mm'), number(box, 'cooler_max_height_mm'), 'Tản nhiệt quá cao', ' mm');

  const kits = groups.ram || [];
  for (const { part } of kits) {
    supports(part, 'ram_type', board, 'ram_type', 'Chuẩn RAM không khớp bo mạch chủ');
    const base = { DDR4: 3200, DDR5: 4800 }[values(part, 'ram_type')[0]];
    const speed = number(part, 'ram_speed_mt_s');
    if (!base || speed === null) missing();
    else if (speed > base) report('warning', 'RAM ' + speed + ' MT/s cần bật XMP/EXPO và kiểm tra QVL của bo mạch.');
  }
  if (kits.length && board) {
    function sumKits(key) {
      if (kits.some(({ part }) => number(part, key) === null)) return null;
      return kits.reduce((sum, { part, qty }) => sum + number(part, key) * qty, 0);
    }
    limit(sumKits('ram_modules_per_kit'), number(board, 'ram_slots'), 'Vượt số khe RAM');
    limit(sumKits('ram_capacity_gb'), number(board, 'ram_max_gb'), 'Vượt dung lượng RAM tối đa', ' GB');
  }
  const drives = groups.ssd || [];
  if (board && drives.length) {
    let count = 0;
    for (const { part, qty } of drives) {
      const interfaces = values(part, 'storage_interface');
      if (!interfaces.length) missing();
      if (!interfaces.some(value => /M\.?2/i.test(value))) continue;
      count += qty;
      if (!values(board, 'm2_interface').length || !values(board, 'm2_lengths').length ||
          !values(board, 'm2_lane_sharing').length || !values(part, 'storage_length_mm').length) {
        report('warning', 'Cần đối chiếu giao tiếp, chiều dài ổ M.2 và các khe chia sẻ lane PCIe trong tài liệu bo mạch.');
      }
    }
    if (count) limit(count, number(board, 'm2_slots'), 'Vượt số khe M.2');
  }
  if (cpu && board && values(board, 'bios_update_required').some(v => /^(1|true|yes)$/i.test(v)))
    report('warning', 'Cần cập nhật BIOS cho CPU đã chọn.');
  if (gpu && cooler && values(cooler, 'cooler_type').some(v => /aio|liquid|nước/i.test(v)))
    report('warning', 'Kiểm tra khoảng trống VGA sau khi lắp radiator.');
  const cpuW = number(cpu, 'tdp_watt'), gpuW = number(gpu, 'tdp_watt'), watts = number(psu, 'psu_wattage');
  const tdp = cpuW !== null && gpuW !== null ? cpuW + gpuW : null;
  if ((cpu && cpuW === null) || (gpu && gpuW === null) || (psu && watts === null)) missing();
  if (tdp !== null && watts !== null && watts < tdp + 150)
    report('warning', 'Nguồn ' + watts + ' W thấp hơn mức dự phòng ' + (tdp + 150) + ' W.');
  if (unavailableCount > 0)
    report('warning', 'Cấu hình có ' + unavailableCount + ' linh kiện ngừng bán hoặc không còn trong danh mục hiện tại. Dùng “In báo giá” để xem đầy đủ chi tiết đã lưu.');
  const knownParts = [];
  if (cpu && cpuW !== null) knownParts.push({ label: 'CPU', w: cpuW });
  if (gpu && gpuW !== null) knownParts.push({ label: 'GPU', w: gpuW });
  const unknownPower = Boolean((cpu && cpuW === null) || (gpu && gpuW === null));
  const knownSum = knownParts.reduce((s, p) => s + p.w, 0);
  const leftText = !cpu && !gpu ? '— W'
    : unknownPower && !knownParts.length ? 'Chưa rõ TDP'
    : unknownPower ? knownParts[0].label + ' ' + knownSum + ' W (thiếu thông số)'
    : knownParts.length === 1 ? knownParts[0].label + ' ' + knownParts[0].w + ' W'
    : knownSum + ' W';
  const rightText = !psu ? 'Chưa chọn nguồn' : watts === null ? 'Chưa rõ công suất nguồn' : watts + ' W';
  const meterTdp = !unknownPower && knownParts.length ? knownSum : null;
  const complete = [cpu, board, kits.length, gpu, cooler, box, psu].every(Boolean);
  const level = issues.some(i => i.level === 'danger') ? 'danger' : issues.length ? 'warning' : complete ? 'success' : 'pending';
  return { level, issues, tdp, watts, meterTdp, powerText: leftText + ' / ' + rightText };
}

(() => {
  const root = document.getElementById('studio-app');
  if (!root) return;
  const config = JSON.parse(root.dataset.studio);
  const { parts, multiple, saved } = config;
  const el = id => document.getElementById(id);
  const picker = el('componentPickerModal');
  const nameField = el('build-name'), select = el('saved-build'), notice = el('build-notice');
  const printBtn = el('print-build'), quotePrompt = el('quote-save-prompt');
  const money = value => new Intl.NumberFormat('vi-VN').format(value) + ' ₫';
  const labels = { danger: 'Có xung đột', warning: 'Cần xác minh', success: 'Tương thích', pending: 'Chờ chọn linh kiện' };
  let items = {}, current = null, activeSlot = '', busy = false, dirty = false;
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
  function edit(part, qty) {
    if (!multiple.includes(part.slot)) {
      for (const id of Object.keys(items)) if (parts[id]?.slot === part.slot) delete items[id];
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
    const slotLabel = row.querySelector('h3').textContent;
    const trigger = row.querySelector('.picker-trigger');
    let hasSelection = false;
    for (const [id, qty] of Object.entries(items)) {
      const part = parts[id];
      if (!part || part.slot !== slot) continue;
      hasSelection = true;
      const line = node('div', null, 'selected-part'), info = node('div', null, 'part-info');
      info.append(node('strong', part.name), node('small', part.sku + ' · ' + money(part.price)));
      const controls = node('div', null, 'part-controls');
      if (multiple.includes(slot)) {
        controls.append(button('−', () => edit(part, qty - 1), 'Giảm ' + part.sku), node('span', String(qty)));
        const plus = button('+', () => edit(part, qty + 1), 'Tăng ' + part.sku);
        plus.disabled = qty >= 999;
        controls.append(plus);
      } else controls.append(button('Bỏ', () => edit(part, 0), 'Bỏ ' + part.sku, 'soft-button danger-soft-button'));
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
    const { level, issues, tdp, watts, meterTdp, powerText } = checkBuild(parts, items);
    el('compat-state').textContent = labels[level];
    el('compat-state').dataset.level = level;
    el('compat-list').replaceChildren(...issues.map(issue => {
      const li = node('li', issue.message);
      li.dataset.level = issue.level;
      return li;
    }));
    const conflictEl = el('cta-conflict');
    const dangerIssues = issues.filter(i => i.level === 'danger');
    if (entries.length && dangerIssues.length) {
      conflictEl.textContent = 'Xung đột: ' + dangerIssues.map(i => i.message).join(' ');
      conflictEl.hidden = false;
      el('cart-build').dataset.conflict = 'true';
    } else {
      conflictEl.textContent = '';
      conflictEl.hidden = true;
      delete el('cart-build').dataset.conflict;
    }
    el('power-text').textContent = powerText;
    const meter = el('power-meter');
    meter.max = watts || 1;
    meter.value = meterTdp !== null && watts ? Math.min(meterTdp, watts) : 0;
    meter.dataset.level = tdp !== null && watts ? (watts >= tdp + 150 ? 'success' : 'warning') : 'pending';
  }
  const pickerBody = picker.querySelector('.picker-body');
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
    if (!activeSlot) return;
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
    if (!activeSlot) return;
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

  searchInput.addEventListener('keydown', event => {
    // Prevent Chrome's native Escape clear on input[type="search"] while letting Escape bubble to Bootstrap modal.
    if (event.key === 'Escape') event.preventDefault();
  });
  searchInput.addEventListener('input', () => {
    if (!activeSlot) return;
    getSlotState(activeSlot).query = searchInput.value;
    renderResults();
  });
  searchClear.addEventListener('click', () => {
    if (!activeSlot) return;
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
    if (!row) return;
    activeSlot = row.dataset.slot;
    el('picker-title').textContent = 'Chọn ' + row.querySelector('h3').textContent.toLowerCase();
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
      const check = checkBuild(parts, items);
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
      const { data } = await apiFetch(location.pathname, { method: 'POST', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action, items, name: nameField.value, id: current?.id || '', revision: current?.revision }) });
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
  for (const action of ['save', 'delete', 'cart']) el(action + '-build').addEventListener('click', () => submit(action));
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
    } finally { sessionStorage.removeItem(handoff); }
  }
  const studioBar = el('studio-bar');
  if (studioBar && typeof ResizeObserver !== 'undefined') {
    new ResizeObserver(() => {
      document.documentElement.style.setProperty('--studio-bar-h', Math.ceil(studioBar.getBoundingClientRect().height) + 'px');
    }).observe(studioBar);
  }
  el('compatibility').open = !matchMedia('(max-width: 760px)').matches;
})();
