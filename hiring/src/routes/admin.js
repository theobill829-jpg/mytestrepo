const express = require('express');
const { rateLimit } = require('express-rate-limit');
const auth = require('../auth');
const roles = require('../roles');
const applications = require('../applications');
const { deletionDate } = require('../retention');
const { TEMPLATES, fill } = require('../mail');

const STAGE_LABELS = { new: 'New', reviewing: 'Reviewing', interview: 'Interview', offer: 'Offer', hired: 'Hired', rejected: 'Rejected' };
const TYPE_LABELS = { job: 'Job', freelance: 'Freelance', internship: 'Internship' };
const DONE = {
  saved: 'Role saved.', published: 'Role published. It is on the public site now.', closed: 'Role closed.',
  note: 'Note added.', sent: 'Email sent.', deleted: 'Applicant deleted, including the CV.', password: 'Password changed.',
};

module.exports = ({ pool, mailer, config }) => {
  const router = express.Router();
  router.param('id', (req, res, next, id) => (/^\d{1,9}$/.test(id) ? next() : notFound(res)));

  router.use((req, res, next) => {
    res.set('Cache-Control', 'no-store');
    Object.assign(res.locals, {
      stages: applications.STAGES, stageLabels: STAGE_LABELS, typeLabels: TYPE_LABELS, mailReady: mailer.ready,
      user: null, csrf: '', done: Object.hasOwn(DONE, req.query.done) ? DONE[req.query.done] : '',
      date: (d) => new Date(d).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'Europe/Amsterdam' }),
    });
    next();
  });

  const notFound = (res) => res.status(404).render('admin/error', { title: 'Not found', message: 'This may have been deleted.' });

  // --- Signing in ---
  router.get('/login', (req, res) => res.render('admin/login', { title: 'Log in', email: '', error: '' }));
  router.post('/login', rateLimit({
    windowMs: 15 * 60 * 1000, limit: 10, skipSuccessfulRequests: true, requestWasSuccessful: (req, res) => res.statusCode < 400,
    handler: (req, res) => res.status(429).render('admin/login', { title: 'Log in', email: '', error: 'Too many attempts. Wait 15 minutes and try again.' }),
  }), async (req, res) => {
    const { email = '', password } = req.body || {};
    const user = await auth.verify(pool, email, password);
    if (!user) return res.status(401).render('admin/login', { title: 'Log in', email: String(email), error: 'Email or password is not right.' });
    await auth.startSession(pool, config, res, user.id);
    res.redirect(303, '/admin');
  });

  router.use(auth.requireLogin(pool)); // everything below is private

  router.post('/logout', async (req, res) => {
    await auth.endSession(pool, config, req, res);
    res.redirect(303, '/admin/login');
  });

  router.get('/password', (req, res) => res.render('admin/password', { title: 'Change password', error: '' }));
  router.post('/password', async (req, res) => {
    const { current, password = '', again } = req.body;
    const fail = (error) => res.status(422).render('admin/password', { title: 'Change password', error });
    if (!await auth.verify(pool, req.user.email, current)) return fail('Your current password is not right.');
    if (String(password).length < auth.MIN_PASSWORD) return fail(`Use at least ${auth.MIN_PASSWORD} characters.`);
    if (password !== again) return fail('The two new passwords are not the same.');
    await auth.changePassword(pool, req.user, password);
    res.redirect(303, '/admin?done=password');
  });

  // --- Applicants ---
  router.get('/', async (req, res) => {
    const roleId = /^\d{1,9}$/.test(req.query.role) ? Number(req.query.role) : 0;
    const [list, allRoles] = [await applications.list(pool, roleId), await roles.listAll(pool)];
    res.render('admin/board', { title: 'Applicants', list, allRoles, roleId });
  });

  const showApplication = async (res, id, { status = 200, draft, error = '' } = {}) => {
    const application = await applications.get(pool, id);
    if (!application) return notFound(res);
    const [notes] = await pool.query('SELECT * FROM notes WHERE application_id = ? ORDER BY id DESC', [id]);
    const [messages] = await pool.query('SELECT * FROM messages WHERE application_id = ? ORDER BY id DESC', [id]);
    const templates = Object.entries(TEMPLATES).map(([key, template]) => ({
      key, label: template.label, ...fill(template, application.lang, { name: application.name, role: application.role_title }),
    }));
    res.status(status).render('admin/application', {
      title: application.name, application, notes, messages, templates, error,
      draft: draft || { subject: '', body: '' }, deleteOn: deletionDate(application),
    });
  };

  router.get('/applications/:id', (req, res) => showApplication(res, req.params.id));

  router.get('/applications/:id/cv', async (req, res) => {
    const cv = await applications.getCv(pool, req.params.id);
    if (!cv) return notFound(res);
    res.attachment(cv.filename);
    if (cv.mime === 'application/pdf') {
      res.set('Content-Disposition', res.get('Content-Disposition').replace(/^attachment/, 'inline'));
    }
    res.set('Content-Type', cv.mime).send(cv.data);
  });

  router.post('/applications/:id/stage', async (req, res) => {
    const { stage } = req.body || {};
    if (!applications.STAGES.includes(stage)) return res.status(422).render('admin/error', { title: 'Unknown stage', message: 'Go back and choose a stage from the list.' });
    const [result] = await pool.query('UPDATE applications SET stage = ? WHERE id = ?', [stage, req.params.id]);
    if (!result.affectedRows) return notFound(res);
    if (req.get('x-csrf-token')) return res.sendStatus(204);
    res.redirect(303, `/admin/applications/${req.params.id}`);
  });

  router.post('/applications/:id/notes', async (req, res) => {
    const body = String(req.body.body || '').trim().slice(0, 10000);
    if (!await applications.get(pool, req.params.id)) return notFound(res);
    if (body) {
      await pool.query('INSERT INTO notes SET ?', [{ application_id: req.params.id, author: req.user.email, body, created_at: new Date() }]);
    }
    res.redirect(303, `/admin/applications/${req.params.id}${body ? '?done=note' : ''}`);
  });

  router.post('/applications/:id/messages', async (req, res) => {
    const application = await applications.get(pool, req.params.id);
    if (!application) return notFound(res);
    const subject = String(req.body.subject || '').replace(/\s+/g, ' ').trim().slice(0, 250);
    const body = String(req.body.body || '').replace(/\r\n/g, '\n').trim().slice(0, 10000);
    const fail = (error) => showApplication(res, application.id, { status: 422, draft: { subject, body }, error });
    if (!subject || !body) return fail('Fill in a subject and a message.');
    const gap = body.replaceAll(application.role_title, '').match(/\[[^\]\n]+\]/);
    if (gap) return fail(`Replace ${gap[0]} with your own text first.`);
    try {
      await mailer.send({ to: application.email, replyTo: config.contactEmail, subject, text: body });
    } catch (err) {
      console.error(`Email to application ${application.id} failed: ${err.message}`);
      return fail(mailer.ready ? 'The email was not sent: the mail server refused it. Try again later.' : 'The email was not sent: email is not set up yet.');
    }
    await pool.query('INSERT INTO messages SET ?', [{ application_id: application.id, author: req.user.email, subject, body, created_at: new Date() }]);
    res.redirect(303, `/admin/applications/${application.id}?done=sent`);
  });

  router.post('/applications/:id/delete', async (req, res) => {
    await pool.query('DELETE FROM applications WHERE id = ?', [req.params.id]);
    res.redirect(303, '/admin?done=deleted');
  });

  // --- Roles ---
  router.get('/roles', async (req, res) => {
    res.render('admin/roles', { title: 'Roles', list: await roles.listAll(pool), localize: roles.localize });
  });

  const roleForm = (res, role, errors = []) => res.status(errors.length ? 422 : 200)
    .render('admin/role-form', { title: role.id ? 'Edit role' : 'New role', role, errors });

  router.get('/roles/new', (req, res) => roleForm(res, { type: 'job' }));
  router.get('/roles/:id', async (req, res) => {
    const role = await roles.get(pool, req.params.id);
    return role ? roleForm(res, role) : notFound(res);
  });

  const save = async (req, res) => {
    const { id } = req.params;
    const existing = id && await roles.get(pool, id);
    if (id && !existing) return notFound(res);
    const { role, errors } = roles.parse(req.body);
    if (errors.length) return roleForm(res, { ...existing, ...role }, errors);
    const savedId = id || await roles.create(pool, role);
    if (id) await roles.update(pool, id, role);
    const publish = req.body.action === 'publish';
    if (publish) await roles.open(pool, savedId);
    res.redirect(303, `/admin/roles?done=${publish ? 'published' : 'saved'}`);
  };
  router.post('/roles', save);
  router.post('/roles/:id', save);
  router.post('/roles/:id/close', async (req, res) => {
    await roles.close(pool, req.params.id);
    res.redirect(303, '/admin/roles?done=closed');
  });

  router.use((req, res) => notFound(res));

  router.use((err, req, res, next) => {
    console.error(err);
    if (res.headersSent) return next(err);
    res.status(err.status || 500).render('admin/error', { title: 'Something went wrong', message: 'Nothing was changed. Go back and try again.' });
  });
  return router;
};
