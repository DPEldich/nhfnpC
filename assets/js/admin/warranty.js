const lookup=document.querySelector('#lookup');
lookup.addEventListener('change',()=>{
  for(const label of document.querySelectorAll('[data-mode]')){
    const field=label.querySelector('input,select');
    label.hidden=field.disabled=label.dataset.mode!==lookup.value;
    field.required=!field.disabled;
  }
});
