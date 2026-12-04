<?php
use App\Core\View;
?>
<section class="shell upgrade-page">
    <nav class="upgrade-crumb" aria-label="Đường dẫn">
        <a href="<?= e(url('account.php?section=orders')) ?>">Lịch sử đơn hàng</a>
        <?php if (!empty($preview['order'])): ?>
            <span aria-hidden="true">›</span>
            <a href="<?= e(url('invoice.php?code=' . rawurlencode($preview['order']['order_code']))) ?>">Hóa đơn <?= e($preview['order']['order_code']) ?></a>
        <?php endif; ?>
        <span aria-hidden="true">›</span>
        <span>Trợ lý nâng cấp PC</span>
    </nav>

<?php if ($mode === 'picker'): ?>
    <header class="upgrade-head">
        <p class="eyebrow">Trợ lý nâng cấp PC từ hóa đơn cũ</p>
        <h1>Chọn bộ PC đã mua<span>.</span></h1>
        <p class="upgrade-meta">Chỉ hiển thị các bộ PC ráp sẵn thuộc đơn hàng đã hoàn tất, đã thanh toán, chưa trả hàng và có đầy đủ cấu hình linh kiện.</p>
    </header>

    <?php if (!$eligibleOrders): ?>
        <div class="upgrade-state-card is-neutral">
            <h2>Chưa có máy PC đủ điều kiện nâng cấp từ hóa đơn</h2>
            <p>Khi bạn có đơn hàng PC ráp sẵn đã hoàn tất và thanh toán (online hoặc POS gắn tài khoản), nút <strong>Nâng cấp PC</strong> sẽ xuất hiện ngay tại lịch sử đơn hàng và hóa đơn.</p>
            <div class="upgrade-state-actions">
                <a class="btn-apple" href="<?= e(url('account.php?section=orders')) ?>">Xem lịch sử đơn hàng</a>
                <a class="upgrade-secondary-btn" href="<?= e(url('build-pc.php')) ?>">Mở Build PC Studio</a>
            </div>
        </div>
    <?php else: ?>
        <div class="upgrade-picker-list">
            <?php foreach ($eligibleOrders as $entry):
                $ord = $entry['order'];
            ?>
                <article class="upgrade-picker-order">
                    <div class="upgrade-picker-order-head">
                        <div>
                            <p class="upgrade-picker-date"><?= e(format_datetime($ord['created_at'])) ?></p>
                            <h2><?= e($ord['order_code']) ?></h2>
                        </div>
                        <a class="upgrade-link-btn" href="<?= e(url('invoice.php?code=' . rawurlencode($ord['order_code']))) ?>">Xem hóa đơn ›</a>
                    </div>
                    <div class="upgrade-picker-machines">
                        <?php foreach ($entry['machines'] as $idx => $m): ?>
                            <div class="upgrade-picker-machine">
                                <div>
                                    <strong><?= e($m['product_name']) ?></strong>
                                    <small>SKU <?= e($m['sku']) ?> · <?= e((string) $m['components_count']) ?> linh kiện<?= $m['line_quantity'] > 1 ? ' · Đã mua ' . $m['line_quantity'] . ' bộ (tính theo 1 máy)' : '' ?></small>
                                </div>
                                <a class="btn-apple" href="<?= e(url('pc-upgrade.php?' . http_build_query(['code' => $ord['order_code'], 'item' => $m['order_item_id']]))) ?>">
                                    Nâng cấp máy<?= count($entry['machines']) > 1 ? ' #' . ($idx + 1) : '' ?>
                                </a>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

<?php elseif (!$preview || ($preview['context_status'] ?? '') === 'not_found'): ?>
    <?php if (!empty($errors)): ?>
        <div class="upgrade-alert is-danger" role="alert">
            <h3>Yêu cầu không hợp lệ</h3>
            <ul>
                <?php foreach ($errors as $err): ?>
                    <li><?= e($err) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>
    <div class="upgrade-state-card is-neutral">
        <h1>Không tìm thấy đơn hàng hoặc cấu hình máy</h1>
        <p>Đơn hàng hoặc dòng máy này không tồn tại hoặc không thuộc tài khoản của bạn.</p>
        <div class="upgrade-state-actions">
            <a class="btn-apple" href="<?= e(url('account.php?section=orders')) ?>">Quay lại lịch sử đơn hàng</a>
            <a class="upgrade-secondary-btn" href="<?= e(url('pc-upgrade.php')) ?>">Chọn đơn hàng khác</a>
        </div>
    </div>

<?php elseif (($preview['context_status'] ?? '') === 'ineligible'): ?>
    <div class="upgrade-state-card is-warning">
        <h1>Đơn hàng chưa đủ điều kiện nâng cấp</h1>
        <p><?= e($preview['reason'] ?: 'Chỉ hỗ trợ bộ PC ráp sẵn thuộc đơn hàng đã hoàn tất, đã thanh toán và chưa trả hàng.') ?></p>
        <div class="upgrade-state-actions">
            <?php if (!empty($preview['order'])): ?>
                <a class="btn-apple" href="<?= e(url('invoice.php?code=' . rawurlencode($preview['order']['order_code']))) ?>">Xem hóa đơn</a>
            <?php endif; ?>
            <a class="upgrade-secondary-btn" href="<?= e(url('account.php?section=orders')) ?>">Lịch sử đơn hàng</a>
        </div>
    </div>

<?php else:
    $order = $preview['order'];
    $machine = $preview['machine'];
    $eligibleMachines = $preview['eligible_machines'];
    $parts = $preview['parts'];
    $query = $preview['query'];
    $presets = [2000000, 5000000, 10000000, 20000000];
?>
    <header class="upgrade-head">
        <p class="eyebrow">Trợ lý nâng cấp PC từ hóa đơn cũ</p>
        <h1><?= e($machine['product_name']) ?><span>.</span></h1>
        <p class="upgrade-meta">
            <span>Đơn <strong><?= e($order['order_code']) ?></strong></span>
            <span aria-hidden="true">·</span>
            <span>SKU <?= e($machine['sku']) ?></span>
            <span aria-hidden="true">·</span>
            <span>Mua ngày <?= e(format_datetime($order['created_at'])) ?></span>
            <?php if ($machine['line_quantity'] > 1): ?>
                <span aria-hidden="true">·</span>
                <span>Đơn mua <?= e((string) $machine['line_quantity']) ?> bộ (đang tính chuẩn hóa cho 1 máy)</span>
            <?php endif; ?>
            <span aria-hidden="true">·</span>
            <a href="<?= e(url('invoice.php?code=' . rawurlencode($order['order_code']))) ?>">Xem hóa đơn ›</a>
        </p>
    </header>

    <?php if (count($eligibleMachines) > 1): ?>
        <nav class="upgrade-machine-switcher" aria-label="Chọn máy PC trong đơn hàng">
            <span class="upgrade-switcher-label">Máy trong đơn:</span>
            <div class="upgrade-switcher-pills">
                <?php foreach ($eligibleMachines as $idx => $m):
                    $isCurrent = (int) $m['order_item_id'] === (int) $machine['order_item_id'];
                    $mHref = url('pc-upgrade.php?' . http_build_query([
                        'code' => $order['order_code'],
                        'item' => $m['order_item_id'],
                        'need' => $query['need'],
                        'budget' => $query['budget'],
                    ] + ($query['modified'] ? ['modified' => 1] : [])));
                ?>
                    <a class="upgrade-switcher-pill<?= $isCurrent ? ' is-active' : '' ?>"
                       href="<?= e($mHref) ?>"
                       <?= $isCurrent ? 'aria-current="page"' : '' ?>>
                        <?= e('#' . ($idx + 1) . ' · ' . $m['label']) ?>
                    </a>
                <?php endforeach; ?>
            </div>
        </nav>
    <?php endif; ?>

    <section class="upgrade-baseline-card" aria-label="Cấu hình ghi nhận trên hóa đơn">
        <div class="upgrade-baseline-head">
            <div>
                <h2>Cấu hình tại thời điểm mua</h2>
                <p class="upgrade-subtle">Cấu hình bên dưới lấy từ ảnh chụp linh kiện trên hóa đơn tại thời điểm mua (không tự động cập nhật nếu bạn tự thay linh kiện bên ngoài).</p>
            </div>
        </div>
        <details class="upgrade-baseline-details" open>
            <summary>Xem <?= e((string) count($parts)) ?> linh kiện gốc cho 1 máy</summary>
            <ul class="upgrade-baseline-list">
                <?php foreach ($parts as $part): ?>
                    <li class="upgrade-baseline-item">
                        <div class="upgrade-baseline-main">
                            <span class="upgrade-slot-badge"><?= e($part['slot_label']) ?></span>
                            <div>
                                <strong><?= e($part['snapshot_name']) ?></strong>
                                <small>SKU <?= e($part['snapshot_sku']) ?> · SL/máy: ×<?= e((string) $part['per_machine_qty']) ?></small>
                            </div>
                        </div>
                        <div class="upgrade-baseline-flags">
                            <?php if ($part['warranty_replaced']): ?>
                                <span class="status-pill status-warning">Đã đổi bảo hành</span>
                            <?php elseif (!$part['identity_verified']): ?>
                                <span class="status-pill status-danger">Chưa khớp SKU</span>
                            <?php endif; ?>
                            <?php if ($part['is_archived_or_inactive']): ?>
                                <span class="status-pill status-neutral">Ngừng bán</span>
                            <?php endif; ?>
                            <?php if (!empty($part['open_claim'])): ?>
                                <span class="status-pill status-info">Đang BH <?= e($part['open_claim']['claim_code']) ?></span>
                            <?php endif; ?>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        </details>
    </section>

    <form id="upgrade-filter-form"
          class="upgrade-controls-card"
          method="get"
          action="<?= e(url('pc-upgrade.php')) ?>"
          data-endpoint="<?= e(url('pc-upgrade.php')) ?>">
        <input type="hidden" name="code" value="<?= e($order['order_code']) ?>">
        <input type="hidden" name="item" value="<?= e((string) $machine['order_item_id']) ?>">

        <div class="upgrade-controls-grid">
            <fieldset class="upgrade-control-group">
                <legend>Nhu cầu nâng cấp</legend>
                <div class="upgrade-need-options">
                    <label class="apple-option-card upgrade-need-option">
                        <input type="radio" name="need" value="ram" <?= $query['need'] === 'ram' ? 'checked' : '' ?>>
                        <span>
                            <strong>Thêm RAM</strong>
                            <small>Ưu tiên thêm cùng kit nếu còn khe</small>
                        </span>
                    </label>
                    <label class="apple-option-card upgrade-need-option">
                        <input type="radio" name="need" value="gpu" <?= $query['need'] === 'gpu' ? 'checked' : '' ?>>
                        <span>
                            <strong>Đổi GPU</strong>
                            <small>Giữ bo mạch, CPU, nguồn, vỏ máy</small>
                        </span>
                    </label>
                </div>
            </fieldset>

            <div class="upgrade-control-group">
                <label class="upgrade-field-label" for="upgrade-budget">Ngân sách tối đa cho linh kiện mới (VNĐ)</label>
                <div class="upgrade-budget-row">
                    <input class="form-control upgrade-budget-input"
                           id="upgrade-budget"
                           name="budget"
                           type="number"
                           min="0"
                           max="<?= e((string) \App\Services\PcUpgradeService::MAX_BUDGET) ?>"
                           step="1"
                           inputmode="numeric"
                           value="<?= e($query['budget_input']) ?>"
                           aria-describedby="upgrade-budget-hint">
                    <button type="submit" class="btn-apple" id="upgrade-apply-btn">Xem gợi ý</button>
                </div>
                <p class="upgrade-budget-hint" id="upgrade-budget-hint">
                    <?php if ($query['budget_error'] !== ''): ?>
                        <span class="text-danger"><?= e($query['budget_error']) ?></span>
                    <?php else: ?>
                        Đang lọc trong mức <strong><?= e(format_vnd($query['budget'])) ?></strong> (mặc định 5.000.000 ₫).
                    <?php endif; ?>
                </p>
                <div class="upgrade-presets" aria-label="Mức ngân sách gợi ý">
                    <?php foreach ($presets as $preset): ?>
                        <button type="button"
                                class="upgrade-preset-btn<?= ($query['budget_error'] === '' && $query['budget'] === $preset) ? ' is-active' : '' ?>"
                                data-budget-preset="<?= e((string) $preset) ?>">
                            <?= e(format_vnd($preset)) ?>
                        </button>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <div class="upgrade-modified-bar">
            <label class="upgrade-modified-check" for="upgrade-modified">
                <input class="form-check-input"
                       type="checkbox"
                       id="upgrade-modified"
                       name="modified"
                       value="1"
                       <?= $query['modified'] ? 'checked' : '' ?>>
                <span>Máy đã tự thay đổi hoặc nâng cấp linh kiện ngoài hóa đơn (ẩn gợi ý mua theo hóa đơn)</span>
            </label>
        </div>
    </form>

    <div id="upgrade-results" aria-live="polite" aria-busy="false">
        <?php View::partial('pc_upgrade_results', compact('preview', 'stale', 'staleReasons', 'errors', 'canonicalPath')); ?>
    </div>
<?php endif; ?>
</section>
