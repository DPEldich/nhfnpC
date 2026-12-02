<?php use App\Core\View; ?>
<div class="modal fade" id="preview" tabindex="-1" aria-labelledby="preview-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">
        <div class="modal-header"><h2 id="preview-title"></h2><button class="icon-btn" data-bs-dismiss="modal" aria-label="Đóng"><?php View::partial('icon', ['name' => 'x-lg']); ?></button></div>
        <div class="modal-body"></div>
    </div></div>
</div>
