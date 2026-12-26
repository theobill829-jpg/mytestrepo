const crypto = require('node:crypto');
const express = require('express');
const multer = require('multer');
const { rateLimit } = require('express-rate-limit');
const i18n = require('../i18n');
const roles = require('../roles');
const applications = require('../applications');
const mail = require('../mail');

module.exports = ({ pool, mailer, config }) => {
  const router = express.Router();

  const receiveCv = multer({
    storage: multer.memoryStorage(),
    limits: { fileSize: applications.MAX_CV_BYTES, files: 1, fields: 20, fieldSize: 20000 },
    defParamCharset: 'utf8',
  }).single('cv');

  const limitApplying = rateLimit({
    windowMs: 60 * 60 * 1000, limit: config.applyLimit || 20, standardHeaders: true, legacyHeaders: false,
    handler: (req, res) => message(res, 429, 'tooMany'),
  });

  const message = (res, status, key) => {
    const { t } = res.locals;
    res.status(status).render('public/message', { title: t[`${key}Title`], text: t[`${key}Text`], noindex: true });
  };

  const setLang = (lang) => (req, res, next) => {
    res.locals.lang = lang;
    res.locals.t = i18n[lang];
    res.locals.path = req.baseUrl + (req.path === '/' ? '' : req.path);
    next();
  };

  const findRole = async (req, res) => {
    const match = /^(\d{1,9})(?:-|$)/.exec(req.params.role);
    const row = match && await roles.get(pool, Number(match[1]));
    if (row && row.status !== 'draft') return row;
    message(res, 404, 'notFound');
    return null;
  };

  const showRole = (res, row, status, form = {}) => {
    const { lang } = res.locals;
    const role = roles.localize(row, lang);
    res.status(status).render('public/role', {
      title: role.title, role, values: form.values || {}, errors: form.errors || {},
      key: form.key || crypto.randomUUID(), noindex: role.status === 'closed',
      altPath: roles.localize(row, lang === 'nl' ? 'en' : 'nl').path,
    });
  };

  const site = express.Router({ mergeParams: true });

  site.get('/', async (req, res) => {
    const { lang, t } = res.locals;
    const everything = (await roles.listOpen(pool)).map((r) => roles.localize(r, lang));
    const type = roles.TYPES.includes(req.query.type) ? req.query.type : '';
    const location = typeof req.query.location === 'string' ? req.query.location : '';
    const found = (await roles.listOpen(pool, { type, location })).map((r) => roles.localize(r, lang));
    const locations = [...new Set(everything.map((r) => r.location).filter(Boolean))].sort();
    res.render('public/home', {
      title: t.roles, everything, found, locations, type, location, filtered: Boolean(type || location),
    });
  });

  site.get('/privacy', (req, res) => res.render('public/privacy', { title: res.locals.t.privacy }));
  site.get('/thanks', (req, res) => message(res, 200, 'thanks'));

  site.get('/roles/:role', async (req, res) => {
    const row = await findRole(req, res);
    if (row) showRole(res, row, 200);
  });

  site.post('/roles/:role', limitApplying, async (req, res) => {
    const row = await findRole(req, res);
    if (!row) return;
    let tooBig = false;
    try {
      await new Promise((resolve, reject) => receiveCv(req, res, (err) => (err ? reject(err) : resolve())));
    } catch (err) {
      if (!(err instanceof multer.MulterError)) throw err;
      tooBig = err.code === 'LIMIT_FILE_SIZE';
      if (!tooBig) return message(res, 400, 'fail');
    }
    // Look again: the role may have closed while the file was uploading.
    const current = await roles.get(pool, row.id);
    if (current.status !== 'open') return message(res, 410, 'closed');

    const { lang } = res.locals;
    const role = roles.localize(current, lang);
    const body = req.body || {};
    if (body.website) return res.redirect(303, `/${lang}/thanks`); // hidden field, only bots fill it in

    const form = applications.parse(body, req.file, role);
    if (tooBig) form.errors.cv = 'cv_size';
    if (Object.keys(form.errors).length) return showRole(res, current, 422, form);
    form.key = form.key || crypto.randomUUID();

    const id = await applications.create(pool, { role, lang, ...form });
    if (id && mailer.ready) {
      const { subject, body: text } = mail.fill(mail.received, lang, { name: form.values.name, role: role.title });
      mailer.send({ to: form.values.email, replyTo: config.contactEmail, subject, text })
        .catch((err) => console.error(`Confirmation email for application ${id} failed: ${err.message}`));
    }
    res.redirect(303, `/${lang}/thanks`);
  });

  site.use((req, res) => message(res, 404, 'notFound'));

  router.get('/', (req, res) => {
    res.vary('Accept-Language');
    res.redirect(302, `/${req.acceptsLanguages('en', 'nl') || 'en'}`);
  });
  router.get('/robots.txt', (req, res) => res.type('text').send('User-agent: *\nDisallow: /admin\n'));
  for (const lang of ['en', 'nl']) router.use(`/${lang}`, setLang(lang), site);
  router.use(setLang('en'), (req, res) => message(res, 404, 'notFound'));

  router.use((err, req, res, next) => {
    const status = err.status >= 400 && err.status < 500 ? err.status : 500;
    if (status === 500) console.error(err);
    if (res.headersSent) return next(err);
    if (!res.locals.t) { res.locals.lang = 'en'; res.locals.t = i18n.en; res.locals.path = '/en'; }
    message(res, status, 'fail');
  });
  return router;
};
