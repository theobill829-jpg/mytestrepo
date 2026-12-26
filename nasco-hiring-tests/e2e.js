/* Browser test against a fresh test site: node e2e.js <site url> <wp-content folder> <screenshot folder> */
const { chromium } = require('playwright'), fs = require('fs'), path = require('path');
const [, , BASE, CONTENT, SHOTS] = process.argv;
let fail = 0;
const t = (n, ok) => { console.log((ok ? 'ok   ' : 'FAIL ') + n); if (!ok) fail++; };
const mails = () => { try { return fs.readFileSync(path.join(CONTENT, 'mail.log'), 'utf8').trim().split('\n').map(l => JSON.parse(l)); } catch (e) { return []; } };
const pdf = { name: 'My CV.pdf', mimeType: 'application/pdf', buffer: Buffer.from('%PDF-1.4\n%test ' + Date.now()) };
(async () => {
  const b = await chromium.launch();
  const ctx = async (o = {}) => { const c = await b.newContext({ viewport: { width: 1280, height: 900 }, ...o }); c.setDefaultTimeout(10000); return c; };
  const login = async (user, pass, o) => { const p = await (await ctx(o)).newPage(); await p.goto(BASE + '/wp-login.php'); await p.fill('#user_login', user); await p.fill('#user_pass', pass); await p.click('#wp-submit'); await p.waitForLoadState(); return p; };
  const shot = (p, n) => p.screenshot({ path: path.join(SHOTS, n + '.png'), fullPage: true });
  const fill = async (p, o = {}) => { const v = { name: 'Ama Mensah', phone: '054 123 4567', email: 'ama@example.com', experience: '1-3', ...o };
    for (const k of ['name', 'phone', 'email']) await p.fill('#nhr-' + k, v[k]); if (v.experience) await p.selectOption('#nhr-experience', v.experience); if (v.message) await p.fill('#nhr-message', v.message); if (v.cv) await p.setInputFiles('#nhr-cv', v.cv); };
  const send = p => Promise.all([p.waitForNavigation(), p.click('.nhr-form button')]);

  const v = await (await ctx()).newPage(), phone = await (await ctx({ viewport: { width: 390, height: 844 } })).newPage();
  await v.goto(BASE + '/careers/');
  t('general application offered when no job is open', await v.getByText('Send a general application').isVisible());

  const hr = await login('hr', 'hr-pass');
  t('hiring login lands on applicants', hr.url().includes('page=nasco-hiring'));
  t('hiring menu holds only Hiring and Profile', (await hr.locator('#adminmenu > li:not(.wp-menu-separator) .wp-menu-name').allInnerTexts()).filter(x => x.trim() && !/Collapse/.test(x)).length === 2);
  for (const u of ['edit.php', 'users.php', 'plugins.php', 'upload.php', 'admin.php?page=nasco-hiring-settings', 'options-general.php']) { const r = await hr.goto(BASE + '/wp-admin/' + u); t('hiring login refused: ' + u, r.status() === 403); }

  await hr.goto(BASE + '/wp-admin/admin.php?page=nasco-hiring-jobs&edit=0');
  await hr.fill('#nhr-title', 'Receptionist & Cashier'); await hr.fill('#nhr-duties', '- Welcome guests\nAnswer the phone'); await hr.fill('#nhr-req', 'WASSCE or higher\nGood spoken English'); await hr.fill('#nhr-closes', '2099-01-31');
  await hr.click('#submit'); await hr.waitForLoadState();
  t('job saved', await hr.getByText('Job saved.').isVisible());
  await shot(hr, 'admin-jobs');
  await v.goto(BASE + '/careers/'); await shot(v, 'careers'); await phone.goto(BASE + '/careers/'); await shot(phone, 'careers-phone');
  await v.getByText('Receptionist & Cashier').click(); await v.waitForLoadState();
  t('job page shows duties and title', await v.getByText('Welcome guests', { exact: true }).isVisible() && await v.locator('h2', { hasText: 'Receptionist & Cashier' }).count() === 1);
  const jobUrl = v.url().split('#')[0]; await phone.goto(jobUrl); await shot(phone, 'job-phone'); await shot(v, 'job');
  t('no sideways scroll on phone', await phone.evaluate(() => document.documentElement.scrollWidth <= innerWidth));

  await fill(v, { phone: '12', email: 'x', experience: '', cv: { ...pdf, buffer: Buffer.from('MZ') } }); await send(v);
  t('errors shown next to fields', await v.locator('.nhr-field-error').count() === 4 && await v.inputValue('#nhr-name') === 'Ama Mensah');
  await shot(v, 'errors');
  t('nothing emailed after errors', mails().length === 0);

  await fill(v, { message: '=1+1 <script>alert(1)</script> I\'m "keen"', cv: pdf });
  const [, resp] = [await send(v), null];
  t('confirmation with reference', /NHJ-[0-9A-F]{7}/.test(await v.locator('.nhr-done').innerText())); await shot(v, 'done');
  const ref = (await v.locator('.nhr-done').innerText()).match(/NHJ-\w+/)[0];
  t('two emails: hotel and applicant', mails().length === 2 && mails()[1].to === 'ama@example.com' && mails()[0].message.includes('page=nasco-hiring&id='));
  await v.goto(jobUrl); await fill(v, { message: '=1+1 <script>alert(1)</script> I\'m "keen"', cv: pdf }); await send(v);
  t('sent twice, stored once', (await v.locator('.nhr-done').innerText()).includes(ref) && mails().length === 2);

  const big = path.join(SHOTS, 'big.pdf'); fs.writeFileSync(big, Buffer.concat([Buffer.from('%PDF-1.4'), Buffer.alloc(15e6)]));
  await phone.goto(jobUrl); await fill(phone, { cv: big }); await phone.click('.nhr-form button');
  t('big file stopped in the browser', !phone.url().includes('applied') && await phone.evaluate(() => !document.querySelector('#nhr-cv').checkValidity()));
  const r = await phone.request.post(jobUrl, { multipart: { nhr_apply: '1', nhr_cv: { name: 'a.pdf', mimeType: 'application/pdf', buffer: fs.readFileSync(big) } } });
  t('big file explained without JavaScript', (await r.text()).includes('too big, so nothing was sent')); fs.unlinkSync(big);
  const nojs = await (await ctx({ javaScriptEnabled: false })).newPage(); await nojs.goto(jobUrl); await fill(nojs, { name: 'Kofi Boateng', email: '', cv: pdf }); await send(nojs);
  t('works without JavaScript or email', await nojs.locator('.nhr-done').count() === 1 && mails().length === 3);

  await hr.goto(BASE + '/wp-admin/admin.php?page=nasco-hiring'); await shot(hr, 'admin-list');
  t('applicants listed', await hr.locator('.nhr-table tbody tr').count() === 2);
  await hr.getByRole('link', { name: 'Ama Mensah' }).click(); await hr.waitForLoadState();
  t('message shown, script gone', (await hr.locator('.nhr-panel').first().innerText()).includes('I\'m "keen"') && await hr.locator('.nhr-panel script').count() === 0);
  t('whatsapp link', await hr.locator('a[href="https://wa.me/233541234567"]').count() === 1);
  const cv = await hr.getByText('Open CV').getAttribute('href');
  const got = await hr.request.get(cv); t('hiring login opens CV', got.status() === 200 && got.headers()['content-type'] === 'application/pdf' && (await got.body()).equals(pdf.buffer));
  const anon = await v.request.get(cv); t('visitor cannot open CV', !(await anon.body()).toString().includes('%PDF'));
  const guest = await login('guest', 'guest-pass'); const gr = await guest.request.get(cv);
  t('guest account cannot open CV', gr.status() === 403); const gl = await guest.goto(BASE + '/wp-admin/admin.php?page=nasco-hiring'); t('guest account kept out of Hiring', gl.status() !== 200 && !(await guest.content()).includes('Ama Mensah'));
  await hr.selectOption('#nhr-stage', 'interview'); await hr.getByText('Update stage').click(); await hr.waitForLoadState();
  await hr.fill('#nhr-note', "Call her on Monday, she's great"); await hr.getByText('Add note').click(); await hr.waitForLoadState();
  t('stage and note saved', await hr.inputValue('#nhr-stage') === 'interview' && await hr.getByText("Call her on Monday, she's great").isVisible()); await shot(hr, 'admin-applicant');
  await hr.goto(BASE + '/wp-admin/admin.php?page=nasco-hiring&stage=interview'); t('stage filter', await hr.locator('.nhr-table tbody tr').count() === 1);
  const csv = await (await hr.request.get(await hr.getByText('Download for Excel').getAttribute('href'))).text();
  t('excel download follows the filter and is safe', csv.includes('Ama Mensah') && !csv.includes('Kofi') && csv.includes("\"'=1+1"));

  await v.goto(jobUrl); await fill(v, { name: 'Late Person', cv: pdf });
  await hr.goto(BASE + '/wp-admin/admin.php?page=nasco-hiring-jobs'); await hr.getByRole('button', { name: 'Close', exact: true }).click(); await hr.waitForLoadState();
  await send(v); t('job closed while typing', await v.getByText('your application was not sent').isVisible() && mails().length === 3);

  await hr.goto(BASE + '/wp-admin/admin.php?page=nasco-hiring'); await hr.getByRole('link', { name: 'Kofi Boateng' }).click(); await hr.waitForLoadState();
  hr.on('dialog', d => d.accept()); await hr.getByText('Delete this application').click(); await hr.waitForLoadState();
  t('application deleted', await hr.locator('.nhr-table tbody tr').count() === 1);

  const ad = await login('admin', 'admin'); t('administrator keeps normal dashboard', ad.url().endsWith('/wp-admin/'));
  await ad.goto(BASE + '/wp-admin/admin.php?page=nasco-hiring-settings'); await ad.fill('#nhr-keep', '6'); await ad.click('#submit'); await ad.waitForLoadState();
  t('settings saved', await ad.inputValue('#nhr-keep') === '6'); await v.goto(BASE + '/careers/?apply=general'); t('form states the new period', await v.getByText('We delete them after 6 months.').isVisible());
  const m = await login('hr', 'hr-pass', { viewport: { width: 390, height: 844 } }); await shot(m, 'admin-phone');
  await b.close(); console.log(fail ? fail + ' FAILED' : 'ALL PASSED'); process.exit(fail ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });
