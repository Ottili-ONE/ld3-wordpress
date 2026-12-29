// The first-run assistant: progress is administrator-scoped and completion requires a configured credential.
import assert from 'node:assert/strict';
import { before, test } from 'node:test';
import { call, e2e, signIn } from './site.mjs';

let admin;
let secondAdmin;

before(async () => {
  await e2e.plugins();
  await e2e.user('onboarding-second-admin', 'onboarding-secret-123', 'administrator');
  admin = await signIn();
  secondAdmin = await signIn('onboarding-second-admin', 'onboarding-secret-123');
  // Start from a genuinely unconfigured site, regardless of earlier test files.
  await admin.call('POST', '/ld3/v1/admin/disconnect');
});

test('onboarding progress is persisted per administrator and cannot finish without a connection', async () => {
  const initial = await admin.call('GET', '/ld3/v1/admin/state');
  assert.equal(initial.status, 200, initial.text);
  assert.deepEqual(initial.json.onboarding, { step: 0, completed: false, completed_at: null });

  const dashboardBefore = await admin.page('/wp-admin/index.php');
  assert.equal(dashboardBefore.status, 200, dashboardBefore.text.slice(0, 500));
  assert.match(dashboardBefore.text, /Connect this website to LD3/, 'the admin dashboard points new users to setup');
  const editorPage = await admin.page('/wp-admin/edit.php');
  assert.doesNotMatch(editorPage.text, /Connect this website to LD3/, 'the reminder is scoped to the dashboard');

  const preflight = await admin.call('GET', '/ld3/v1/admin/preflight');
  assert.equal(preflight.status, 200, preflight.text);
  assert.deepEqual(preflight.json.checks.map((row) => row.id), ['address', 'header']);
  assert.ok(preflight.json.checks.every((row) => ['ok', 'warning', 'error'].includes(row.state)));
  assert.equal(preflight.json.checks.find((row) => row.id === 'header').state, 'ok', 'the Authorization header reaches WordPress');
  assert.equal((await call('GET', '/ld3/v1/admin/preflight')).status, 401, 'preflight is only available to a signed-in administrator');

  const moved = await admin.call('POST', '/ld3/v1/admin/onboarding/progress', { body: { step: 3 } });
  assert.equal(moved.status, 200, moved.text);
  assert.deepEqual(moved.json.onboarding, { step: 3, completed: false, completed_at: null });

  const other = await secondAdmin.call('GET', '/ld3/v1/admin/state');
  assert.equal(other.status, 200, other.text);
  assert.deepEqual(other.json.onboarding, { step: 0, completed: false, completed_at: null }, 'another administrator starts their own setup');

  const manual = await secondAdmin.call('POST', '/ld3/v1/admin/key');
  assert.equal(manual.status, 200, manual.text);
  assert.deepEqual(manual.json.state.onboarding, { step: 1, completed: false, completed_at: null }, 'creating a manual key does not skip first-run onboarding');

  const invalid = await admin.call('POST', '/ld3/v1/admin/onboarding/progress', { body: { step: 5 } });
  assert.equal(invalid.status, 400, invalid.text);

  const refused = await admin.call('POST', '/ld3/v1/admin/onboarding/complete');
  assert.equal(refused.status, 409);
  assert.equal(refused.json.code, 'ld3_not_linked');

  const issued = await admin.call('POST', '/ld3/v1/admin/key');
  assert.equal(issued.status, 200, issued.text);
  const unused = await admin.call('POST', '/ld3/v1/admin/onboarding/complete');
  assert.equal(unused.status, 409, 'an issued but unused key is not a completed connection');
  const verified = await call('GET', '/wp/v2/users/me?context=edit', { key: issued.json.key });
  assert.equal(verified.status, 200, verified.text);
  const completed = await admin.call('POST', '/ld3/v1/admin/onboarding/complete');
  assert.equal(completed.status, 200, completed.text);
  assert.equal(completed.json.onboarding.step, 5);
  assert.equal(completed.json.onboarding.completed, true);
  assert.ok(completed.json.onboarding.completed_at > 0);

  const dashboardAfter = await admin.page('/wp-admin/index.php');
  assert.doesNotMatch(dashboardAfter.text, /Connect this website to LD3/, 'the setup reminder disappears when setup is complete');

  const ignored = await admin.call('POST', '/ld3/v1/admin/onboarding/progress', { body: { step: 1 } });
  assert.equal(ignored.json.onboarding.completed, true, 'completed onboarding cannot be reopened by a stale tab');
  assert.equal(ignored.json.onboarding.step, 5);
});
