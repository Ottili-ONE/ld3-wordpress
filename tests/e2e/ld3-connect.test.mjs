// Both sides of the connection together: this plugin in a real WordPress and LD3's real server (LD3_REPO=/path/to/ld3)
// with its fake Platform sign-in and without a database. Everything between the two goes over HTTP.
import assert from 'node:assert/strict';
import { join } from 'node:path';
import { before, test } from 'node:test';
import { SITE, call, e2e, signIn } from './site.mjs';

// LD3 only talks to public https addresses, also in tests. This stands in for the TLS proxy in front of a real website.
const PUBLIC = 'https://wp.example.org';
const throughProxy = (url, options) => fetch(String(url).startsWith(`${PUBLIC}/`) ? SITE + String(url).slice(PUBLIC.length) : url, options);
const viaProxy = (request) => Buffer.from(Buffer.from(request, 'base64url').toString('utf8').replaceAll(SITE, PUBLIC).replaceAll(SITE.replaceAll('/', '\\/'), PUBLIC)).toString('base64url');

const skip = !process.env.LD3_REPO && 'LD3_REPO is not set';
let admin;
before(async () => { if (!skip) { await e2e.plugins(); admin = await signIn(); } });

test('connect in WordPress, approve in LD3, control LD3 from WordPress, disconnect', { skip }, async (t) => {
  const helpers = join(process.env.LD3_REPO, 'apps/shell/server/test');
  const { startStack } = await import(join(helpers, 'helpers.mjs'));
  const { PROJECTS } = await import(join(helpers, 'fake-platform.mjs'));
  const project = PROJECTS[0].project_id;
  const rows = new Map();
  const connections = [];
  const ok = (body, status = 200) => ({ status, body, headers: {} });
  let pilot = { project_id: project, enabled: false, theme: 'Gerolzhofen', per_day: 2, every_minutes: 60, start_time: null, timezone: 'Europe/Berlin', weekdays_only: false, auto_publish: false, paused_at: null, revision: 1, stats: {} };
  const ld3 = await startStack({
    env: { LD3_SECRET_STORE_KEY: 'c'.repeat(64) }, fetchImpl: throughProxy, lookup: async () => [{ address: '93.184.216.34', family: 4 }], platform: { projects: PROJECTS },
    domain: {
      channelSecrets: { available: true, loadCompany: async () => {}, get: (c, r) => rows.get(c + r) ?? null, set: async (c, r, v) => { rows.set(c + r, v); }, remove: async (c, r) => { rows.delete(c + r); } },
      answers: {
        'GET /publishing/connections': () => ok({ connections, has_more: false }),
        'POST /publishing/connections': ({ body }) => { connections.push({ id: 'con_0123456789ABCDEF', state: 'active', ...body }); return ok({ connection: connections[0] }, 201); },
        'POST /publishing/connections/con_0123456789ABCDEF/state': ({ body }) => { connections[0].state = body.state; return ok({ connection: connections[0] }); },
        'GET /pipeline/runs': ok({ items: [] }),
        'POST /pipeline/runs': ok({ pipeline_run_id: 'prun_0123456789ABCDEF', status: 'running', current_stage: 'discover' }, 201),
        'GET /pipeline/autopilot': () => ok({ item: pilot, limits: {} }),
        'PUT /pipeline/autopilot': ({ body }) => { pilot = { ...pilot, ...body, revision: pilot.revision + 1 }; return ok({ item: pilot }); },
      },
    },
  });
  t.after(() => ld3.close());

  const started = await admin.call('POST', '/ld3/v1/admin/connect', { body: { origin: ld3.base } });
  assert.equal(started.status, 200, started.text);
  const target = new URL(started.json.url);
  // Signed out, LD3 keeps the request across its sign-in.
  const door = await fetch(target, { redirect: 'manual' });
  assert.equal(new URL(door.headers.get('location'), ld3.base).searchParams.get('return_to'), target.pathname + target.search);

  const cookie = (await ld3.signIn()).split(';')[0];
  assert.equal((await ld3.get(`/api/channels/wordpress/authorize?request=${target.searchParams.get('request')}`, cookie)).status, 422, 'a website without https is refused');
  const request = viaProxy(target.searchParams.get('request'));
  const shown = await (await ld3.get(`/api/channels/wordpress/authorize?request=${request}`, cookie)).json();
  assert.deepEqual([shown.site.url, shown.site.name, shown.allowed, shown.ready], [PUBLIC, 'Müller & Söhne', true, true], JSON.stringify(shown));
  const approved = await ld3.post('/api/channels/wordpress/authorize', cookie, { request });
  const answer = await approved.json();
  assert.equal(approved.status, 200, JSON.stringify(answer));

  const back = new URL(answer.return_url);
  assert.match((await admin.page(back.pathname + back.search)).text, /"returned":"connected"/);
  const { link } = (await admin.call('GET', '/ld3/v1/admin/state')).json;
  assert.equal(link.origin, ld3.base);
  assert.deepEqual([connections[0].kind, connections[0].name, connections[0].configuration.endpoint_url], ['wordpress', 'Müller & Söhne', PUBLIC]);
  const key = [...rows.values()].find((value) => /^ld3:[A-Za-z0-9]{48}$/.test(value));
  assert.equal((await call('GET', '/wp/v2/users/me', { key })).status, 200, 'what LD3 stored opens the website');

  const seen = (await admin.call('GET', '/ld3/v1/admin/overview?fresh=1')).json;
  assert.deepEqual([seen.state, seen.projects[0].name, seen.projects[0].autopilot.enabled, seen.connection.mode], ['ready', 'Stadtmagazin', false, 'draft_first'], JSON.stringify(seen));
  const article = await admin.call('POST', '/ld3/v1/admin/articles', { body: { project_id: project, topic: 'Radweg am Main', sources: 'https://example.org/a' } });
  assert.deepEqual([article.status, article.json.url], [200, `${ld3.base}/articles/prun_0123456789ABCDEF`], article.text);
  assert.equal((await admin.call('POST', '/ld3/v1/admin/autopilot', { body: { project_id: project, enabled: true } })).status, 200);
  assert.deepEqual([pilot.enabled, pilot.theme, pilot.per_day], [true, 'Gerolzhofen', 2]);

  const sessions = ld3.server.sessions.list();
  const person = sessions[0];
  ld3.server.sessions.destroy(person.id);
  const asleep = await admin.call('POST', '/ld3/v1/admin/autopilot', { body: { project_id: project, enabled: false } });
  assert.deepEqual([asleep.status, asleep.json.code], [409, 'ld3_sign_in_required'], asleep.text);
  assert.equal(pilot.enabled, true);

  await ld3.signIn();
  const ended = await admin.call('POST', '/ld3/v1/admin/disconnect');
  assert.deepEqual([ended.json.told_ld3, connections[0].state], [true, 'revoked']);
  assert.equal((await call('GET', '/wp/v2/users/me', { key })).status, 401);
});
