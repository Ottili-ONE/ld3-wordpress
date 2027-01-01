// LD3 Sites against a real WordPress: its own key, reading and changing pages, previews, menus and pictures.
import assert from 'node:assert/strict';
import { createHash } from 'node:crypto';
import { after, before, test } from 'node:test';
import { all, call, e2e, signIn } from './site.mjs';

let admin;
let key;

const sites = (method, path = '', { token = key, body, headers = {} } = {}) => call(method, `/ld3/v1/sites${path}`, { body, headers: { ...(token ? { 'x-ld3-sites-token': token } : {}), ...headers } });
const issue = async () => {
  const answer = await admin.call('POST', '/ld3/v1/admin/sites-key');
  assert.equal(answer.status, 200, answer.text.slice(0, 500));
  return answer.json;
};
const create = async (fields, type = 'pages') => {
  const answer = await admin.call('POST', `/wp/v2/${type}`, { body: { status: 'publish', ...fields } });
  assert.equal(answer.status, 201, answer.text.slice(0, 500));
  return answer.json;
};
const stored = async (id, type = 'pages') => (await admin.call('GET', `/wp/v2/${type}/${id}?context=edit`)).json;
const revisions = async (id) => (await admin.call('GET', `/wp/v2/pages/${id}/revisions?context=edit&per_page=100`)).json;
const meta = async (id, values) => assert.equal((await call('POST', '/ld3-e2e/v1/meta', { body: { id, meta: values } })).status, 200);
const read = async (id) => {
  const answer = await sites('GET', `/pages/${id}`);
  assert.equal(answer.status, 200, answer.text.slice(0, 500));
  return answer.json;
};
const save = (id, body, options = {}) => sites('PUT', `/pages/${id}`, { ...options, body });
const without = async (caps, work) => {
  await e2e.option('ld3_e2e_denied_caps', caps);
  try { return await work(); } finally { await e2e.forget('ld3_e2e_denied_caps'); }
};
const hashOf = (title, content) => createHash('sha256').update(`${title}\0${content}`).digest('hex');
const listed = async () => {
  const rows = [];
  for (let page = 1; page < 20; page += 1) {
    const answer = await sites('GET', `/pages?page=${page}`);
    assert.equal(answer.status, 200, answer.text.slice(0, 500));
    rows.push(...answer.json.pages);
    if (!answer.json.more) break;
  }
  return rows;
};
const fetched = async (url) => {
  const response = await fetch(url, { redirect: 'manual' });
  return { status: response.status, headers: response.headers, text: await response.text() };
};

const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhWpLkwAAAABJRU5ErkJggg==';
const GIF = 'R0lGODlhAQABAIAAAP///wAAACH5BAEAAAAALAAAAAABAAEAAAICRAEAOw==';
// Everything that tends to get lost on the way through WordPress.
const HARD = [
  '<!-- wp:paragraph {"placeholder":"\\u003cb\\u003e \\u0022quoted\\u0022 \\u002d\\u002d"} -->',
  '<p>Müller &amp; Söhne&nbsp;&#8211; „Grüße“ 🚀👩‍👩‍👧 C:\\new\\table \\\\server\\share \\" \\\' $1 %s</p>',
  '<!-- /wp:paragraph -->',
  '',
  '<!-- wp:html -->',
  '<div data-json=\'{"a":"\\n"}\'>a &lt; b &gt; c</div>',
  '<!-- /wp:html -->',
].join('\r\n');

before(async () => {
  await e2e.plugins();
  await e2e.forget('ld3_e2e_denied_caps');
  admin = await signIn();
  key = (await issue()).key;
});
after(async () => { await e2e.forget('ld3_e2e_denied_caps'); });

const ROUTES = [
  ['GET', ''], ['GET', '/pages'], ['GET', '/pages/2'], ['GET', '/menus'],
  ['PUT', '/pages/2', { expected: 'x', content: 'y' }], ['POST', '/pages/2/preview', { content: 'y' }],
  ['POST', '/media', { name: 'a', data: PNG }], ['POST', '/disconnect', {}],
];

test('without its key nobody gets in', async () => {
  await all(ROUTES, async ([method, path, body]) => {
    for (const token of ['', `sites_${'x'.repeat(48)}`, key.slice(0, -1), key.replace('sites_', '')]) {
      const answer = await sites(method, path, { token, body });
      assert.equal(answer.status, 401, `${method} ${path} with "${token.slice(0, 8)}" answered ${answer.status}`);
    }
  });
  assert.equal((await sites('GET', '')).status, 200, 'the right key still works');
});

test('the key of LD3 does not open LD3 Sites, and the key of LD3 Sites opens nothing else', async () => {
  const connector = (await admin.call('POST', '/ld3/v1/admin/key')).json.key;
  assert.equal((await call('GET', '/wp/v2/users/me', { key: connector })).status, 200);
  const spellings = [{ authorization: `Bearer ${connector}` }, { 'x-ld3-token': connector }, { authorization: `Basic ${Buffer.from(`ld3:${connector}`).toString('base64')}` }];
  await all(ROUTES, async ([method, path, body]) => {
    for (const headers of spellings) {
      const answer = await sites(method, path, { token: '', body, headers });
      assert.ok([401, 403].includes(answer.status), `${method} ${path} with the LD3 key answered ${answer.status}`);
    }
    assert.equal((await sites(method, path, { token: connector, body })).status, 401, `${method} ${path}: the LD3 key as Sites key`);
  });
  const token = { 'x-ld3-sites-token': key };
  await all([
    ['GET', '/wp/v2/users/me'], ['GET', '/wp/v2/users?context=edit'], ['GET', '/wp/v2/plugins'], ['GET', '/wp/v2/pages?context=edit'], ['POST', '/wp/v2/pages', { title: 'Nein' }],
    ['POST', '/wp/v2/settings', { title: 'Nein' }], ['GET', '/ld3/v1/content-types'], ['GET', '/ld3/v1/admin/state'], ['POST', '/ld3/v1/admin/sites-key'], ['POST', '/ld3/v1/admin/sites-key/end'], ['POST', '/ld3/v1/admin/key'],
  ], async ([method, path, body]) => {
    for (const headers of [token, { authorization: `Bearer ${key}` }]) {
      const answer = await call(method, path, { body, headers });
      assert.ok([401, 403].includes(answer.status), `${method} ${path} with the Sites key answered ${answer.status}`);
    }
  });
  const batch = await call('POST', '/batch/v1', { headers: token, body: { requests: [{ method: 'POST', path: '/wp/v2/posts', body: { title: 'Durch die Hintertür' } }] } });
  assert.deepEqual(batch.json.responses.map((answer) => answer.status), [401]);
  // Naming the route in the query string must not sign the key in for another one.
  const sneaky = await call('GET', '/wp/v2/users/me?rest_route=/ld3/v1/sites', { headers: token });
  assert.ok(!sneaky.json?.slug, sneaky.text.slice(0, 300));
  assert.equal((await sites('GET', '')).status, 200);
  assert.equal((await call('GET', '/wp/v2/users/me', { key: connector })).status, 200, 'both connections live side by side');
});

test('the key is shown once, only its hash is kept, and a new one ends the old one', async () => {
  const made = await issue();
  assert.match(made.key, /^sites_[A-Za-z0-9]{48}$/);
  assert.match(made.site_url, /^https?:\/\/[^/]+/);
  assert.equal(made.state.sites.last_used_at, '');
  assert.equal((await sites('GET', '', { token: made.key })).status, 200);
  const state = (await admin.call('GET', '/ld3/v1/admin/state')).json;
  assert.ok(!JSON.stringify(state).includes(made.key), 'the key is shown once');
  assert.ok(state.sites.created_at && state.sites.last_used_at, JSON.stringify(state.sites));
  assert.ok(!JSON.stringify(await e2e.option('ld3_connector_sites_key')).includes(made.key), 'only a hash is stored');
  const next = await issue();
  assert.notEqual(next.key, made.key);
  assert.equal((await sites('GET', '', { token: made.key })).status, 401);
  assert.equal((await sites('GET', '', { token: next.key })).status, 200);
  key = next.key;
});

test('either side can end the connection, and LD3 stays connected', async () => {
  const connector = (await admin.call('POST', '/ld3/v1/admin/key')).json.key;
  const ended = await admin.call('POST', '/ld3/v1/admin/sites-key/end');
  assert.equal(ended.status, 200, ended.text);
  assert.equal(ended.json.state.sites, null);
  assert.equal((await sites('GET', '')).status, 401);
  key = (await issue()).key;
  const gone = await sites('POST', '/disconnect', { body: {} });
  assert.deepEqual(gone.json, { disconnected: true }, gone.text);
  assert.equal((await sites('GET', '')).status, 401);
  assert.equal((await admin.call('GET', '/ld3/v1/admin/state')).json.sites, null);
  assert.equal((await call('GET', '/wp/v2/users/me', { key: connector })).status, 200);
  key = (await issue()).key;
  await admin.call('POST', '/ld3/v1/admin/disconnect');
  assert.equal((await sites('GET', '')).status, 200, 'ending LD3 does not end LD3 Sites');
});

test('only somebody who may manage the website creates a key, and it never does more than that person', async () => {
  await e2e.user('sites-redaktion', 'geheim-123', 'editor');
  const editor = await signIn('sites-redaktion', 'geheim-123');
  for (const path of ['/ld3/v1/admin/sites-key', '/ld3/v1/admin/sites-key/end']) {
    assert.equal((await editor.call('POST', path)).status, 403);
    assert.equal((await call('POST', path)).status, 401);
  }
  assert.equal((await sites('GET', '')).status, 200, 'the editor ended nothing');

  const reader = await e2e.user('sites-leser', 'geheim-123', 'subscriber');
  const row = await e2e.option('ld3_connector_sites_key');
  await e2e.option('ld3_connector_sites_key', { ...row, user_id: reader });
  assert.equal((await sites('GET', '/pages')).status, 403, 'a person who lost the right to edit pages');
  await e2e.option('ld3_connector_sites_key', { ...row, user_id: 999999 });
  assert.equal((await sites('GET', '/pages')).status, 401, 'a person who no longer exists');
  await e2e.option('ld3_connector_sites_key', row);

  const page = await create({ title: 'Öffentlich', content: '<p>alt</p>' });
  await without(['publish_pages'], async () => {
    assert.equal((await sites('GET', '')).json.can.publish, false);
    const answer = await save(page.id, { expected: (await read(page.id)).hash, content: '<p>neu</p>' });
    assert.equal(answer.status, 403, answer.text);
    assert.equal(answer.json.code, 'ld3_not_allowed');
  });
  await without(['upload_files'], async () => {
    assert.equal((await sites('GET', '')).json.can.upload, false);
    const answer = await sites('POST', '/media', { body: { name: 'a', data: PNG } });
    assert.equal(answer.status, 403, answer.text);
    assert.equal(answer.json.code, 'ld3_not_allowed');
  });
  assert.equal((await stored(page.id)).content.raw, '<p>alt</p>');
});

test('what LD3 Sites learns about the website', async () => {
  const about = (await sites('GET', '')).json;
  assert.equal(about.name, 'Müller & Söhne');
  assert.deepEqual(about.can, { edit: true, publish: true, upload: true });
  for (const name of ['tagline', 'url', 'locale', 'timezone', 'logo', 'plugin', 'wordpress', 'theme']) assert.equal(typeof about[name], 'string', name);
  for (const name of ['front_page', 'posts_page']) assert.equal(typeof about[name], 'number', name);
});

test('the list of pages says what each page was made with', async () => {
  const blocks = '<!-- wp:paragraph -->\n<p>Text</p>\n<!-- /wp:paragraph -->';
  const cases = [
    ['blocks', blocks], ['classic', 'Ein Absatz.\n\nNoch einer.'], ['empty', ''], ['empty', '  \n\n '],
    ['elementor', '<p>Rest</p>', { _elementor_edit_mode: 'builder' }], ['elementor', '', { _elementor_edit_mode: 'builder' }],
    ['divi', 'Text', { _et_pb_use_builder: 'on' }], ['divi', '[et_pb_section][/et_pb_section]'], ['divi', '<!-- wp:divi/section /-->'],
    ['siteorigin', '<p>Text</p>', { panels_data: { widgets: [{ text: 'x' }] } }], ['siteorigin', '<!-- wp:siteorigin-panels/layout-block /-->'],
    ['other', 'x', { _fl_builder_enabled: '1' }], ['other', '', { _bricks_page_content_2: [{ id: 'a' }] }], ['other', '', { ct_builder_shortcodes: '[ct]' }],
    ['other', '', { _breakdance_data: '{"a":1}' }], ['other', '', { brizy_post_uid: 'abc' }], ['other', '', { _themify_builder_settings_json: '[1]' }],
    ['other', '[vc_row][/vc_row]'], ['other', '[fusion_builder_container][/fusion_builder_container]'], ['other', '[av_section][/av_section]'],
    // Switched off again: the page is the post once more.
    ['classic', 'Wieder ohne.', { _elementor_edit_mode: '', _et_pb_use_builder: 'off' }],
  ];
  const made = await all(cases, async ([builder, content, values], at) => {
    const page = await create({ title: `Baukasten ${at} ${builder}`, content });
    if (values) await meta(page.id, values);
    return page;
  });
  const post = await create({ title: 'Ein Beitrag', content: blocks, status: 'draft' }, 'posts');
  const rows = new Map((await listed()).map((row) => [row.id, row]));
  for (const [at, [builder]] of cases.entries()) {
    const row = rows.get(made[at].id);
    assert.equal(row?.builder, builder, `case ${at} (${builder})`);
    assert.equal(row.editable, ['blocks', 'classic', 'empty'].includes(builder), `case ${at} editable`);
    assert.match(row.hash, /^[0-9a-f]{64}$/);
  }
  assert.equal(rows.get(post.id).type, 'post');
  assert.equal(rows.get(post.id).status, 'draft');

  // A page builder page is readable, but nothing changes it. An empty page can be filled, see build.test.mjs.
  await all([...cases.entries()], async ([at, [builder]]) => {
    if (['blocks', 'classic', 'empty'].includes(builder)) return;
    const before = await read(made[at].id);
    const answer = await save(made[at].id, { expected: before.hash, content: '<p>überschrieben</p>' });
    assert.equal(answer.status, 409, `case ${at}: ${answer.text.slice(0, 300)}`);
    assert.equal(answer.json.code, 'ld3_page_read_only');
    assert.equal((await read(made[at].id)).content, before.content);
  });
});

test('the list keeps its order, also with a post that is stuck to the front page, and trash is left out', async () => {
  const sticky = await create({ title: 'Angeheftet', content: 'x', sticky: true }, 'posts');
  const later = await create({ title: 'Danach', content: 'x' }, 'posts');
  const trashed = await create({ title: 'Weg', content: 'x' });
  assert.equal((await admin.call('DELETE', `/wp/v2/pages/${trashed.id}`)).status, 200);
  const rows = await listed();
  const ids = rows.map((row) => row.id);
  assert.equal(new Set(ids).size, ids.length, 'every page once');
  assert.ok(!ids.includes(trashed.id));
  assert.deepEqual(rows.map((row) => row.type), [...rows.map((row) => row.type)].sort(), 'pages before posts');
  assert.ok(ids.indexOf(sticky.id) < ids.indexOf(later.id) && rows[0].type === 'page', 'the sticky post stays among the posts');
});

test('reading a page returns the stored content character by character', async () => {
  const page = await create({ title: 'Schwierig \\ "Zeichen" 🚀', content: HARD, excerpt: 'Kurz' });
  const raw = await stored(page.id);
  assert.equal(raw.content.raw, HARD, 'the test site stores what it was sent');
  const got = await read(page.id);
  assert.equal(got.content, HARD);
  assert.equal(got.title, raw.title.raw);
  assert.equal(got.excerpt, 'Kurz');
  assert.equal(got.builder, 'blocks');
  assert.equal(got.hash, hashOf(got.title, got.content));
  assert.match(got.rendered, /Müller &amp; Söhne/);
  assert.equal(typeof got.image, 'string');
  assert.deepEqual([got.categories, got.tags], [[], []]);
  for (const id of [999999]) assert.equal((await sites('GET', `/pages/${id}`)).json.code, 'ld3_page_missing');
});

test('a write needs the content it was based on, comes back byte for byte and leaves a revision', async () => {
  const page = await create({ title: 'Vorher', content: '<p>Erster Stand</p>' });
  const first = await read(page.id);
  const done = await save(page.id, { expected: first.hash, content: HARD, title: 'Nachher \\ "neu" & 🚀' });
  assert.equal(done.status, 200, done.text);
  assert.equal(done.json.title, 'Nachher \\ "neu" & 🚀');
  const second = await read(page.id);
  assert.equal(second.content, HARD);
  assert.equal((await stored(page.id)).content.raw, HARD);
  assert.equal(done.json.hash, second.hash);
  assert.equal(second.hash, hashOf(done.json.title, HARD));

  const versions = (await revisions(page.id)).map((row) => row.content.raw);
  assert.ok(versions.includes('<p>Erster Stand</p>'), 'the state before is kept');
  assert.ok(versions.includes(HARD), 'and the new one');

  const late = await save(page.id, { expected: first.hash, content: '<p>zu spät</p>' });
  assert.equal(late.status, 409, late.text);
  assert.equal(late.json.code, 'ld3_page_changed');
  assert.equal(late.json.data.hash, second.hash);
  assert.equal((await stored(page.id)).content.raw, HARD, 'nothing changed');

  // Somebody edits in WordPress: what LD3 Sites read before is outdated.
  await admin.call('POST', `/wp/v2/pages/${page.id}`, { body: { title: 'Von Hand' } });
  assert.equal((await save(page.id, { expected: second.hash, content: '<p>x</p>' })).json.code, 'ld3_page_changed');

  const third = await read(page.id);
  const kept = await save(page.id, { expected: third.hash, content: 'nur Text \\ mit\r\nZeilen' });
  assert.equal(kept.status, 200, kept.text);
  assert.equal(kept.json.title, 'Von Hand', 'without a title the title stays');
  assert.equal((await read(page.id)).content, 'nur Text \\ mit\r\nZeilen');
  assert.equal((await save(page.id, { content: 'x' })).status, 400, 'no write without the expected hash');
  assert.equal((await save(999999, { expected: third.hash, content: 'x' })).status, 404);
});

test('a write keeps the status, and works for a page whose template the theme no longer has', async () => {
  const draft = await create({ title: 'Entwurf', content: '<p>a</p>', status: 'draft' });
  const done = await save(draft.id, { expected: (await read(draft.id)).hash, content: '<p>b</p>' });
  assert.equal(done.status, 200, done.text);
  assert.equal((await stored(draft.id)).status, 'draft');

  const old = await create({ title: 'Alte Vorlage', content: '<p>a</p>' });
  await meta(old.id, { _wp_page_template: 'elementor_header_footer' });
  const answer = await save(old.id, { expected: (await read(old.id)).hash, content: '<p>b</p>' });
  assert.equal(answer.status, 200, answer.text.slice(0, 500));
  assert.equal((await stored(old.id)).content.raw, '<p>b</p>');
  assert.equal((await stored(old.id)).template, 'elementor_header_footer', 'the setting is not touched');
});

test('content WordPress would strip for this person is refused, not changed', async () => {
  const page = await create({ title: 'Gefiltert', content: '<p>sauber</p>' });
  await without(['unfiltered_html'], async () => {
    const before = await read(page.id);
    const count = (await revisions(page.id)).length;
    for (const body of [{ content: '<p>x</p><script>alert(1)</script>' }, { content: '<iframe src="https://example.org"></iframe>' }, { content: '<p onclick="x()">x</p>' }, { content: '<p>sauber</p>', title: 'T <script>x</script>' }]) {
      const answer = await save(page.id, { expected: before.hash, ...body });
      assert.equal(answer.status, 422, `${JSON.stringify(body)}: ${answer.text.slice(0, 300)}`);
      assert.equal(answer.json.code, 'ld3_content_filtered');
      const shown = await sites('POST', `/pages/${page.id}/preview`, { body });
      assert.equal(shown.status, 422, `preview of ${JSON.stringify(body)}: ${shown.text.slice(0, 300)}`);
      assert.equal(shown.json.code, 'ld3_content_filtered');
    }
    const now = await read(page.id);
    assert.deepEqual([now.content, now.title, now.modified], [before.content, before.title, before.modified]);
    const rows = await revisions(page.id);
    assert.ok(!rows.some((row) => /alert|iframe|onclick/.test(row.content.raw)), 'no revision with a half-written state');
    assert.ok(rows.length <= count + 1);
    assert.equal((await sites('POST', `/pages/${page.id}/preview`, { body: { content: '<p><em>harmlos</em></p>' } })).status, 200);
    const fine = await save(page.id, { expected: now.hash, content: '<!-- wp:paragraph -->\n<p><strong>erlaubt</strong> \\ 🚀</p>\n<!-- /wp:paragraph -->' });
    assert.equal(fine.status, 200, fine.text);
  });
  // With the right, the same markup is stored as it is.
  const markup = '<p>x</p><script>alert(1)</script>';
  assert.equal((await save(page.id, { expected: (await read(page.id)).hash, content: markup })).status, 200);
  assert.equal((await stored(page.id)).content.raw, markup);
});

test('a preview shows unsaved content to whoever has its address, and to nobody else', async () => {
  const live = await create({ title: 'Live-Titel', content: '<p>Live-Inhalt</p>' });
  const draft = await create({ title: 'Entwurf-Titel', content: '<p>gespeichert</p>', status: 'draft' });
  const article = await create({ title: 'Beitrag-Titel', content: '<p>gespeichert</p>', status: 'draft' }, 'posts');
  const versions = (await revisions(live.id)).length;

  for (const page of [live, draft, article]) {
    const answer = await sites('POST', `/pages/${page.id}/preview`, { body: { content: '<p>Vorschau-Inhalt \\ 🚀</p>', title: 'Vorschau-Titel' } });
    assert.equal(answer.status, 200, answer.text);
    assert.equal(answer.json.expires_in, 900);
    assert.match(answer.json.url, /ld3_sites_preview=[A-Za-z0-9]{40}/);
    const shown = await fetched(answer.json.url);
    assert.equal(shown.status, 200, `${answer.json.url}: ${shown.status}`);
    assert.match(shown.text, /Vorschau-Inhalt/);
    assert.match(shown.text, /<h\d[^>]*>\s*Vorschau-Titel\s*<\/h\d>/, 'the new title is the heading');
    assert.ok(!/Live-Inhalt|Entwurf-Titel|Beitrag-Titel|<h\d[^>]*>\s*Live-Titel/.test(shown.text), 'nothing of the saved page');
    assert.match(shown.text, /<meta name=['"]robots['"] content=['"][^'"]*noindex/);
    assert.match(shown.headers.get('x-robots-tag') ?? '', /noindex/);
    assert.match(shown.headers.get('cache-control') ?? '', /no-cache|no-store/);
    assert.equal(shown.headers.get('referrer-policy'), 'no-referrer');
    assert.ok(!shown.text.includes('id="wpadminbar"'));

    // Without the token, or with another one, a visitor gets what is published.
    const url = new URL(answer.json.url);
    for (const token of [null, 'A'.repeat(40), '%27']) {
      if (token === null) url.searchParams.delete('ld3_sites_preview'); else url.searchParams.set('ld3_sites_preview', token);
      const plain = await fetch(url);
      const text = await plain.text();
      assert.ok(!text.includes('Vorschau-Inhalt') && !text.includes('gespeichert'), `token ${token}`);
      if (page !== live) assert.equal(plain.status, 404, `a draft stays hidden (${token})`);
    }
    // The token of one page shows nothing of another draft.
    const other = new URL(answer.json.url);
    other.searchParams.delete('p'); other.searchParams.delete('post_type');
    other.searchParams.set('page_id', String(page === draft ? live.id : draft.id));
    assert.ok(!(await (await fetch(other)).text()).includes('gespeichert'));

    // After its time the address is worth nothing.
    const hash = createHash('sha256').update(new URL(answer.json.url).searchParams.get('ld3_sites_preview')).digest('hex');
    const until = Number(await e2e.option(`_transient_timeout_ld3_sites_${hash}`));
    assert.ok(Math.abs(until - (Date.now() / 1000 + 900)) < 600, `expires at ${until}`);
    await e2e.option(`_transient_timeout_ld3_sites_${hash}`, 1);
    const expired = await fetched(answer.json.url);
    assert.ok(!expired.text.includes('Vorschau-Inhalt'), 'expired');
    if (page !== live) assert.equal(expired.status, 404);
  }

  assert.equal((await stored(live.id)).content.raw, '<p>Live-Inhalt</p>');
  assert.equal((await stored(draft.id)).status, 'draft');
  assert.equal((await stored(draft.id)).content.raw, '<p>gespeichert</p>');
  assert.equal((await revisions(live.id)).length, versions, 'a preview writes nothing');
  assert.match((await fetched(live.link)).text, /Live-Inhalt/);
});

test('a preview also works for a page behind a password', async () => {
  const page = await create({ title: 'Geschützt', content: '<p>gespeichert</p>', password: 'geheim' });
  const { url } = (await sites('POST', `/pages/${page.id}/preview`, { body: { content: '<p>Vorschau hinter Schloss</p>' } })).json;
  assert.match((await fetched(url)).text, /Vorschau hinter Schloss/);
  assert.ok(!(await fetched(page.link)).text.includes('gespeichert'), 'the page itself stays locked');
});

test('the menus arrive as lists with parents', async () => {
  const about = await create({ title: 'Über uns', content: 'x' });
  const name = `Haupt- & Fußmenü ${Date.now()}`;
  const blockName = `Blockmenü ${Date.now()}`;
  const menu = (await admin.call('POST', '/wp/v2/menus', { body: { name } })).json;
  assert.ok(menu.id, JSON.stringify(menu));
  const item = async (body) => (await admin.call('POST', '/wp/v2/menu-items', { body: { menus: menu.id, status: 'publish', ...body } })).json;
  const parent = await item({ title: 'Über & uns', type: 'post_type', object: 'page', object_id: about.id, menu_order: 1 });
  await item({ title: 'Extern', type: 'custom', url: 'https://example.org/', parent: parent.id, menu_order: 2 });
  await create({
    title: blockName,
    content: `<!-- wp:navigation-link {"label":"Start","url":"/","kind":"custom"} /-->\n<!-- wp:navigation-submenu {"label":"Mehr","url":"/mehr","id":${about.id},"kind":"post-type"} -->\n<!-- wp:navigation-link {"label":"Tief","url":"/tief"} /-->\n<!-- /wp:navigation-submenu -->`,
  }, 'navigation');
  const answer = await sites('GET', '/menus');
  assert.equal(answer.status, 200, answer.text);
  const classic = answer.json.menus.find((row) => row.name === name);
  assert.deepEqual(classic.locations, []);
  assert.deepEqual(classic.items.map((row) => [row.label, row.parent, row.page_id]), [['Über & uns', 0, about.id], ['Extern', parent.id, 0]]);
  assert.equal(classic.items[1].url, 'https://example.org/');
  const block = answer.json.menus.find((row) => row.name === blockName);
  assert.deepEqual(block.items.map((row) => [row.id, row.label, row.parent, row.page_id]), [[1, 'Start', 0, 0], [2, 'Mehr', 0, about.id], [3, 'Tief', 2, 0]]);
});

test('pictures go into the media library, everything else is refused', async () => {
  const count = async () => Number((await admin.call('GET', '/wp/v2/media?per_page=1')).headers.get('x-wp-total'));
  for (const [name, data, extension] of [['Foto vom Hof.png', PNG, 'png'], ['punkt.jpg', GIF, 'gif'], ['shell.php', PNG, 'png'], ['evil.php.jpg', PNG, 'png']]) {
    const answer = await sites('POST', '/media', { body: { name, data, alt: 'Ein <b>Bild</b> \\ „Hof“' } });
    assert.equal(answer.status, 200, answer.text.slice(0, 500));
    assert.deepEqual([answer.json.width, answer.json.height], [1, 1]);
    assert.match(answer.json.url, new RegExp(`\\.${extension}$`), `${name} is named after what it is`);
    assert.ok(!/\.php(\.|$)/.test(answer.json.url), `no second extension in ${answer.json.url}`);
    const file = await fetch(answer.json.url);
    assert.equal(file.status, 200);
    assert.deepEqual(Buffer.from(await file.arrayBuffer()), Buffer.from(data, 'base64'));
    const row = (await admin.call('GET', `/wp/v2/media/${answer.json.id}?context=edit`)).json;
    assert.equal(row.alt_text, 'Ein Bild \\ „Hof“');
  }
  for (const name of ['', '...', '日本']) {
    const answer = await sites('POST', '/media', { body: { name, data: PNG } });
    assert.equal(answer.status, 200, `name "${name}": ${answer.text.slice(0, 300)}`);
    assert.match(answer.json.url, /\/[^/.][^/]*\.png$/, `name "${name}" gives a file with a name and an extension`);
  }
  const before = await count();
  const bad = {
    'a PHP file': '<?php echo "hallo";', 'an SVG': '<svg xmlns="http://www.w3.org/2000/svg" width="1" height="1"><script>alert(1)</script></svg>',
    'a text': 'nur Text', 'a PDF': '%PDF-1.4\n%%EOF', 'an HTML page': '<!doctype html><script>alert(1)</script>', nothing: '',
  };
  for (const [what, text] of Object.entries(bad)) {
    const answer = await sites('POST', '/media', { body: { name: 'bild.png', data: Buffer.from(text).toString('base64') } });
    assert.equal(answer.status, 422, `${what}: ${answer.text.slice(0, 300)}`);
    assert.equal(answer.json.code, 'ld3_not_an_image');
  }
  // A kind of picture that is not on the list (BMP), and data that is no base64.
  for (const data of ['Qk06AAAAAAAAADYAAAAoAAAAAQAAAAEAAAABABgAAAAAAAQAAAATCwAAEwsAAAAAAAAAAAAA////AA==', 'kein base64 !!']) {
    assert.equal((await sites('POST', '/media', { body: { name: 'x.png', data } })).json.code, 'ld3_not_an_image');
  }
  assert.equal(await count(), before, 'nothing refused was stored');
});

test('what happened is noted, and uninstalling takes the key along', async () => {
  const notes = JSON.stringify((await admin.call('GET', '/ld3/v1/admin/diagnostics')).json.activity);
  for (const text of ['Access key for LD3 Sites created', 'Page changed by LD3 Sites', 'Access of LD3 Sites ended']) assert.ok(notes.includes(text), text);
  const { left } = (await call('POST', '/ld3-e2e/v1/uninstall')).json;
  assert.deepEqual(left, []);
  assert.equal((await sites('GET', '')).status, 401);
});
