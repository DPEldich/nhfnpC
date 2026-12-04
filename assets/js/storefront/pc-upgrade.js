(() => {
  const form = document.getElementById('upgrade-filter-form');
  const resultsEl = document.getElementById('upgrade-results');
  if (!form || !resultsEl) return;

  const budgetInput = document.getElementById('upgrade-budget');
  const budgetHint = document.getElementById('upgrade-budget-hint');
  const modifiedBox = document.getElementById('upgrade-modified');
  const needRadios = [...form.querySelectorAll('input[name="need"]')];
  const presetBtns = [...form.querySelectorAll('[data-budget-preset]')];

  const BUDGET_DEBOUNCE_MS = 320;
  let activeController = null;
  let debounceTimer = null;
  let requestSeq = 0;
  let inFlightSeq = 0;

  const money = value => (typeof formatVnd === 'function' ? formatVnd(value) : `${Math.round(value)} ₫`);

  function clearDebounce() {
    if (debounceTimer !== null) {
      window.clearTimeout(debounceTimer);
      debounceTimer = null;
    }
  }

  function currentBudgetValue() {
    const badInput = Boolean(budgetInput?.validity?.badInput);
    const raw = (budgetInput?.value || '').trim();
    if (badInput) return { valid: false, value: null, raw };
    if (raw === '') return { valid: true, value: 5000000, raw: '5000000' };
    if (!/^[0-9]{1,12}$/.test(raw)) return { valid: false, value: null, raw };
    const num = Number(raw);
    if (!Number.isSafeInteger(num) || num < 0 || num > 2000000000) {
      return { valid: false, value: null, raw };
    }
    return { valid: true, value: num, raw: String(num) };
  }

  function formQueryState() {
    const need = form.querySelector('input[name="need"]:checked')?.value === 'gpu' ? 'gpu' : 'ram';
    const modified = modifiedBox?.checked ? '1' : '0';
    const parsed = currentBudgetValue();
    const budgetPart = parsed.valid ? String(parsed.value) : `invalid:${parsed.raw}`;
    return {
      need,
      modified,
      budgetValid: parsed.valid,
      budgetValue: parsed.value,
      key: `${need}|${modified}|${budgetPart}`,
    };
  }

  function readConfirmFormKey(confirmForm) {
    const need = confirmForm.querySelector('input[name="need"]')?.value === 'gpu' ? 'gpu' : 'ram';
    const modified = confirmForm.querySelector('input[name="modified"]')?.value === '1' ? '1' : '0';
    const budget = (confirmForm.querySelector('input[name="budget"]')?.value ?? '5000000').trim();
    return `${need}|${modified}|${budget}`;
  }

  function readCommittedKeyFromDom(fallbackKey) {
    const confirmForm = resultsEl.querySelector('.upgrade-confirm-form');
    return confirmForm ? readConfirmFormKey(confirmForm) : fallbackKey;
  }

  let committedKey = readCommittedKeyFromDom(formQueryState().key);

  function lockReasonFor(confirmForm = null) {
    const state = formQueryState();
    if (!state.budgetValid) return 'invalid_budget';
    if (inFlightSeq !== 0) return 'loading';
    if (state.key !== committedKey) return 'dirty';
    if (confirmForm && readConfirmFormKey(confirmForm) !== state.key) return 'dirty';
    return '';
  }

  function syncActionGuards() {
    const overallLocked = lockReasonFor() !== '';
    resultsEl.classList.toggle('is-preview-stale', overallLocked);

    resultsEl.querySelectorAll('.upgrade-confirm-form').forEach(confirmForm => {
      const btn = confirmForm.querySelector('.upgrade-confirm-btn');
      if (!btn || btn.dataset.submitting === '1') return;

      const reason = lockReasonFor(confirmForm);
      const locked = reason !== '';
      btn.disabled = locked;
      btn.setAttribute('aria-disabled', locked ? 'true' : 'false');

      if (reason === 'invalid_budget') {
        btn.title = 'Vui lòng nhập ngân sách hợp lệ và cập nhật gợi ý trước khi thêm vào giỏ.';
      } else if (reason === 'loading') {
        btn.title = 'Đang cập nhật gợi ý theo lựa chọn mới...';
      } else if (reason === 'dirty') {
        btn.title = 'Ngân sách hoặc lựa chọn vừa thay đổi. Đang chờ cập nhật gợi ý mới.';
      } else {
        btn.removeAttribute('title');
      }
    });
  }

  function syncBudgetUi() {
    const parsed = currentBudgetValue();
    const state = formQueryState();
    presetBtns.forEach(btn => {
      const target = Number(btn.dataset.budgetPreset || -1);
      btn.classList.toggle('is-active', parsed.valid && parsed.value === target);
    });
    if (budgetHint) {
      if (!parsed.valid) {
        budgetHint.innerHTML = '<span class="text-danger">Ngân sách phải là số nguyên VNĐ hợp lệ (từ 0 đến 2.000.000.000 ₫).</span>';
      } else if (inFlightSeq !== 0) {
        budgetHint.innerHTML = `Đang cập nhật gợi ý cho mức <strong>${money(parsed.value)}</strong>...`;
      } else if (state.key !== committedKey) {
        budgetHint.innerHTML = `Đã đổi ngân sách sang <strong>${money(parsed.value)}</strong> — bấm “Xem gợi ý” hoặc chờ cập nhật để áp dụng.`;
      } else {
        budgetHint.innerHTML = `Đang lọc trong mức <strong>${money(parsed.value)}</strong> (mặc định 5.000.000 ₫).`;
      }
    }
  }

  function buildEndpointUrl() {
    const endpoint = new URL(form.dataset.endpoint || form.action, document.baseURI);
    const data = new FormData(form);
    const params = new URLSearchParams();
    for (const [k, v] of data.entries()) {
      params.set(k, String(v));
    }
    if (!modifiedBox?.checked) {
      params.delete('modified');
    }
    endpoint.search = params.toString();
    return endpoint;
  }

  async function refreshSuggestions({ focusResults = false } = {}) {
    clearDebounce();
    const url = buildEndpointUrl();
    const sentState = formQueryState();
    if (activeController) {
      activeController.abort();
    }
    activeController = new AbortController();
    const mySeq = ++requestSeq;
    inFlightSeq = mySeq;
    resultsEl.setAttribute('aria-busy', 'true');
    syncBudgetUi();
    syncActionGuards();

    try {
      const envelope = await apiFetch(url.toString(), { signal: activeController.signal });
      if (mySeq !== requestSeq) return;
      if (envelope?.data?.html !== undefined) {
        resultsEl.innerHTML = envelope.data.html;
      }
      committedKey = readCommittedKeyFromDom(sentState.key);
      if (envelope?.data?.canonicalUrl) {
        history.replaceState(null, '', envelope.data.canonicalUrl);
      }
      if (focusResults) {
        const heading = document.getElementById('upgrade-results-heading') || document.getElementById('upgrade-status-banner');
        heading?.focus();
      }
    } catch (err) {
      if (err && err.name === 'AbortError') return;
      if (mySeq !== requestSeq) return;
      // Fallback safely to standard PHP page request if fetch fails unexpectedly.
      form.submit();
    } finally {
      if (mySeq === requestSeq) {
        inFlightSeq = 0;
        resultsEl.setAttribute('aria-busy', 'false');
        syncBudgetUi();
        syncActionGuards();
      }
    }
  }

  function scheduleBudgetRefresh() {
    clearDebounce();
    syncBudgetUi();
    syncActionGuards();
    const state = formQueryState();
    if (!state.budgetValid) {
      return;
    }
    if (state.key === committedKey && inFlightSeq === 0) {
      return;
    }
    debounceTimer = window.setTimeout(() => {
      debounceTimer = null;
      const latest = formQueryState();
      if (latest.budgetValid && (latest.key !== committedKey || inFlightSeq !== 0)) {
        refreshSuggestions({ focusResults: false });
      }
    }, BUDGET_DEBOUNCE_MS);
  }

  form.addEventListener('submit', event => {
    event.preventDefault();
    clearDebounce();
    syncBudgetUi();
    syncActionGuards();
    refreshSuggestions({ focusResults: false });
  });

  needRadios.forEach(radio => {
    radio.addEventListener('change', () => {
      refreshSuggestions({ focusResults: false });
    });
  });

  if (modifiedBox) {
    modifiedBox.addEventListener('change', () => {
      refreshSuggestions({ focusResults: false });
    });
  }

  if (budgetInput) {
    budgetInput.addEventListener('input', scheduleBudgetRefresh);
  }

  presetBtns.forEach(btn => {
    btn.addEventListener('click', () => {
      if (!budgetInput) return;
      budgetInput.value = btn.dataset.budgetPreset || '5000000';
      refreshSuggestions({ focusResults: false });
    });
  });

  resultsEl.addEventListener('click', event => {
    const thresholdLink = event.target.closest('[data-apply-budget]');
    if (thresholdLink && budgetInput) {
      event.preventDefault();
      budgetInput.value = thresholdLink.dataset.applyBudget || '5000000';
      refreshSuggestions({ focusResults: true });
      return;
    }

    const resetModLink = event.target.closest('[data-reset-modified]');
    if (resetModLink && modifiedBox) {
      event.preventDefault();
      modifiedBox.checked = false;
      refreshSuggestions({ focusResults: true });
    }
  });

  resultsEl.addEventListener('submit', event => {
    const confirmForm = event.target.closest('.upgrade-confirm-form');
    if (!confirmForm) return;
    if (lockReasonFor(confirmForm) !== '') {
      event.preventDefault();
      syncBudgetUi();
      syncActionGuards();
      return;
    }
    const btn = confirmForm.querySelector('.upgrade-confirm-btn');
    if (btn) {
      if (btn.disabled || btn.dataset.submitting === '1') {
        event.preventDefault();
        return;
      }
      btn.dataset.submitting = '1';
      btn.disabled = true;
      btn.textContent = 'Đang kiểm tra & thêm vào giỏ...';
    }
  });

  window.addEventListener('pageshow', event => {
    committedKey = readCommittedKeyFromDom(formQueryState().key);
    resultsEl.querySelectorAll('.upgrade-confirm-btn').forEach(btn => {
      delete btn.dataset.submitting;
      btn.textContent = 'Thêm linh kiện mới vào giỏ';
    });
    if (event.persisted) {
      refreshSuggestions({ focusResults: false });
      return;
    }
    syncBudgetUi();
    syncActionGuards();
  });

  syncBudgetUi();
  syncActionGuards();
})();
