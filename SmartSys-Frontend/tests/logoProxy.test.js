import assert from 'node:assert/strict';
import test from 'node:test';
import { onRequest } from '../functions/uploads/logos/[[path]].js';

test('logo proxy serves stored files from the backend public uploads path', async () => {
  const originalFetch = globalThis.fetch;
  let forwardedRequest;
  globalThis.fetch = async (input, init) => {
    forwardedRequest = { url: String(input), init };
    return new Response('image-data', { status: 200, headers: { 'Content-Type': 'image/png' } });
  };

  try {
    const response = await onRequest({
      request: new Request('https://app.example.test/uploads/logos/logo_123.png'),
      env: { BACKEND_URL: 'https://api.example.test/' },
    });

    assert.equal(response.status, 200);
    assert.equal(await response.text(), 'image-data');
    assert.equal(forwardedRequest.url, 'https://api.example.test/uploads/logos/logo_123.png');
  } finally {
    globalThis.fetch = originalFetch;
  }
});

test('logo proxy rejects unsupported methods and unsafe file names', async () => {
  const methodResponse = await onRequest({
    request: new Request('https://app.example.test/uploads/logos/logo.png', { method: 'POST' }),
    env: { BACKEND_URL: 'https://api.example.test' },
  });
  const pathResponse = await onRequest({
    request: new Request('https://app.example.test/uploads/logos/%2e%2e'),
    env: { BACKEND_URL: 'https://api.example.test' },
  });

  assert.equal(methodResponse.status, 405);
  assert.equal(pathResponse.status, 404);
});
