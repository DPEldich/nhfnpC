const modal = document.querySelector('#remove-product');
if (modal) {
  modal.addEventListener('show.bs.modal', event => {
    const button = event.relatedTarget;
    if (!button) return;
    const { id = '', name = '', intent = '', revision = '', history = '' } = button.dataset;
    if (intent !== 'hide' && intent !== 'soft_delete' && intent !== 'delete') {
      event.preventDefault();
      return;
    }
    const form = modal.querySelector('form');
    form.elements.id.value = id;
    form.elements.intent.value = intent;
    form.elements.revision.value = revision;
    const title = modal.querySelector('#remove-title');
    const consequence = modal.querySelector('[data-consequence]');
    const confirm = modal.querySelector('[data-confirm]');
    modal.querySelector('[data-product-name]').textContent = name;
    if (intent === 'hide') {
      title.textContent = 'Ẩn sản phẩm?';
      consequence.textContent = 'Sản phẩm đã có trong đơn (bao gồm đơn đang xử lý hoặc đã hủy). Sản phẩm sẽ được ẩn khỏi cửa hàng để bảo toàn lịch sử đơn hàng.';
      confirm.textContent = 'Xác nhận Ẩn sản phẩm';
      confirm.classList.toggle('delete-product', false);
    } else if (intent === 'soft_delete') {
      title.textContent = 'Xóa mềm sản phẩm?';
      consequence.textContent = (history ? history + ' ' : '') + 'Sản phẩm chưa phát sinh đơn hàng nhưng có dữ liệu lịch sử cần bảo toàn. Thao tác này sẽ đánh dấu xóa mềm (deleted_at), ẩn sản phẩm và SKU khỏi cửa hàng, gỡ khỏi giỏ hàng nhưng giữ nguyên SKU, tồn kho, phiếu kho và serial.';
      confirm.textContent = 'Xác nhận Xóa mềm';
      confirm.classList.toggle('delete-product', true);
    } else {
      title.textContent = 'Xóa vĩnh viễn sản phẩm?';
      consequence.textContent = 'Sản phẩm chưa có đơn hàng hay liên kết kho, serial, Flash Sale, cấu hình PC. Thao tác này sẽ xóa vĩnh viễn sản phẩm và biến thể (kèm thông số, ảnh), đồng thời bỏ SKU khỏi giỏ hàng/cấu hình đã lưu và không thể hoàn tác.';
      confirm.textContent = 'Xác nhận Xóa vĩnh viễn';
      confirm.classList.toggle('delete-product', true);
    }
  });
}
