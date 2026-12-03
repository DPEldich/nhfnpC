(() => {
  const root = document.querySelector('#pos');
  const form = document.querySelector('#sale');
  if (!root || !form) return;

  const catalog = JSON.parse(root.dataset.catalog || '{}');
  const serials = JSON.parse(root.dataset.serials || '[]');
  const serialById = new Map(serials.map(s => [String(s.id), s]));
  const basket = [];
  const box = document.querySelector('#basket');
  const basketCount = document.querySelector('#basket-count');
  const scan = document.querySelector('#scan');
  const scanBtn = document.querySelector('#scan-add-btn');
  const scanFeedback = document.querySelector('#scan-feedback');
  const errorEl = document.querySelector('#pos-error');
  const previewModalEl = document.querySelector('#preview');
  const modal = new bootstrap.Modal(previewModalEl);
  const previewBtn = document.querySelector('#preview-btn') || form.querySelector('button.btn-apple');
  const payBtn = document.querySelector('#pay');
  const buyerSelect = form.elements.buyer;
  const couponInput = form.elements.coupon;
  const methodSelect = form.elements.method;
  const cashInput = form.elements.cash;
  const eligibilityEl = document.querySelector('#buyer-eligibility');
  const couponHintEl = document.querySelector('#coupon-hint');
  const subtotalRow = document.querySelector('#subtotal-row');
  const subtotalEl = document.querySelector('#subtotal');
  const discountRow = document.querySelector('#discount-row');
  const discountLabelEl = document.querySelector('#discount-label');
  const discountEl = document.querySelector('#discount');
  const totalEl = document.querySelector('#total');
  const changeEl = document.querySelector('#change');
  const stepEls = [...document.querySelectorAll('[data-pos-step]')];

  const money = n => {
    const num = Number(n) || 0;
    return (num < 0 ? '−' : '') + new Intl.NumberFormat('vi-VN').format(Math.abs(num)) + ' ₫';
  };

  let total = 0;
  let token = '';
  let version = 0;
  let previewSeq = 0;
  let submittingPreview = false;
  let paying = false;
  let activePreview = null;
  let estimateAbortController = null;
  let previewAbortController = null;
  let pendingFocusAfterModal = null;

  function clearInvalid() {
    root.querySelectorAll('[aria-invalid="true"]').forEach(el => el.removeAttribute('aria-invalid'));
  }

  function error(message, focusTarget = null, moveFocus = true) {
    clearInvalid();
    if (errorEl) {
      errorEl.textContent = message || '';
      errorEl.hidden = !message;
    }
    if (!message) return;
    if (focusTarget) {
      focusTarget.setAttribute('aria-invalid', 'true');
      if (moveFocus) {
        focusTarget.scrollIntoView({ block: 'nearest' });
        focusTarget.focus();
      }
    } else if (moveFocus && errorEl) {
      errorEl.scrollIntoView({ block: 'nearest' });
      errorEl.focus();
    }
  }

  function setScanFeedback(message, tone = 'info') {
    if (!scanFeedback) return;
    scanFeedback.textContent = message || '';
    scanFeedback.className = 'pos-feedback' + (tone ? ' is-' + tone : '');
    scanFeedback.hidden = !message;
  }

  function syncSteps(previewOpen = Boolean(activePreview) || previewModalEl.classList.contains('show')) {
    const active = previewOpen ? 3 : (basket.length > 0 ? 2 : 1);
    stepEls.forEach(el => {
      const n = Number(el.dataset.posStep);
      el.classList.toggle('is-done', n < active);
      if (n === active) el.setAttribute('aria-current', 'step');
      else el.removeAttribute('aria-current');
    });
  }

  function syncSubmit() {
    if (previewBtn) previewBtn.disabled = submittingPreview || paying || basket.length === 0;
    if (basketCount) basketCount.textContent = basket.length + ' món';
    syncSteps();
  }

  function captureSnapshot() {
    const buyerOpt = buyerSelect.selectedOptions[0];
    const methodOpt = methodSelect.selectedOptions[0];
    const clonedBasket = basket.map(line => {
      const serialsClone = {};
      for (const [vid, ids] of Object.entries(line.serials || {})) {
        serialsClone[vid] = Array.isArray(ids) ? ids.map(id => String(id || '')) : [];
      }
      return { id: line.id, sku: line.sku, serials: serialsClone };
    });
    return {
      buyer: buyerSelect.value,
      buyerText: buyerOpt?.text || 'Khách vãng lai',
      coupon: couponInput.disabled ? '' : couponInput.value,
      method: methodSelect.value,
      methodText: methodOpt?.text || methodSelect.value,
      cash: methodSelect.value === 'cash' ? cashInput.value : '',
      basket: clonedBasket,
      basketJson: JSON.stringify(clonedBasket),
    };
  }

  function snapshotKey(snap) {
    return JSON.stringify([snap.buyer, snap.coupon, snap.method, snap.cash, snap.basketJson]);
  }

  function invalidatePreview() {
    previewSeq++;
    if (previewAbortController) {
      previewAbortController.abort();
      previewAbortController = null;
    }
    if (submittingPreview) {
      submittingPreview = false;
    }
    token = '';
    activePreview = null;
    if (!paying && previewModalEl.classList.contains('show')) {
      pendingFocusAfterModal = null;
      modal.hide();
    }
    syncSubmit();
  }

  function selectedBuyerRole() {
    const opt = buyerSelect.selectedOptions[0];
    if (!opt) return 'KH';
    return opt.dataset.role || (opt.text.includes(' · NV · ') ? 'NV' : 'KH');
  }

  function syncBuyerEligibility() {
    const opt = buyerSelect.selectedOptions[0];
    const role = selectedBuyerRole();
    const isGuest = buyerSelect.value === '';
    const employee = role === 'NV';

    couponInput.disabled = employee;
    if (employee) couponInput.value = '';

    if (couponHintEl) {
      couponHintEl.textContent = employee
        ? 'Tự động áp dụng ưu đãi nhân viên theo người mua — không nhập thêm mã khuyến mãi.'
        : 'Áp dụng tối đa 1 mã khuyến mãi công khai hợp lệ.';
    }

    if (eligibilityEl) {
      eligibilityEl.className = 'pos-eligibility-note' + (employee ? ' is-nv' : '');
      if (isGuest) {
        eligibilityEl.textContent = 'Khách vãng lai · Xét ưu đãi theo người mua (không áp dụng ưu đãi nhân viên của thu ngân). Hóa đơn sẽ kèm mã bí mật bảo hành POS.';
      } else if (employee) {
        eligibilityEl.textContent = 'Người mua có vai trò Nhân viên (NV) · Tự động xét và áp dụng ưu đãi nhân viên theo tài khoản người mua, không theo thu ngân.';
      } else {
        const name = (opt?.text || '').split(' · ')[0] || 'Khách hàng';
        eligibilityEl.textContent = `Người mua ${name} (KH) · Không thuộc diện ưu đãi nhân viên (xét theo người mua, không tính theo thu ngân). Có thể nhập 1 mã khuyến mãi.`;
      }
    }
  }

  function call(action, snap = null, signal = undefined, overrideToken = null) {
    const data = new FormData(form);
    if (snap) {
      data.set('buyer', snap.buyer);
      if (snap.coupon !== '') data.set('coupon', snap.coupon);
      else data.delete('coupon');
      data.set('method', snap.method);
      if (snap.method === 'cash') data.set('cash', snap.cash);
      else data.delete('cash');
      data.set('basket', snap.basketJson);
    } else {
      data.set('basket', JSON.stringify(basket));
    }
    data.set('action', action);
    data.set('token', overrideToken ?? (token || ''));
    const opts = { method: 'POST', body: data };
    if (signal) opts.signal = signal;
    return apiFetch(location.pathname, opts).then(r => r.data);
  }

  function change() {
    const cash = methodSelect.value === 'cash';
    cashInput.disabled = !cash;
    document.querySelector('#cash-label').hidden = !cash;
    if (!cash) cashInput.removeAttribute('aria-invalid');
    const raw = cashInput.value.trim();
    const balance = Number(raw) - total;
    changeEl.classList.remove('is-short');
    if (cash && raw !== '') {
      if (balance < 0) {
        changeEl.classList.add('is-short');
        changeEl.textContent = 'Còn thiếu ' + money(Math.abs(balance));
      } else {
        changeEl.textContent = 'Tiền thừa ' + money(balance);
      }
    } else {
      changeEl.textContent = '';
    }
  }

  async function estimate() {
    const current = ++version;
    if (estimateAbortController) {
      estimateAbortController.abort();
      estimateAbortController = null;
    }
    if (!basket.length) {
      total = 0;
      if (subtotalRow) subtotalRow.hidden = true;
      if (discountRow) discountRow.hidden = true;
      if (discountEl) discountEl.textContent = '';
      if (totalEl) totalEl.textContent = money(0);
      error('');
      change();
      return;
    }

    estimateAbortController = new AbortController();
    const { signal } = estimateAbortController;
    try {
      const q = await call('estimate', null, signal);
      if (current !== version) return;
      total = q.total;
      const subtotal = q.subtotal ?? q.total;
      if (subtotalRow && subtotalEl) {
        subtotalRow.hidden = false;
        subtotalEl.textContent = money(subtotal);
      }
      if (discountRow && discountLabelEl) {
        discountRow.hidden = !q.discount;
        discountLabelEl.textContent = q.promotion_name ? `Ưu đãi (${q.promotion_name})` : 'Ưu đãi';
      }
      if (discountEl) discountEl.textContent = q.discount ? '−' + money(q.discount) : '';
      if (totalEl) totalEl.textContent = money(total);
      error('');
      change();
    } catch (e) {
      if (e?.name === 'AbortError' || current !== version) return;
      if (subtotalRow) subtotalRow.hidden = true;
      if (discountRow) discountRow.hidden = true;
      if (discountEl) discountEl.textContent = '';
      if (totalEl) totalEl.textContent = money(0);
      if (changeEl) changeEl.textContent = '';
      error(e.message, null, false);
    } finally {
      if (current === version) estimateAbortController = null;
    }
  }

  function collectedSerialIds() {
    const counts = new Map();
    basket.forEach(line => {
      Object.values(line.serials || {}).forEach(ids => {
        (ids || []).forEach(id => {
          const val = String(id || '');
          if (val) counts.set(val, (counts.get(val) || 0) + 1);
        });
      });
    });
    return counts;
  }

  function syncSerialOptions() {
    const counts = collectedSerialIds();
    box.querySelectorAll('select').forEach(select => {
      const own = select.value;
      for (const opt of select.options) {
        if (!opt.value) continue;
        const usedElsewhere = (counts.get(opt.value) || 0) > 0 && opt.value !== own;
        opt.disabled = usedElsewhere;
        const base = opt.dataset.code || opt.textContent;
        opt.textContent = usedElsewhere ? `${base} (đã chọn)` : base;
      }
    });
  }

  function render() {
    invalidatePreview();
    box.replaceChildren();
    basket.forEach((line, index) => {
      const v = catalog[line.id];
      if (!v) return;
      const row = document.createElement('div');
      row.className = 'retail-row';

      const head = document.createElement('div');
      head.className = 'pos-item-head';
      const title = document.createElement('strong');
      title.textContent = `${index + 1}. ${v.name}`;
      const unitPrice = document.createElement('span');
      unitPrice.className = 'numeric';
      unitPrice.textContent = money(v.price);
      head.append(title, unitPrice);

      const meta = document.createElement('div');
      meta.className = 'pos-item-meta';
      const skuBadge = document.createElement('span');
      skuBadge.textContent = 'SKU: ' + v.sku;
      meta.append(skuBadge);

      row.append(head, meta);

      const parts = v.parts.length ? v.parts.map(p => [p.component_variant_id, p.quantity]) : [[v.id, 1]];
      for (const [id, qty] of parts) {
        const part = catalog[id];
        if (!part) continue;
        if (!part.serial) {
          const p = document.createElement('p');
          p.className = 'pos-fifo-note';
          p.textContent = `${part.sku} · Xuất kho FIFO theo lô (không serial)`;
          row.append(p);
          continue;
        }
        for (let i = 0; i < qty; i++) {
          const label = document.createElement('label');
          label.textContent = 'Serial · ' + part.sku;
          const select = document.createElement('select');
          select.className = 'form-select';
          select.add(new Option('Chọn chiếc giao thật', ''));
          for (const s of serials.filter(item => item.variant_id === id)) {
            const opt = new Option(s.serial_code, s.id);
            opt.dataset.code = s.serial_code;
            select.add(opt);
          }
          line.serials[id] ||= [];
          select.value = line.serials[id][i] || '';
          select.onchange = () => {
            select.removeAttribute('aria-invalid');
            line.serials[id][i] = select.value;
            invalidatePreview();
            syncSerialOptions();
            error('');
          };
          label.append(select);
          row.append(label);
        }
      }

      const remove = document.createElement('button');
      remove.type = 'button';
      remove.className = 'subtle-button danger-outline-btn';
      remove.textContent = 'Bỏ món';
      remove.setAttribute('aria-label', 'Bỏ món ' + v.name);
      remove.onclick = () => {
        basket.splice(index, 1);
        setScanFeedback('Đã bỏ ' + v.name + ' khỏi giỏ hàng.', 'info');
        render();
      };
      row.append(remove);
      box.append(row);
    });

    if (!basket.length) {
      const empty = document.createElement('p');
      empty.className = 'pos-fifo-note';
      empty.textContent = 'Giỏ hàng đang trống. Quét mã Serial/SKU hoặc chọn sản phẩm ở cột bên trái.';
      box.append(empty);
    }

    syncSerialOptions();
    syncSubmit();
    estimate();
  }

  function add(v, s) {
    if (!v || paying) return;
    basket.push({ id: v.id, sku: v.sku, serials: s ? { [v.id]: [s.id] } : {} });
    setScanFeedback(
      s ? `Đã thêm ${v.name} (${v.sku}) · Serial ${s.serial_code}.`
        : `Đã thêm ${v.name} (${v.sku}).`,
      'success'
    );
    render();
  }

  function processScan() {
    if (paying) return;
    const key = scan.value.trim().toUpperCase();
    if (!key) {
      setScanFeedback('Vui lòng nhập mã SKU hoặc quét mã serial.', 'warning');
      error('Nhập mã SKU hoặc quét mã serial trước khi thêm.', scan);
      return;
    }
    const s = serials.find(item => item.serial_code.toUpperCase() === key);
    if (s && collectedSerialIds().has(String(s.id))) {
      setScanFeedback(`Serial ${s.serial_code} đã được chọn trong giỏ hàng.`, 'warning');
      error(`Serial ${s.serial_code} đã có trong giỏ hàng. Vui lòng quét chiếc khác.`, scan);
      scan.select();
      return;
    }
    const v = s ? catalog[s.variant_id] : Object.values(catalog).find(item => item.sku.toUpperCase() === key);
    if (!v) {
      setScanFeedback(`Không tìm thấy SKU hoặc serial "${key}" còn trong kho.`, 'warning');
      error('Không tìm thấy SKU hoặc serial còn trong kho.', scan);
      scan.select();
      return;
    }
    scan.removeAttribute('aria-invalid');
    add(v, s);
    scan.value = '';
    scan.focus();
  }

  root.querySelectorAll('[data-add]').forEach(btn => {
    btn.onclick = () => add(catalog[btn.dataset.add]);
  });

  scan.addEventListener('keydown', e => {
    if (e.key !== 'Enter') return;
    e.preventDefault();
    processScan();
  });
  scan.addEventListener('input', () => scan.removeAttribute('aria-invalid'));
  scanBtn?.addEventListener('click', processScan);

  buyerSelect.addEventListener('change', () => {
    invalidatePreview();
    syncBuyerEligibility();
    estimate();
  });
  couponInput.addEventListener('input', invalidatePreview);
  couponInput.addEventListener('change', () => {
    invalidatePreview();
    estimate();
  });
  methodSelect.addEventListener('change', () => {
    invalidatePreview();
    error('');
    change();
  });
  cashInput.addEventListener('input', () => {
    cashInput.removeAttribute('aria-invalid');
    invalidatePreview();
    change();
  });

  function renderPreviewSummary(q, snap) {
    const summary = document.querySelector('#summary');
    summary.replaceChildren();

    const wrapper = document.createElement('div');
    wrapper.className = 'pos-summary-block';

    const dl = document.createElement('dl');
    dl.className = 'pos-summary-dl';
    const eligibilityText = q.buyer_role === 'NV'
      ? 'Ưu đãi nhân viên (theo tài khoản người mua)'
      : (q.buyer_is_guest ? 'Khách vãng lai · Tạo mã bí mật bảo hành POS' : 'Khách hàng · Không ưu đãi nhân viên');

    const topPairs = [
      ['Thu ngân', root.dataset.cashier || 'Nhân viên'],
      ['Người mua', snap.buyerText],
      ['Chính sách giá', eligibilityText],
      ['Thanh toán', snap.methodText],
    ];
    for (const [k, v] of topPairs) {
      const dt = document.createElement('dt');
      dt.textContent = k;
      const dd = document.createElement('dd');
      dd.textContent = v;
      dl.append(dt, dd);
    }

    const list = document.createElement('ul');
    list.className = 'pos-summary-items';
    const serialSummaryBySku = new Map();
    snap.basket.forEach(line => {
      const listForSku = serialSummaryBySku.get(line.sku) || [];
      Object.values(line.serials || {}).forEach(ids => {
        (ids || []).forEach(id => {
          const s = serialById.get(String(id));
          if (s) listForSku.push(s.serial_code);
        });
      });
      serialSummaryBySku.set(line.sku, listForSku);
    });

    q.items.forEach(item => {
      const li = document.createElement('li');
      const left = document.createElement('div');
      const title = document.createElement('strong');
      title.textContent = `${item.sku_snapshot} × ${item.quantity}`;
      const sub = document.createElement('small');
      const assigned = serialSummaryBySku.get(item.sku_snapshot) || [];
      sub.textContent = assigned.length
        ? 'Serial: ' + assigned.join(', ')
        : 'Xuất kho FIFO theo lô (không serial)';
      left.append(title, sub);

      const price = document.createElement('span');
      price.className = 'numeric';
      price.textContent = money(item.line_total);
      li.append(left, price);
      list.append(li);
    });

    const totalsDl = document.createElement('dl');
    totalsDl.className = 'pos-summary-dl';
    const totalPairs = [
      ['Tạm tính', money(q.subtotal ?? q.total)],
      [q.promotion_name ? `Giảm giá (${q.promotion_name})` : 'Giảm giá', q.discount ? '−' + money(q.discount) : money(0)],
      ['Tổng thu', money(q.total)],
    ];
    if (snap.method === 'cash') {
      totalPairs.push(['Tiền khách đưa', money(snap.cash)]);
      totalPairs.push(['Tiền thừa', money(q.change)]);
    }
    for (const [k, v] of totalPairs) {
      const dt = document.createElement('dt');
      dt.textContent = k;
      const dd = document.createElement('dd');
      dd.className = 'numeric';
      dd.textContent = v;
      totalsDl.append(dt, dd);
    }

    wrapper.append(dl, list, totalsDl);
    summary.append(wrapper);
  }

  form.addEventListener('submit', async e => {
    e.preventDefault();
    if (submittingPreview || paying || !basket.length) return;

    const selects = [...box.querySelectorAll('select')];
    const missingSelect = selects.find(s => !s.value);
    if (missingSelect) {
      error('Chọn serial giao thật cho từng món có serial.', missingSelect);
      return;
    }

    const seen = new Set();
    for (const s of selects) {
      if (seen.has(s.value)) {
        error('Mỗi mã serial chỉ được chọn cho 1 sản phẩm trong giỏ.', s);
        return;
      }
      seen.add(s.value);
    }

    if (methodSelect.value === 'cash') {
      const cashVal = cashInput.value.trim();
      if (cashInput.validity?.badInput) {
        error('Số tiền khách đưa phải là số nguyên không âm (₫).', cashInput);
        return;
      }
      if (cashVal === '') {
        error('Nhập số tiền khách đưa trước khi xem trước hóa đơn.', cashInput);
        return;
      }
      if (!/^\d+$/.test(cashVal)) {
        error('Số tiền khách đưa phải là số nguyên không âm (₫).', cashInput);
        return;
      }
    }

    const snap = captureSnapshot();
    const snapKey = snapshotKey(snap);
    const seq = ++previewSeq;
    if (previewAbortController) previewAbortController.abort();
    previewAbortController = new AbortController();
    const { signal } = previewAbortController;

    submittingPreview = true;
    syncSubmit();
    try {
      const q = await call('preview', snap, signal);
      if (seq !== previewSeq || snapshotKey(captureSnapshot()) !== snapKey) return;
      token = q.token;
      activePreview = { token: q.token, key: snapKey, snapshot: snap };
      error('');
      renderPreviewSummary(q, snap);
      pendingFocusAfterModal = previewBtn;
      modal.show();
      syncSteps(true);
    } catch (err) {
      if (err?.name === 'AbortError' || seq !== previewSeq) return;
      token = '';
      activePreview = null;
      const focusTarget = typeof err?.message === 'string'
        && (err.message.includes('Tiền khách đưa') || err.message.includes('số tiền'))
        ? cashInput : null;
      error(err.message || 'Không thể xem trước hóa đơn.', focusTarget);
    } finally {
      if (seq === previewSeq) {
        previewAbortController = null;
        submittingPreview = false;
        syncSubmit();
      }
    }
  });

  previewModalEl.addEventListener('shown.bs.modal', () => {
    syncSteps(true);
  });

  previewModalEl.addEventListener('hidden.bs.modal', () => {
    if (!paying) {
      token = '';
      activePreview = null;
    }
    syncSteps(false);
    const target = pendingFocusAfterModal;
    pendingFocusAfterModal = null;
    if (target && !target.disabled && !target.hidden) {
      target.focus();
    }
  });

  payBtn?.addEventListener('click', async () => {
    if (paying || payBtn.disabled) return;
    if (!activePreview || !token || snapshotKey(captureSnapshot()) !== activePreview.key) {
      const wasOpen = previewModalEl.classList.contains('show');
      invalidatePreview();
      error('Thông tin đơn hàng đã thay đổi. Vui lòng xem trước lại hóa đơn.', null, !wasOpen);
      if (wasOpen) pendingFocusAfterModal = errorEl;
      return;
    }

    const previewToConfirm = activePreview;
    paying = true;
    payBtn.disabled = true;
    syncSubmit();
    try {
      const res = await call('pay', previewToConfirm.snapshot, undefined, previewToConfirm.token);
      location.assign(res.url);
    } catch (err) {
      paying = false;
      payBtn.disabled = false;
      token = '';
      activePreview = null;
      syncSubmit();
      const isCashError = typeof err?.message === 'string'
        && (err.message.includes('Tiền khách đưa') || err.message.includes('số tiền'));
      const focusTarget = isCashError ? cashInput : errorEl;
      error(err.message || 'Không thể xác nhận thu tiền.', isCashError ? cashInput : null, false);
      if (previewModalEl.classList.contains('show')) {
        pendingFocusAfterModal = focusTarget;
        modal.hide();
      } else {
        pendingFocusAfterModal = null;
        if (focusTarget && !focusTarget.hidden) focusTarget.focus();
      }
    }
  });

  syncBuyerEligibility();
  render();
})();
