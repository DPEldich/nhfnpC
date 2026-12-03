<?php
use App\Core\View;
$get = static fn ($key, $fallback = '') => is_string($entered[$key] ?? null) ? $entered[$key] : $fallback;
$addressId = $get('address_id', (string) ($addresses[0]['id'] ?? 'new'));
$payment = $get('payment_method', 'cod');
?>
<section class="shell purchase purchase-page checkout-page">
    <nav class="purchase-crumb"><a href="<?= e(url('cart.php')) ?>">Giỏ hàng</a><span>›</span>Thanh toán</nav>
    <h1>Thanh toán<span>.</span></h1>
    <?php if ($error): ?><p class="alert alert-danger" role="alert"><?= e($error) ?></p><?php endif; ?>
    <div class="purchase-grid checkout-grid"><div class="checkout-info">
        <section class="buyer-block"><h2>Người mua</h2>
            <strong><?= e($buyer['full_name']) ?></strong><p class="subtle"><?= e($buyer['email']) ?> · <?= e($buyer['phone']) ?></p>
            <?php if ($buyer['role'] === 'NV'): ?><p class="employee-note">Tài khoản nhân viên · Tự áp dụng ưu đãi NV.</p>
            <?php else: ?><label class="form-check form-switch"><input class="form-check-input" id="employee-preview" type="checkbox" role="switch"> Xem thử ưu đãi nhân viên 10%</label>
            <p id="preview-help" class="subtle" hidden>Đây là giá xem thử. Tắt xem thử để đặt đơn theo tài khoản của bạn.</p><?php endif; ?>
        </section>
        <form method="post" id="checkout-form" action="<?= e(url('checkout.php')) ?>">
            <?= csrf_field() ?><input type="hidden" name="order_token" value="<?= e($quote['token']) ?>">
            <fieldset class="buyer-block"><legend>Địa chỉ giao hàng</legend>
                <?php foreach ($addresses as $address): ?>
                    <label class="apple-option-card choice"><input type="radio" name="address_id" value="<?= e($address['id']) ?>" <?= (string) $address['id'] === $addressId ? 'checked' : '' ?>>
                        <span><strong><?= e($address['receiver_name']) ?> · <?= e($address['receiver_phone']) ?></strong>
                        <small><?= e(implode(', ', [$address['street_address'], $address['ward'], $address['district'], $address['province']])) ?></small></span></label>
                <?php endforeach; ?>
                <label class="apple-option-card choice"><input type="radio" name="address_id" value="new" <?= $addressId === 'new' ? 'checked' : '' ?>>
                    <strong>Giao đến địa chỉ mới</strong></label>
                <div class="delivery-fields" id="new-address">
                    <?php foreach (['receiver_name' => 'Họ tên người nhận','receiver_phone' => 'Số điện thoại','province' => 'Tỉnh / Thành phố',
                        'district' => 'Quận / Huyện','ward' => 'Phường / Xã','street_address' => 'Số nhà, tên đường'] as $name => $label): ?>
                        <label><?= e($label) ?><input class="form-control" name="<?= e($name) ?>" type="<?= $name === 'receiver_phone' ? 'tel' : 'text' ?>"
                            maxlength="<?= e(['receiver_phone' => 10,'receiver_name' => 150,'street_address' => 255][$name] ?? 100) ?>"
                            <?= $name === 'receiver_phone' ? 'pattern="0[0-9]{9}"' : '' ?>
                            value="<?= e($get($name, ['receiver_name' => $buyer['full_name'], 'receiver_phone' => $buyer['phone']][$name] ?? '')) ?>"></label>
                    <?php endforeach; ?>
                    <label class="form-check save-address-check"><input class="form-check-input" type="checkbox" name="save_address" value="1" <?= empty($addresses) || !empty($entered['save_address']) ? 'checked' : '' ?>> Lưu địa chỉ này vào sổ địa chỉ của tôi</label>
                </div>
            </fieldset>
            <fieldset class="buyer-block"><legend>Phương thức thanh toán</legend>
                <?php foreach ($payments as $value => $label): ?><label class="apple-option-card choice">
                    <input type="radio" name="payment_method" value="<?= e($value) ?>" required <?= $payment === $value ? 'checked' : '' ?>>
                    <span><?= e($label) ?></span></label><?php endforeach; ?>
                <small class="subtle" id="online-note" hidden>Đơn demo ghi nhận phương thức trực tuyến và chờ thanh toán.</small>
            </fieldset>
        </form>
    </div><aside class="purchase-summary checkout-summary">
        <details id="checkout-summary" open><summary>Tóm tắt đơn hàng <span><?= e($quote['count']) ?> sản phẩm</span></summary>
            <?php foreach ($quote['items'] as $item): ?><div class="mini-line"><img src="<?= e(asset($item['image_url'])) ?>" alt=""<?= is_opaque_image($item['image_url']) ? ' data-opaque="1"' : '' ?>>
                <div><strong><?= e($item['product_name_snapshot']) ?></strong><small><?= e($item['quantity']) ?> × <?= e(format_vnd($item['unit_price'])) ?></small></div></div><?php endforeach; ?>
            <div data-quote="buyer"><?php View::partial('order_totals', compact('quote')); ?></div>
            <div data-quote="employee" hidden><?php View::partial('order_totals', ['quote' => $preview]); ?></div>
        </details>
        <div class="place-bar"><div class="mobile-total"><small>Tổng cộng</small>
            <strong data-quote="buyer"><?= e(format_vnd($quote['total_amount'])) ?></strong>
            <strong data-quote="employee" hidden><?= e(format_vnd($preview['total_amount'])) ?></strong></div>
            <button form="checkout-form" id="place-order" class="btn-apple primary-wide">Đặt hàng</button></div>
    </aside></div>
</section>
