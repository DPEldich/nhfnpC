<section class="shell workspace studio-page" id="studio-app" data-studio="<?= e(json_encode($studio, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)) ?>">
    <header class="studio-hero"><div><h1>Build PC Studio<span>.</span></h1><p>Chọn từng linh kiện và kiểm tra độ tương thích cho bộ PC của bạn.</p></div>
        <img src="<?= e(asset('assets/images/products/case-msi-mpg-velox-100p.png')) ?>" alt="Vỏ máy MSI MPG Velox 100P"></header>
    <section class="build-manager" aria-label="Quản lý cấu hình">
        <label>Cấu hình của bạn<select id="saved-build" class="form-select"><option value="">Cấu hình mới</option></select></label>
        <label>Tên cấu hình<input id="build-name" class="form-control" maxlength="150" value="Cấu hình của tôi"></label>
        <div class="build-manager-actions">
            <button type="button" class="soft-button" id="save-build">Lưu cấu hình</button>
            <a class="soft-button" id="print-build" hidden>In báo giá</a>
            <button type="button" class="soft-button danger-soft-button" id="delete-build" hidden>Xóa cấu hình</button>
        </div>
    </section>
    <p id="quote-save-prompt" class="quote-save-prompt" role="status" hidden></p>
    <p id="build-notice" role="status"></p>
    <div class="studio-grid">
        <div class="studio-sidebar">
            <details class="compatibility surface-card" id="compatibility" open>
                <summary><span>Kiểm tra tương thích</span><strong id="compat-state"></strong></summary>
                <div class="power-summary"><span>Công suất ước tính</span><strong id="power-text"></strong>
                    <progress id="power-meter" aria-label="Công suất CPU và GPU trên công suất nguồn" max="1" value="0"></progress>
                    <small>TDP của CPU và GPU, cộng thêm 150 W khi chọn nguồn.</small></div>
                <ul id="compat-list"></ul>
            </details>
            <div class="studio-bar" id="studio-bar">
                <div id="cta-conflict" class="cta-conflict" hidden>
                    <span id="cta-conflict-text" class="cta-conflict-text"></span>
                    <a href="#compatibility" id="cta-conflict-link" class="cta-conflict-link" hidden>Xem xung đột</a>
                </div>
                <div class="studio-bar-main"><div><small>Tổng linh kiện · <span id="build-count">0</span></small><strong id="build-total">0 ₫</strong></div>
                    <button class="btn-apple" id="cart-build" disabled>Thêm tất cả vào giỏ</button></div>
            </div>
        </div>
        <section class="build-slots"><h2>Linh kiện</h2>
            <?php foreach ($slots as $key => $label): ?>
            <article class="slot-row" data-slot="<?= e($key) ?>"><div class="slot-head"><div><p class="studio-meta"><?= e(strtoupper($key)) ?></p>
                <h3><?= e($label) ?></h3></div><button class="soft-button picker-trigger" aria-label="<?= e('Chọn ' . $label) ?>" data-bs-toggle="modal" data-bs-target="#componentPickerModal">Chọn</button></div>
                <div class="slot-selection"></div></article><?php endforeach; ?>
        </section>
    </div>
    <div class="modal fade" id="componentPickerModal" tabindex="-1" aria-labelledby="picker-title">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-xl picker-dialog"><div class="modal-content">
            <div class="modal-header"><h2 id="picker-title">Chọn linh kiện</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button></div>
            <div class="picker-fix-header" id="picker-fix-header" hidden>
                <div class="fix-issue-banner">
                    <p id="fix-issue-message" class="fix-issue-message"></p>
                    <p id="fix-issue-meta" class="fix-issue-meta"></p>
                </div>
                <div id="fix-directions" class="fix-directions" role="group" aria-label="Hướng thay thế"></div>
                <div id="fix-line-wrap" class="fix-line-wrap" hidden>
                    <label for="fix-line-select">Dòng RAM muốn thay</label>
                    <select id="fix-line-select" class="form-select"></select>
                </div>
                <div class="fix-toolbar-row">
                    <p id="fix-target-summary" class="fix-target-summary"></p>
                    <button type="button" id="fix-switch-manual" class="soft-button">Chọn thủ công</button>
                </div>
                <p id="fix-modal-notice" class="fix-modal-notice" role="status" aria-live="polite" hidden></p>
            </div>
            <div class="picker-topbar" id="picker-topbar">
                <div class="picker-search-wrap">
                    <label class="visually-hidden" for="picker-search">Tìm linh kiện theo tên, phiên bản hoặc mã SKU</label>
                    <input id="picker-search" type="search" class="form-control" placeholder="Tìm theo tên, phiên bản hoặc mã SKU..." autocomplete="off">
                    <button type="button" id="picker-search-clear" class="picker-search-clear" aria-label="Xóa từ khóa tìm kiếm" hidden>×</button>
                </div>
                <div class="picker-toolbar-actions">
                    <button type="button" id="picker-filter-toggle" class="soft-button picker-filter-toggle" aria-expanded="false" aria-controls="picker-filters">Bộ lọc</button>
                    <p id="picker-count" class="picker-count" aria-live="polite"></p>
                    <button type="button" id="picker-clear" class="soft-button" disabled>Xóa bộ lọc</button>
                </div>
            </div>
            <div class="modal-body picker-body">
                <aside id="picker-filters" class="picker-filters" aria-label="Bộ lọc linh kiện"></aside>
                <div class="picker-results-pane" id="picker-results-pane"><div id="picker-items"></div></div>
            </div>
            <div class="modal-footer picker-fix-footer" id="picker-fix-footer" hidden>
                <button type="button" class="soft-button" data-bs-dismiss="modal">Đóng</button>
            </div></div></div></div>
</section>
