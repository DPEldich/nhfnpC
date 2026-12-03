(() => {
  for (const form of document.querySelectorAll('.directory-form')) {
    const modal = form.closest('.modal');
    const fields = form.elements;
    const error = form.querySelector('[role=alert]');

    modal.addEventListener('show.bs.modal', event => {
      form.reset();
      error.hidden = true;
      error.textContent = '';
      const button = event.relatedTarget;
      const action = button?.dataset.operation || '';
      const user = JSON.parse(button?.closest('[data-account]')?.dataset.account || '{}');

      if (modal.id === 'supplier-modal') {
        fields.user_id.dispatchEvent(new Event('change'));
        return;
      }

      const scope = fields.scope?.value || 'accounts';
      const isStaffScope = scope === 'staff';

      fields.action.value = action;
      fields.id.value = user.id || '';
      fields.revision.value = user.revision || 0;

      if (modal.id === 'user-modal') {
        const editing = action === 'edit';
        modal.querySelector('h2').textContent = isStaffScope
          ? (editing ? 'Sửa nhân viên' : 'Thêm nhân viên')
          : (editing ? 'Sửa tài khoản' : 'Thêm người dùng');

        for (const key of ['full_name', 'email', 'phone']) {
          if (editing) fields[key].value = user[key] ?? '';
        }
        if (isStaffScope) {
          fields.role_id.value = button?.dataset.nvRoleId || fields.role_id.defaultValue || user.role_id || '';
        } else if (editing) {
          fields.role_id.value = user.role_id ?? '';
        }

        fields.password.required = !editing;
        modal.querySelector('[data-password-label]').textContent = editing
          ? 'Mật khẩu mới (để trống để giữ mật khẩu)'
          : 'Mật khẩu';
      } else {
        const actionTitles = {
          block: 'Khóa tài khoản',
          unblock: 'Mở khóa tài khoản',
          delete: 'Xóa mềm tài khoản',
        };
        modal.querySelector('h2').textContent = actionTitles[action] || (button?.textContent + ' tài khoản');
        modal.querySelector('[data-account-name]').textContent = `${user.full_name || ''} · ${user.email || ''}`;
        const metaEl = modal.querySelector('[data-account-meta]');
        if (metaEl) {
          const metaParts = [];
          if (user.role_code) metaParts.push('Vai trò ' + user.role_code);
          metaParts.push(user.phone ? 'SĐT ' + user.phone : 'Chưa có SĐT');
          metaEl.textContent = metaParts.join(' · ');
        }
        modal.querySelector('[data-action-detail]').textContent = {
          block: 'Tài khoản sẽ bị khóa ngay. Phiên đăng nhập hiện tại sẽ bị vô hiệu hóa ở lần truy cập kế tiếp. Bắt buộc nhập lý do khóa.',
          unblock: 'Tài khoản sẽ được mở khóa và có thể đăng nhập trở lại theo phân quyền hiện có.',
          delete: 'Tài khoản sẽ bị xóa mềm khỏi danh sách đang hoạt động và phiên đăng nhập hiện tại sẽ bị vô hiệu hóa ở lần truy cập kế tiếp. Lịch sử đơn hàng, thu chi, bảo hành và bài viết vẫn được lưu giữ.',
        }[action] || '';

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
      if (fields.action?.value === 'block') {
        const reason = (fields.blocked_reason?.value || '').trim();
        if (!reason) {
          error.hidden = false;
          error.textContent = 'Nhập lý do khóa từ 1 đến 255 ký tự.';
          fields.blocked_reason?.focus();
          return;
        }
        fields.blocked_reason.value = reason;
      }

      const submit = event.submitter;
      if (submit?.disabled) return;
      if (submit) submit.disabled = true;
      error.hidden = true;
      try {
        await apiFetch(form.getAttribute('action'), { method: 'POST', body: new FormData(form) });
        location.reload();
      } catch (failure) {
        error.hidden = false;
        error.textContent = failure.message;
        error.scrollIntoView({ block: 'nearest' });
        error.focus();
      } finally {
        if (submit) submit.disabled = false;
      }
    });
  }
})();
