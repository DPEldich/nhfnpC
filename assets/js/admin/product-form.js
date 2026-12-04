(() => {
  const form = document.querySelector('#product-editor');
  const {
    product,
    attributes,
    byCategory,
    requiredByCategory = {},
    allowedTypes = {},
    typeLabels = {component: 'Linh kiện', prebuilt_pc: 'PC ráp sẵn', gear: 'Gaming gear', accessory: 'Phụ kiện'},
    parts,
    base
  } = JSON.parse(form.dataset.editor);
  const fields = form.elements;
  const variants = new Map();
  const specs = {common: {}};
  const existingAttrIds = new Set();
  const photos = new Map();
  let nextVariant = 0;
  let nextPhoto = 0;
  let thumbnail = '';
  let submitting = false;
  let wasPcMode = false;
  const specScope = document.querySelector('#spec-scope');
  const bomScope = document.querySelector('#bom-scope');
  const bomHint = document.querySelector('#bom-hint');
  const typeHint = document.querySelector('#product-type-hint');
  const errorBox = document.querySelector('#editor-error');

  function showError(message) {
    errorBox.textContent = message;
    errorBox.hidden = false;
    errorBox.focus();
  }

  function readSpecs(scope, rows = []) {
    specs[scope] = {};
    for (const row of rows) {
      const attrId = Number(row.attribute_id);
      if (attributes[attrId]) existingAttrIds.add(attrId);
      (specs[scope][attrId] ??= []).push(row.value_text);
    }
  }

  function activeAttrIds() {
    const declared = (byCategory[fields.category_id.value] || []).map(Number);
    const seen = new Set(declared);
    const extras = [];
    for (const id of existingAttrIds) {
      if (!seen.has(id) && attributes[id]) {
        seen.add(id);
        extras.push(id);
      }
    }
    return [...declared, ...extras];
  }

  function renderSpecs() {
    const declared = new Set((byCategory[fields.category_id.value] || []).map(Number));
    const required = new Set((requiredByCategory[fields.category_id.value] || []).map(Number));
    const ids = activeAttrIds();
    const panel = document.querySelector('#spec-fields');
    panel.replaceChildren();
    const empty = document.querySelector('#spec-empty');
    document.querySelector('#spec-table').hidden = !ids.length;
    empty.hidden = !!ids.length;
    if (!ids.length) {
      empty.textContent = fields.category_id.value ? 'Danh mục này chưa có thông số EAV.' : 'Chọn danh mục để nhập thông số.';
      return;
    }
    const scope = specScope.value;
    for (const id of ids) {
      const attr = attributes[id];
      if (!attr) continue;
      const label = document.createElement('label');
      const row = panel.insertRow();
      const labelCell = row.insertCell();
      label.htmlFor = 'spec-' + id;
      const suffix = required.has(id) ? ' *' : (declared.has(id) ? ' (tùy chọn)' : ' (hiện có)');
      label.textContent = attr.name + (attr.unit ? ' (' + attr.unit + ')' : '') + suffix;
      const input = document.createElement(attr.is_multi_value ? 'textarea' : 'input');
      input.id = label.htmlFor;
      input.className = 'form-control';
      if (attr.data_type === 'number') { input.type = 'number'; input.step = '.01'; }
      if (attr.is_multi_value) { input.rows = 2; input.placeholder = 'Mỗi dòng một giá trị'; }
      if (scope !== 'common' && specs.common[id]?.length) input.placeholder = specs.common[id].join(', ');
      input.value = (specs[scope][id] || []).join('\n');
      input.addEventListener('input', () => { specs[scope][id] = input.value.split('\n').map(v => v.trim()).filter(Boolean); });
      labelCell.append(label);
      row.insertCell().append(input);
    }
  }

  function syncScopes() {
    for (const select of [specScope, bomScope]) {
      const previous = select.value;
      select.replaceChildren();
      if (select === specScope) select.add(new Option('Thông số chung', 'common'));
      for (const [key, variant] of variants) select.add(new Option(variant.sku || variant.variant_name || 'SKU mới', key));
      if ([...select.options].some(o => o.value === previous)) select.value = previous;
    }
    document.querySelectorAll('#variants [data-remove]').forEach(button => { button.disabled = variants.size === 1; });
  }

  function normalizeMoney(raw) {
    let s = String(raw ?? '').replace(/[\s₫]/g, '');
    if (!s) return '';
    if (/^\d{1,3}(?:\.\d{3})+$/.test(s)) s = s.replace(/\./g, '');
    else if (/^\d{1,3}(?:,\d{3})+$/.test(s)) s = s.replace(/,/g, '');
    else if (/^\d{1,3}(?:\.\d{3})+,\d{1,2}$/.test(s)) s = s.replace(/\./g, '').replace(',', '.');
    else if (/^\d{1,13},\d{1,2}$/.test(s)) s = s.replace(',', '.');
    if (/^\d{1,13}(?:\.\d{1,2})?$/.test(s)) {
      return s.replace(/\.00$/, '');
    }
    return null;
  }

  function formatGroupedMoney(canonical) {
    if (!canonical) return '';
    const [intPart, decPart] = canonical.split('.');
    const grouped = Number(intPart).toLocaleString('vi-VN');
    return decPart && Number(decPart) > 0 ? grouped + ',' + decPart : grouped;
  }

  function syncMoneyRow(row, input, variant, field, formatInput = false) {
    const raw = input.value;
    const caption = row.querySelector('[data-money-caption="' + field + '"]');
    if (!raw.trim()) {
      variant[field] = '';
      input.setCustomValidity('');
      if (caption) caption.textContent = '';
      return;
    }
    const clean = normalizeMoney(raw);
    if (clean === null) {
      variant[field] = raw.trim();
      input.setCustomValidity('Nhập số tiền hợp lệ.');
      if (caption) caption.textContent = '';
      return;
    }
    input.setCustomValidity('');
    variant[field] = clean;
    if (formatInput) input.value = formatGroupedMoney(clean);
    if (caption) caption.textContent = formatGroupedMoney(clean) + ' ₫';
  }

  function addVariant(initial = {}) {
    const key = initial.id ? 'v' + initial.id : 'n' + ++nextVariant;
    const components = (initial.components || []).map(c => ({component_variant_id: c.component_variant_id, quantity: c.quantity}));
    const variant = {
      sku: '',
      variant_name: 'Mặc định',
      price: '',
      sale_price: '',
      ...initial,
      initialSku: initial.sku || '',
      isExisting: !!initial.id,
      hadBom: components.length > 0,
      components
    };
    variants.set(key, variant);
    readSpecs(key, initial.attributes);
    const row = document.querySelector('#variant-template').content.firstElementChild.cloneNode(true);
    for (const input of row.querySelectorAll('[data-field]')) {
      const field = input.dataset.field;
      const isMoney = field === 'price' || field === 'sale_price';
      input.value = variant[field] ?? '';
      if (isMoney) {
        syncMoneyRow(row, input, variant, field, true);
      } else {
        input.title = input.value;
      }
      input.addEventListener('input', () => {
        if (isMoney) {
          syncMoneyRow(row, input, variant, field, false);
        } else {
          variant[field] = input.value;
          input.title = input.value;
          if (field === 'sku' || field === 'variant_name') {
            syncScopes();
            if (field === 'sku' && fields.product_type.value === 'prebuilt_pc') renderBom();
          }
        }
      });
      if (isMoney) {
        input.addEventListener('blur', () => syncMoneyRow(row, input, variant, field, true));
      }
    }
    const radio = row.querySelector('input[type=radio]');
    radio.value = key;
    document.querySelector('#variants').append(row);
    radio.checked = !!initial.is_default || variants.size === 1;
    row.querySelector('[data-remove]').addEventListener('click', () => {
      variants.delete(key);
      delete specs[key];
      row.remove();
      if (!document.querySelector('#variants input:checked')) document.querySelector('#variants input[type=radio]').checked = true;
      syncScopes();
      renderSpecs();
      renderBom();
    });
    syncScopes();
    return row;
  }

  function syncBomHint(variant) {
    if (!bomHint) return;
    if (!variant || fields.product_type.value !== 'prebuilt_pc') {
      bomHint.hidden = true;
      bomHint.textContent = '';
      return;
    }
    const sameLegacySku = product?.product_type === 'prebuilt_pc' && variant.isExisting && variant.sku === variant.initialSku;
    bomHint.hidden = false;
    if (sameLegacySku && !variant.hadBom && !variant.components.length) {
      bomHint.textContent = `SKU cũ (${variant.sku}) hiện chưa có BOM: có thể giữ nguyên SKU để sửa thông tin/ảnh (chưa mở bán online), hoặc thêm linh kiện BOM.`;
    } else if (variant.isExisting && variant.hadBom) {
      bomHint.textContent = `SKU ${variant.sku || 'này'} đang có ${variant.components.length} dòng BOM (bắt buộc giữ cấu hình linh kiện hợp lệ).`;
    } else {
      bomHint.textContent = 'SKU PC ráp sẵn mới, đổi mã SKU hoặc mới chuyển từ loại khác bắt buộc có ít nhất 1 linh kiện đang bán trong BOM.';
    }
  }

  function renderBom() {
    const body = document.querySelector('#bom-rows');
    body.replaceChildren();
    const variant = variants.get(bomScope.value);
    syncBomHint(variant);
    if (!variant || fields.product_type.value !== 'prebuilt_pc') return;
    for (const item of variant.components) {
      const row = document.querySelector('#part-template').content.firstElementChild.cloneNode(true);
      const select = row.querySelector('select');
      const caption = row.querySelector('[data-part-caption]');
      select.add(new Option('Chọn SKU linh kiện', ''));
      for (const p of Object.values(parts)) select.add(new Option(p.label, p.id));
      select.required = true;
      select.value = item.component_variant_id;
      const syncCaption = () => {
        const text = select.value ? (select.selectedOptions[0]?.textContent || '') : '';
        select.title = text;
        if (caption) caption.textContent = text;
      };
      syncCaption();
      select.addEventListener('change', () => { item.component_variant_id = select.value; syncCaption(); });
      const qty = row.querySelector('input');
      qty.value = item.quantity;
      qty.addEventListener('input', () => { item.quantity = qty.value; });
      row.querySelector('button').addEventListener('click', () => {
        variant.components.splice(variant.components.indexOf(item), 1);
        renderBom();
      });
      body.append(row);
    }
  }

  function toggleBom() {
    const pc = fields.product_type.value === 'prebuilt_pc';
    document.querySelector('#bom-panel').hidden = !pc;
    if (pc && !wasPcMode) {
      fields.has_serial.dataset.previous = String(fields.has_serial.checked);
      fields.has_serial.checked = false;
      fields.warranty_months.dataset.previous = fields.warranty_months.value;
      fields.warranty_months.value = '0';
    } else if (!pc && wasPcMode && fields.warranty_months.dataset.previous !== undefined) {
      fields.warranty_months.value = fields.warranty_months.dataset.previous;
      fields.has_serial.checked = fields.has_serial.dataset.previous === 'true';
    }
    wasPcMode = pc;
    fields.has_serial.disabled = pc;
    fields.warranty_months.readOnly = pc;
    renderBom();
  }

  function syncProductTypes() {
    const cid = fields.category_id.value;
    const allowed = (cid && Array.isArray(allowedTypes[cid]) && allowedTypes[cid].length)
      ? allowedTypes[cid]
      : Object.keys(typeLabels);
    const previous = fields.product_type.value;
    fields.product_type.replaceChildren();
    for (const key of allowed) {
      if (typeLabels[key]) fields.product_type.add(new Option(typeLabels[key], key));
    }
    if (allowed.includes(previous)) {
      fields.product_type.value = previous;
    } else if (allowed.length) {
      fields.product_type.value = allowed[0];
    }
    if (typeHint) {
      typeHint.textContent = cid && allowed.length
        ? 'Danh mục này cho phép: ' + allowed.map(k => typeLabels[k] || k).join(', ')
        : 'Chọn danh mục để lọc loại sản phẩm hợp lệ.';
    }
    if (fields.product_type.value !== previous) {
      toggleBom();
    }
  }

  function resolvePhotoUrl(baseUrl, image) {
    if (image?.resolved_url) return image.resolved_url;
    const raw = String(image?.image_url || '');
    if (!raw) return '';
    if (/^(?:https?:)?\/\/|^data:/i.test(raw)) return raw;
    const normalizedBase = baseUrl.endsWith('/') ? baseUrl : baseUrl + '/';
    return normalizedBase + raw.replace(/^\/+/, '');
  }

  function renderPhotos() {
    const grid = document.querySelector('#photo-grid');
    grid.replaceChildren();
    for (const [key, photo] of photos) {
      const card = document.createElement('div');
      card.className = 'editor-photo';
      const image = new Image();
      image.alt = photo.label;
      if (photo.src) image.src = photo.src;
      const label = document.createElement('label');
      const radio = document.createElement('input');
      radio.type = 'radio'; radio.name = 'thumbnail'; radio.value = key; radio.checked = key === thumbnail;
      radio.addEventListener('change', () => { thumbnail = key; });
      label.append(radio, ' Đại diện');
      const remove = document.createElement('button');
      remove.type = 'button'; remove.className = 'text-action danger-text'; remove.textContent = 'Xóa ảnh';
      remove.addEventListener('click', () => {
        photos.delete(key);
        if (thumbnail === key) thumbnail = photos.keys().next().value || '';
        renderPhotos();
      });
      card.append(image, label, remove);
      grid.append(card);
    }
  }

  readSpecs('common', product?.attributes);
  for (const variant of product?.variants || [{}]) addVariant(variant);
  for (const image of product?.images || []) {
    const key = 'i' + image.id;
    photos.set(key, {src: resolvePhotoUrl(base, image), label: product.name});
    if (image.is_thumbnail || !thumbnail) thumbnail = key;
  }
  syncProductTypes();
  renderSpecs();
  renderPhotos();
  toggleBom();
  specScope.addEventListener('change', renderSpecs);
  bomScope.addEventListener('change', renderBom);
  fields.category_id.addEventListener('change', () => {
    syncProductTypes();
    renderSpecs();
  });
  fields.product_type.addEventListener('change', toggleBom);
  document.querySelector('#add-variant').addEventListener('click', () => addVariant().querySelector('input').focus());
  document.querySelector('#add-part').addEventListener('click', () => {
    variants.get(bomScope.value).components.push({component_variant_id: '', quantity: 1});
    renderBom();
  });

  let generatedSlug = !product;
  fields.slug.addEventListener('input', () => { generatedSlug = !fields.slug.value; });
  fields.name.addEventListener('input', () => {
    if (generatedSlug) fields.slug.value = fields.name.value.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '')
      .replace(/đ/g, 'd').replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');
  });
  document.querySelector('#photos').addEventListener('change', event => {
    for (const file of event.target.files) {
      if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type) || file.size > 5 * 1024 * 1024) {
        showError('Chọn ảnh JPG, PNG hoặc WebP tối đa 5 MB.'); continue;
      }
      const key = 'n' + ++nextPhoto;
      const photo = {file, label: file.name};
      photos.set(key, photo);
      if (!thumbnail) thumbnail = key;
      const reader = new FileReader();
      reader.onload = () => { photo.src = reader.result; renderPhotos(); };
      reader.onerror = () => showError('Không đọc được ảnh ' + file.name);
      reader.readAsDataURL(file);
    }
    event.target.value = '';
    renderPhotos();
  });

  form.addEventListener('submit', async event => {
    event.preventDefault();
    if (submitting) return;
    if (!photos.size) { showError('Thêm ít nhất một ảnh sản phẩm.'); return; }
    const data = new FormData(form);
    const rows = {};
    for (const [key, v] of variants) {
      const price = normalizeMoney(v.price) ?? v.price;
      const sale = v.sale_price === '' || v.sale_price === null ? '' : (normalizeMoney(v.sale_price) ?? v.sale_price);
      rows[key] = {sku: v.sku, variant_name: v.variant_name, price, sale_price: sale, components: v.components};
    }
    const visibleIds = new Set(activeAttrIds());
    const cleanSpecs = {};
    for (const scope of ['common', ...variants.keys()]) {
      cleanSpecs[scope] = {};
      for (const [id, vals] of Object.entries(specs[scope] || {})) {
        if (visibleIds.has(Number(id))) cleanSpecs[scope][id] = vals;
      }
    }
    data.set('editor', JSON.stringify({variants: rows, default: fields.default_variant.value, specs: cleanSpecs, images: [...photos.keys()], thumbnail}));
    for (const [key, photo] of photos) if (photo.file) data.append('photos[' + key + ']', photo.file);
    submitting = true;
    errorBox.hidden = true;
    try {
      const response = await apiFetch(form.action, {method: 'POST', body: data});
      location.assign(response.data.redirect);
    } catch (error) {
      submitting = false;
      showError(error.message);
    }
  });
})();
