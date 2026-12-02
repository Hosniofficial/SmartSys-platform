import assert from 'node:assert/strict';
import test from 'node:test';
import { isSettingEnabled } from '../src/utils/validators/settings.js';
import { fetchSetupCompletion } from '../src/utils/setupStatus.js';

test('database setup-completion flags treat zero as incomplete and one as complete', () => {
  assert.equal(isSettingEnabled(0), false);
  assert.equal(isSettingEnabled('0'), false);
  assert.equal(isSettingEnabled(false), false);
  assert.equal(isSettingEnabled(1), true);
  assert.equal(isSettingEnabled('1'), true);
  assert.equal(isSettingEnabled(true), true);
});

test('setup status redirects only when the server confirms setup is incomplete', async () => {
  const complete = await fetchSetupCompletion(async () => ({
    data: { data: { tenant: { isSetupComplete: 1 } } }
  }));
  const incomplete = await fetchSetupCompletion(async () => ({
    data: { data: { tenant: { isSetupComplete: 0 } } }
  }));
  const unknown = await fetchSetupCompletion(async () => ({
    data: { data: { tenant: {} } }
  }));

  assert.deepEqual(complete, { state: 'complete' });
  assert.deepEqual(incomplete, { state: 'incomplete' });
  assert.deepEqual(unknown, { state: 'unknown' });
});

test('setup status timeouts are unavailable, not proof setup is incomplete', async () => {
  const timeout = Object.assign(new Error('timeout'), { code: 'ECONNABORTED' });
  const result = await fetchSetupCompletion(async () => {
    throw timeout;
  });

  assert.equal(result.state, 'unavailable');
  assert.equal(result.error, timeout);
});
