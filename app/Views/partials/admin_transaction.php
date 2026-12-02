<div class="modal fade" id="entry-modal" tabindex="-1" aria-labelledby="entry-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered"><form class="modal-content entry-form" method="post" action="<?= e(url('admin/index.php?' . http_build_query($filters))) ?>">
        <?= csrf_field() ?><input type="hidden" name="event_token" value="<?= e($eventToken) ?>">
        <div class="modal-header"><h2 id="entry-title">Ghi phiếu thu / chi khác</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button></div>
        <div class="modal-body">
            <label>Loại phiếu<select name="type" class="form-select"><option value="income">Phiếu thu khác</option><option value="expense">Phiếu chi hoạt động</option></select></label>
            <label>Ngày ghi sổ<input name="transaction_date" class="form-control" type="date" value="<?= e($date) ?>" required></label>
            <label>Số tiền (VNĐ)<input name="amount" class="form-control" type="number" inputmode="numeric" min="1" max="9999999999999" step="1" required></label>
            <label>Nội dung<textarea class="form-control" name="description" rows="2" maxlength="255" required></textarea></label>
        </div><div class="modal-footer"><button class="subtle-button" type="button" data-bs-dismiss="modal">Hủy</button><button class="btn-apple" type="submit">Ghi phiếu</button></div>
    </form></div>
</div>
