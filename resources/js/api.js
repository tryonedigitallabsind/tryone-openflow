const cookie = (name) => decodeURIComponent(document.cookie.split('; ').find((c) => c.startsWith(name + '='))?.split('=')[1] || '');

export async function api(path, { method = 'GET', body } = {}) {
  const res = await fetch(path.startsWith('/') ? path : '/app-api/' + path, {
    method,
    credentials: 'same-origin',
    headers: {
      Accept: 'application/json',
      'X-XSRF-TOKEN': cookie('XSRF-TOKEN'),
      ...(body !== undefined && { 'Content-Type': 'application/json' }),
    },
    body: body !== undefined ? JSON.stringify(body) : undefined,
  });
  const data = await res.json().catch(() => ({}));
  if (!res.ok) {
    const detail = data.errors ? Object.values(data.errors).flat().join(' ') : '';
    const error = new Error([data.message, detail].filter((x, i, a) => x && a.indexOf(x) === i).join(' ') || `Request failed (${res.status})`);
    error.status = res.status;
    throw error;
  }
  return data;
}
