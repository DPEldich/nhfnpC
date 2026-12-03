<section class="trace-panel" id="serial-trace" aria-labelledby="trace-heading">
<?php if (!$serialTrace['ok']): ?>
    <div class="trace-head">
        <div>
            <h3 id="trace-heading">Kết quả tra cứu vòng đời serial</h3>
            <?php if ($serialInput !== ''): ?><p class="retail-muted mb-0">Mã đã nhập: <strong><?= e($serialInput) ?></strong></p><?php endif; ?>
        </div>
        <a class="ops-link" href="<?= e($closeTraceUrl) ?>">Đóng</a>
    </div>
    <p class="alert <?= $serialTrace['reason'] === 'not_found' ? 'alert-warning' : 'alert-danger' ?> mb-0" role="alert"><?= e($serialTrace['message']) ?></p>
<?php else:
    $t = $serialTrace['target'];
    $sum = $serialTrace['summary'];
    $chain = $serialTrace['chain'];
    $events = $serialTrace['events'];
?>
    <div class="trace-head">
        <div class="trace-title-block">
            <div class="trace-title-row">
                <h3 id="trace-heading"><?= e($t['serial_code']) ?></h3>
                <span class="status-pill <?= e($sum['status_tone']) ?>"><?= e($sum['status_label']) ?></span>
            </div>
            <p class="retail-muted mb-0"><?= e($t['sku']) ?> · <?= e($t['product_name']) ?><?php if ($t['variant_name'] !== '' && $t['variant_name'] !== $t['product_name']): ?> (<?= e($t['variant_name']) ?>)<?php endif; ?></p>
        </div>
        <a class="ops-link" href="<?= e($closeTraceUrl) ?>">Đóng vòng đời</a>
    </div>

    <dl class="trace-summary-grid">
        <div>
            <dt>Nhà cung cấp nguồn</dt>
            <dd><?= e($t['supplier_name']) ?> <small class="retail-muted">(<?= e($t['supplier_code']) ?>)</small></dd>
        </div>
        <div>
            <dt>Phiếu nhập nguồn</dt>
            <dd>
                <?php if ($sum['import_receipt']): ?>
                    <?php if ($sum['import_receipt']['url']): ?>
                        <a class="trace-inline-link" href="<?= e($sum['import_receipt']['url']) ?>"><strong><?= e($sum['import_receipt']['receipt_code']) ?></strong> ›</a>
                    <?php else: ?>
                        <strong><?= e($sum['import_receipt']['receipt_code']) ?></strong>
                    <?php endif; ?>
                    <small class="d-block retail-muted"><?= e($sum['import_receipt']['reason_label']) ?> · <?= e(format_datetime($sum['import_receipt']['receipt_date'])) ?></small>
                <?php else: ?>—<?php endif; ?>
            </dd>
        </div>
        <div>
            <dt>Thời hạn bảo hành</dt>
            <dd>
                <?php if ($t['warranty_start_date'] && $t['warranty_end_date']): ?>
                    <strong><?= e(format_date($t['warranty_start_date']) . ' → ' . format_date($t['warranty_end_date'])) ?></strong>
                <?php elseif (!empty($sum['pending_target'])): ?>
                    <span class="status-pill status-warning">Chờ bàn giao</span>
                    <small class="d-block retail-muted">Chưa kích hoạt hạn bảo hành kế thừa</small>
                <?php else: ?>
                    Chưa kích hoạt
                <?php endif; ?>
            </dd>
        </div>
        <div>
            <dt><?= !empty($sum['order']['is_lineage_order']) ? 'Đơn hàng gốc (qua bảo hành)' : 'Đơn hàng' ?></dt>
            <dd>
                <?php if ($sum['order']): $o = $sum['order']; ?>
                    <strong><?= e($o['order_code']) ?></strong> · <?= e($o['channel_label']) ?> · <?= e($o['status_label']) ?> · <?= e($o['payment_label']) ?>
                    <?php if ($sum['line_label'] !== ''): ?><small class="d-block retail-muted"><?= e($sum['line_label']) ?></small><?php endif; ?>
                    <?php if ($sum['missing_hold_history']): ?><small class="d-block retail-muted">Chưa ghi nhận thời điểm giữ hàng</small><?php endif; ?>
                    <div class="trace-links mt-1">
                        <?php if ($o['order_url']): ?><a class="trace-inline-link" href="<?= e($o['order_url']) ?>">Đơn hàng ›</a><?php endif; ?>
                        <?php if ($o['invoice_url']): ?><a class="trace-inline-link" href="<?= e($o['invoice_url']) ?>">Hóa đơn ›</a><?php endif; ?>
                    </div>
                <?php else: ?>Chưa gắn đơn hàng<?php endif; ?>
            </dd>
        </div>
        <?php if ($sum['sale_receipt']): ?>
        <div>
            <dt>Phiếu xuất bán</dt>
            <dd>
                <?php if ($sum['sale_receipt']['url']): ?>
                    <a class="trace-inline-link" href="<?= e($sum['sale_receipt']['url']) ?>"><strong><?= e($sum['sale_receipt']['receipt_code']) ?></strong> ›</a>
                <?php else: ?>
                    <strong><?= e($sum['sale_receipt']['receipt_code']) ?></strong>
                <?php endif; ?>
                <small class="d-block retail-muted"><?= e(format_datetime($sum['sale_receipt']['receipt_date'])) ?><?php if ($sum['sale_receipt']['serial_code'] !== '' && $sum['sale_receipt']['serial_code'] !== $t['serial_code']): ?> · Theo serial <?= e($sum['sale_receipt']['serial_code']) ?><?php endif; ?></small>
            </dd>
        </div>
        <?php endif; ?>
        <?php if ($sum['return_receipt']): ?>
        <div>
            <dt>Phiếu trả hàng</dt>
            <dd>
                <?php if ($sum['return_receipt']['url']): ?>
                    <a class="trace-inline-link" href="<?= e($sum['return_receipt']['url']) ?>"><strong><?= e($sum['return_receipt']['receipt_code']) ?></strong> ›</a>
                <?php else: ?>
                    <strong><?= e($sum['return_receipt']['receipt_code']) ?></strong>
                <?php endif; ?>
                <small class="d-block retail-muted"><?= e(format_datetime($sum['return_receipt']['receipt_date'])) ?> · Serial <?= e($sum['return_receipt']['serial_code']) ?></small>
            </dd>
        </div>
        <?php endif; ?>
        <?php if ($sum['claims']): ?>
        <div class="trace-summary-wide">
            <dt>Bảo hành liên quan (<?= e(count($sum['claims'])) ?>)</dt>
            <dd>
                <ul class="trace-claim-list">
                <?php foreach ($sum['claims'] as $c): ?>
                    <li>
                        <strong><?= e($c['claim_code']) ?></strong>
                        <span class="status-pill <?= e($c['completed'] ? 'status-success' : ($c['status'] === 'rejected' ? 'status-danger' : 'status-warning')) ?>"><?= e($c['status_label']) ?></span>
                        <?php if ($c['pending_handover']): ?><span class="status-pill status-warning">Chờ bàn giao</span><?php endif; ?>
                        <small class="retail-muted">
                            <?= e($c['orig_serial_code'] ?? '') ?><?php if ($c['rep_serial_code']): ?> → <?= e($c['rep_serial_code']) ?><?php endif; ?> · NCC: <?= e($c['supplier_name']) ?>
                        </small>
                        <?php if ($c['url']): ?>
                            <a class="trace-inline-link" href="<?= e($c['url']) ?>">Mở phiếu BH ›</a>
                        <?php else: ?>
                            <small class="retail-muted">(Chỉ đọc)</small>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
                </ul>
            </dd>
        </div>
        <?php endif; ?>
    </dl>

    <?php if (count($chain) > 1): ?>
    <div class="trace-chain" role="region" aria-label="Chuỗi thay thế bảo hành">
        <div class="trace-chain-head">
            <h4>Chuỗi thay thế bảo hành</h4>
            <span class="retail-muted"><?= e(count($chain)) ?> serial trong chuỗi</span>
        </div>
        <ol class="trace-chain-list">
        <?php foreach ($chain as $idx => $node): ?>
            <li class="trace-chain-node<?= $node['is_target'] ? ' is-current' : '' ?>">
                <div class="trace-chain-top">
                    <?php if ($node['is_target']): ?>
                        <strong><?= e($node['serial_code']) ?></strong>
                        <span class="status-pill status-info">Đang xem</span>
                    <?php else: ?>
                        <a class="trace-inline-link" href="<?= e($node['trace_url']) ?>"><strong><?= e($node['serial_code']) ?></strong> ›</a>
                    <?php endif; ?>
                    <span class="status-pill <?= e($node['status_tone']) ?>"><?= e($node['status_label']) ?></span>
                    <?php if ($node['pending_handover']): ?><span class="status-pill status-warning">Chờ bàn giao</span><?php endif; ?>
                </div>
                <small class="retail-muted">
                    <?= $idx === 0 ? 'Serial bán ban đầu' : 'Thay thế qua ' . e($node['via_claim_code'] ?? '') ?>
                    <?php if ($node['warranty_start_date'] && $node['warranty_end_date']): ?>
                        · BH: <?= e(format_date($node['warranty_start_date']) . ' → ' . format_date($node['warranty_end_date'])) ?>
                    <?php elseif ($node['pending_handover']): ?>
                        · Chưa bàn giao cho khách
                    <?php endif; ?>
                </small>
            </li>
        <?php endforeach; ?>
        </ol>
    </div>
    <?php endif; ?>

    <div class="trace-events-wrap">
        <div class="trace-chain-head">
            <h4>Dòng thời gian sự kiện</h4>
            <span class="retail-muted"><?= e(count($events)) ?> mốc ghi nhận</span>
        </div>
        <?php if (!$events): ?>
            <p class="empty-state">Chưa có sự kiện nào được ghi nhận cho serial này.</p>
        <?php else: ?>
            <ol class="trace-timeline">
            <?php foreach ($events as $ev): ?>
                <li class="trace-event">
                    <div class="trace-event-head">
                        <?php if ($ev['timestamp'] !== null): ?>
                            <time class="trace-time" datetime="<?= e(str_replace(' ', 'T', $ev['timestamp'])) ?>"><?= e($ev['timestamp_label']) ?></time>
                        <?php else: ?>
                            <span class="trace-missing-ts"><?= e($ev['timestamp_label']) ?></span>
                        <?php endif; ?>
                        <span class="status-pill <?= e($ev['tone']) ?>"><?= e($ev['badge']) ?></span>
                        <?php if ($ev['serial_code'] !== ''): ?><span class="trace-serial-tag"><?= e($ev['serial_code']) ?></span><?php endif; ?>
                    </div>
                    <strong class="trace-event-title"><?= e($ev['title']) ?></strong>
                    <?php if ($ev['meta']): ?>
                        <ul class="trace-event-meta">
                            <?php foreach ($ev['meta'] as $line): ?><li><?= e($line) ?></li><?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                    <?php if ($ev['links']): ?>
                        <div class="trace-links">
                            <?php foreach ($ev['links'] as $lnk): ?>
                                <a class="trace-inline-link" href="<?= e($lnk['url']) ?>"><?= e($lnk['label']) ?></a>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
            </ol>
        <?php endif; ?>
    </div>
<?php endif; ?>
</section>
