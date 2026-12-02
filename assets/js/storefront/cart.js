(() => {
  const root = document.getElementById('cart-contents');
  const message = document.getElementById('cart-message');
  root.addEventListener('submit', async event => {
    event.preventDefault();
    if (root.inert) return;
    const form = event.target;
    const button = event.submitter;
    const data = new FormData(form);
    if (button?.name) data.set(button.name, button.value);
    const sku = data.get('sku');
    root.inert = true;
    root.setAttribute('aria-busy', 'true');
    message.textContent = '';
    let focus = button;
    try {
      const response = await apiFetch(form.getAttribute('action'), { method: 'POST', body: data });
      root.innerHTML = response.data.html;
      const bag = document.querySelector('.bag-btn');
      bag.querySelector('span').textContent = response.data.count;
      bag.setAttribute('aria-label', 'Giỏ hàng, ' + response.data.count + ' sản phẩm');
      const row = [...root.querySelectorAll('form')].find(f => f.elements.sku?.value === sku);
      focus = row?.querySelector('[value="' + button?.value + '"]') || root.querySelector('#coupon, a');
    } catch (e) { message.textContent = e.message; }
    finally { root.inert = false; root.removeAttribute('aria-busy'); focus?.focus({preventScroll:true}); }
  });
})();
