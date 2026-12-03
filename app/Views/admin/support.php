<?php use App\Core\View; $base='admin/support.php'; ?>
<header class="report-heading"><h1>Trung tâm hỗ trợ</h1></header>
<nav class="retail-tabs" aria-label="Kênh hỗ trợ"><?php foreach (['chat'=>'Chat khách hàng','news'=>'Tin tức','feedback'=>'Hỏi đáp & đánh giá'] as $k=>$label): ?><a href="<?= e(url($base.'?tab='.$k)) ?>" <?= $tab===$k?'aria-current="page"':'' ?>><?= e($label) ?></a><?php endforeach; ?></nav>
<?php if($error): ?><p class="alert alert-danger" role="alert"><?= e($error) ?></p><?php endif; ?>
<?php if ($tab==='news'):
$postStates = ['draft' => ['Bản nháp', 'status-neutral'], 'published' => ['Đã đăng', 'status-success'], 'hidden' => ['Đã ẩn', 'status-warning']];
?>
<div class="pos-layout news-admin-layout"><section class="retail-panel"><h2>Bài viết</h2><div class="table-responsive"><table class="admin-table"><thead><tr><th>Tiêu đề</th><th>Trạng thái</th></tr></thead><tbody><?php foreach (array_reverse($posts) as $p): $st = $postStates[$p['status']] ?? ['—', 'status-neutral']; ?><tr><td><a class="table-link" href="<?= e(url($base.'?tab=news&edit='.$p['id'].'#editor')) ?>"><?= e($p['title']) ?></a></td><td><span class="status-pill <?= e($st[1]) ?>"><?= e($st[0]) ?></span></td></tr><?php endforeach; ?></tbody></table></div></section>
<section class="retail-panel" id="editor"><div class="panel-heading px-0 pt-0"><h2><?= $edit?'Sửa bài viết':'Tạo bài viết' ?></h2><?php if ($edit): ?><a class="subtle-button" href="<?= e(url($base.'?tab=news#editor')) ?>"><?php View::partial('icon', ['name' => 'plus-lg']); ?> Tạo bài viết</a><?php endif; ?></div>
<form method="post" class="desk-form"><?= csrf_field() ?><input type="hidden" name="action" value="post"><input type="hidden" name="id" value="<?= e($edit['id'] ?? 0) ?>">
<?php foreach (['title'=>'Tiêu đề','slug'=>'Đường dẫn ngắn','summary'=>'Tóm tắt'] as $k=>$label): ?><label><?= e($label) ?><input class="form-control" name="<?= e($k) ?>" required value="<?= e($edit[$k] ?? '') ?>"></label><?php endforeach; ?>
<label>Nội dung<textarea name="content" class="form-control" required rows="5"><?= e(html_entity_decode(strip_tags(str_ireplace('</p>',"\n",$edit['content'] ?? '')),ENT_QUOTES|ENT_HTML5,'UTF-8')) ?></textarea></label>
<label>Ảnh bìa<select class="form-select" name="thumbnail" id="thumbnail"><?php foreach($thumbnails as $path): ?><option value="<?= e($path) ?>" data-src="<?= e(asset($path)) ?>" <?= $path===($edit['thumbnail_url'] ?? '')?'selected':'' ?>><?= e(pathinfo($path,PATHINFO_FILENAME)) ?></option><?php endforeach; ?></select></label><?php $thumbUrl = $edit['thumbnail_url'] ?? $thumbnails[0]; ?><img id="thumb-preview" class="thumb-preview" src="<?= e(asset($thumbUrl)) ?>" alt="Xem trước ảnh bìa"<?= is_opaque_image($thumbUrl) ? ' data-opaque="1"' : '' ?>>
<label>Trạng thái<select class="form-select" name="status"><?php foreach (['draft'=>'Bản nháp','published'=>'Đã đăng','hidden'=>'Đã ẩn'] as $k=>$label): ?><option value="<?= e($k) ?>" <?= ($edit['status'] ?? 'draft')===$k?'selected':'' ?>><?= e($label) ?></option><?php endforeach; ?></select></label><button class="btn-apple">Lưu bài viết</button></form></section></div>
<?php elseif ($tab==='feedback'):
$parentQuestions = [];
$repliesByParent = [];
foreach ($questions as $qRow) {
    if (empty($qRow['parent_id'])) {
        $parentQuestions[(int) $qRow['id']] = $qRow;
    } else {
        $repliesByParent[(int) $qRow['parent_id']][] = $qRow;
    }
}
?>
<section class="retail-panel"><h2>Hỏi đáp</h2>
<?php if (!$parentQuestions): ?><p class="empty-state">Chưa có câu hỏi nào.</p><?php endif; ?>
<?php foreach ($parentQuestions as $row):
    $visible = $row['status'] === 'visible';
    $replies = $repliesByParent[$row['id']] ?? [];
?>
<article class="desk-entry">
    <header class="desk-entry-head">
        <div><strong><?= e($products[$row['product_id']] ?? 'Sản phẩm đã ẩn') ?></strong> · <?= e($people[$row['user_id']]['full_name'] ?? '') ?><?php if (!empty($row['created_at'])): ?> <small class="muted">· <?= e(format_datetime($row['created_at'])) ?></small><?php endif; ?></div>
        <span class="status-pill <?= $visible ? 'status-success' : 'status-neutral' ?>"><?= $visible ? 'Đang hiển thị' : 'Đã ẩn' ?></span>
    </header>
    <p class="mt-2">#<?= e($row['id']) ?> · <?= e($row['content']) ?></p>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="moderate"><input type="hidden" name="type" value="question"><input type="hidden" name="id" value="<?= e($row['id']) ?>"><input type="hidden" name="status" value="<?= $visible ? 'hidden' : 'visible' ?>"><button class="subtle-button<?= $visible ? ' ops-warning' : '' ?>"><?= $visible ? 'Ẩn nội dung' : 'Hiện lại nội dung' ?></button></form>
    <?php if ($replies): ?><div class="desk-replies"><?php foreach ($replies as $reply): $repVisible = $reply['status'] === 'visible'; ?>
        <div class="desk-reply">
            <div class="desk-entry-head">
                <div><strong><?= e($people[$reply['user_id']]['full_name'] ?? 'Nhân viên') ?></strong> <small class="muted">· Trả lời #<?= e($row['id']) ?><?= !empty($reply['created_at']) ? ' · ' . e(format_datetime($reply['created_at'])) : '' ?></small></div>
                <span class="status-pill <?= $repVisible ? 'status-success' : 'status-neutral' ?>"><?= $repVisible ? 'Đang hiển thị' : 'Đã ẩn' ?></span>
            </div>
            <p class="my-1"><?= e($reply['content']) ?></p>
            <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="moderate"><input type="hidden" name="type" value="question"><input type="hidden" name="id" value="<?= e($reply['id']) ?>"><input type="hidden" name="status" value="<?= $repVisible ? 'hidden' : 'visible' ?>"><button class="subtle-button<?= $repVisible ? ' ops-warning' : '' ?>"><?= $repVisible ? 'Ẩn câu trả lời' : 'Hiện câu trả lời' ?></button></form>
        </div>
    <?php endforeach; ?></div><?php endif; ?>
    <form method="post" class="retail-fields"><?= csrf_field() ?><input type="hidden" name="action" value="reply"><input type="hidden" name="id" value="<?= e($row['id']) ?>"><label>Trả lời câu hỏi #<?= e($row['id']) ?><input class="form-control" name="text" required maxlength="2000" placeholder="Nhập nội dung phản hồi..."></label><button class="subtle-button">Gửi trả lời</button></form>
</article>
<?php endforeach; ?>
<?php foreach ($repliesByParent as $pid => $orphans): if (isset($parentQuestions[$pid])) continue; foreach ($orphans as $reply): $repVisible = $reply['status'] === 'visible'; ?>
<article class="desk-entry">
    <header class="desk-entry-head"><div><strong><?= e($products[$reply['product_id']] ?? 'Sản phẩm đã ẩn') ?></strong> · <?= e($people[$reply['user_id']]['full_name'] ?? '') ?></div><span class="status-pill <?= $repVisible ? 'status-success' : 'status-neutral' ?>"><?= $repVisible ? 'Đang hiển thị' : 'Đã ẩn' ?></span></header>
    <p class="mt-2">Trả lời #<?= e($reply['parent_id']) ?> · <?= e($reply['content']) ?></p>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="moderate"><input type="hidden" name="type" value="question"><input type="hidden" name="id" value="<?= e($reply['id']) ?>"><input type="hidden" name="status" value="<?= $repVisible ? 'hidden' : 'visible' ?>"><button class="subtle-button"><?= $repVisible ? 'Ẩn nội dung' : 'Hiện lại nội dung' ?></button></form>
</article>
<?php endforeach; endforeach; ?>
</section>
<section class="retail-panel"><h2>Đánh giá đã mua</h2>
<?php if (!$reviews): ?><p class="empty-state">Chưa có đánh giá nào.</p><?php endif; ?>
<?php foreach ($reviews as $row): $visible = $row['status'] === 'visible'; $stars = max(0, min(5, (int) $row['rating'])); ?>
<article class="desk-entry">
    <header class="desk-entry-head">
        <div><strong><?= e($products[$row['product_id']] ?? 'Sản phẩm đã ẩn') ?></strong> · <?= e($people[$row['user_id']]['full_name'] ?? '') ?><?php if (!empty($row['created_at'])): ?> <small class="muted">· <?= e(format_datetime($row['created_at'])) ?></small><?php endif; ?></div>
        <span class="status-pill <?= $visible ? 'status-success' : 'status-neutral' ?>"><?= $visible ? 'Đang hiển thị' : 'Đã ẩn' ?></span>
    </header>
    <p class="mt-2 mb-1"><span class="desk-stars" aria-hidden="true"><?= e(str_repeat('★', $stars) . str_repeat('☆', 5 - $stars)) ?></span> <strong><?= e($stars) ?>/5</strong></p>
    <p><?= e($row['comment']) ?></p>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="moderate"><input type="hidden" name="type" value="review"><input type="hidden" name="id" value="<?= e($row['id']) ?>"><input type="hidden" name="status" value="<?= $visible ? 'hidden' : 'visible' ?>"><button class="subtle-button<?= $visible ? ' ops-warning' : '' ?>"><?= $visible ? 'Ẩn nội dung' : 'Hiện lại nội dung' ?></button></form>
</article>
<?php endforeach; ?>
</section>
<?php else:
$chatQuery = static function (array $extra = []) use ($base, $filter): string {
    $params = ['tab' => 'chat'];
    if ($filter !== '') $params['filter'] = $filter;
    return url($base . '?' . http_build_query($params + $extra));
};
$pollUrl = $chatQuery(['poll' => 1, 'id' => $chat['id'] ?? 0]);
$inFilteredList = $chat ? isset(array_column($chats, null, 'id')[$chat['id']]) : false;
?>
<div class="desk-chat" data-version="<?= e($version) ?>" data-poll="<?= e($pollUrl) ?>">
<section class="retail-panel"><h2>Hội thoại</h2>
<nav class="chat-filter-bar" aria-label="Lọc hội thoại">
    <a class="chat-filter-pill" href="<?= e(url($base . '?tab=chat')) ?>" <?= $filter === '' ? 'aria-current="page"' : '' ?>>Tất cả <span class="status-pill status-neutral"><?= e($chatTotalCount) ?></span></a>
    <a class="chat-filter-pill" href="<?= e(url($base . '?tab=chat&filter=unassigned')) ?>" <?= $filter === 'unassigned' ? 'aria-current="page"' : '' ?>>Chờ tiếp nhận <span class="status-pill <?= $chatUnassignedCount > 0 ? 'status-warning' : 'status-neutral' ?>"><?= e($chatUnassignedCount) ?></span></a>
</nav>
<?php if (!$chats): ?>
    <p class="empty-state"><?= e($filter === 'unassigned' ? 'Không có hội thoại nào đang chờ tiếp nhận.' : 'Chưa có hội thoại nào.') ?></p>
<?php endif; ?>
<?php foreach ($chats as $c): ?><a class="thread-link" href="<?= e($chatQuery(['id' => $c['id']])) ?>" <?= $c['id']===($chat['id'] ?? null)?'aria-current="page"':'' ?>><strong><?= e($people[$c['customer_id']]['full_name'] ?? $c['guest_name']) ?></strong><small><?= e($c['status']==='closed'?'Đã đóng':($people[$c['assigned_staff_id']]['full_name'] ?? 'Chờ tiếp nhận')) ?></small></a><?php endforeach; ?>
<?php if ($chat && !$inFilteredList): ?>
    <div class="chat-selection-note">
        <span>Đang mở hội thoại #<?= e($chat['id']) ?> (đã rời hàng chờ chưa nhận).</span>
        <a href="<?= e(url($base . '?tab=chat&id=' . $chat['id'])) ?>">Xem trong Tất cả ›</a>
    </div>
<?php endif; ?>
</section>
<?php if ($chat): $person=$people[$chat['customer_id']] ?? []; $own=$chat['assigned_staff_id']===$user['id']; ?>
<section class="retail-panel"><h2><?= e($person['full_name'] ?? $chat['guest_name']) ?></h2><div class="desk-messages" role="log" aria-label="Tin nhắn"><?php foreach ($messages as $m): ?><p class="<?= $m['sender_type']==='staff'?'outgoing':'' ?>"><span><?= e($m['message']) ?></span><small><?= e(format_datetime($m['created_at'])) ?></small></p><?php endforeach; ?></div>
<?php if ($chat['status']==='open'): ?><form method="post" class="desk-form" action="<?= e($chatQuery(['id' => $chat['id']])) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= e($chat['id']) ?>"><input type="hidden" name="filter" value="<?= e($filter) ?>">
<?php if (!$chat['assigned_staff_id']): ?><button class="btn-apple" name="action" value="assign">Nhận hội thoại</button><?php elseif ($own): ?><label>Tin nhắn<textarea class="form-control" rows="2" name="text" required maxlength="1000"></textarea></label><div><button class="btn-apple" name="action" value="send">Gửi tin</button> <button class="subtle-button danger-outline-btn" name="action" value="close" formnovalidate>Đóng hội thoại</button></div><?php else: ?><p>Đang do <?= e($people[$chat['assigned_staff_id']]['full_name']) ?> phụ trách.</p><?php endif; ?></form><?php else: ?><p>Hội thoại đã đóng.</p><?php endif; ?></section>
<aside class="retail-panel"><h2>Hồ sơ khách</h2><dl><?php foreach (['Họ tên'=>$person['full_name'] ?? $chat['guest_name'],'Điện thoại'=>$person['phone'] ?? $chat['guest_phone'],'Email'=>$person['email'] ?? null] as $label=>$val): ?><dt><?= e($label) ?></dt><dd><?= e($val ?: 'Chưa cung cấp') ?></dd><?php endforeach; ?></dl></aside>
<?php else: ?>
<section class="retail-panel chat-empty-pane"><p class="empty-state">Chọn một hội thoại hoặc chuyển sang bộ lọc Tất cả để xem chi tiết.</p></section>
<?php endif; ?></div><?php endif; ?>
