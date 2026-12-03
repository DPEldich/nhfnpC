<section class="retail-panel claim-detail" id="claim-detail">
<header><h2><?= e($claim['claim_code']) ?></h2>
<?php if ($portal): ?>
<ol class="partner-steps" aria-label="Tiến trình tại hãng">
    <?php foreach (['sent_to_supplier'=>'Store gửi','supplier_received'=>'Hãng nhận','supplier_processing'=>'Xử lý','supplier_returned'=>'Gửi trả'] as $k=>$v): ?>
    <li class="<?= in_array($k,array_column($events,'new_status'),true)?'reached':'' ?>"><?= e($v) ?></li>
    <?php endforeach; ?>
</ol>
<?php endif; ?></header>
<dl><dt>Trạng thái hiện tại</dt><dd><?= e($statuses[$claim['status']] ?? $claim['status']) ?></dd><dt>Cập nhật cuối</dt><dd><?= e(format_datetime($claim['updated_at'] ?? null)) ?></dd><dt>Chứng từ xuất gốc</dt><dd><?= e($receipts[$line['receipt_id']].' · Dòng '.$line['receipt_item_id']) ?></dd><dt>Thiết bị</dt><dd><?= e($skus[$claim['variant_id']].' · '.($serials[$claim['serial_id']] ?? 'Theo lô')) ?></dd>
<?php if ($coverage): ?><dt>Thời hạn bảo hành</dt><dd><?= e(format_date($coverage['warranty_start_date']).' → '.format_date($coverage['warranty_end_date'])) ?></dd><?php endif; ?>
<?php if (!$portal): ?><dt>Khách hàng</dt><dd><?= e($claim['customer_name'].' · '.$claim['customer_phone']) ?></dd><?php endif; ?>
<dt>Mô tả sự cố</dt><dd><?= e($claim['issue_description']) ?></dd><?php if (!empty($claim['supplier_note'])): ?><dt>Phản hồi NCC</dt><dd><?= e($claim['supplier_note']) ?></dd><?php endif; ?>
<?php if (!empty($claim['replacement_serial_id'])): ?><dt>Serial thay thế</dt><dd><?= e($serials[$claim['replacement_serial_id']]) ?></dd><?php endif; ?></dl>
<?php $postAction = $route . '?' . http_build_query(($query ?? []) + ['id' => $claim['id']]); ?>
<?php if ($next): ?><form method="post" action="<?= e(url($postAction)) ?>" class="desk-form"><?= csrf_field() ?><input type="hidden" name="id" value="<?= e($claim['id']) ?>"><input type="hidden" name="next" value="<?= e($next) ?>">
<label><?= $portal?'Phản hồi NCC':'Ghi chú xử lý' ?><textarea class="form-control" name="note" maxlength="2000" <?= $next==='supplier_returned'?'required':'' ?>></textarea></label>
<?php if ($next==='supplier_returned' && $claim['serial_id']): ?><label>Serial đổi mới từ hãng<input class="form-control" name="replacement" maxlength="100" placeholder="Để trống nếu trả chiếc cũ"></label><?php endif; ?>
<?php if ($next==='completed'): ?><fieldset><legend>Hướng bàn giao</legend><?php foreach (['repair'=>'Trả chiếc cũ đã sửa','replace'=>'Đổi mới sang serial thay thế'] as $key=>$label): $valid=($key==='replace')===!empty($claim['replacement_serial_id']); ?><label class="apple-option-card"><input type="radio" name="handover" value="<?= e($key) ?>" <?= $valid?'checked':'disabled' ?>> <?= e($label) ?></label><?php endforeach; ?></fieldset><?php endif; ?>
<button class="btn-apple"><?= e($statuses[$next]) ?></button></form><?php endif; ?>
<?php if (!$portal && in_array($claim['status'], \App\Services\WarrantyDesk::REJECTABLE, true)): ?>
<details class="mt-3"><summary class="ops-link ops-danger">Từ chối bảo hành</summary>
<form method="post" action="<?= e(url($postAction)) ?>" class="desk-form mt-2"><?= csrf_field() ?><input type="hidden" name="id" value="<?= e($claim['id']) ?>"><input type="hidden" name="next" value="rejected">
<label>Lý do từ chối<textarea class="form-control" name="note" maxlength="2000" required placeholder="VD: Thiết bị rách tem bảo hành hoặc hư hỏng vật lý"></textarea></label>
<button class="subtle-button danger-outline-btn">Xác nhận từ chối</button></form></details><?php endif; ?>
<h3>Nhật ký xử lý</h3><ol class="desk-log"><?php foreach ($events as $event): ?><li><strong><?= e($statuses[$event['new_status']]) ?></strong><small><?= e(format_datetime($event['created_at'])) ?></small><?= e($event['note']) ?></li><?php endforeach; ?></ol></section>
