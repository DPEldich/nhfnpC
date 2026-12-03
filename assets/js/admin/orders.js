(() => {
  const form = document.querySelector('.order-filters');
  const {province, district, from, to} = form.elements;
  const locations = JSON.parse(province.dataset.locations);
  province.addEventListener('change', () => {
    district.replaceChildren(new Option('Tất cả quận huyện', ''));
    for (const name of Object.values(locations[province.value] || {})) district.add(new Option(name, name));
    district.disabled = !province.value;
  });
  function limitDates() { to.min = from.value; from.max = to.value; }
  from.addEventListener('input', limitDates);
  to.addEventListener('input', limitDates);
  limitDates();

  const effects = {
    confirm: 'Giữ tồn kho và serial cho các sản phẩm trong đơn.', ship: 'Lập phiếu xuất và chuyển các serial đã giữ sang đã bán.',
    complete: 'Xác nhận khách đã nhận hàng.', pay: 'Chỉ xác nhận khi cửa hàng đã nhận được tiền.',
    cancel: 'Hủy đơn và giải phóng hàng nếu đã giữ.', return: 'Xác nhận đã nhận lại toàn bộ hàng. Serial trả về được cách ly để kiểm tra.',
    refund: 'Chỉ xác nhận sau khi đã hoàn đủ tiền cho khách.'
  };
  document.querySelector('#confirm-order')?.addEventListener('show.bs.modal', event => {
    const button = event.relatedTarget;
    const action = button.dataset.operation;
    document.querySelector('#order-actions').elements.action.value = action;
    document.querySelector('#confirm-title').textContent = button.textContent;
    document.querySelector('#order-effect').textContent = effects[action];
    document.querySelector('#return-inspection').hidden = action !== 'return';
    document.querySelector('#return-inspection input').checked = false;
    const confirmBtn = document.querySelector('[data-confirm-order-btn]');
    confirmBtn?.classList.toggle('btn-danger-apple', ['cancel', 'return', 'refund'].includes(action));
  });
})();
