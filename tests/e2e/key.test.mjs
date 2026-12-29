// The access key against a real WordPress: who it signs in, and what it may and may not do.
import assert from 'node:assert/strict';
import { before, test } from 'node:test';
import { all, call, e2e, signIn } from './site.mjs';

let admin;
before(async () => { await e2e.plugins(); admin = await signIn(); });

const newKey = async () => (await admin.call('POST', '/ld3/v1/admin/key')).json;

test('a key made by hand signs LD3 in as the person who made it', async () => {
  const made = await newKey();
  assert.equal(made.user, 'ld3');
  assert.match(made.key, /^[A-Za-z0-9]{48}$/);
  const me = await call('GET', '/wp/v2/users/me?context=edit', { key: made.key });
  assert.equal(me.status, 200, me.text);
  assert.equal(me.json.capabilities.edit_posts, true);
  // LD3 stores `ld3:<key>`; some callers send Basic, and some hosts drop the header; every spelling arrives.
  await all([
    [200, { key: `ld3:${made.key}` }],
    [200, { headers: { authorization: `Basic ${Buffer.from(`ld3:${made.key}`).toString('base64')}` } }],
    [200, { headers: { 'x-ld3-token': made.key } }],
    [401, { key: 'x'.repeat(48) }],
  ], async ([status, options]) => assert.equal((await call('GET', '/wp/v2/users/me', options)).status, status, JSON.stringify(options)));
  const [state, stored] = await Promise.all([admin.call('GET', '/ld3/v1/admin/state'), e2e.option('ld3_connector_key')]);
  assert.ok(!JSON.stringify(state.json).includes(made.key), 'the key is shown once');
  assert.ok(!JSON.stringify(stored).includes(made.key), 'only a hash is stored');
  const next = await newKey();
  assert.equal((await call('GET', '/wp/v2/users/me', { key: made.key })).status, 401, 'a new key ends the old one');
  assert.equal((await call('GET', '/wp/v2/users/me', { key: next.key })).status, 200);
});

test('the key opens only what LD3 needs, although its person is an administrator', async () => {
  const { key } = await newKey();
  await all([['GET', '/wp/v2/users?context=edit'], ['GET', '/wp/v2/plugins'], ['GET', '/wp/v2/templates'], ['GET', '/wp-site-health/v1/directory-sizes'], ['GET', '/ld3/v1/admin/state'], ['POST', '/ld3/v1/admin/key'], ['POST', '/ld3/v1/link']], async ([method, path]) => {
    const answer = await call(method, path, { key, ...(method === 'POST' ? { body: { link_token: 'x' } } : {}) });
    assert.ok([401, 403].includes(answer.status), `${method} ${path} answered ${answer.status}`);
  });
  // The batch route answers everybody; what counts is that the key signs nobody in for the requests inside.
  const batch = await call('POST', '/batch/v1', { key, body: { requests: [{ method: 'POST', path: '/wp/v2/posts', body: { title: 'Durch die Hintertür' } }] } });
  assert.deepEqual(batch.json.responses.map((answer) => answer.status), [401]);
  const post = await call('POST', '/wp/v2/posts', { key, body: { title: 'Bleibt', status: 'draft' } });
  assert.equal(post.status, 201);
  for (const headers of [{}, { 'x-http-method-override': 'DELETE' }]) {
    const gone = await call(headers['x-http-method-override'] ? 'POST' : 'DELETE', `/wp/v2/posts/${post.json.id}?force=true`, { key, headers });
    assert.equal(gone.status, 403, 'LD3 cannot delete content');
    assert.equal(gone.json.code, 'ld3_delete_not_allowed');
  }
  assert.equal((await call('POST', `/wp/v2/posts/${post.json.id}`, { key, body: { status: 'trash' } })).status, 400, 'nor move it to the trash');
  assert.equal((await call('POST', '/wp/v2/settings', { key, body: { description: 'Neu' } })).json.description, 'Neu');
  const settings = await call('POST', '/wp/v2/settings', { key, body: { email: 'evil@example.org' } });
  assert.equal(settings.status, 403, 'the admin e-mail is out of reach');
});

test('the page routes need an administrator', async () => {
  assert.equal((await call('GET', '/ld3/v1/admin/state')).status, 401);
  await e2e.user('redakteurin', 'geheim-123', 'editor');
  const editor = await signIn('redakteurin', 'geheim-123');
  assert.equal((await editor.call('GET', '/ld3/v1/admin/state')).status, 403);
  assert.equal((await editor.call('POST', '/ld3/v1/admin/key')).status, 403);
});

test('what LD3 reads about the website', async () => {
  const { key } = await newKey();
  const [types, taxonomies, authors, about] = (await all(['content-types', 'taxonomies', 'authors', 'capabilities'], (path) => call('GET', `/ld3/v1/${path}`, { key }))).map((answer) => answer.json);
  assert.ok(types.some((type) => type.slug === 'post' && type.rest_base === 'posts' && type.can.publish));
  assert.ok(taxonomies.some((row) => row.slug === 'category' && row.can.assign_terms));
  assert.equal(authors[0].is_current, true);
  assert.equal(about.connector.version, '1.0.0-beta.1');
  assert.deepEqual(about.bridges.map((bridge) => bridge.id), ['seo', 'events-calendar', 'siteorigin', 'demo']);

  const pack = `pkg_${Date.now()}`;
  assert.equal((await call('GET', `/ld3/v1/publications/lookup?package_id=${pack}`, { key })).json.found, false);
  const post = await call('POST', '/wp/v2/posts', { key, body: { title: 'Aus LD3', status: 'draft', content: `<p>Text</p>\n<!-- ld3:job-${pack} -->`, meta: { ld3_package_id: pack, ld3_version_id: 'ver_1' } } });
  assert.equal(post.json.meta.ld3_package_id, pack);
  const found = (await call('GET', `/ld3/v1/publications/lookup?package_id=${pack}`, { key })).json;
  assert.deepEqual([found.found, found.version_id, found.post.id], [true, 'ver_1', post.json.id]);
  const listed = (await admin.call('GET', '/ld3/v1/admin/state')).json.posts;
  assert.ok(listed.some((row) => row.id === post.json.id && row.title === 'Aus LD3'), 'the page lists what came from LD3');
  assert.match((await admin.page('/wp-admin/edit.php')).text, /post-state['"]>LD3</, 'the list of posts names LD3');
});

test('a 0.2.0 connection survives the update', async () => {
  const { key } = await newKey();
  const { hash, user_id: user } = await e2e.option('ld3_connector_key');
  assert.equal(hash.length, 64);
  // 0.2.0 stored wp_hash_password(key) under these names. `$P$`/`$wp$` hashes cannot be made here, so WordPress makes one.
  const legacy = (await call('POST', '/ld3-e2e/v1/hash', { body: { text: key } })).json.hash;
  await e2e.forget('ld3_connector_key');
  await e2e.option('ld3_connector_token_hash', legacy);
  await e2e.option('ld3_connector_token_user_id', user);
  await e2e.option('ld3_connector_origin', 'https://wordpress.ld3.ottili.one');
  await e2e.forget('ld3_connector_schema');
  assert.equal((await call('GET', '/wp/v2/users/me', { key })).status, 200);
  assert.equal((await e2e.option('ld3_connector_key')).algo, 'sha256', 'the hash is brought to the current form on first use');
  assert.equal(await e2e.option('ld3_connector_token_hash'), null);
  assert.equal((await admin.call('GET', '/ld3/v1/admin/state')).json.origin, '', 'the address that never existed is dropped');
});

test('the self-check sees the Authorization header arrive', async () => {
  const { checks, facts } = (await admin.call('GET', '/ld3/v1/admin/diagnostics')).json;
  assert.equal(checks.find((row) => row.id === 'header').state, 'ok');
  assert.equal(checks.find((row) => row.id === 'address').state, 'error', 'this test website only runs on this machine');
  assert.equal(facts.plugin_version, '1.0.0-beta.1');
  if (/^\d/.test(process.env.WP ?? '')) assert.ok(facts.wordpress_version.startsWith(process.env.WP), `WordPress ${facts.wordpress_version} is not the version under test`);
});

test('uninstalling removes every setting and credential, but no post', async () => {
  const { key } = await newKey();
  const pack = `pkg_${Date.now()}`;
  const post = await call('POST', '/wp/v2/posts', { key, body: { title: 'Bleibt hier', status: 'publish', meta: { ld3_package_id: pack } } });
  const { left } = (await call('POST', '/ld3-e2e/v1/uninstall')).json;
  assert.deepEqual(left, []);
  assert.equal((await call('GET', '/wp/v2/users/me', { key })).status, 401);
  assert.equal((await admin.call('GET', `/wp/v2/posts/${post.json.id}?context=edit`)).json.meta.ld3_package_id, pack);
});
