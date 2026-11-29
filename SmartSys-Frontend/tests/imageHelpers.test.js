import assert from 'node:assert/strict';
import test from 'node:test';
import { buildImageUrl, getImageUrl } from '../src/utils/helpers/imageHelpers.js';

test('getImageUrl resolves relative uploaded logos outside the API route prefix', () => {
  assert.equal(
    buildImageUrl('uploads/logos/logo_123.png', '/api/v1'),
    '/uploads/logos/logo_123.png',
  );
  assert.equal(
    buildImageUrl('uploads/logos/logo_123.png', 'https://api.example.test/api/v1'),
    'https://api.example.test/uploads/logos/logo_123.png',
  );
});

test('getImageUrl preserves absolute URLs and empty values', () => {
  assert.equal(getImageUrl('https://cdn.example.test/logo.png'), 'https://cdn.example.test/logo.png');
  assert.equal(getImageUrl(null), null);
});
