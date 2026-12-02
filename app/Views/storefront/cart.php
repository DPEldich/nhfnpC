<?php use App\Core\View; ?>
<section class="shell purchase purchase-page">
    <nav class="purchase-crumb"><a href="<?= e(url('catalog.php')) ?>">Cửa hàng</a> <span>›</span> Giỏ hàng</nav>
    <h1>Giỏ hàng của bạn<span>.</span></h1>
    <p id="cart-message" class="field-error" role="alert"><?= e($error) ?></p>
    <div id="cart-contents"><?php View::partial('cart_contents', compact('quote', 'buyer')); ?></div>
</section>
