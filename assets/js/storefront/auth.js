(() => {
  const form = document.querySelector('#auth-form');
  const field = key => form.elements.namedItem(key);
  const alert = document.querySelector('#auth-alert');
  const submit = form.querySelector('[type=submit]');
  const tabs = [...document.querySelectorAll('[data-mode]')];
  const inputs = [...form.querySelectorAll('.form-control')];
  function error(input, message) {
    input.setAttribute('aria-invalid', String(Boolean(message)));
    document.getElementById('error-' + input.name).textContent = message;
    return !message;
  }
  function validate(input) {
    const value = input.value;
    let message = '';
    if (!value.trim()) message = 'Vui lòng điền trường này.';
    else if (input.name === 'email' && input.validity.typeMismatch) message = 'Nhập địa chỉ email hợp lệ.';
    else if (input.name === 'full_name' && value.trim().length < 2) message = 'Họ tên cần ít nhất 2 ký tự.';
    else if (input.name === 'phone' && !/^0[0-9]{9}$/.test(value)) message = 'Nhập 10 chữ số, bắt đầu bằng 0.';
    else if (field('action').value === 'register' && input.name === 'password' &&
      ([...value].length < 6 || new TextEncoder().encode(value).length > 72)) message = 'Mật khẩu cần ít nhất 6 ký tự, tối đa 72 byte.';
    else if (input.name === 'confirm_password' && value !== field('password').value) message = 'Hai mật khẩu chưa khớp.';
    return error(input, message);
  }
  tabs.forEach(tab => tab.addEventListener('click', () => {
    const register = tab.dataset.mode === 'register';
    tabs.forEach(t => t.setAttribute('aria-pressed', String(t === tab)));
    form.querySelectorAll('[data-signup]').forEach(row => {
      row.hidden = !register;
      row.querySelector('input').disabled = !register;
    });
    field('action').value = tab.dataset.mode;
    field('password').autocomplete = register ? 'new-password' : 'current-password';
    submit.textContent = register ? 'Tạo tài khoản' : 'Đăng nhập';
    inputs.forEach(i => error(i, ''));
    alert.textContent = '';
  }));
  inputs.forEach(input => input.addEventListener('input', () => {
    validate(input);
    if (input.name === 'password' && !field('confirm_password').disabled && field('confirm_password').value) validate(field('confirm_password'));
  }));
  form.querySelectorAll('.reveal').forEach(button => button.addEventListener('click', () => {
    const input = document.getElementById(button.getAttribute('aria-controls'));
    const show = input.type === 'password';
    input.type = show ? 'text' : 'password';
    button.textContent = show ? 'Ẩn' : 'Hiện';
    button.setAttribute('aria-pressed', String(show));
    button.setAttribute('aria-label', button.textContent + ' ' + input.labels[0].textContent.toLowerCase());
  }));
  form.addEventListener('submit', async event => {
    event.preventDefault();
    const invalid = inputs.filter(i => !i.disabled && !validate(i));
    if (invalid.length) { invalid[0].focus(); return; }
    submit.disabled = true;
    tabs.forEach(t => t.disabled = true);
    alert.textContent = '';
    try {
      const { data } = await apiFetch(form.getAttribute('action'), { method: 'POST', body: new FormData(form) });
      location.assign(data.redirect);
    } catch (e) {
      alert.textContent = e.message;
      for (const [key, message] of Object.entries(e.errors || {})) if (field(key)) error(field(key), message);
    } finally {
      submit.disabled = false;
      tabs.forEach(t => t.disabled = false);
    }
  });
})();
