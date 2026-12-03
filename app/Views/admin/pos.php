<header class="report-heading">
    <div>
        <h1>Bán tại quầy</h1>
        <p>Thu ngân: <strong><?= e($user['full_name']) ?></strong> · <?= e($user['role']) ?> — Ưu đãi thành viên được xét theo tài khoản người mua, không tính theo thu ngân.</p>
    </div>
</header>

<ol class="pos-steps" aria-label="Quy trình bán tại quầy">
    <li data-pos-step="1" aria-current="step"><span>1</span>Quét Serial / chọn SKU</li>
    <li data-pos-step="2"><span>2</span>Giỏ hàng, người mua &amp; thanh toán</li>
    <li data-pos-step="3"><span>3</span>Xem trước &amp; xác nhận thu tiền</li>
</ol>

<div class="pos-layout" id="pos"
     data-cashier="<?= e($user['full_name'] . ' · ' . $user['role']) ?>"
     data-catalog="<?= e(json_encode($catalog)) ?>"
     data-serials="<?= e(json_encode(array_map(static fn ($s) => array_intersect_key($s, array_flip(['id', 'variant_id', 'serial_code'])), $serials))) ?>">
    <section class="retail-panel">
        <h2>1. Quét mã &amp; chọn sản phẩm</h2>
        <div class="pos-scan-box">
            <label for="scan">Quét serial hoặc nhập SKU</label>
            <div class="pos-scan-input-group">
                <input class="form-control" id="scan" autocomplete="off" placeholder="Nhập SKU hoặc quét Serial rồi nhấn Enter" aria-describedby="scan-hint">
                <button type="button" class="subtle-button" id="scan-add-btn">Thêm mã</button>
            </div>
            <small id="scan-hint" class="retail-muted">Hỗ trợ máy quét mã vạch (Enter) hoặc nhập tay mã SKU / Serial đang có trong kho.</small>
            <p id="scan-feedback" class="pos-feedback" role="status" aria-live="polite" hidden></p>
        </div>
        <div class="pos-grid">
            <?php foreach ($catalog as $v):
                $effectiveStock = ($v['type'] === 'prebuilt_pc' && !empty($v['parts']))
                    ? min(array_map(static fn ($p) => intdiv((int) $p['stock_quantity'], max(1, (int) $p['quantity'])), $v['parts']))
                    : (int) $v['stock'];
                $trackingLabel = $v['type'] === 'prebuilt_pc' ? 'Theo bộ PC' : ($v['serial'] ? 'Serial' : 'FIFO lô');
            ?>
                <button type="button" data-add="<?= e($v['id']) ?>" title="<?= e($v['name'] . ' · ' . $v['sku']) ?>">
                    <img loading="lazy" src="<?= e(asset($v['image'])) ?>" alt=""<?= is_opaque_image($v['image']) ? ' data-opaque="1"' : '' ?>>
                    <strong><?= e($v['name']) ?></strong>
                    <small><?= e($v['sku']) ?></small>
                    <span><?= e(format_vnd($v['price'])) ?></span>
                    <span class="pos-card-meta">
                        <span><?= e($effectiveStock > 0 ? 'Còn ' . $effectiveStock : 'Hết hàng') ?></span>
                        <span><?= e($trackingLabel) ?></span>
                    </span>
                </button>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="retail-panel pos-cart">
        <div class="pos-cart-head">
            <h2>2. Giỏ hàng &amp; thanh toán</h2>
            <span class="status-pill status-neutral" id="basket-count">0 món</span>
        </div>
        <p id="pos-error" role="alert" aria-live="assertive" tabindex="-1" hidden class="alert alert-danger"></p>
        <div id="basket"></div>
        <form id="sale" novalidate>
            <p class="pos-section-title">Người mua &amp; ưu đãi</p>
            <div class="retail-fields">
                <label>Người mua
                    <select class="form-select" name="buyer">
                        <option value="" data-role="KH">Khách vãng lai</option>
                        <?php foreach ($buyers as $b): ?>
                            <option value="<?= e($b['id']) ?>" data-role="<?= e($roles[$b['role_id']]) ?>"><?= e($b['full_name'] . ' · ' . $roles[$b['role_id']] . ' · ' . $b['phone']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>Mã khuyến mãi
                    <input class="form-control" name="coupon" maxlength="50" placeholder="Nhập mã nếu có" aria-describedby="coupon-hint">
                </label>
            </div>
            <p id="buyer-eligibility" class="pos-eligibility-note" aria-live="polite"></p>
            <small id="coupon-hint" class="retail-muted"></small>

            <p class="pos-section-title">Thanh toán</p>
            <div class="retail-fields">
                <label>Phương thức thanh toán
                    <select class="form-select" name="method">
                        <?php foreach ($methods as $k => $m): ?>
                            <option value="<?= e($k) ?>"><?= e($m) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label id="cash-label">Tiền khách đưa (₫)
                    <input class="form-control" type="number" min="0" step="1" name="cash" required>
                </label>
            </div>

            <div class="pos-totals">
                <div class="pos-total-row" id="subtotal-row" hidden>
                    <span>Tạm tính</span>
                    <span id="subtotal"></span>
                </div>
                <div class="pos-total-row" id="discount-row" hidden>
                    <span id="discount-label">Ưu đãi</span>
                    <span id="discount"></span>
                </div>
                <div class="pos-total-row pos-total-grand">
                    <span>Tổng cộng</span>
                    <strong id="total" aria-live="polite">Tổng cộng 0 ₫</strong>
                </div>
                <p id="change" class="pos-change" aria-live="polite"></p>
            </div>

            <button class="btn-apple pos-submit-btn" id="preview-btn" type="submit" disabled>Xem trước hóa đơn</button>
        </form>
    </section>
</div>

<div class="modal fade retail-modal" tabindex="-1" id="preview" aria-labelledby="preview-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h2 id="preview-title">3. Xem trước hóa đơn POS</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
            </div>
            <div class="modal-body" id="summary"></div>
            <div class="modal-footer">
                <button type="button" class="subtle-button" data-bs-dismiss="modal">Quay lại</button>
                <button type="button" id="pay" class="btn-apple">Xác nhận thu tiền</button>
            </div>
        </div>
    </div>
</div>
