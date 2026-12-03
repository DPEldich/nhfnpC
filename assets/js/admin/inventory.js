for (const form of document.querySelectorAll('[data-multiple]')) {
  let next = 0;
  const container = form.querySelector('[data-lines]');
  function add() {
    const row = form.querySelector('template').content.firstElementChild.cloneNode(true);
    for (const input of row.querySelectorAll('[data-field]')) input.name = 'lines['+next+']['+input.dataset.field+']';
    next++;
    const variant=row.querySelector('select'), serials=row.querySelector('textarea');
    if (serials) variant.onchange=()=>{
      const tracked=variant.selectedOptions[0]?.dataset.serial==='1';
      serials.disabled=!tracked;serials.required=tracked;
      if(!tracked)serials.value='';
    };
    row.querySelector('[data-remove]').onclick=()=>{row.remove();if(!container.children.length)add();};
    container.append(row);
  }
  form.querySelector('[data-add-line]').onclick=add; add();
}
const traceForm = document.querySelector('.trace-lookup-form');
if (traceForm) {
  traceForm.addEventListener('submit', () => {
    const input = traceForm.querySelector('input[name="serial"]');
    if (input) input.value = input.value.trim();
  });
}
