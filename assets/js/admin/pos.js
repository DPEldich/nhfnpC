(() => {
  const root = document.querySelector('#pos'), form = document.querySelector('#sale');
  const catalog = JSON.parse(root.dataset.catalog), serials = JSON.parse(root.dataset.serials);
  const basket = [], box = document.querySelector('#basket'), scan = document.querySelector('#scan');
  const modal = new bootstrap.Modal('#preview');
  const previewBtn = document.querySelector('#preview-btn') || form.querySelector('button.btn-apple');
  const money = n => {
    const num = Number(n) || 0;
    return (num < 0 ? '−' : '') + new Intl.NumberFormat('vi-VN').format(Math.abs(num)) + ' ₫';
  };
  let total = 0, token, version = 0, submittingPreview = false;
  function syncSubmit() {
    if (previewBtn) previewBtn.disabled = submittingPreview || basket.length === 0;
  }
  function error(message) {
    const el = document.querySelector('#pos-error');
    el.textContent = message; el.hidden = !message;
  }
  function call(action) {
    const data = new FormData(form);
    data.set('action', action); data.set('basket', JSON.stringify(basket)); data.set('token',token || '');
    return apiFetch(location.pathname,{method:'POST',body:data}).then(r=>r.data);
  }
  function change() {
    const cash = form.elements.method.value === 'cash';
    form.elements.cash.disabled = !cash;
    document.querySelector('#cash-label').hidden = !cash;
    const balance = Number(form.elements.cash.value) - total;
    document.querySelector('#change').textContent = cash && form.elements.cash.value ? (balance < 0 ? 'Còn thiếu ' : 'Tiền thừa ') + money(Math.abs(balance)) : '';
  }
  async function estimate() {
    const current = ++version;
    try {
      const q = basket.length ? await call('estimate') : {total:0,discount:0};
      if (current !== version) return;
      total=q.total; document.querySelector('#total').textContent='Tổng cộng '+money(total);
      document.querySelector('#discount').textContent=q.discount ? 'Ưu đãi −'+money(q.discount) : '';
      error(''); change();
    } catch(e) { if(current===version){document.querySelector('#total').textContent='';document.querySelector('#discount').textContent='';document.querySelector('#change').textContent='';error(e.message);} }
  }
  function render() {
    box.replaceChildren();
    basket.forEach((line,index)=>{
      const v=catalog[line.id], row=document.createElement('div'); row.className='retail-row';
      const title=document.createElement('strong'); title.textContent=v.sku; row.append(title);
      const parts=v.parts.length ? v.parts.map(p=>[p.component_variant_id,p.quantity]) : [[v.id,1]];
      for(const [id,qty] of parts){
        const part=catalog[id];
        if(!part) continue;
        if(!part.serial){ const p=document.createElement('p');p.textContent=part.sku+' · FIFO theo lô';row.append(p);continue; }
        for(let i=0;i<qty;i++){
          const label=document.createElement('label'), select=document.createElement('select');
          label.textContent='Serial · '+part.sku; select.className='form-select'; select.add(new Option('Chọn chiếc giao thật',''));
          for(const s of serials.filter(s=>s.variant_id===id)) select.add(new Option(s.serial_code,s.id));
          line.serials[id] ||= []; select.value=line.serials[id][i] || '';
          select.onchange=()=>{line.serials[id][i]=select.value;}; label.append(select);row.append(label);
        }
      }
      const remove=document.createElement('button'); remove.type='button';remove.className='subtle-button danger-outline-btn'; remove.textContent='Bỏ món';
      remove.onclick=()=>{basket.splice(index,1);render();};row.append(remove);box.append(row);
    });
    if(!basket.length) box.textContent='Giỏ hàng đang trống.';
    syncSubmit();
    estimate();
  }
  function add(v,s){
    basket.push({id:v.id,sku:v.sku,serials:s ? {[v.id]:[s.id]} : {}});render();
  }
  root.querySelectorAll('[data-add]').forEach(b=>b.onclick=()=>add(catalog[b.dataset.add]));
  scan.onkeydown=e=>{
    if(e.key!=='Enter')return;
    e.preventDefault();const key=scan.value.trim().toUpperCase(), s=serials.find(s=>s.serial_code.toUpperCase()===key);
    const v=s ? catalog[s.variant_id] : Object.values(catalog).find(v=>v.sku.toUpperCase()===key);
    if(!v){error('Không tìm thấy SKU hoặc serial còn trong kho.');return;} add(v,s);scan.value='';
  };
  form.elements.buyer.onchange=()=>{
    const employee = form.elements.buyer.selectedOptions[0].text.includes(' · NV · ');
    form.elements.coupon.disabled=employee; if(employee)form.elements.coupon.value='';
    estimate();
  }; form.elements.coupon.onchange=estimate; form.elements.method.onchange=change; form.elements.cash.oninput=change;
  form.onsubmit=async e=>{
    e.preventDefault();
    if(submittingPreview || !basket.length) return;
    if([...box.querySelectorAll('select')].some(s=>!s.value)){error('Chọn serial giao thật cho từng món.');return;}
    submittingPreview=true;
    syncSubmit();
    try {
      const q=await call('preview');token=q.token;
      const summary=document.querySelector('#summary');
      summary.replaceChildren();
      for(const t of [form.elements.buyer.selectedOptions[0].text,form.elements.method.selectedOptions[0].text,...q.items.map(i=>i.sku_snapshot+' × '+i.quantity+' · '+money(i.line_total)),
          'Giảm giá '+money(q.discount),'Tổng thu '+money(q.total),'Tiền thừa '+money(q.change)]){
        const p=document.createElement('p');p.textContent=t;summary.append(p);
      }
      modal.show();
    } catch(e){error(e.message);}
    finally { submittingPreview=false; syncSubmit(); }
  };
  document.querySelector('#pay').onclick=async e=>{
    const b=e.currentTarget;
    if(b.disabled) return;
    b.disabled=true;
    try { location.assign((await call('pay')).url); } catch(e){modal.hide();error(e.message);b.disabled=false;}
  };
  render();
})();
