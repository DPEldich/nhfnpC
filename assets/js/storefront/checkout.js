(() => {
  const form = document.querySelector('#checkout-form');
  const fields = document.querySelector('#new-address');
  const preview = document.querySelector('#employee-preview');
  const submit = document.querySelector('#place-order');
  const summary = document.querySelector('#checkout-summary');
  const mobile = matchMedia('(max-width: 767px)');
  function sync() {
    const fresh = form.elements.address_id.value === 'new';
    fields.hidden = !fresh;
    fields.querySelectorAll('input').forEach(i => { i.disabled = !fresh; i.required = fresh && i.type !== 'checkbox'; });
    document.querySelector('#online-note').hidden = form.elements.payment_method.value === 'cod';
    const testing = Boolean(preview?.checked);
    document.querySelectorAll('[data-quote]').forEach(node => {
      node.hidden = (node.dataset.quote === 'employee') !== testing;
    });
    if (preview) document.querySelector('#preview-help').hidden = !testing;
    submit.disabled = testing;
  }
  form.addEventListener('change', sync);
  preview?.addEventListener('change', sync);
  form.addEventListener('submit', event => {
    if (preview?.checked) { event.preventDefault(); return; }
    submit.disabled = true;
  });
  window.addEventListener('pageshow', sync);
  function layout() { summary.open = !mobile.matches; }
  mobile.addEventListener('change', layout);
  layout();
  sync();
})();
