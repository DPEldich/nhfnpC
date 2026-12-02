async function apiFetch(path, options = {}) {
  const endpoint = new URL(path, document.baseURI);
  if (endpoint.origin !== location.origin) throw new Error('Địa chỉ API không hợp lệ.');
  const headers = new Headers(options.headers);
  headers.set('Accept', 'application/json');
  headers.set('X-CSRF-Token', document.querySelector('meta[name="csrf-token"]')?.content || '');
  const response = await fetch(endpoint, { ...options, headers, credentials: 'same-origin' });
  const envelope = await response.json();
  if (!response.ok || !envelope.ok) {
    const error = new Error(envelope.message || 'Không thể tải dữ liệu.');
    error.errors = envelope.errors;
    error.status = response.status;
    throw error;
  }
  return envelope;
}
