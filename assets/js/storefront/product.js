(() => {
  const photo = document.querySelector('#gallery-photo');
  const options = [...document.querySelectorAll('[data-sku]')];
  const thumbnails = [...document.querySelectorAll('[data-photo]')];
  function showPhoto(src, alt) {
    photo.src = src;
    photo.alt = alt;
    thumbnails.forEach(button => button.setAttribute('aria-pressed', String(button.dataset.photo === src)));
  }
  function choose(option) {
    for (const link of options) link.setAttribute('aria-current', String(link === option));
    for (const panel of document.querySelectorAll('[data-panel]')) panel.hidden = panel.dataset.panel !== option.dataset.sku;
    document.querySelector('#bag-sku').value = option.dataset.sku;
    document.querySelector('#bag-add').disabled = Number(option.dataset.available) < 1;
    showPhoto(option.dataset.image, option.dataset.alt);
    const url = new URL(option.href);
    url.hash = location.hash;
    history.replaceState(null, '', url);
    for (const link of document.querySelectorAll('[data-section]')) {
      url.hash = link.dataset.section;
      link.href = url;
    }
    for (const form of document.querySelectorAll('.detail-section form')) {
      url.hash = form.closest('section').id;
      form.action = url;
    }
  }
  options.forEach(link => link.addEventListener('click', event => {
    if (event.button || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    choose(link);
  }));
  thumbnails.forEach((button, index) => button.addEventListener('click', () => {
    const owner = options.find(link => link.dataset.id === button.dataset.owner);
    if (owner) choose(owner);
    const selected = options.find(link => link.getAttribute('aria-current') === 'true');
    showPhoto(button.dataset.photo, selected.dataset.alt + ', ảnh ' + (index + 1));
  }));
})();
