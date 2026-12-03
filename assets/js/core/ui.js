const vndFormatter = new Intl.NumberFormat('vi-VN', { maximumFractionDigits: 0 });
function formatVnd(amount) {
  const num = Number(amount) || 0;
  return (num < 0 ? '−' : '') + vndFormatter.format(Math.abs(num)) + ' ₫';
}
function escapeHtml(value) {
  const entities = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' };
  return String(value).replace(/[&<>"']/g, char => entities[char]);
}
function showToast(message) {
  const toast = document.getElementById('flash-toast');
  toast.querySelector('.toast-body').textContent = message;
  bootstrap.Toast.getOrCreateInstance(toast).show();
}

(() => {
  const modal = document.getElementById('preview');
  let opener;
  document.addEventListener('click', event => {
    const button = event.target.closest('[data-preview]');
    if (!button) return;
    const template = document.getElementById(button.dataset.preview);
    if (!template) return;
    opener = button.closest('.search-result') ? document.querySelector('[data-curtain="search-curtain"]') : button;
    modal.querySelector('h2').textContent = template.dataset.title;
    modal.querySelector('.modal-body').replaceChildren(template.content.cloneNode(true));
    bootstrap.Modal.getOrCreateInstance(modal).show();
  });
  modal.addEventListener('hidden.bs.modal', () => opener?.focus());

})();
