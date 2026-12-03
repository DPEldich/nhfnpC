const thumbnail = document.querySelector('#thumbnail');
thumbnail?.addEventListener('change', () => {
  document.querySelector('#thumb-preview').src = thumbnail.selectedOptions[0].dataset.src;
});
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
        stamp.textContent = m.created_at;
        p.append(stamp); log?.append(p);
      }
      if (log && last < data.messages.length) log.scrollTop = log.scrollHeight;
      last = data.messages.length;
    } catch { /* Retry on the next poll. */ }
    finally { reading = false; }
  }, 5000);
}
