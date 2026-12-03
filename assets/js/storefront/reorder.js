(() => {
  const form = document.getElementById('reorder-form');
  if (!form) return;

  const meta = JSON.parse(form.dataset.reorder || '{}');
  const rows = meta.rows || {};
  const cartUsage = meta.cartUsage || {};
  const stocks = meta.stocks || {};

  const checks = [...form.querySelectorAll('.reorder-check:not(:disabled)')];
  const qtyInputs = [...form.querySelectorAll('.reorder-qty-input:not(:disabled)')];
  const toggleAllBtn = document.getElementById('reorder-toggle-all');
  const countEl = document.getElementById('reorder-selected-count');
  const totalEl = document.getElementById('reorder-selected-total');
  const warningEl = document.getElementById('reorder-bom-warning');
  const submitBtn = document.getElementById('reorder-submit');

  const moneyText = amount => (typeof formatVnd === 'function' ? formatVnd(amount) : `${Math.round(amount)} ₫`);

  function clampInput(input) {
    const max = Math.min(999, Math.max(1, Number(input.max) || 999));
    const parsed = parseInt(input.value, 10);
    const next = Number.isFinite(parsed) ? Math.min(max, Math.max(1, parsed)) : 1;
    input.value = String(next);
    return next;
  }

  function updateSummary() {
    let selectedRows = 0;
    let selectedUnits = 0;
    let subtotal = 0;
    const agg = { ...cartUsage };
    const touched = new Set();

    checks.forEach(box => {
      if (!box.checked) return;
      const rowMeta = rows[box.value];
      if (!rowMeta) return;
      const qtyInput = document.getElementById('qty-' + box.value);
      const parsed = qtyInput ? parseInt(qtyInput.value, 10) : 1;
      const max = Math.min(999, Math.max(1, Number(rowMeta.maxAdditional) || 1));
      const qty = Number.isFinite(parsed) && parsed >= 1 ? Math.min(max, parsed) : 1;

      selectedRows += 1;
      selectedUnits += qty;
      subtotal += (Number(rowMeta.unitPrice) || 0) * qty;

      if (rowMeta.isPrebuilt && Array.isArray(rowMeta.bom)) {
        rowMeta.bom.forEach(part => {
          agg[part.sku] = (agg[part.sku] || 0) + qty * (Number(part.quantity) || 1);
          touched.add(part.sku);
        });
      } else {
        agg[rowMeta.sku] = (agg[rowMeta.sku] || 0) + qty;
        touched.add(rowMeta.sku);
      }
    });

    if (countEl) countEl.textContent = `${selectedUnits} sản phẩm (${selectedRows} dòng)`;
    if (totalEl) totalEl.textContent = moneyText(subtotal);

    if (toggleAllBtn && checks.length > 0) {
      const allChecked = checks.every(box => box.checked);
      toggleAllBtn.textContent = allChecked ? 'Bỏ chọn tất cả' : 'Chọn tất cả khả dụng';
    }

    if (warningEl) {
      const conflicts = [];
      touched.forEach(sku => {
        const needed = agg[sku] || 0;
        const available = Number(stocks[sku] ?? 0);
        if (needed > available) {
          const inCart = Number(cartUsage[sku] || 0);
          conflicts.push(`SKU ${sku} cần tổng ${needed} (giỏ hàng ${inCart} + chọn thêm), vượt tồn kho ${available}.`);
        }
      });
      if (conflicts.length > 0) {
        warningEl.textContent = conflicts.join(' ');
        warningEl.hidden = false;
      } else {
        warningEl.textContent = '';
        warningEl.hidden = true;
      }
    }
  }

  if (toggleAllBtn && checks.length > 0) {
    toggleAllBtn.hidden = false;
    toggleAllBtn.addEventListener('click', () => {
      const allChecked = checks.every(box => box.checked);
      checks.forEach(box => { box.checked = !allChecked; });
      updateSummary();
    });
  }

  checks.forEach(box => box.addEventListener('change', updateSummary));
  qtyInputs.forEach(input => {
    input.addEventListener('input', updateSummary);
    input.addEventListener('change', () => {
      clampInput(input);
      updateSummary();
    });
  });

  form.addEventListener('submit', () => {
    if (submitBtn) submitBtn.disabled = true;
  });

  window.addEventListener('pageshow', () => {
    if (submitBtn && checks.length > 0) submitBtn.disabled = false;
    updateSummary();
  });

  updateSummary();
})();
