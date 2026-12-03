for(const form of document.querySelectorAll('.retail-modal form')){
  const f=form.elements;
  f.start.onchange=()=>{f.end.min=f.start.value;};
  if(!f.code)continue;
  f.kind.onchange=()=>{f.code.disabled=f.kind.value==='employee';f.code.closest('label').hidden=f.code.disabled;};
  const bounds=()=>{f.value.max=f.discount_type.value==='percent'?'100':'999999999';};
  f.discount_type.onchange=bounds;bounds();
}
