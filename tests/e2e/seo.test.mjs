// Every supported SEO plugin, as it is on wordpress.org today: LD3 writes, the plugin confirms, and a visitor's browser
// gets what LD3 wrote. The last part is the one that counts.
import assert from 'node:assert/strict';
import { before, test } from 'node:test';
import { call, e2e, metaOf, signIn, titleOf, visit } from './site.mjs';

const TEXTS = {
  title: 'Radweg am Main: 50 % fertig & offen',
  description: 'Der neue "Radweg" ist zur Hälfte fertig – was Anwohner jetzt wissen müssen.',
  focus_keyword: 'Radweg Main',
  og_title: 'Radweg: So geht es weiter',
  og_description: 'Alle Termine für 2027 im Überblick.',
  twitter_title: 'Radweg-Update',
  twitter_description: 'Kurz und knapp: der Stand am Main.',
};
const PLUGINS = [
  { id: 'yoast', file: 'wordpress-seo/wp-seo.php', without: [] },
  { id: 'rank_math', file: 'seo-by-rank-math/rank-math.php', without: [] },
  { id: 'aioseo', file: 'all-in-one-seo-pack/all_in_one_seo_pack.php', without: [] },
  { id: 'seopress', file: 'wp-seopress/seopress.php', without: [] },
  { id: 'the_seo_framework', file: 'autodescription/autodescription.php', without: ['focus_keyword'] },
];
/** The SEO Framework sets typographic quotes; the words are what counts. */
const plain = (text) => String(text).replace(/[“”„]/g, '"').replace(/[–—]/g, '-');
const wanted = process.env.SEO ? process.env.SEO.split(',') : PLUGINS.map((plugin) => plugin.id);

let key;
before(async () => {
  await e2e.plugins();
  const admin = await signIn();
  key = (await admin.call('POST', '/ld3/v1/admin/key')).json.key;
});

for (const plugin of PLUGINS.filter((row) => wanted.includes(row.id))) {
  test(`${plugin.id}: what LD3 writes is what a visitor gets`, async () => {
    await e2e.plugins(plugin.file);
    if (plugin.id === 'rank_math') {
      // Rank Math prints nothing before its assistant is done. LD3 must hear that instead of a "saved" nobody can see.
      await e2e.option('rank_math_registration_skip', false);
      const row = (await call('GET', '/ld3/v1/seo/providers', { key })).json.find((one) => one.id === 'rank_math');
      assert.deepEqual([row.active, row.write, row.problem !== ''], [true, false, true]);
      await e2e.option('rank_math_registration_skip', true);
    }
    const providers = await call('GET', '/ld3/v1/seo/providers', { key });
    assert.equal(providers.status, 200, providers.text.slice(0, 600));
    const active = providers.json.filter((row) => row.active);
    assert.deepEqual(active.map((row) => row.id), [plugin.id]);
    assert.deepEqual([active[0].read, active[0].write], [true, true]);

    const texts = Object.fromEntries(Object.entries(TEXTS).filter(([field]) => !plugin.without.includes(field)));
    for (const field of Object.keys(texts)) assert.ok(active[0].fields.includes(field), `${plugin.id} offers ${field}`);
    for (const field of plugin.without) assert.ok(!active[0].fields.includes(field), `${plugin.id} does not promise ${field}`);

    // Published first, SEO second: the order in which a stale index would show.
    const post = (await call('POST', '/wp/v2/posts', { key, body: { title: 'Rohtitel', content: '<p>Text</p>', status: 'publish' } })).json;
    await visit(post.link);
    const saved = await call('PUT', `/ld3/v1/posts/${post.id}/seo`, { key, body: texts });
    assert.equal(saved.status, 200, saved.text.slice(0, 600));
    assert.deepEqual([saved.json.verified, saved.json.plugin], [true, plugin.id]);
    assert.deepEqual([...saved.json.fields].sort(), Object.keys(texts).sort());

    const html = await visit(post.link);
    assert.ok(plain(titleOf(html)).includes(plain(texts.title)), `title: ${titleOf(html)}`);
    assert.equal(plain(metaOf(html, 'name', 'description')), plain(texts.description));
    assert.equal(plain(metaOf(html, 'property', 'og:title')), plain(texts.og_title));
    assert.equal(plain(metaOf(html, 'property', 'og:description')), plain(texts.og_description));
    assert.equal(plain(metaOf(html, 'name', 'twitter:title')), plain(texts.twitter_title));
    assert.equal(plain(metaOf(html, 'name', 'twitter:description')), plain(texts.twitter_description));

    // A page is content too, and an unknown field must not be dropped silently.
    const page = (await call('POST', '/wp/v2/pages', { key, body: { title: 'Seite', status: 'draft' } })).json;
    assert.equal((await call('PUT', `/ld3/v1/posts/${page.id}/seo`, { key, body: { title: 'Seitentitel' } })).status, 200);
    const refused = await call('PUT', `/ld3/v1/posts/${page.id}/seo`, { key, body: { title: 'Neu', erfunden: 'x' } });
    assert.deepEqual([refused.status, refused.json.code, refused.json.data.unsupported_fields], [400, 'ld3_seo_fields_unsupported', ['erfunden']]);
    assert.equal((await call('GET', `/ld3/v1/seo/posts/${page.id}`, { key })).json.metadata.title, 'Seitentitel', 'a refused write changes nothing');
  });
}

test('two SEO plugins: none is guessed', { skip: Boolean(process.env.SEO) }, async () => {
  await e2e.plugins('wp-seopress/seopress.php', 'autodescription/autodescription.php');
  const post = (await call('POST', '/wp/v2/posts', { key, body: { title: 'X', status: 'draft' } })).json;
  assert.equal((await call('PUT', `/ld3/v1/posts/${post.id}/seo`, { key, body: { title: 'Y' } })).json.code, 'ld3_seo_provider_ambiguous');
  assert.equal((await call('GET', '/ld3/v1/seo', { key })).json.code, 'seo_plugin_conflict');
});
