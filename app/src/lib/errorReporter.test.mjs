import test from 'node:test';
import assert from 'node:assert/strict';
import { maskText, maskPath, parseDsn, buildEvent } from './errorReporter.js';

test('masks emails, long numbers and tokens', () => {
  const m = maskText('fail for asha@example.com phone 9876543210 key ' + 'a'.repeat(40));
  assert.ok(!m.includes('asha@') && !m.includes('9876543210') && !m.includes('aaaa'));
  assert.match(m, /\[email\]/);
});
test('path ids masked, query never included', () => {
  assert.equal(maskPath('/tests/123/attempt/45'), '/tests/{id}/attempt/{id}');
  const e = buildEvent(new Error('boom'), { pathname: '/t/12' });
  assert.equal(e.request.url, '/t/{id}');
  assert.ok(!e.request.url.includes('?') && !('query_string' in e.request));
});
test('parseDsn', () => {
  assert.deepEqual(parseDsn('https://abc@errors.vinstitution.com/19'), { key: 'abc', project: '19', origin: 'https://errors.vinstitution.com' });
  assert.equal(parseDsn(''), null);
  assert.equal(parseDsn('nonsense'), null);
});
test('event has frames and masked message', () => {
  const e = buildEvent(new Error('bad answer for me@x.in'));
  assert.equal(e.exception.values[0].value, 'bad answer for [email]');
  assert.ok(e.exception.values[0].stacktrace.frames.length > 0);
});
