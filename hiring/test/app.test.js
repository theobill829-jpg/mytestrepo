// Needs a MySQL/MariaDB database that may be wiped: set TEST_DB_NAME etc.
const { test, before, after, beforeEach } = require('node:test');
const assert = require('node:assert/strict');
const crypto = require('node:crypto');
const { createPool, migrate } = require('../src/db');
const { createApp } = require('../src/app');
const { bootstrapAdmin } = require('../src/auth');
const { purge } = require('../src/retention');
const roles = require('../src/roles');

const name = process.env.TEST_DB_NAME || 'hiring_test';
if (!/test/.test(name)) throw new Error('Refusing to wipe a database without "test" in its name');
const pool = createPool({
  host: process.env.TEST_DB_HOST || '127.0.0.1', port: Number(process.env.TEST_DB_PORT) || 3306,
  database: name, user: process.env.TEST_DB_USER, password: process.env.TEST_DB_PASSWORD,
});
const ADMIN = { email: 'boss@example.com', password: 'correct horse battery' };
const PDF = Buffer.from('%PDF-1.4\nsecret cv\n');
const mailer = { ready: true, fail: false, sent: [], async send(m) { if (this.fail) throw new Error('down'); this.sent.push(m); } };
let server, base;

before(async () => {
  for (const t of ['messages', 'notes', 'cvs', 'applications', 'roles', 'sessions', 'users']) await pool.query(`DROP TABLE IF EXISTS ${t}`);
  await migrate(pool);
  await migrate(pool); // starting twice is safe
  await bootstrapAdmin(pool, ADMIN);
  const app = createApp({ pool, mailer, config: { production: false, siteUrl: 'https://hiring.test', contactEmail: 'jobs@example.com', applyLimit: 1000 } });
  await new Promise((ok) => { server = app.listen(0, '127.0.0.1', ok); });
  base = `http://127.0.0.1:${server.address().port}`;
});
after(async () => { server.close(); server.closeAllConnections(); await pool.end(); });
beforeEach(async () => {
  await pool.query('DELETE FROM applications'); await pool.query('DELETE FROM roles');
  mailer.sent = []; mailer.fail = false; mailer.ready = true;
});

const get = (path, headers) => fetch(base + path, { redirect: 'manual', headers });
async function addRole(extra = {}, open = true) {
  const id = await roles.create(pool, {
    type: 'job', location: 'Utrecht', remote: false, pay_en: '€3,000', pay_nl: '', title_en: 'Ads person', title_nl: '',
    work_en: 'Do <b>ads</b>', work_nl: '', wants_en: '- Care', wants_nl: '', ...extra,
  });
  if (open) await roles.open(pool, id);
  return id;
}
function applyForm(extra = {}, file = PDF, filename = 'My CV é.pdf') {
  const form = new FormData();
  const values = { name: 'Ada Test', email: 'ada@example.com', phone: '+31 6 12345678', portfolio: 'example.com/work', consent: '1', submission_key: crypto.randomUUID(), ...extra };
  for (const [k, v] of Object.entries(values)) if (v !== null) form.set(k, v);
  if (file) form.set('cv', new Blob([file]), filename);
  return form;
}
const apply = (id, form, lang = 'en') => fetch(`${base}/${lang}/roles/${id}`, { method: 'POST', body: form, redirect: 'manual' });
const all = async (table = 'applications') => (await pool.query(`SELECT * FROM ${table}`))[0];

async function login() {
  const res = await fetch(`${base}/admin/login`, { method: 'POST', body: new URLSearchParams(ADMIN), redirect: 'manual' });
  assert.equal(res.status, 303);
  assert.match(res.headers.get('set-cookie'), /HttpOnly/i);
  const cookie = res.headers.get('set-cookie').split(';')[0];
  const html = await (await get('/admin', { cookie })).text();
  const csrf = html.match(/name="csrf" content="([0-9a-f]{64})"/)[1];
  const post = (path, body = {}) => fetch(base + path, { method: 'POST', redirect: 'manual', headers: { cookie }, body: new URLSearchParams({ _csrf: csrf, ...body }) });
  return { cookie, csrf, post, page: (p) => get(p, { cookie }) };
}

// --- Public site ---
test('home sends people to their language, and works with no roles', async () => {
  assert.equal((await get('/', { 'accept-language': 'nl-NL,nl;q=0.9' })).headers.get('location'), '/nl');
  assert.equal((await get('/', { 'accept-language': 'fr' })).headers.get('location'), '/en');
  assert.match(await (await get('/en')).text(), /All our desks are taken/);
  assert.match(await (await get('/nl/privacy')).text(), /4 weken/);
});

test('drafts and unknown roles are 404, closed roles take no applications', async () => {
  const draft = await addRole({}, false);
  assert.equal((await get(`/en/roles/${draft}`)).status, 404);
  assert.equal((await get('/en/roles/99999')).status, 404);
  assert.equal((await get('/en/roles/abc')).status, 404);
  const id = await addRole();
  await roles.close(pool, id);
  assert.match(await (await get(`/en/roles/${id}`)).text(), /This role is closed/);
  const res = await apply(id, applyForm());
  assert.equal(res.status, 410);
  assert.match(await res.text(), /This role is closed/);
  assert.equal((await all()).length, 0);
});

test('filters by type, location and remote', async () => {
  await addRole({ title_en: 'AAA' });
  await addRole({ title_en: 'BBB', type: 'freelance', location: '', remote: true });
  const shown = async (q) => { const h = (await (await get(`/en?${q}`)).text()).split('class="roles"')[1] || ''; return ['AAA', 'BBB'].filter((x) => h.includes(x)).join(); };
  assert.equal(await shown(''), 'BBB,AAA'.split(',').sort().join());
  assert.equal(await shown('type=job'), 'AAA');
  assert.equal(await shown('location=remote'), 'BBB');
  assert.equal(await shown('location=Utrecht'), 'AAA');
  assert.equal(await shown('type=freelance&location=Utrecht'), '');
  assert.equal((await get('/en?type=a&type=b&location=x&location=y')).status, 200);
});

test('Dutch falls back to English, and role text is escaped', async () => {
  const id = await addRole();
  const html = await (await get(`/nl/roles/${id}`)).text();
  assert.match(html, /Ads person/); assert.match(html, /Het werk/);
  assert.ok(!html.includes('<b>ads</b>')); assert.match(html, /<li>Care<\/li>/);
});

// --- Applying ---
test('a good application is stored with its CV and confirmed in the right language', async () => {
  const id = await addRole({ question1_en: 'Why?', title_nl: 'Advertentiemens' });
  const res = await apply(id, applyForm({ answer1: 'Because' }), 'nl');
  assert.equal(res.headers.get('location'), '/nl/thanks');
  const [a] = await all();
  assert.equal(a.answer1, 'Because'); assert.equal(a.question1, 'Why?'); assert.equal(a.portfolio, 'https://example.com/work');
  const [cv] = await all('cvs');
  assert.equal(cv.filename, 'My CV é.pdf'); assert.deepEqual(cv.data, PDF);
  assert.match(mailer.sent[0].subject, /sollicitatie ontvangen: Advertentiemens/);
  assert.equal(mailer.sent[0].to, 'ada@example.com');
});

test('refuses missing consent, bad details, missing answers and unsafe links', async () => {
  const id = await addRole({ question1_en: 'Why?' });
  for (const [extra, text] of [
    [{ answer1: 'x', consent: null }, /need your agreement/], [{ answer1: 'x', email: 'nope' }, /email address like/],
    [{}, /Answer this question/], [{ answer1: 'x', portfolio: 'javascript:alert(1)//a.b' }, /web address like/], [{ answer1: 'x', phone: 'call me' }, /phone number/],
  ]) {
    const res = await apply(id, applyForm(extra));
    assert.equal(res.status, 422); const html = await res.text();
    assert.match(html, text); assert.match(html, /value="Ada Test"/);
  }
  assert.equal((await all()).length, 0);
});

test('refuses files that are not really documents, and files over 5 MB', async () => {
  const id = await addRole();
  for (const form of [applyForm({}, Buffer.from('MZ program')), applyForm({}, PDF, 'cv.exe'), applyForm({}, null)]) assert.equal((await apply(id, form)).status, 422);
  const big = await apply(id, applyForm({}, Buffer.concat([PDF, Buffer.alloc(5 * 1024 * 1024)])));
  assert.equal(big.status, 422); assert.match(await big.text(), /over 5 MB/);
  assert.equal((await all()).length, 0);
});

test('sending the same form twice makes one application', async () => {
  const id = await addRole(); const submission_key = crypto.randomUUID();
  const res = await Promise.all([apply(id, applyForm({ submission_key })), apply(id, applyForm({ submission_key }))]);
  assert.deepEqual(res.map((r) => r.headers.get('location')), ['/en/thanks', '/en/thanks']);
  assert.equal((await all()).length, 1); assert.equal(mailer.sent.length, 1);
});

test('a broken mail server does not lose the application', async () => {
  mailer.fail = true;
  assert.equal((await apply(await addRole(), applyForm())).status, 303);
  assert.equal((await all()).length, 1);
});

// --- Private area ---
test('nothing private is reachable without logging in', async () => {
  await apply(await addRole(), applyForm()); const [a] = await all();
  for (const p of ['', '/roles', '/roles/new', '/password', `/applications/${a.id}`, `/applications/${a.id}/cv`]) {
    const res = await get(`/admin${p}`);
    assert.equal(res.headers.get('location'), '/admin/login', p); assert.ok(!(await res.text()).includes('secret cv'));
  }
  assert.equal((await fetch(`${base}/admin/applications/${a.id}/delete`, { method: 'POST', redirect: 'manual' })).status, 303);
  assert.equal((await all()).length, 1);
  assert.equal((await fetch(`${base}/admin/login`, { method: 'POST', body: new URLSearchParams({ email: ADMIN.email, password: 'wrong' }) })).status, 401);
});

test('changes need the security token', async () => {
  const s = await login(); const id = await addRole();
  assert.equal((await s.post(`/admin/roles/${id}/close`, { _csrf: 'x' })).status, 403);
  assert.equal((await roles.get(pool, id)).status, 'open');
});

test('create, publish, edit and close a role', async () => {
  const s = await login();
  const fields = { type: 'internship', location: 'Delft', pay_en: '€500', title_en: 'Intern', work_en: 'Work', wants_en: 'Wants' };
  assert.equal((await s.post('/admin/roles', { ...fields, pay_en: '' })).status, 422);
  await s.post('/admin/roles', { ...fields, action: 'save' });
  const [role] = await all('roles'); assert.equal(role.status, 'draft');
  await s.post(`/admin/roles/${role.id}`, { ...fields, title_en: 'Better intern', action: 'publish' });
  assert.match(await (await get('/en')).text(), /Better intern/);
  assert.equal((await s.page(`/admin/roles/${role.id}`)).status, 200);
  await s.post(`/admin/roles/${role.id}/close`);
  assert.ok(!(await (await get('/en')).text()).includes('Better intern'));
  assert.match(await (await s.page('/admin/roles')).text(), /Closed/);
});

test('work through an applicant: CV, stage, note, email, delete', async () => {
  const s = await login(); await apply(await addRole(), applyForm({ name: '<script>Eve' })); const [{ id }] = await all();
  const url = `/admin/applications/${id}`;
  const cv = await s.page(`${url}/cv`);
  assert.equal(cv.headers.get('content-type'), 'application/pdf'); assert.match(cv.headers.get('content-disposition'), /^inline/);
  assert.deepEqual(Buffer.from(await cv.arrayBuffer()), PDF);
  const moved = await fetch(`${base}${url}/stage`, { method: 'POST', headers: { cookie: s.cookie, 'x-csrf-token': s.csrf }, body: new URLSearchParams({ stage: 'interview' }) });
  assert.equal(moved.status, 204); assert.equal((await all())[0].stage, 'interview');
  assert.equal((await s.post(`${url}/stage`, { stage: 'nonsense' })).status, 422);
  await s.post(`${url}/notes`, { body: 'Good call' });
  mailer.sent = [];
  assert.match(await (await s.post(`${url}/messages`, { subject: 'Hi', body: 'At [time 1]?' })).text(), /Replace \[time 1\]/);
  assert.equal(mailer.sent.length, 0);
  await s.post(`${url}/messages`, { subject: 'Hi', body: 'Tuesday at 10?' });
  assert.equal(mailer.sent[0].text, 'Tuesday at 10?');
  mailer.fail = true;
  assert.match(await (await s.post(`${url}/messages`, { subject: 'Again', body: 'Keep my text' })).text(), /not sent[\s\S]*Keep my text/);
  assert.equal((await all('messages')).length, 1);
  const html = await (await s.page(url)).text();
  assert.match(html, /Good call/); assert.match(html, /Tuesday at 10/); assert.ok(!html.includes('<script>Eve'));
  await s.post(`${url}/delete`);
  for (const t of ['applications', 'cvs', 'notes', 'messages']) assert.equal((await all(t)).length, 0, t);
});

test('changing the password signs out other devices; logging out works', async () => {
  const s = await login(); const other = await login();
  const next = 'another long password';
  assert.equal((await s.post('/admin/password', { current: 'wrong', password: next, again: next })).status, 422);
  assert.equal((await s.post('/admin/password', { current: ADMIN.password, password: next, again: next })).status, 303);
  assert.equal((await other.page('/admin')).status, 302 + 1); assert.equal((await s.page('/admin')).status, 200);
  ADMIN.password = next;
  await s.post('/admin/logout'); assert.equal((await s.page('/admin')).status, 303);
});

// --- Privacy promise ---
test('deletes at 4 weeks, or 1 year for those who agreed; open and reopened roles are kept', async () => {
  const id = await addRole();
  await apply(id, applyForm({ name: 'Short' })); await apply(id, applyForm({ name: 'Long', keep_year: '1' }));
  const names = async () => (await all()).map((a) => a.name).join();
  const closedAgo = (days) => pool.query("UPDATE roles SET status='closed', closed_at = UTC_TIMESTAMP() - INTERVAL ? DAY WHERE id = ?", [days, id]);
  await purge(pool); assert.equal(await names(), 'Short,Long');
  await closedAgo(27); await purge(pool); assert.equal(await names(), 'Short,Long');
  await roles.close(pool, id); // closing again must not restart the clock
  await closedAgo(28); await roles.close(pool, id); await purge(pool); assert.equal(await names(), 'Long');
  await closedAgo(364); await purge(pool); assert.equal(await names(), 'Long');
  await closedAgo(400); await roles.open(pool, id); await purge(pool); assert.equal(await names(), 'Long');
  await closedAgo(367); await purge(pool); assert.equal(await names(), '');
  assert.equal((await all('cvs')).length, 0);
});
