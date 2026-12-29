// The Events Calendar, SiteOrigin and the bridge door itself, against the real plugins.
import assert from 'node:assert/strict';
import { before, test } from 'node:test';
import { call, e2e, signIn, visit } from './site.mjs';

let key;
let admin;
before(async () => {
  await e2e.plugins('the-events-calendar/the-events-calendar.php', 'so-widgets-bundle/so-widgets-bundle.php', 'siteorigin-panels/siteorigin-panels.php');
  admin = await signIn();
  key = (await admin.call('POST', '/ld3/v1/admin/key')).json.key;
});

test('an event is created once, updated in place and read back', async () => {
  const can = await call('GET', '/ld3/v1/events-calendar/capabilities', { key });
  assert.equal(can.status, 200, can.text.slice(0, 600));
  assert.deepEqual([can.json.can.create, can.json.can.publish, can.json.can.assign_categories, can.json.can.venue_create], [true, true, true, true]);
  assert.deepEqual([can.json.features.categories, can.json.features.tags, can.json.can.assign_tags], [true, true, true]);

  const category = await call('POST', '/wp/v2/tribe_events_cat', { key, body: { name: `Konzert ${Date.now()}` } });
  assert.equal(category.status, 201, category.text.slice(0, 400));
  const tag = await call('POST', '/wp/v2/tags', { key, body: { name: `Event-Tag-${Date.now()}` } });
  assert.equal(tag.status, 201, tag.text.slice(0, 400));
  const pack = `pkg_event_${Date.now()}`;
  const event = {
    package_id: pack, version_id: 'ver_1', title: 'Adventskonzert', description: '<p>Chor & Orgel</p>', status: 'publish',
    start_date: '2027-01-10 17:00:00', end_date: '2027-01-10 19:00:00', timezone: 'Europe/Berlin', cost: 12.5, currency_symbol: '€', url: 'https://example.org/konzert',
    venue: { name: 'Stadtkirche', address: 'Marktplatz 1', city: 'Gerolzhofen', zip: '97447', country: 'Germany' }, organizer: { name: 'Kantorei', email: 'kantorei@example.org' }, category_names: [category.json.name], tag_names: [tag.json.name],
  };
  const made = await call('POST', '/ld3/v1/events-calendar/events', { key, body: event });
  assert.equal(made.status, 200, made.text.slice(0, 800));
  const first = made.json.event;
  assert.equal(made.json.created, true);
  assert.deepEqual(
    [first.start_date, first.end_date, first.timezone, first.all_day, first.cost, first.currency_symbol, first.venue.name, first.organizers[0].name, first.categories, first.tags, first.version_id],
    ['2027-01-10 17:00:00', '2027-01-10 19:00:00', 'Europe/Berlin', false, 12.5, '€', 'Stadtkirche', 'Kantorei', [category.json.name], [tag.json.name], 'ver_1'],
  );
  const page = await visit(first.url);
  assert.ok(page.includes('Adventskonzert') && page.includes('Stadtkirche'), 'a visitor sees the event with its place');

  const again = await call('POST', '/ld3/v1/events-calendar/events', { key, body: event });
  assert.deepEqual([again.json.created, again.json.resumed, again.json.event.id], [false, true, first.id]);
  const moved = await call('POST', '/ld3/v1/events-calendar/events', { key, body: { ...event, version_id: 'ver_2', start_date: '2027-01-11 18:00:00', end_date: '2027-01-11 20:00:00', timezone: 'Europe/Vienna' } });
  assert.equal(moved.status, 200, moved.text.slice(0, 800));
  assert.deepEqual([moved.json.created, moved.json.updated, moved.json.event.id, moved.json.event.start_date, moved.json.event.timezone, moved.json.event.version_id, moved.json.event.venue.id], [false, true, first.id, '2027-01-11 18:00:00', 'Europe/Vienna', 'ver_2', first.venue.id]);
  const found = await call('GET', `/ld3/v1/events-calendar/publications/lookup?package_id=${pack}&version_id=ver_2`, { key });
  assert.deepEqual([found.json.found, found.json.event.id], [true, first.id]);
  const stranger = await call('POST', `/ld3/v1/events-calendar/events/${first.id}`, { key, body: { ...event, package_id: 'pkg_other' } });
  assert.equal(stranger.json.code, 'ld3_event_ownership_conflict');
});

test('all-day drafts, and what is refused', async () => {
  const base = { version_id: 'ver_1', title: 'Markttag', all_day: true, start_date: '2027-05-01', timezone: 'Europe/Berlin' };
  const day = await call('POST', '/ld3/v1/events-calendar/events', { key, body: { ...base, package_id: `pkg_day_${Date.now()}` } });
  assert.equal(day.status, 200, day.text.slice(0, 600));
  assert.deepEqual([day.json.event.status, day.json.event.all_day, day.json.event.start_date.slice(0, 10), day.json.event.end_date.slice(0, 10)], ['draft', true, '2027-05-01', '2027-05-01']);
  const edited = await call('POST', '/ld3/v1/events-calendar/events', { key, body: { ...base, package_id: day.json.event.package_id, version_id: 'ver_2', title: 'Markttag Mai' } });
  assert.deepEqual([edited.status, edited.json.event?.title], [200, 'Markttag Mai'], edited.text.slice(0, 400));
  for (const [change, code] of [[{ title: '' }, 'ld3_event_title_required'], [{ start_date: '2027-02-30' }, 'ld3_event_dates_required'], [{ timezone: 'Mond/Krater' }, 'ld3_event_timezone_invalid'], [{ category_names: ['Gibt es nicht'] }, 'ld3_event_category_missing'], [{ package_id: 'a b' }, 'ld3_event_correlation_invalid']]) {
    const answer = await call('POST', '/ld3/v1/events-calendar/events', { key, body: { ...base, package_id: `pkg_bad_${Date.now()}`, ...change } });
    assert.equal(answer.json.code, code);
  }
});

test('SiteOrigin: LD3 replaces its text and leaves the other widgets alone', async () => {
  assert.equal((await call('GET', '/ld3/v1/siteorigin', { key })).json.available, true);
  const marker = `ld3:job-${Date.now()}`;
  const packageId = `pkg_siteorigin_${Date.now()}`;
  const body = { title: 'Im Baukasten', content: '<p>Erste Fassung</p>', status: 'publish', marker, package_id: packageId, version_id: 'ver_siteorigin_1', categories: [1] };
  const made = await call('POST', '/ld3/v1/siteorigin/posts', { key, body });
  assert.equal(made.status, 201, made.text.slice(0, 600));
  assert.equal((await call('GET', `/ld3/v1/siteorigin/lookup?marker=${marker}`, { key })).json.post.id, made.json.id);
  const publication = await call('GET', `/ld3/v1/publications/lookup?package_id=${packageId}`, { key });
  assert.deepEqual([publication.json.found, publication.json.version_id, publication.json.post.id, publication.json.post.type], [true, 'ver_siteorigin_1', made.json.id, 'post']);
  assert.ok((await visit(made.json.link)).includes('Erste Fassung'));
  const next = await call('POST', `/ld3/v1/siteorigin/posts/${made.json.id}`, { key, body: { ...body, version_id: 'ver_siteorigin_2', content: '<p>Zweite Fassung</p>' } });
  const updatedPublication = await call('GET', `/ld3/v1/publications/lookup?package_id=${packageId}`, { key });
  assert.equal(updatedPublication.json.version_id, 'ver_siteorigin_2');
  assert.equal(next.status, 200, next.text.slice(0, 600));
  const html = await visit(made.json.link);
  assert.ok(html.includes('Zweite Fassung') && !html.includes('Erste Fassung'));
  assert.equal((await call('POST', '/ld3/v1/siteorigin/posts', { key, body: { ...body, status: 'kaputt' } })).json.code, 'ld3_siteorigin_status_invalid');
});

test('the bridge door checks arguments and permission, and a switched-off bridge is gone', async () => {
  const { bridges } = (await call('GET', '/ld3/v1/bridges', { key })).json;
  const events = bridges.find((bridge) => bridge.id === 'events-calendar');
  assert.ok(events.active && events.actions.some((action) => action.name === 'save' && action.writes));
  assert.equal((await call('POST', '/ld3/v1/bridges/events-calendar/capabilities', { key, body: {} })).json.available, true);
  assert.equal((await call('POST', '/ld3/v1/bridges/events-calendar/lookup', { key, body: {} })).json.code, 'ld3_bridge_args_missing');
  assert.equal((await call('POST', '/ld3/v1/bridges/events-calendar/lookup', { key, body: { package_id: 'a', version_id: 'b', extra: 1 } })).json.code, 'ld3_bridge_args_unknown');
  assert.equal((await call('POST', '/ld3/v1/bridges/events-calendar/capabilities', { body: {} })).status, 401);
  // `demo` is registered by the test helper the way a third-party plugin would do it.
  assert.deepEqual((await call('POST', '/ld3/v1/bridges/demo/double', { key, body: { number: 21 } })).json, { result: 42 });
  assert.equal((await call('POST', '/ld3/v1/bridges/demo/double', { key, body: { number: 'viel' } })).status, 400);
  assert.equal((await call('POST', '/ld3/v1/bridges/demo/open', { key, body: {} })).status, 403, 'an action without a permission check stays shut');

  await admin.call('POST', '/ld3/v1/admin/bridges/events-calendar', { body: { enabled: false } });
  try {
    assert.equal((await call('GET', '/ld3/v1/events-calendar/capabilities', { key })).status, 404);
    assert.equal((await call('POST', '/ld3/v1/bridges/events-calendar/capabilities', { key, body: {} })).status, 404);
  } finally {
    await admin.call('POST', '/ld3/v1/admin/bridges/events-calendar', { body: { enabled: true } });
  }
});
