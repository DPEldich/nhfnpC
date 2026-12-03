(() => {
  const photo = document.querySelector('#gallery-photo');
  const options = [...document.querySelectorAll('[data-sku]')];
  const thumbnails = [...document.querySelectorAll('[data-photo]')];
  const qtyInput = document.querySelector('#bag-qty');
  const qtySteps = [...document.querySelectorAll('.qty-step')];
  function clampQty() {
    if (!qtyInput) return;
    const max = Math.max(1, Number(qtyInput.max) || 1);
    const val = Math.min(max, Math.max(1, parseInt(qtyInput.value, 10) || 1));
    qtyInput.value = String(val);
  }
  function showPhoto(src, alt) {
    if (/\.(jpe?g)(\?|$)/i.test(src)) photo.dataset.opaque = '1';
    else delete photo.dataset.opaque;
    photo.src = src;
    photo.alt = alt;
    thumbnails.forEach(button => button.setAttribute('aria-pressed', String(button.dataset.photo === src)));
  }
  const addBtn = document.querySelector('#bag-add');
  const scroller = document.querySelector('.sku-options.is-scrollable');
  function choose(option) {
    const out = Number(option.dataset.available) < 1;
    for (const link of options) link.setAttribute('aria-current', String(link === option));
    for (const panel of document.querySelectorAll('[data-panel]')) panel.hidden = panel.dataset.panel !== option.dataset.sku;
    document.querySelector('#bag-sku').value = option.dataset.sku;
    if (addBtn) {
      addBtn.disabled = out;
      addBtn.textContent = option.dataset.showroom === '1'
        ? 'Chỉ trưng bày tại showroom'
        : (out ? 'Tạm hết hàng' : 'Thêm vào giỏ hàng');
    }
    if (qtyInput) {
      qtyInput.disabled = out;
      qtyInput.max = String(Math.max(1, Number(option.dataset.max) || 1));
      qtyInput.value = '1';
    }
    qtySteps.forEach(b => { b.disabled = out; });
    showPhoto(option.dataset.image, option.dataset.alt);
    const url = new URL(option.href);
    url.hash = location.hash;
    history.replaceState(null, '', url);
    for (const link of document.querySelectorAll('[data-section]')) {
      url.hash = link.dataset.section;
      link.href = url;
    }
    for (const form of document.querySelectorAll('.detail-section form')) {
      url.hash = form.closest('section').id;
      form.action = url;
    }
  }
  const activeOption = scroller?.querySelector('.sku-option[aria-current="true"]');
  if (scroller && activeOption) {
    scroller.scrollTop = Math.max(0, activeOption.offsetTop - scroller.offsetTop - (scroller.clientHeight - activeOption.clientHeight) / 2);
  }
  qtySteps.forEach(btn => btn.addEventListener('click', () => {
    if (!qtyInput || qtyInput.disabled) return;
    qtyInput.value = String((parseInt(qtyInput.value, 10) || 1) + Number(btn.dataset.step));
    clampQty();
  }));
  qtyInput?.addEventListener('change', clampQty);
  options.forEach(link => link.addEventListener('click', event => {
    if (event.button || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    choose(link);
  }));
  thumbnails.forEach((button, index) => button.addEventListener('click', () => {
    const owner = options.find(link => link.dataset.id === button.dataset.owner);
    if (owner) choose(owner);
    const selected = options.find(link => link.getAttribute('aria-current') === 'true');
    showPhoto(button.dataset.photo, selected.dataset.alt + ', ảnh ' + (index + 1));
  }));
})();
