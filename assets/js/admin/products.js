const modal = document.querySelector('#remove-product');
if (modal) {
  modal.addEventListener('show.bs.modal', event => {
    const button = event.relatedTarget;
    if (!button) return;
    const { id = '', name = '', intent = '', revision = '' } = button.dataset;
    if (intent !== 'hide' && intent !== 'delete') {
      event.preventDefault();
      return;
    }
    const hide = intent === 'hide';
    const form = modal.querySelector('form');
    form.elements.id.value = id;
    form.elements.intent.value = intent;
    form.elements.revision.value = revision;
    modal.querySelector('#remove-title').textContent = hide ? 'Ẩn sản phẩm?' : 'Xóa vĩnh viễn sản phẩm?';
    modal.querySelector('[data-product-name]').textContent = name;
    modal.querySelector('[data-consequence]').textContent = hide
      ? 'Sản phẩm đã có trong đơn hàng. Sản phẩm sẽ được ẩn khỏi cửa hàng để bảo toàn lịch sử mua hàng.'
      : 'Sản phẩm chưa có đơn hàng hay liên kết kho, serial, Flash Sale, cấu hình PC. Thao tác này sẽ xóa sản phẩm và biến thể (kèm thông số, ảnh), đồng thời bỏ SKU khỏi giỏ hàng/cấu hình đã lưu và không thể hoàn tác.';
    const confirm = modal.querySelector('[data-confirm]');
    confirm.textContent = hide ? 'Xác nhận Ẩn sản phẩm' : 'Xác nhận Xóa vĩnh viễn';
    confirm.classList.toggle('delete-product', !hide);
  });
}
