const accountMenu = document.querySelector('.account-menu');
const currentSection = accountMenu.querySelector('[aria-current="page"]');
if (currentSection && accountMenu.scrollWidth > accountMenu.clientWidth) {
  accountMenu.scrollLeft += currentSection.getBoundingClientRect().left - accountMenu.getBoundingClientRect().left
    - (accountMenu.clientWidth - currentSection.offsetWidth) / 2;
}

document.querySelectorAll('[data-cancel-order]').forEach(form => {
  form.addEventListener('submit', event => {
    if (!window.confirm('Hủy đơn ' + form.elements.code.value + '?')) event.preventDefault();
  });
});
