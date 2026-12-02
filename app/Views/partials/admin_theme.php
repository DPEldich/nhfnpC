<?php use App\Core\View; ?>
<button class="icon-btn theme-switch" data-theme-switch aria-label="Đổi giao diện">
    <span class="sun"><?php View::partial('icon', ['name' => 'sun']); ?></span>
    <span class="moon"><?php View::partial('icon', ['name' => 'moon-stars']); ?></span>
</button>
