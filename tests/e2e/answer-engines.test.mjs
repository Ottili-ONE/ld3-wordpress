import assert from 'node:assert/strict';
import { before, test } from 'node:test';
import { SITE, call, e2e, signIn, visit } from './site.mjs';

let key;

before(async () => {
  await e2e.plugins();
  const admin = await signIn();
  key = (await admin.call('POST', '/ld3/v1/admin/key')).json.key;
});

test('LD3 answer data is stored, verified and rendered as structured data', async () => {
  const post = await call('POST', '/wp/v2/posts', {
    key,
    body: { title: 'LD3 Answer Engine Regression', content: '<p>Article body</p>', status: 'publish' },
  });
  assert.equal(post.status, 201, post.text.slice(0, 500));

  const saved = await call('PUT', `/ld3/v1/posts/${post.json.id}/answers`, {
    key,
    body: {
      type: 'NewsArticle',
      summary: 'A short, direct answer for search engines.',
      faq: [{ question: 'What is LD3?', answer: 'An editorial automation platform.' }],
      sources: [{ url: 'https://example.org/source', title: 'Primary source', publisher: 'Example' }],
      about: ['LD3', 'WordPress'],
    },
  });
  assert.equal(saved.status, 200, saved.text.slice(0, 500));
  assert.deepEqual([saved.json.verified, saved.json.faq, saved.json.sources], [true, 1, 1]);

  const html = await visit(post.json.link);
  const match = html.match(/<script[^>]*class="ld3-answers"[^>]*>([\\s\\S]*?)<\\/script>/);
  assert.ok(match, 'answer-engine JSON-LD is present in the page head');
  const graph = JSON.parse(match[1]);
  assert.equal(graph['@graph'][0]['@type'], 'NewsArticle');
  assert.equal(graph['@graph'][0].abstract, 'A short, direct answer for search engines.');
  assert.equal(graph['@graph'][1]['@type'], 'FAQPage');

  const llms = await fetch(`${SITE}/llms.txt`);
  assert.equal(llms.status, 200);
  assert.match(await llms.text(), /LD3 Answer Engine Regression/);
});

test('empty answer data removes the stored answer and its structured data', async () => {
  const post = await call('POST', '/wp/v2/posts', {
    key,
    body: { title: 'LD3 Empty Answer Regression', status: 'publish' },
  });
  assert.equal(post.status, 201, post.text.slice(0, 500));
  const saved = await call('PUT', `/ld3/v1/posts/${post.json.id}/answers`, {
    key,
    body: { summary: 'Temporary answer' },
  });
  assert.equal(saved.status, 200, saved.text.slice(0, 500));
  const removed = await call('PUT', `/ld3/v1/posts/${post.json.id}/answers`, { key, body: {} });
  assert.equal(removed.status, 200, removed.text.slice(0, 500));
  assert.equal(removed.json.verified, true);
  assert.ok(!(await visit(post.json.link)).includes('ld3-answers'));
});

test('answer data requires the WordPress post edit permission', async () => {
  const post = await call('POST', '/wp/v2/posts', {
    key,
    body: { title: 'LD3 Permission Regression', status: 'publish' },
  });
  assert.equal(post.status, 201, post.text.slice(0, 500));
  const refused = await call('PUT', `/ld3/v1/posts/${post.json.id}/answers`, {
    body: { summary: 'Unauthenticated write' },
  });
  assert.ok([401, 403].includes(refused.status), refused.text.slice(0, 500));
});
