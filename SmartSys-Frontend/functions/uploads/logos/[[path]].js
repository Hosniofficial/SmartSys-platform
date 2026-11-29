// Public logo proxy: uploaded logos are served from the backend's public /uploads directory.
export async function onRequest({ request, env }) {
  const backendUrl = String(env.BACKEND_URL || '').replace(/\/+$/, '');
  if (!backendUrl) {
    return json({ status: 'error', message: 'Backend is not configured' }, 503);
  }

  if (request.method !== 'GET' && request.method !== 'HEAD') {
    return json({ status: 'error', message: 'Method not allowed' }, 405);
  }

  const url = new URL(request.url);
  let filename;
  try {
    filename = decodeURIComponent(url.pathname.slice('/uploads/logos/'.length));
  } catch {
    return json({ status: 'error', message: 'Not found' }, 404);
  }
  if (!/^[A-Za-z0-9_.-]+$/.test(filename) || filename === '.' || filename === '..') {
    return json({ status: 'error', message: 'Not found' }, 404);
  }

  const headers = new Headers();
  for (const name of ['accept', 'if-modified-since', 'if-none-match', 'range']) {
    const value = request.headers.get(name);
    if (value) headers.set(name, value);
  }

  try {
    const response = await fetch(`${backendUrl}/uploads/logos/${encodeURIComponent(filename)}${url.search}`, {
      method: request.method,
      headers,
      redirect: 'manual',
    });
    return new Response(response.body, response);
  } catch {
    return json({ status: 'error', message: 'Backend unreachable' }, 503);
  }
}

function json(payload, status) {
  return new Response(JSON.stringify(payload), {
    status,
    headers: { 'Content-Type': 'application/json' },
  });
}
