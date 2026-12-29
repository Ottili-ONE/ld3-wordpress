// The one-click connection against a real WordPress, with a stand-in for LD3, and the controls that use it.
import assert from 'node:assert/strict';
import { createServer } from 'node:http';
import { before, test } from 'node:test';
import { SITE, call, e2e, signIn } from './site.mjs';

let admin;
before(async () => { admin = await signIn(); });

const newKey = async () => (await admin.call('POST', '/ld3/v1/admin/key')).json;

/** LD3's side of the handshake, as apps/shell/server/routes/wordpress-link.mjs answers it. */
async function fakeLd3() {
  const seen = [];
  const answers = { 'GET /connector': [200, { service: 'ld3', connector: 1, connect_path: '/auth/connect' }] };
  const server = createServer(async (req, res) => {
    let text = '';
    for await (const chunk of req) text += chunk;
    const path = req.url.replace('/wp-json/ld3/v1', '');
    seen.push({ method: req.method, path, token: req.headers.authorization ?? null, key: req.headers['idempotency-key'] ?? null, body: text ? JSON.parse(text) : null });
    const [status, body] = answers[`${req.method} ${path}`] ?? [404, { code: 'not_found' }];
    res.writeHead(status, { 'content-type': 'application/json' }).end(JSON.stringify(body));
  });
  await new Promise((done) => server.listen(0, '127.0.0.1', done));
  return { origin: `http://127.0.0.1:${server.address().port}`, seen, answers, close: () => new Promise((done) => { server.closeAllConnections(); server.close(done); }) };
}
const LINK = `ld3:co_0123456789ABCDEF.con_0123456789ABCDEF.${'a'.repeat(24)}.${'b'.repeat(64)}`;

test('one click: state, pending key, link, and only then a connection', async (t) => {
  const ld3 = await fakeLd3(); t.after(ld3.close);
  const old = await newKey();

  const started = await admin.call('POST', '/ld3/v1/admin/connect', { body: { origin: `${ld3.origin}/articles?x=1` } });
  assert.equal(started.status, 200, started.text);
  const target = new URL(started.json.url);
  assert.equal(`${target.origin}${target.pathname}`, `${ld3.origin}/auth/connect`);
  const request = JSON.parse(Buffer.from(target.searchParams.get('request'), 'base64url').toString('utf8'));
  assert.deepEqual([request.v, request.site_url, request.site_name], [1, SITE, 'Müller & Söhne']);
  assert.ok(request.redirect_uri.startsWith(`${SITE}/wp-admin/admin.php?page=ld3-connector`));

  assert.equal((await call('POST', '/ld3/v1/token', { body: { state: 'falsch'.repeat(8) } })).status, 400);
  // Two requests at once: the state is worth one key.
  const spent = await Promise.all([1, 2].map(() => call('POST', '/ld3/v1/token', { body: { state: request.state } })));
  assert.deepEqual(spent.map((answer) => answer.status).sort(), [200, 400]);
  const grant = spent.find((answer) => answer.status === 200);
  assert.equal(grant.headers.get('cache-control'), 'no-store');
  const key = grant.json.token;
  assert.match(key, /^ld3:[A-Za-z0-9]{48}$/);

  assert.equal((await call('GET', '/wp/v2/users/me?context=edit', { key })).status, 200, 'LD3 can check the key');
  // 401 from WordPress, or 403 from the plugin when another plugin asks for the current user early.
  assert.ok([401, 403].includes((await call('POST', '/wp/v2/posts', { key, body: { title: 'Zu früh' } })).status), 'a pending key cannot write');
  assert.equal((await call('GET', '/wp/v2/posts?status=draft', { key: old.key })).status, 200, 'the old connection still works');

  assert.equal((await call('POST', '/ld3/v1/link', { key, body: { link_token: 'unsinn' } })).status, 400);
  assert.equal((await call('POST', '/ld3/v1/link', { key, body: { link_token: LINK, company_name: 'Steigerwald <b>News</b>', person_name: 'Willi' } })).status, 200);
  assert.equal((await call('POST', '/wp/v2/posts', { key, body: { title: 'Jetzt', status: 'draft' } })).status, 201);
  assert.equal((await call('GET', '/wp/v2/users/me', { key: old.key })).status, 401, 'now the old key is gone');

  const back = await admin.page(`/wp-admin/admin.php?page=ld3-connector&ld3_state=${request.state}&ld3_result=connected`);
  assert.match(back.text, /"returned":"connected"/);
  assert.match((await admin.page(`/wp-admin/admin.php?page=ld3-connector&ld3_state=${request.state}&ld3_result=connected`)).text, /"returned":"failed"/, 'the message comes once');
  const { link } = (await admin.call('GET', '/ld3/v1/admin/state')).json;
  assert.deepEqual([link.company_name, link.person_name, link.origin, link.readable], ['Steigerwald News', 'Willi', ld3.origin, true]);
  assert.ok(!back.text.includes(LINK) && !JSON.stringify(await e2e.option('ld3_connector_link')).includes('b'.repeat(64)), 'the link token is stored encrypted and never shown');

  // Control: the link token goes to LD3 and nowhere else, and refusals arrive as sentences.
  ld3.answers['GET /connector/overview'] = [200, { state: 'ready', projects: [] }];
  assert.equal((await admin.call('GET', '/ld3/v1/admin/overview?fresh=1')).json.state, 'ready');
  assert.equal(ld3.seen.at(-1).token, `Bearer ${LINK}`);
  ld3.answers['POST /connector/articles'] = [200, { id: 'prun_1', url: `${ld3.origin}/articles/prun_1` }];
  const article = await admin.call('POST', '/ld3/v1/admin/articles', { body: { project_id: 'proj_1', topic: 'Radweg am Main', sources: 'https://example.org/a\nhttps://example.org/b' } });
  assert.equal(article.status, 200, article.text);
  assert.deepEqual(ld3.seen.at(-1).body, { project_id: 'proj_1', topic: 'Radweg am Main', sources: ['https://example.org/a', 'https://example.org/b'] });
  assert.match(ld3.seen.at(-1).key, /^wp-/);
  assert.equal((await admin.call('POST', '/ld3/v1/admin/articles', { body: { project_id: 'proj_1', topic: 'Radweg', sources: 'keine adresse' } })).status, 400);
  ld3.answers['PUT /connector/autopilot'] = [409, { code: 'conflict', reason_code: 'ld3_sign_in_required' }];
  const refused = await admin.call('POST', '/ld3/v1/admin/autopilot', { body: { project_id: 'proj_1', enabled: true } });
  assert.deepEqual([refused.status, refused.json.code], [409, 'ld3_sign_in_required']);
  ld3.answers['GET /connector/overview'] = [401, { code: 'unauthenticated', reason_code: 'wordpress_token_revoked' }];
  assert.equal((await admin.call('GET', '/ld3/v1/admin/overview?fresh=1')).status, 409, 'a 401 of LD3 must not look like an expired WordPress login');

  ld3.answers['POST /connector/disconnect'] = [200, { disconnected: true }];
  const ended = await admin.call('POST', '/ld3/v1/admin/disconnect');
  assert.deepEqual([ended.json.told_ld3, ended.json.state.link, ended.json.state.key], [true, null, null]);
  assert.equal((await call('GET', '/wp/v2/users/me', { key })).status, 401);
});

test('an address without LD3 is refused before anybody is sent there', async (t) => {
  const ld3 = await fakeLd3(); t.after(ld3.close);
  delete ld3.answers['GET /connector'];
  const answer = await admin.call('POST', '/ld3/v1/admin/connect', { body: { origin: ld3.origin } });
  assert.deepEqual([answer.status, answer.json.code], [409, 'ld3_connect_not_offered']);
  assert.equal((await admin.call('POST', '/ld3/v1/admin/connect', { body: { origin: 'http://example.org' } })).json.code, 'ld3_origin_invalid', 'no plain http outside this machine');
});
