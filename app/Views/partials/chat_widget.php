<?php use App\Core\View; ?>
<div class="chat-widget" data-endpoint="<?= e(url('api/chat.php')) ?>">
    <section class="chat-panel" id="chat-panel" aria-labelledby="chat-title" hidden>
        <div class="chat-head"><div><h2 id="chat-title">Tư vấn nhfnpC</h2></div>
            <button class="icon-btn" data-chat-close aria-label="Đóng hội thoại"><?php View::partial('icon', ['name' => 'x-lg']); ?></button></div>
        <p class="chat-empty" id="chat-empty">Xin chào! Hãy để lại câu hỏi về cấu hình PC, linh kiện hoặc đơn hàng — nhân viên nhfnpC sẽ phản hồi sớm nhất.</p>
        <div class="chat-log" role="log" aria-label="Tin nhắn"></div>
        <p class="chat-status" role="status"></p>
        <form class="chat-form">
            <?= csrf_field() ?>
            <input name="message" aria-label="Tin nhắn" placeholder="Nhập tin nhắn…" maxlength="1000" required autocomplete="off">
            <button class="icon-btn" aria-label="Gửi tin nhắn"><?php View::partial('icon', ['name' => 'send']); ?></button>
        </form>
    </section>
    <button class="chat-launcher" aria-label="Chat tư vấn" aria-controls="chat-panel" aria-expanded="false"><?php View::partial('icon', ['name' => 'chat-dots']); ?></button>
</div>
