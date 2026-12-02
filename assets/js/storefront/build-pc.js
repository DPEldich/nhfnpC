// Compare effective SKU attributes (including multi-valued EAV support lists).
function checkBuild(parts, items) {
  const issues = [];
  const report = (level, message) => {
    if (!issues.some(issue => issue.message === message)) issues.push({ level, message });
  };
  const groups = {};
  Object.entries(items).forEach(([id, qty]) => {
    const part = parts[id];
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
  const complete = [cpu, board, kits.length, gpu, cooler, box, psu].every(Boolean);
  const level = issues.some(i => i.level === 'danger') ? 'danger' : issues.length ? 'warning' : complete ? 'success' : 'pending';
  return { level, issues, tdp, watts };
}

(() => {
  const root = document.getElementById('studio-app');
  if (!root) return;
  const config = JSON.parse(root.dataset.studio);
  const { parts, multiple, saved } = config;
  const el = id => document.getElementById(id);
  const picker = el('componentPickerModal');
  const nameField = el('build-name'), select = el('saved-build'), notice = el('build-notice');
  const money = value => new Intl.NumberFormat('vi-VN').format(value) + ' ₫';
  const labels = { danger: 'Có xung đột', warning: 'Cần xác minh', success: 'Tương thích', pending: 'Chờ chọn linh kiện' };
  let items = {}, current = null, activeSlot = '', busy = false, dirty = false;
  function node(tag, text, className) {
    const element = document.createElement(tag);
    if (text != null) element.textContent = text;
    if (className) element.className = className;
    return element;
  }
  function button(label, action, accessible = label) {
    const b = node('button', label, 'soft-button');
    b.type = 'button';
    b.setAttribute('aria-label', accessible);
    b.addEventListener('click', action);
    return b;
  }
  function image(part) {
    const img = node('img');
    img.src = part.image;
    img.alt = '';
    return img;
  }
  function edit(part, qty) {
    if (!multiple.includes(part.slot)) {
      for (const id of Object.keys(items)) if (parts[id].slot === part.slot) delete items[id];
    }
    if (qty > 0) items[part.id] = qty;
    else delete items[part.id];
    dirty = true;
    notice.textContent = '';
    render();
  }
  function renderRow(row) {
    const list = row.querySelector('.slot-selection');
    list.replaceChildren();
    const slot = row.dataset.slot;
    for (const [id, qty] of Object.entries(items)) {
      const part = parts[id];
      if (part.slot !== slot) continue;
      const line = node('div', null, 'selected-part'), info = node('div', null, 'part-info');
      info.append(node('strong', part.name), node('small', part.sku + ' · ' + money(part.price)));
      const controls = node('div', null, 'part-controls');
      if (multiple.includes(slot)) {
        controls.append(button('−', () => edit(part, qty - 1), 'Giảm ' + part.sku), node('span', String(qty)));
        const plus = button('+', () => edit(part, qty + 1), 'Tăng ' + part.sku);
        plus.disabled = qty >= 999;
        controls.append(plus);
      } else controls.append(button('Bỏ', () => edit(part, 0), 'Bỏ ' + part.sku));
      line.append(image(part), info, controls);
      list.append(line);
    }
  }
  function render() {
    root.querySelectorAll('[data-slot]').forEach(renderRow);
    const entries = Object.entries(items);
    el('build-count').textContent = entries.reduce((sum, [, qty]) => sum + qty, 0);
    el('build-total').textContent = money(entries.reduce((sum, [id, qty]) => sum + parts[id].price * qty, 0));
    el('cart-build').disabled = busy || !entries.length;
    el('save-build').disabled = busy || !entries.length;
    el('delete-build').hidden = !current;
    el('delete-build').disabled = busy;
    const { level, issues, tdp, watts } = checkBuild(parts, items);
    el('compat-state').textContent = labels[level];
    el('compat-state').dataset.level = level;
    el('compat-list').replaceChildren(...issues.map(issue => {
      const li = node('li', issue.message);
      li.dataset.level = issue.level;
      return li;
    }));
    el('power-text').textContent = (tdp ?? '—') + ' W / ' + (watts ?? '—') + ' W';
    const meter = el('power-meter');
    meter.max = watts || 1;
    meter.value = tdp !== null && watts ? Math.min(tdp, watts) : 0;
    meter.dataset.level = tdp !== null && watts ? (watts >= tdp + 150 ? 'success' : 'warning') : 'pending';
  }
  picker.addEventListener('show.bs.modal', event => {
    const row = event.relatedTarget.closest('[data-slot]');
    activeSlot = row.dataset.slot;
    el('picker-title').textContent = 'Chọn ' + row.querySelector('h3').textContent.toLowerCase();
    const list = el('picker-items');
    list.replaceChildren();
    Object.values(parts).filter(p => p.slot === activeSlot).forEach(part => {
      const card = node('article', null, 'picker-part'), info = node('div', null, 'part-info');
      info.append(node('h3', part.name), node('small', part.version + ' · ' + part.sku));
      const specs = Object.values(part.specs).map(s => s.name + ': ' + s.values.join(', ') + (s.unit ? ' ' + s.unit : ''));
      info.append(node('small', specs.join(' · ')), node('strong', money(part.price)), node('small', 'Tồn kho: ' + part.stock));
      const pick = button('Chọn', () => {
        edit(part, multiple.includes(activeSlot) ? (items[part.id] || 0) + 1 : 1);
        bootstrap.Modal.getInstance(picker).hide();
      }, 'Chọn ' + part.sku);
      pick.disabled = part.stock < 1 || (items[part.id] || 0) >= 999;
      card.append(image(part), info, pick);
      list.append(card);
    });
    if (!list.children.length) list.append(node('p', 'Chưa có linh kiện thuộc khe này trong danh mục.'));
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
  nameField.addEventListener('input', () => { dirty = true; });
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
  el('compatibility').open = !matchMedia('(max-width: 760px)').matches;
})();
