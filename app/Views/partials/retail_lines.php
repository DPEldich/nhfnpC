<?php use App\Core\View; ?>
<div data-lines></div><template data-line><div class="retail-row"><div class="retail-fields mb-0">
<label>SKU<select class="form-select" data-field="variant" required><option value="">Chọn SKU</option><?php foreach ($catalog as $v): if ($import && $v['type']==='prebuilt_pc') continue; ?><option value="<?= e($v['id']) ?>" data-serial="<?= e((int)$v['serial']) ?>"><?= e($v['sku'].' · '.$v['variant']) ?></option><?php endforeach; ?></select></label>
<label><?= $import?'Số lượng nhập':'Giới hạn số lượng' ?><input class="form-control" type="number" min="1" value="1" data-field="qty" required></label>
<label><?= $import?'Đơn giá nhập (₫)':'Giá Flash Sale (₫)' ?><input class="form-control" type="number" min="<?= $import?'0':'1' ?>" data-field="<?= $import?'cost':'price' ?>" required></label>
<?php if (!$import): ?><label>Tối đa mỗi khách<input type="number" min="1" class="form-control" data-field="max" placeholder="Không giới hạn"></label><?php endif; ?>
<button type="button" class="subtle-button danger-outline-btn" data-remove>Bỏ dòng</button></div>
<?php if ($import): ?><label class="serial-batch-field">Serial (mỗi dòng một mã)<textarea rows="2" class="form-control" data-field="serials" placeholder="Mỗi dòng 1 mã serial"></textarea></label><?php endif; ?>
</div></template>
<button type="button" class="subtle-button my-2" data-add-line><?php View::partial('icon', ['name' => 'plus-lg']); ?> Thêm dòng SKU</button>
