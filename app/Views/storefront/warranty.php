<?php use App\Core\View; ?>
<div class="shell coverage">
    <header class="coverage-heading">
        <h1>Tra cứu bảo hành</h1>
        <p>Kiểm tra thời hạn bảo hành và theo dõi quá trình xử lý thiết bị của bạn.</p>
    </header>
    <section class="lookup-panel" aria-label="Tra cứu thiết bị">
        <nav class="lookup-modes" aria-label="Cách tra cứu">
            <a href="<?= e(url('warranty.php')) ?>" <?= $mode === 'serial' ? 'aria-current="page"' : '' ?>>Theo mã serial</a>
            <a href="<?= e(url('warranty.php?mode=pos')) ?>" <?= $mode === 'pos' ? 'aria-current="page"' : '' ?>>Hóa đơn POS vãng lai</a>
        </nav>
        <?php if ($mode === 'serial'): ?>
            <form method="get" action="<?= e(url('warranty.php')) ?>" class="lookup-fields">
                <label>Mã serial<input name="serial_code" class="form-control" value="<?= e($code) ?>" maxlength="100" placeholder="VD: SN-RTX5060TI-001" required></label>
                <button class="btn-apple">Tra cứu</button>
            </form>
            <p class="lookup-help">Mã serial (S/N) nằm trên tem thiết bị hoặc vỏ hộp.</p>
        <?php elseif ($device): ?>
            <div class="verified-pos"><p>Hóa đơn đã xác thực <strong><?= e($device['order']['order_code']) ?></strong></p>
                <form method="post" action="<?= e(url('warranty.php?mode=pos')) ?>">
                    <?= csrf_field() ?><input type="hidden" name="action" value="close"><button>Đóng hóa đơn</button>
                </form>
            </div>
        <?php else: ?>
            <form method="post" action="<?= e(url('warranty.php?mode=pos')) ?>" class="lookup-fields">
                <?= csrf_field() ?><input type="hidden" name="action" value="verify">
                <label>Mã hóa đơn<input class="form-control" name="order_code" maxlength="40" required placeholder="ORD-…"></label>
                <label>Mã bí mật<span class="secret-field"><input class="form-control" type="password" name="pos_claim_token" id="pos-secret" autocomplete="off" maxlength="128" required>
                    <button type="button" data-show-secret aria-controls="pos-secret" aria-pressed="false" hidden>Hiện</button></span></label>
                <button class="btn-apple">Tra cứu</button>
            </form>
            <p class="lookup-help">Nhập hai mã được in trên hóa đơn mua tại quầy.</p>
        <?php endif; ?>
    </section>
    <?php if ($error): ?><p class="coverage-message" role="alert"><?= e($error) ?></p><?php endif; ?>
    <?php if ($notice): ?><p class="coverage-message" role="status"><?= e($notice) ?></p><?php endif; ?>
    <?php if ($device): ?>
        <?php if ($mode === 'pos'): ?><nav class="device-options" aria-label="Thiết bị trên hóa đơn">
            <?php foreach ($devices as $item): ?><a href="<?= e(url('warranty.php?mode=pos&item=' . $item['receipt_item_id'])) ?>" <?= $item['receipt_item_id'] === $device['receipt_item_id'] ? 'aria-current="page"' : '' ?>><?= e($item['name']) ?></a><?php endforeach; ?>
        </nav><?php endif; ?>
        <div class="coverage-grid">
            <section class="coverage-card">
                <img class="device-image" src="<?= e(asset($device['image'])) ?>" alt=""<?= is_opaque_image($device['image']) ? ' data-opaque="1"' : '' ?>>
                <p class="eyebrow">Thiết bị của bạn</p><h2><?= e($device['name']) ?></h2>
                <dl class="device-specs">
                    <dt>SKU</dt><dd><?= e($device['sku']) ?></dd>
                    <?php if ($device['serial_code']): ?><dt>Serial</dt><dd><?= e($device['serial_code']) ?></dd><?php endif; ?>
                    <dt>Bắt đầu bảo hành</dt><dd><?= e(format_date($device['start'], 'Chưa ghi nhận')) ?></dd>
                    <dt>Hạn bảo hành</dt><dd><?= e(format_date($device['end'], 'Chưa ghi nhận')) ?></dd>
                    <dt>Nhà cung cấp</dt><dd><?= e($device['supplier']) ?></dd>
                </dl>
                <h3>Gửi yêu cầu bảo hành mới</h3>
                <?php if (!$device['eligible']): ?><p><?= e($device['claims'] && !in_array($device['claims'][0]['status'], ['completed', 'rejected'], true) ? 'Thiết bị đang có phiếu bảo hành. Xem chi tiết trong mục Tiến trình bảo hành.' : 'Thiết bị hiện chưa đủ điều kiện mở phiếu bảo hành.') ?></p>
                <?php elseif ($authorized): ?>
                    <form action="<?= e(url($claimPath)) ?>" method="post" class="claim-form">
                        <?= csrf_field() ?><input type="hidden" name="action" value="claim">
                        <label>Mô tả sự cố<textarea name="issue_description" class="form-control" rows="3" maxlength="2000" required><?= e($issue) ?></textarea></label>
                        <button class="btn-apple">Gửi yêu cầu</button>
                    </form>
                <?php elseif ($device['order']['customer_id'] === null): ?><a class="coverage-link" href="<?= e(url('warranty.php?mode=pos')) ?>">Xác thực bằng hóa đơn POS ›</a>
                <?php elseif (!$customer): ?><a class="coverage-link" href="<?= e(url('auth.php?next=' . rawurlencode($claimPath))) ?>">Đăng nhập bằng tài khoản mua hàng ›</a>
                <?php else: ?><p>Chỉ tài khoản đã mua thiết bị mới có thể gửi yêu cầu.</p><?php endif; ?>
            </section>
            <section class="coverage-card claim-history"><h2>Tiến trình bảo hành</h2>
                <?php if (!$device['claims']): ?><p>Thiết bị chưa có phiếu bảo hành.</p><?php endif; ?>
                <?php foreach ($device['claims'] as $claim) View::partial('warranty_progress', [
                    'claim' => $claim, 'events' => $logs[$claim['id']] ?? [], 'stages' => $stages, 'statuses' => $statuses, 'authorized' => $authorized,
                ]); ?>
            </section>
        </div>
    <?php endif; ?>
</div>
