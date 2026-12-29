// A small client for the test WordPress: a signed-in administrator (cookie + nonce), a caller with a key, or nobody.
import assert from 'node:assert/strict';

export const SITE = process.env.WP_URL ?? `http://127.0.0.1:${process.env.PORT ?? '24870'}`;

const parse = async (response) => {
  const text = await response.text();
  let json = null;
  try { json = JSON.parse(text); } catch { /* not JSON: `text` says what came instead */ }
  return { status: response.status, json, text, headers: response.headers };
};

export async function call(method, path, { body, key, headers = {} } = {}) {
  return parse(await fetch(`${SITE}/wp-json${path}`, {
    method,
    redirect: 'manual',
    headers: { ...(body === undefined ? {} : { 'content-type': 'application/json' }), ...(key ? { authorization: `Bearer ${key}` } : {}), ...headers },
    body: body === undefined ? undefined : JSON.stringify(body),
  }));
}

/** `Promise.all` with at most three requests at once: the test server has three workers. */
export async function all(list, work) {
  const out = new Array(list.length);
  let next = 0;
  await Promise.all([1, 2, 3].map(async () => { while (next < list.length) { const at = next; next += 1; out[at] = await work(list[at], at); } }));
  return out;
}

/** Signs in through wp-login.php like a person. */
export async function signIn(name = 'admin', pass = 'password') {
  const jar = new Map([['wordpress_test_cookie', 'WP+Cookie+check']]);
  const cookie = () => [...jar].map(([key, value]) => `${key}=${value}`).join('; ');
  const keep = (response) => { for (const line of response.headers.getSetCookie()) { const [pair] = line.split(';'); const at = pair.indexOf('='); jar.set(pair.slice(0, at), pair.slice(at + 1)); } return response; };
  const answer = keep(await fetch(`${SITE}/wp-login.php`, { method: 'POST', redirect: 'manual', headers: { cookie: cookie(), 'content-type': 'application/x-www-form-urlencoded' }, body: new URLSearchParams({ log: name, pwd: pass, 'wp-submit': 'Log In', testcookie: '1' }) }));
  assert.equal(answer.status, 302, `sign-in of ${name} failed`);
  const nonce = await (await fetch(`${SITE}/wp-admin/admin-ajax.php?action=rest-nonce`, { headers: { cookie: cookie() } })).text();
  return {
    cookie,
    call: (method, path, options = {}) => call(method, path, { ...options, headers: { cookie: cookie(), 'x-wp-nonce': nonce, ...(options.headers ?? {}) } }),
    page: async (path) => parse(await fetch(`${SITE}${path}`, { redirect: 'manual', headers: { cookie: cookie() } })),
  };
}

export const e2e = {
  plugins: async (...active) => { const answer = await call('POST', '/ld3-e2e/v1/plugins', { body: { active } }); assert.equal(answer.status, 200, answer.text.slice(0, 500)); },
  option: async (name, value) => (await call('POST', '/ld3-e2e/v1/option', { body: { name, ...(value === undefined ? {} : { value }) } })).json.value,
  forget: async (name) => { await call('POST', '/ld3-e2e/v1/option', { body: { name, delete: true } }); },
  user: async (name, pass, role) => (await call('POST', '/ld3-e2e/v1/user', { body: { name, pass, role } })).json.id,
};

/** What a visitor's browser gets. */
export const visit = async (url) => (await fetch(url)).text();
export const metaOf = (html, attribute, name) => {
  const tag = [...html.matchAll(/<meta\s[^>]*>/g)].map((found) => found[0]).find((text) => text.includes(`${attribute}="${name}"`));
  return tag ? decode(/content="([^"]*)"/.exec(tag)?.[1] ?? '') : null;
};
export const titleOf = (html) => decode(/<title>([^<]*)<\/title>/.exec(html)?.[1] ?? '');
const decode = (text) => text.replace(/&amp;/g, '&').replace(/&#0?38;/g, '&').replace(/&quot;/g, '"').replace(/&#0?39;/g, "'").replace(/&#8211;/g, '–');
