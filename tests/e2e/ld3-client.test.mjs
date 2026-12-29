// LD3's own WordPress client (LD3_REPO=/path/to/ld3) against this plugin: does the backend accept the connector?
import assert from 'node:assert/strict';
import { join } from 'node:path';
import { before, test } from 'node:test';
import { SITE, e2e, signIn } from './site.mjs';

let admin;
before(async () => { await e2e.plugins(); admin = await signIn(); });

test('LD3\'s own WordPress client works with the key', { skip: !process.env.LD3_REPO && 'LD3_REPO is not set' }, async () => {
  const { createWordPress, withMarker, markerOf } = await import(join(process.env.LD3_REPO, 'apps/shell/server/connectors/wordpress.mjs'));
  const { createConnectorHttp } = await import(join(process.env.LD3_REPO, 'apps/shell/server/connectors/http.mjs'));
  const { key } = (await admin.call('POST', '/ld3/v1/admin/key')).json;
  // `ld3` + key is what a person types into LD3's "Connect website" dialog; LD3 stores `user:password`.
  const wp = createWordPress({ http: createConnectorHttp({ guard: async () => null }), site: SITE, secret: `ld3:${key}` });
  const verified = await wp.verify();
  assert.equal(verified.ok, true, JSON.stringify(verified));
  assert.deepEqual(verified.can, { draft: true, publish: true, upload: true, create_terms: true, manage_options: true });

  const marker = `job-${Date.now()}`;
  const png = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==', 'base64');
  const media = await wp.uploadMedia({ bytes: png, mediaType: 'image/png', filename: 'bild.png', alt: 'Ein Punkt', title: 'Punkt' });
  assert.deepEqual([media.ok, media.describe], [true, 'ok'], JSON.stringify(media));
  const tags = await wp.termIds('tags', ['Radweg']);
  const created = await wp.createPost({ title: 'Radweg eröffnet', content: withMarker('<p>Der Weg ist frei.</p>', marker), status: 'publish', tags: tags.ids, featured_media: media.id });
  assert.equal(created.ok, true, JSON.stringify(created));
  assert.equal((await wp.findByMarker(markerOf(marker))).post.id, created.post.id, 'a lost answer does not become a second post');
  assert.equal((await wp.updatePost(created.post.id, { title: 'Radweg offen' })).post.title, 'Radweg offen');
  assert.equal((await wp.readBack(created.post.id)).post.featured_media, media.id);
  assert.ok((await wp.searchContent('Radweg')).items.length > 0);
  assert.equal((await wp.readSite()).ok, true);
  assert.equal((await wp.listTerms('categories')).ok, true);
  assert.equal((await wp.listPages()).ok, true);
  assert.equal((await wp.updateSettings({ posts_per_page: 12 })).settings.posts_per_page, 12);
  const reply = await wp.replyComment({ postId: created.post.id, parentId: 1, content: 'Danke!' });
  assert.ok(reply.ok || reply.code === 'wordpress_refused', JSON.stringify(reply));
  assert.equal((await wp.listComments(created.post.id)).ok, true);
  assert.deepEqual((await wp.seoCapabilities()).code, 'seo_plugin_not_found');
});
