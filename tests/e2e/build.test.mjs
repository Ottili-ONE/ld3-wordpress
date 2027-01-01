// LD3 Sites builds new pages in a real WordPress: as drafts, once, within the rights of the person, and only its own can be taken back.
import assert from 'node:assert/strict';
import { randomUUID } from 'node:crypto';
import { after, before, test } from 'node:test';
import { call, e2e, signIn, visit } from './site.mjs';

let admin;
let key;
const sites = (method, path, body) => call(method, `/ld3/v1/sites${path}`, { body, headers: { 'x-ld3-sites-token': key } });
const blocks = '<!-- wp:heading -->\n<h2 class="wp-block-heading">Küchen &amp; Treppen</h2>\n<!-- /wp:heading -->\n\n<!-- wp:paragraph -->\n<p>Mit "Anführung" und C:\\Pfad.</p>\n<!-- /wp:paragraph -->';
const build = async (fields = {}) => {
  const answer = await sites('POST', '/pages', { title: 'Neue Seite', content: blocks, ref: randomUUID(), ...fields });
  assert.equal(answer.status, 200, answer.text.slice(0, 500));
  return answer.json;
};
const without = async (caps, work) => {
  await e2e.option('ld3_e2e_denied_caps', caps);
  try { return await work(); } finally { await e2e.forget('ld3_e2e_denied_caps'); }
};

before(async () => {
  await e2e.plugins();
  await e2e.forget('ld3_e2e_denied_caps');
  admin = await signIn();
  const answer = await admin.call('POST', '/ld3/v1/admin/sites-key');
  assert.equal(answer.status, 200, answer.text.slice(0, 500));
  key = answer.json.key;
});
after(async () => { await e2e.forget('ld3_e2e_denied_caps'); });

test('a new page arrives byte for byte as a draft nobody can see', async () => {
  const parent = await build({ title: 'Leistungen' });
  const made = await build({ title: 'Küchen "nach Maß" \\ & mehr', slug: 'Küchen nach Maß', parent: parent.id });
  // This WordPress speaks English. A German one would write kuechen-nach-mass.
  assert.deepEqual([made.status, made.type, made.parent, made.slug, made.builder, made.own], ['draft', 'page', parent.id, 'kuchen-nach-mas', 'blocks', true]);
  assert.equal(made.title, 'Küchen "nach Maß" \\ & mehr');
  assert.ok(Math.abs(Date.parse(made.modified) - Date.now()) < 3_600_000, `a draft says when it was written: "${made.modified}"`);
  assert.equal((await sites('GET', `/pages/${made.id}`)).json.content, blocks);
  assert.doesNotMatch(await visit(made.url), /Anführung/);
  assert.equal((await build({ type: 'post', title: 'Beitrag' })).type, 'post');
});

test('asked twice there is one page', async () => {
  const ref = randomUUID();
  assert.equal((await build({ ref })).id, (await build({ ref })).id);
  assert.equal((await sites('POST', '/pages', { title: 'x', ref: 'kein-uuid' })).status, 400);
  assert.equal((await sites('POST', '/pages', { title: '', ref })).status, 400);
  assert.equal((await sites('POST', '/pages', { title: 'x', ref: randomUUID(), parent: 999999 })).status, 404);
});

test('an empty page can be filled', async () => {
  const empty = await build({ content: '' });
  assert.deepEqual([empty.builder, empty.editable], ['empty', true]);
  const saved = await sites('PUT', `/pages/${empty.id}`, { expected: empty.hash, content: blocks, title: empty.title });
  assert.equal(saved.status, 200, saved.text.slice(0, 300));
  assert.equal((await sites('GET', `/pages/${empty.id}`)).json.content, blocks);
});

test('it goes online and offline by itself only, and not over somebody else\'s change', async () => {
  const made = await build({ title: 'Online' });
  const set = (status, expected = made.hash) => sites('POST', `/pages/${made.id}/status`, { status, expected });
  assert.equal((await set('publish', '0'.repeat(64))).json.code, 'ld3_page_changed');
  const live = await set('publish');
  assert.deepEqual([live.status, live.json.status, live.json.hash], [200, 'publish', made.hash]);
  assert.match(await visit(live.json.url), /Küchen &amp; Treppen/);
  assert.equal((await sites('GET', `/pages/${made.id}`)).json.content, blocks);
  assert.equal((await set('draft')).json.status, 'draft');
  assert.doesNotMatch(await visit(live.json.url), /Küchen &amp; Treppen/);
  assert.equal((await set('private')).status, 400);
});

test('only pages made by LD3 Sites can be taken back, and only into the trash', async () => {
  const made = await build({ title: 'Zurück' });
  const theirs = (await admin.call('POST', '/wp/v2/pages', { body: { title: 'Fremd', content: 'x', status: 'publish' } })).json;
  const { hash, own } = (await sites('GET', `/pages/${theirs.id}`)).json;
  assert.equal(own, false);
  assert.equal((await sites('POST', `/pages/${theirs.id}/trash`, { expected: hash })).status, 403);
  assert.equal((await sites('POST', `/pages/${made.id}/trash`, { expected: made.hash })).json.trashed, true);
  assert.equal((await admin.call('GET', `/wp/v2/pages/${made.id}?context=edit`)).json.status, 'trash');
});

test('the start page stays online', async () => {
  const made = await build({ title: 'Start' });
  await sites('POST', `/pages/${made.id}/status`, { status: 'publish', expected: made.hash });
  await e2e.option('page_on_front', made.id);
  await e2e.option('show_on_front', 'page');
  try {
    assert.equal((await sites('POST', `/pages/${made.id}/status`, { status: 'draft', expected: made.hash })).json.code, 'ld3_page_needed');
    assert.equal((await sites('POST', `/pages/${made.id}/trash`, { expected: made.hash })).json.code, 'ld3_page_needed');
  } finally { await e2e.option('show_on_front', 'posts'); await e2e.option('page_on_front', 0); }
});

test('nobody gets more rights through the key, and nothing is stored in part', async () => {
  const made = await build({ title: 'Rechte' });
  await without(['publish_pages'], async () => assert.equal((await sites('POST', `/pages/${made.id}/status`, { status: 'publish', expected: made.hash })).status, 403));
  await without(['delete_post'], async () => assert.equal((await sites('POST', `/pages/${made.id}/trash`, { expected: made.hash })).status, 403));
  await without(['unfiltered_html'], async () => {
    const title = `Skript ${randomUUID()}`;
    assert.equal((await sites('POST', '/pages', { title, content: '<p>a</p><script>alert(1)</script>', ref: randomUUID() })).json.code, 'ld3_content_filtered');
    const all = (await admin.call('GET', '/wp/v2/pages?context=edit&status=any&per_page=100')).json;
    assert.equal(all.some((page) => page.title.raw === title), false);
  });
});

test('a published page is added to a menu once, and the rest of the menu stays', async () => {
  const made = await build({ title: 'Öfen & "Herde"' });
  const add = (menu) => sites('POST', `/pages/${made.id}/menu`, { menu });
  const classic = (await admin.call('POST', '/wp/v2/menus', { body: { name: `Oben ${randomUUID()}` } })).json;
  const old = '<!-- wp:navigation-link {"label":"Alt \\u0026 gut","url":"https://example.com/?a=1\\u0026b=2","kind":"custom"} /-->';
  const block = (await admin.call('POST', '/wp/v2/navigation', { body: { title: 'Kopf', status: 'publish', content: old } })).json;
  const menus = [`menu-${classic.id}`, `navigation-${block.id}`];
  for (const menu of menus) assert.equal((await add(menu)).json.code, 'ld3_page_not_public', 'a draft stays out');
  const live = await sites('POST', `/pages/${made.id}/status`, { status: 'publish', expected: made.hash });
  assert.equal(live.status, 200, live.text.slice(0, 300));
  await without(['edit_theme_options'], async () => assert.equal((await add(menus[0])).status, 403));
  // A classic menu shows the title the way WordPress prints it, with typographic quotes.
  for (const menu of menus) {
    for (let time = 0; time < 2; time += 1) {
      const answer = await add(menu);
      assert.equal(answer.status, 200, answer.text.slice(0, 500));
      assert.deepEqual(answer.json.items.filter((item) => item.page_id === made.id).map((item) => [item.label, item.url, item.parent]), [[menu === menus[0] ? 'Öfen & “Herde”' : 'Öfen & "Herde"', live.json.url, 0]], menu);
    }
  }
  const after = (await admin.call('GET', `/wp/v2/navigation/${block.id}?context=edit`)).json.content.raw;
  assert.ok(after.startsWith(old + '\n\n<!-- wp:navigation-link {'), after);
  assert.equal((await add('menu-999999')).json.code, 'ld3_menu_missing');
  assert.equal((await add('irgendwas')).status, 400);
});
