// The move to LD3 Sites against a real WordPress: what the key may read, complete lists, and that nothing changes here.
import assert from 'node:assert/strict';
import { after, before, test } from 'node:test';
import { call, e2e, signIn } from './site.mjs';

let admin;
let key;
const sites = (path, { token = key, method = 'GET' } = {}) => call(method, `/ld3/v1/sites${path}`, { headers: token ? { 'x-ld3-sites-token': token } : {} });
const create = async (type, fields) => {
  const answer = await admin.call('POST', `/wp/v2/${type}`, { body: fields });
  assert.equal(answer.status, 201, answer.text.slice(0, 500));
  return answer.json;
};
const meta = async (id, values) => assert.equal((await call('POST', '/ld3-e2e/v1/meta', { body: { id, meta: values } })).status, 200);
/** A whole list, and in how many parts it came. */
const list = async (kind, limit = 50, more = '') => {
  const items = [];
  let parts = 0;
  for (let from = 0; from !== null; parts += 1) {
    const answer = await sites(`/export/${kind}?after=${from}&limit=${limit}${more}`);
    assert.equal(answer.status, 200, answer.text.slice(0, 500));
    assert.ok(answer.json.next === null || answer.json.next > from, 'the list goes forward');
    items.push(...answer.json.items);
    from = answer.json.next;
  }
  return { items, parts };
};
const find = (items, { id }) => items.find((item) => item.id === id);

before(async () => {
  await e2e.plugins();
  await e2e.forget('ld3_e2e_denied_caps');
  admin = await signIn();
  const answer = await admin.call('POST', '/ld3/v1/admin/sites-key');
  assert.equal(answer.status, 200, answer.text.slice(0, 500));
  key = answer.json.key;
});
after(async () => { await e2e.forget('ld3_e2e_denied_caps'); await e2e.plugins(); });

test('without the key nobody gets anything, and nothing can be written through these addresses', async () => {
  for (const path of ['/export', '/export/page', '/export/post', '/export/media', '/export/category', '/export/tag', '/export/redirects']) {
    assert.equal((await sites(path, { token: null })).status, 401, path);
    assert.equal((await sites(path, { token: `${key.slice(0, -4)}aaaa` })).status, 401, path);
    assert.equal((await sites(path, { method: 'POST' })).status, 404, path);
  }
  assert.equal((await sites('/export/user')).status, 404);
  assert.equal((await sites('/export/page?limit=5000')).status, 400);
});

test('pages and posts come complete, with drafts, private and protected ones marked', async () => {
  const parent = await create('pages', { title: 'Über & uns', content: '<p>Hallo</p>', status: 'publish' });
  const secret = await create('pages', { title: 'Intern', content: '<p>Geheim</p>', status: 'private', parent: parent.id });
  const locked = await create('pages', { title: 'Mit Passwort', content: '<p>Gesperrt</p>', status: 'publish', password: 'abc' });
  const draft = await create('posts', { title: 'Entwurf', content: '<p>Noch nicht</p>', status: 'draft' });
  const trash = await create('pages', { title: 'Papierkorb', content: 'x', status: 'publish' });
  assert.equal((await admin.call('DELETE', `/wp/v2/pages/${trash.id}`)).status, 200);

  for (const limit of [1, 2, 50]) {
    const { items, parts } = await list('page', limit);
    assert.equal(new Set(items.map((item) => item.id)).size, items.length, 'nothing twice');
    assert.ok(limit > 2 || parts >= 2);
    const open = find(items, parent);
    assert.deepEqual([open.title, open.status, open.protected], ['Über & uns', 'publish', false]);
    assert.deepEqual([find(items, secret).status, find(items, secret).parent], ['private', parent.id]);
    assert.match(find(items, secret).content, /Geheim/);
    assert.equal(find(items, locked).protected, true);
    assert.match(find(items, locked).content, /Gesperrt/, 'the text and not the password form');
    assert.equal(find(items, trash), undefined);
  }
  const entry = find((await list('post')).items, draft);
  assert.deepEqual([entry.status, entry.published], ['draft', '']);
});

test('a page made or deleted while the list is read does not shift it', async () => {
  const made = [];
  for (const title of ['Eins', 'Zwei', 'Drei']) made.push(await create('pages', { title, content: '<p>x</p>', status: 'publish' }));
  const first = (await sites(`/export/page?after=${made[0].id - 1}&limit=1`)).json;
  assert.equal(first.items[0].id, made[0].id);
  assert.equal((await admin.call('DELETE', `/wp/v2/pages/${made[0].id}?force=true`)).status, 200);
  const late = await create('pages', { title: 'Vier', content: '<p>x</p>', status: 'publish' });
  const rest = (await sites(`/export/page?after=${first.next}&limit=50`)).json;
  assert.deepEqual(rest.items.map((item) => item.id), [made[1].id, made[2].id, late.id]);
});

test('an article has its terms, instant of publication and former addresses', async () => {
  const category = await create('categories', { name: 'Kultur & Freizeit' });
  const tag = await create('tags', { name: 'Markt' });
  const post = await create('posts', { title: 'Alt', slug: 'altes-fest', content: '<p>Text</p>', excerpt: 'Kurz', status: 'publish', date_gmt: '2024-07-01T10:30:00', categories: [category.id], tags: [tag.id] });
  assert.equal((await admin.call('POST', `/wp/v2/posts/${post.id}`, { body: { slug: 'neues-fest' } })).status, 200);
  const entry = find((await list('post')).items, post);
  assert.match(entry.published, /^2024-07-01T10:30:00/);
  assert.deepEqual([entry.excerpt, entry.categories, entry.tags, entry.slug], ['Kurz', [category.id], [tag.id], 'neues-fest']);
  assert.equal(find((await list('category', 1)).items, category).name, 'Kultur & Freizeit');
  assert.ok(find((await list('tag')).items, tag).url.startsWith('http'));
  const answer = (await sites('/export/redirects')).json;
  assert.match(JSON.stringify(answer), /altes-fest/);
  assert.match(JSON.stringify(answer), /neues-fest/);
});

test('pages of a builder come as visitors see them, and a plain version is there when that fails', async () => {
  await e2e.plugins('siteorigin-panels/siteorigin-panels.php');
  const page = await create('pages', { title: 'Gebaut', content: 'Ersatz [gallery]', status: 'publish' });
  const widget = { text: '<p>Aus dem Baukasten</p>', title: 'Kasten', panels_info: { class: 'WP_Widget_Text', grid: 0, cell: 0, id: 0 } };
  await meta(page.id, { panels_data: { widgets: [widget], grids: [{ cells: 1 }], grid_cells: [{ grid: 0, weight: 1 }] } });
  const found = find((await list('page')).items, page);
  assert.equal(found.builder, 'siteorigin');
  assert.equal(found.rendered, true);
  assert.match(found.content, /Aus dem Baukasten/);
  const plain = find((await list('page', 50, '&plain=1')).items, page);
  assert.equal(plain.rendered, false);
  assert.match(plain.content, /Ersatz/);
  assert.doesNotMatch(plain.content, /\[gallery\]/);
  await e2e.plugins();
});

test('a page that breaks when shown does not stop the move', async () => {
  const broken = await create('pages', { title: 'Kaputt', content: '<p>Davor</p>[ld3_e2e_broken]', status: 'publish' });
  const next = await create('pages', { title: 'Danach', content: '<p>Heil</p>', status: 'publish' });
  const { items } = await list('page');
  assert.equal(find(items, broken).rendered, false);
  assert.match(find(items, broken).content, /Davor/);
  assert.match(find(items, next).content, /Heil/);
});

test('SEO texts are the written ones, with their variables filled in', async () => {
  await e2e.plugins('wordpress-seo/wp-seo.php');
  const page = await create('pages', { title: 'Kontakt', content: '<p>x</p>', status: 'publish' });
  const other = await create('pages', { title: 'Ohne', content: '<p>x</p>', status: 'publish' });
  await meta(page.id, { _yoast_wpseo_title: '%%title%% in Bamberg', _yoast_wpseo_metadesc: 'So erreichst du uns.', '_yoast_wpseo_meta-robots-noindex': '1' });
  const { items } = await list('page');
  assert.deepEqual(find(items, page).seo, { title: 'Kontakt in Bamberg', description: 'So erreichst du uns.', noindex: true });
  assert.deepEqual(find(items, other).seo, { title: '', description: '', noindex: false });
  await e2e.plugins();
});

test('the overview counts, and reading changes nothing', async () => {
  const state = async () => (await list('page')).items.map(({ id, modified, status }) => [id, modified, status]);
  const first = await state();
  const overview = (await sites('/export')).json;
  assert.equal(Object.values(overview.counts.page).reduce((sum, count) => sum + count, 0), first.length);
  assert.ok(overview.namespaces.includes('wp/v2') && Array.isArray(overview.types));
  for (const kind of ['post', 'media', 'category', 'tag']) await list(kind);
  assert.deepEqual(await state(), first);
});

test('the key reads no more than its person may edit', async () => {
  const all = (await list('page')).items;
  assert.ok(all.some((item) => item.status === 'publish') && all.some((item) => item.status === 'private'));
  await e2e.option('ld3_e2e_denied_caps', ['edit_published_pages', 'manage_options']);
  try {
    const { items } = await list('page');
    assert.deepEqual(items.map((item) => item.id), all.filter((item) => item.status !== 'publish').map((item) => item.id));
  } finally { await e2e.forget('ld3_e2e_denied_caps'); }
});
