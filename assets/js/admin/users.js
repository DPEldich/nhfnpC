(() => {
  for (const form of document.querySelectorAll('.directory-form')) {
    const modal = form.closest('.modal');
    const fields = form.elements;
    const error = form.querySelector('[role=alert]');
    modal.addEventListener('show.bs.modal', event => {
      form.reset();
      error.hidden = true;
      const button = event.relatedTarget;
      const action = button.dataset.operation;
      const user = JSON.parse(button.closest('[data-account]')?.dataset.account || '{}');
      if (modal.id === 'supplier-modal') { fields.user_id.dispatchEvent(new Event('change')); return; }
      fields.action.value = action;
      fields.id.value = user.id || '';
      fields.revision.value = user.revision || 0;
      if (modal.id === 'user-modal') {
        const editing = action === 'edit';
        modal.querySelector('h2').textContent = editing ? 'Sửa tài khoản' : 'Thêm người dùng';
        for (const key of ['full_name', 'email', 'phone', 'role_id']) if (editing) fields[key].value = user[key] ?? '';
        fields.password.required = !editing;
        modal.querySelector('[data-password-label]').textContent = editing ? 'Mật khẩu mới (để trống để giữ mật khẩu)' : 'Mật khẩu';
      } else {
        modal.querySelector('h2').textContent = button.textContent + ' tài khoản';
        modal.querySelector('[data-account-name]').textContent = user.full_name + ' · ' + user.email;
        modal.querySelector('[data-action-detail]').textContent = {
          block: 'Tài khoản sẽ mất quyền truy cập.', unblock: 'Cho phép tài khoản đăng nhập trở lại.',
          delete: 'Tài khoản sẽ bị gỡ khỏi danh sách hiện có. Lịch sử hóa đơn vẫn được lưu.'
        }[action];
        modal.querySelector('[data-reason]').hidden = action !== 'block';
        fields.blocked_reason.required = action === 'block';
        modal.querySelector('.btn-apple')?.classList.toggle('btn-danger-apple', ['block', 'delete'].includes(action));
      }
    });
    fields.user_id?.addEventListener('change', () => {
      const create = fields.user_id.value === 'new';
      modal.querySelector('[data-new-login]').hidden = !create;
      fields.login_email.disabled = fields.password.disabled = !create;
    });
    form.addEventListener('submit', async event => {
      event.preventDefault();
      const submit = event.submitter;
      if (submit.disabled) return;
      submit.disabled = true;
      error.hidden = true;
      try {
        await apiFetch(form.getAttribute('action'), {method: 'POST', body: new FormData(form)});
        location.reload();
      } catch (failure) {
        error.hidden = false;
        error.textContent = failure.message;
        error.scrollIntoView({block: 'nearest'});
      } finally {
        submit.disabled = false;
      }
    });
  }
})();
