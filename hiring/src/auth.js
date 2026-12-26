const crypto = require('node:crypto');
const bcrypt = require('bcryptjs');

const COOKIE = 'tbz_session';
const SESSION_MS = 12 * 60 * 60 * 1000;
const MIN_PASSWORD = 12;
const ROUNDS = 12;
const DUMMY_HASH = bcrypt.hashSync('no such user', ROUNDS);

const sha256 = (value) => crypto.createHash('sha256').update(value).digest('hex');
const randomToken = () => crypto.randomBytes(32).toString('hex');

// First start only: once an account exists, these variables do nothing.
async function bootstrapAdmin(pool, { email, password }) {
  const [[{ total }]] = await pool.query('SELECT COUNT(*) AS total FROM users');
  if (total) return;
  if (!email || !password) {
    console.warn('No login exists yet. Set ADMIN_EMAIL and ADMIN_PASSWORD, then restart.');
    return;
  }
  if (password.length < MIN_PASSWORD) throw new Error(`ADMIN_PASSWORD needs at least ${MIN_PASSWORD} characters`);
  await pool.query('INSERT IGNORE INTO users SET ?', [{ email, password_hash: await bcrypt.hash(password, ROUNDS) }]);
}

async function verify(pool, email, password) {
  const [[user]] = await pool.query('SELECT * FROM users WHERE email = ?', [String(email || '')]);
  // Compare even without a user, so timing does not reveal who has an account.
  const ok = await bcrypt.compare(String(password || ''), user ? user.password_hash : DUMMY_HASH);
  return ok && user ? user : null;
}

const cookieOptions = (config) => ({ httpOnly: true, sameSite: 'lax', secure: config.production, path: '/admin' });

async function startSession(pool, config, res, userId) {
  const token = randomToken();
  await pool.query('DELETE FROM sessions WHERE expires_at < UTC_TIMESTAMP()');
  await pool.query('INSERT INTO sessions SET ?', [{
    token_hash: sha256(token), user_id: userId, csrf: randomToken(), expires_at: new Date(Date.now() + SESSION_MS),
  }]);
  res.cookie(COOKIE, token, { ...cookieOptions(config), maxAge: SESSION_MS });
}

function readCookie(req) {
  const match = (req.headers.cookie || '').match(new RegExp(`(?:^|;\\s*)${COOKIE}=([0-9a-f]{64})(?:;|$)`));
  return match && match[1];
}

function requireLogin(pool) {
  return async (req, res, next) => {
    const token = readCookie(req);
    const [[session]] = token
      ? await pool.query(`SELECT s.token_hash, s.csrf, u.id, u.email FROM sessions s JOIN users u ON u.id = s.user_id
          WHERE s.token_hash = ? AND s.expires_at > UTC_TIMESTAMP()`, [sha256(token)])
      : [[]];
    if (!session) return res.redirect(303, '/admin/login');
    if (req.method !== 'GET' && req.method !== 'HEAD') {
      const sent = String((req.body && req.body._csrf) || req.get('x-csrf-token') || '');
      const valid = sent.length === session.csrf.length
        && crypto.timingSafeEqual(Buffer.from(sha256(sent)), Buffer.from(sha256(session.csrf)));
      if (!valid) return res.status(403).render('admin/error', { title: 'Please try again', message: 'This page was open too long. Go back, reload it and try again.', user: null });
    }
    req.user = session;
    res.locals.user = session;
    res.locals.csrf = session.csrf;
    next();
  };
}

async function endSession(pool, config, req, res) {
  await pool.query('DELETE FROM sessions WHERE token_hash = ?', [req.user.token_hash]);
  res.clearCookie(COOKIE, cookieOptions(config));
}

// Changing the password signs out every other device.
async function changePassword(pool, user, password) {
  await pool.query('UPDATE users SET password_hash = ? WHERE id = ?', [await bcrypt.hash(password, ROUNDS), user.id]);
  await pool.query('DELETE FROM sessions WHERE user_id = ? AND token_hash <> ?', [user.id, user.token_hash]);
}

module.exports = { MIN_PASSWORD, bootstrapAdmin, verify, startSession, requireLogin, endSession, changePassword };
