const modal = document.querySelector('#remove-product');
modal.addEventListener('show.bs.modal', event => {
  const {id, name, hasSold, revision} = event.relatedTarget.dataset;
  const sold = hasSold === '1';
  const form = modal.querySelector('form');
  form.elements.id.value = id;
  form.elements.intent.value = sold ? 'hide' : 'delete';
  form.elements.revision.value = revision;
  modal.querySelector('#remove-title').textContent = sold ? 'Ẩn sản phẩm?' : 'Xóa vĩnh viễn sản phẩm?';
  modal.querySelector('[data-product-name]').textContent = name;
  modal.querySelector('[data-consequence]').textContent = sold
    ? 'Sản phẩm đã có trong hóa đơn. Sản phẩm sẽ được ẩn khỏi cửa hàng để bảo toàn lịch sử mua hàng.'
    : 'Sản phẩm chưa có trong hóa đơn. Bạn có muốn xóa sản phẩm cùng các biến thể và thông số? Thao tác này không thể hoàn tác.';
  const confirm = modal.querySelector('[data-confirm]');
  confirm.textContent = sold ? 'Xác nhận Ẩn sản phẩm' : 'Xác nhận Xóa vĩnh viễn';
  confirm.classList.toggle('delete-product', !sold);
});
