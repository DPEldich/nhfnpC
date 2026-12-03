<?php
use App\Core\View;
?>
<section class="shell reorder-page">
    <nav class="reorder-crumb" aria-label="Đường dẫn">
        <a href="<?= e(url('account.php?section=orders')) ?>">Lịch sử đơn hàng</a>
        <span aria-hidden="true">›</span>
        <span><?= e($preview ? 'Mua lại đơn ' . $preview['order']['order_code'] : 'Mua lại') ?></span>
    </nav>

<?php if (!$preview): ?>
    <div class="reorder-empty-card">
        <h1>Không tìm thấy đơn hàng</h1>
        <p class="reorder-subtle">Đơn hàng không tồn tại hoặc không thuộc tài khoản của bạn.</p>
        <div class="reorder-empty-actions">
            <a class="btn-apple" href="<?= e(url('account.php?section=orders')) ?>">Quay lại lịch sử đơn hàng</a>
            <a class="reorder-secondary-btn" href="<?= e(url('catalog.php')) ?>">Khám phá sản phẩm</a>
        </div>
    </div>
<?php else:
    $order = $preview['order'];
    $cart = $preview['cart'];
    $candidates = $preview['candidates'];
    $selectableCount = (int) $preview['selectable_count'];

    $selectedUnits = 0;
    $selectedRows = 0;
    $selectedTotal = 0;
    $clientMeta = [
        'cartUsage' => $cart['component_usage'],
        'stocks' => $preview['catalog_stocks'],
        'rows' => [],
    ];
    foreach ($candidates as $row) {
        $id = $row['order_item_id'];
        if ($row['selectable']) {
            $clientMeta['rows'][(string) $id] = [
                'sku' => $row['sku'],
                'name' => $row['product_name'],
                'unitPrice' => $row['unit_price'],
                'maxAdditional' => $row['max_additional'],
                'isPrebuilt' => $row['is_prebuilt'],
                'bom' => array_map(static fn (array $b): array => [
                    'sku' => $b['sku'],
                    'quantity' => $b['quantity'],
                ], $row['bom']),
            ];
            if (!empty($retainedChecked[$id])) {
                $q = max(1, min((int) ($retainedQtys[$id] ?? 1), max(1, $row['max_input'])));
                $selectedRows++;
                $selectedUnits += $q;
                $selectedTotal += ((float) $row['unit_price']) * $q;
            }
        }
    }
?>
    <header class="reorder-head">
        <div>
            <p class="eyebrow">Mua lại từ đơn hàng</p>
            <h1><?= e($order['order_code']) ?><span>.</span></h1>
            <p class="reorder-meta">
                <span>Đặt ngày <?= e(format_datetime($order['created_at'])) ?></span>
                <span aria-hidden="true">·</span>
                <span><?= e(count($candidates)) ?> sản phẩm trong đơn</span>
                <span aria-hidden="true">·</span>
                <a href="<?= e(url('invoice.php?code=' . rawurlencode($order['order_code']))) ?>">Xem hóa đơn ›</a>
            </p>
        </div>
    </header>

    <?php if ($stale): ?>
        <div class="reorder-alert is-warning" role="alert">
            <h2>Thông tin sản phẩm hoặc giỏ hàng vừa cập nhật</h2>
            <p>Giá bán, tồn kho, hạn mức Flash Sale, cấu hình PC hoặc giỏ hàng hiện tại đã thay đổi so với lần xem trước. Dữ liệu mới nhất đã được cập nhật bên dưới — vui lòng kiểm tra lại các mục đang chọn và bấm xác nhận lại.</p>
            <?php if ($staleReasons): ?>
                <ul>
                    <?php foreach ($staleReasons as $reason): ?>
                        <li><?= e($reason) ?></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
            <?php if ($errors): ?>
                <ul>
                    <?php foreach ($errors as $err): ?>
                        <li><?= e($err) ?></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    <?php elseif ($errors): ?>
        <div class="reorder-alert is-danger" role="alert">
            <h2>Không thể thêm vào giỏ hàng</h2>
            <ul>
                <?php foreach ($errors as $err): ?>
                    <li><?= e($err) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form id="reorder-form"
          method="post"
          action="<?= e(url('reorder.php?code=' . rawurlencode($order['order_code']))) ?>"
          data-reorder="<?= e((string) json_encode($clientMeta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="preview_token" value="<?= e($preview['token']) ?>">

        <div class="reorder-grid">
            <div class="reorder-list-col">
                <div class="reorder-list-bar">
                    <h2>Chọn sản phẩm muốn mua lại</h2>
                    <?php if ($selectableCount > 0): ?>
                        <button type="button" class="soft-button reorder-select-all" id="reorder-toggle-all" hidden>Chọn tất cả khả dụng</button>
                    <?php endif; ?>
                </div>

                <?php if (!$candidates): ?>
                    <div class="reorder-empty-card">
                        <p class="reorder-subtle">Đơn hàng này không có dòng sản phẩm nào.</p>
                    </div>
                <?php endif; ?>

                <div class="reorder-list">
                    <?php foreach ($candidates as $row):
                        $id = $row['order_item_id'];
                        $selectable = $row['selectable'];
                        $isChecked = $selectable && !empty($retainedChecked[$id]);
                        $qtyValue = $selectable
                            ? max(1, min((int) ($retainedQtys[$id] ?? 1), max(1, $row['max_input'])))
                            : 1;
                        $pillClass = match ($row['status']) {
                            'available' => 'status-success',
                            'showroom' => 'status-info',
                            'out_of_stock' => 'status-danger',
                            'no_capacity' => 'status-warning',
                            default => 'status-neutral',
                        };
                    ?>
                        <article class="reorder-row <?= $selectable ? '' : 'is-unavailable' ?>" data-row-id="<?= e((string) $id) ?>">
                            <label class="reorder-check-wrap" for="reorder-item-<?= e((string) $id) ?>">
                                <input class="form-check-input reorder-check"
                                       type="checkbox"
                                       id="reorder-item-<?= e((string) $id) ?>"
                                       name="selected[]"
                                       value="<?= e((string) $id) ?>"
                                       <?= $isChecked ? 'checked' : '' ?>
                                       <?= !$selectable ? 'disabled' : '' ?>
                                       aria-label="<?= e('Chọn mua lại ' . $row['product_name']) ?>">
                            </label>

                            <div class="reorder-thumb">
                                <?php if ($row['image_url'] !== ''): ?>
                                    <?php if ($row['product_url'] !== null): ?>
                                        <a href="<?= e(url($row['product_url'])) ?>" tabindex="-1">
                                            <img src="<?= e(asset($row['image_url'])) ?>" alt="<?= e($row['product_name']) ?>"<?= is_opaque_image($row['image_url']) ? ' data-opaque="1"' : '' ?>>
                                        </a>
                                    <?php else: ?>
                                        <img src="<?= e(asset($row['image_url'])) ?>" alt="<?= e($row['product_name']) ?>"<?= is_opaque_image($row['image_url']) ? ' data-opaque="1"' : '' ?>>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="reorder-thumb-fallback" aria-hidden="true"><?php View::partial('icon', ['name' => 'box']); ?></span>
                                <?php endif; ?>
                            </div>

                            <div class="reorder-info">
                                <div class="reorder-badges">
                                    <span class="status-pill <?= e($pillClass) ?>"><?= e($row['status_label']) ?></span>
                                    <?php if ($row['is_prebuilt']): ?>
                                        <span class="status-pill status-info">PC Ráp Sẵn</span>
                                    <?php endif; ?>
                                    <?php if ($row['flash_sale'] !== null): ?>
                                        <span class="sale-chip">Flash Sale</span>
                                    <?php endif; ?>
                                </div>

                                <h3>
                                    <?php if ($row['product_url'] !== null): ?>
                                        <a href="<?= e(url($row['product_url'])) ?>"><?= e($row['product_name']) ?></a>
                                    <?php else: ?>
                                        <span><?= e($row['product_name']) ?></span>
                                    <?php endif; ?>
                                </h3>

                                <p class="reorder-sub">
                                    <?php if ($row['variant_name'] !== ''): ?>
                                        <span><?= e($row['variant_name']) ?></span>
                                        <span aria-hidden="true">·</span>
                                    <?php endif; ?>
                                    <span>SKU <?= e($row['sku']) ?></span>
                                    <span aria-hidden="true">·</span>
                                    <span>Đã mua: <?= e((string) $row['ordered_quantity']) ?><?= $row['line_count'] > 1 ? ' (gộp ' . e((string) $row['line_count']) . ' dòng)' : '' ?></span>
                                </p>

                                <div class="reorder-price-line">
                                    <?php if ($row['unit_price'] !== null): ?>
                                        <strong class="reorder-price"><?= e(format_vnd($row['unit_price'])) ?></strong>
                                        <?php if ($row['list_price'] !== null && $row['list_price'] > $row['unit_price']): ?>
                                            <del><?= e(format_vnd($row['list_price'])) ?></del>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <strong class="reorder-price reorder-price-muted">Không còn bán</strong>
                                    <?php endif; ?>
                                    <small class="reorder-old-price">Giá lúc mua: <?php if ($row['old_unit_price_min'] !== $row['old_unit_price_max']): ?><?= e(format_vnd($row['old_unit_price_min'])) ?> – <?= e(format_vnd($row['old_unit_price_max'])) ?><?php else: ?><?= e(format_vnd($row['old_unit_price'])) ?><?php endif; ?></small>
                                </div>

                                <?php if ($selectable): ?>
                                    <p class="reorder-capacity">
                                        <span><?= e($row['is_prebuilt'] ? 'Ráp tối đa: ' . $row['stock_total'] . ' bộ' : 'Tồn kho: ' . $row['stock_total']) ?></span>
                                        <?php if ($row['in_cart_qty'] > 0): ?>
                                            <span aria-hidden="true">·</span>
                                            <span>Trong giỏ: <?= e((string) $row['in_cart_qty']) ?></span>
                                        <?php endif; ?>
                                        <?php if ($row['flash_sale'] !== null): ?>
                                            <span aria-hidden="true">·</span>
                                            <span>Flash còn <?= e((string) $row['flash_sale']['global_remaining']) ?> suất<?= $row['flash_sale']['max_per_user'] !== null ? ' (bạn còn ' . e((string) $row['flash_sale']['personal_remaining']) . '/' . e((string) $row['flash_sale']['max_per_user']) . ')' : '' ?></span>
                                        <?php elseif ($row['flash_quota_exhausted']): ?>
                                            <span aria-hidden="true">·</span>
                                            <span>Đã hết suất Flash Sale cá nhân (áp dụng giá thường)</span>
                                        <?php endif; ?>
                                        <span aria-hidden="true">·</span>
                                        <strong>Có thể thêm tối đa: <?= e((string) $row['max_additional']) ?></strong>
                                    </p>
                                <?php else: ?>
                                    <p class="reorder-reason"><?= e($row['explanation']) ?></p>
                                <?php endif; ?>

                                <?php if ($row['is_prebuilt'] && ($row['bom'] || $row['status'] !== 'showroom')): ?>
                                    <div class="reorder-bom">
                                        <p class="reorder-bom-title">Cấu hình hiện tại (bán trọn bộ theo SKU <?= e($row['sku']) ?>):</p>
                                        <?php if ($row['bom']): ?>
                                            <ul class="reorder-bom-list">
                                                <?php foreach ($row['bom'] as $part): ?>
                                                    <li>
                                                        <span class="reorder-bom-slot"><?= e($part['slot_label']) ?>:</span>
                                                        <span><?= e($part['name']) ?></span>
                                                        <small><?= e($part['sku']) ?> · ×<?= e((string) $part['quantity']) ?> · <?= e($part['is_active'] ? 'Kho ' . $part['stock_quantity'] : 'Ngừng bán') ?></small>
                                                    </li>
                                                <?php endforeach; ?>
                                            </ul>
                                        <?php else: ?>
                                            <p class="reorder-bom-empty">Chưa có danh sách linh kiện cấu thành hiện hành.</p>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <div class="reorder-qty-col">
                                <label for="qty-<?= e((string) $id) ?>">Số lượng</label>
                                <input class="form-control reorder-qty-input"
                                       id="qty-<?= e((string) $id) ?>"
                                       type="number"
                                       name="qty[<?= e((string) $id) ?>]"
                                       value="<?= e((string) $qtyValue) ?>"
                                       min="1"
                                       max="<?= e((string) max(1, $row['max_input'])) ?>"
                                       step="1"
                                       inputmode="numeric"
                                       <?= !$selectable ? 'disabled' : '' ?>>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            </div>

            <aside class="reorder-summary">
                <h2>Tóm tắt mua lại</h2>
                <dl class="reorder-totals">
                    <div>
                        <dt>Trong giỏ hiện tại</dt>
                        <dd><?= e((string) $cart['count']) ?> sản phẩm</dd>
                    </div>
                    <div>
                        <dt>Mục đã chọn thêm</dt>
                        <dd id="reorder-selected-count"><?= e((string) $selectedUnits) ?> sản phẩm (<?= e((string) $selectedRows) ?> dòng)</dd>
                    </div>
                    <div class="reorder-grand-total">
                        <dt>Tạm tính mục chọn</dt>
                        <dd id="reorder-selected-total"><?= e(format_vnd($selectedTotal)) ?></dd>
                    </div>
                </dl>

                <p class="reorder-bom-warning" id="reorder-bom-warning" role="alert" hidden></p>

                <?php if ($selectableCount > 0): ?>
                    <button type="submit" class="btn-apple reorder-submit" id="reorder-submit">
                        <?= e($stale ? 'Xác nhận lại & thêm vào giỏ' : 'Thêm mục đã chọn vào giỏ') ?>
                    </button>
                    <p class="reorder-note">Chỉ các mục được tích chọn với số lượng đã nhập mới được gộp vào giỏ hàng hiện tại.</p>
                <?php else: ?>
                    <button type="button" class="btn-apple reorder-submit" disabled>Không còn sản phẩm khả dụng</button>
                    <p class="reorder-note">Tất cả sản phẩm trong đơn này hiện đã ngừng bán, hết hàng hoặc chỉ trưng bày.</p>
                <?php endif; ?>

                <div class="reorder-summary-links">
                    <a class="reorder-secondary-btn" href="<?= e(url('cart.php')) ?>">Xem giỏ hàng</a>
                    <a class="reorder-link" href="<?= e(url('account.php?section=orders')) ?>">‹ Quay lại lịch sử đơn hàng</a>
                </div>
            </aside>
        </div>
    </form>
<?php endif; ?>
</section>
