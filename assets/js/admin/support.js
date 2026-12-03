const thumbnail = document.querySelector('#thumbnail');
thumbnail?.addEventListener('change', () => {
  const preview = document.querySelector('#thumb-preview');
  const src = thumbnail.selectedOptions[0].dataset.src;
  delete preview.dataset.opaque;
  preview.src = src;
});
function formatDateTimeVn(raw) {
  const m = /^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/.exec(String(raw || ''));
  return m ? `${m[3]}/${m[2]}/${m[1]} · ${m[4]}:${m[5]}` : String(raw || '');
}
const chat = document.querySelector('.desk-chat');
if (chat) {
  const log = chat.querySelector('[role=log]');
  if (log) log.scrollTop = log.scrollHeight;
  let last = log?.children.length || 0;
  let reading = false;
  setInterval(async () => {
    if (document.hidden || reading) return;
    reading = true;
    try {
      const {data} = await apiFetch(chat.dataset.poll);
      if (data.version !== chat.dataset.version && !chat.querySelector('textarea')?.value) {
        location.reload();
        return;
      }
      for (const m of data.messages.slice(last)) {
        const p = document.createElement('p'), stamp = document.createElement('small');
        p.textContent = m.message;
        if (m.sender_type === 'staff') p.className = 'outgoing';
        stamp.textContent = formatDateTimeVn(m.created_at);
        p.append(stamp); log?.append(p);
      }
      if (log && last < data.messages.length) log.scrollTop = log.scrollHeight;
      last = data.messages.length;
    } catch { /* Retry on the next poll. */ }
    finally { reading = false; }
  }, 5000);
}
