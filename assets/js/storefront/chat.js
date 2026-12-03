(() => {
  const widget = document.querySelector('.chat-widget');
  const panel = widget.querySelector('.chat-panel');
  const launcher = widget.querySelector('.chat-launcher');
  const emptyState = widget.querySelector('#chat-empty');
  const log = widget.querySelector('.chat-log');
  const status = widget.querySelector('.chat-status');
  const form = widget.querySelector('form');
  let interval;
  let lastId = 0;
  let thread = null;
  function syncEmpty() {
    if (emptyState) emptyState.hidden = log.children.length > 0;
  }
  function append(items) {
    if (items.length && thread !== items[0].conversation_id) {
      thread = items[0].conversation_id;
      log.replaceChildren();
      lastId = 0;
    }
    for (const item of items) {
      if (item.id <= lastId) continue;
      const message = document.createElement('p');
      message.className = item.sender_type;
      message.textContent = item.message;
      log.append(message);
      log.scrollTop = log.scrollHeight;
      lastId = item.id;
    }
    syncEmpty();
  }
  async function refresh() {
    try {
      const { data } = await apiFetch(widget.dataset.endpoint);
      append(data.items);
      if (status.textContent === 'Chưa tải được hội thoại.') status.textContent = '';
    } catch { status.textContent = 'Chưa tải được hội thoại.'; }
  }
  function toggle(open) {
    panel.hidden = !open;
    launcher.setAttribute('aria-expanded', String(open));
    clearInterval(interval);
    if (open) {
      refresh();
      interval = setInterval(refresh, 5000);
      form.elements.message.focus();
    } else {
      launcher.focus();
    }
  }
  launcher.addEventListener('click', () => toggle(panel.hidden));
  widget.querySelector('[data-chat-close]').addEventListener('click', () => toggle(false));
  widget.addEventListener('keydown', event => { if (event.key === 'Escape') toggle(false); });
  form.addEventListener('submit', async event => {
    event.preventDefault();
    const input = form.elements.message;
    if (!input.value.trim() || form.querySelector('button').disabled) return;
    form.querySelector('button').disabled = true;
    const sent = input.value;
    try {
      const { data } = await apiFetch(widget.dataset.endpoint, {
        method: 'POST', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ message: sent })
      });
      append(data.items);
      if (input.value === sent) input.value = '';
      status.textContent = '';
      input.focus();
    } catch (error) { status.textContent = error.message; }
    finally { form.querySelector('button').disabled = false; }
  });
})();
