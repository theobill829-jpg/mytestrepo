const path = require('node:path');

const STAGES = ['new', 'reviewing', 'interview', 'offer', 'hired', 'rejected'];
const MAX_CV_BYTES = 5 * 1024 * 1024;

const startsWith = (bytes) => (buf) => buf.subarray(0, bytes.length).equals(Buffer.from(bytes));
const CV_TYPES = {
  '.pdf': { mime: 'application/pdf', check: startsWith([0x25, 0x50, 0x44, 0x46]) },
  '.doc': { mime: 'application/msword', check: startsWith([0xd0, 0xcf, 0x11, 0xe0]) },
  '.docx': {
    mime: 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    check: startsWith([0x50, 0x4b, 0x03, 0x04]),
  },
};
const UUID = /^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/;

// Decide the type from the name and the first bytes, never from what the
// browser claims.
function checkCv(file) {
  if (!file || !file.size) return { error: 'cv_missing' };
  const type = CV_TYPES[path.extname(file.originalname).toLowerCase()];
  if (!type || !type.check(file.buffer)) return { error: 'cv_type' };
  const filename = file.originalname.replace(/[\u0000-\u001f\u007f"\\/]/g, '_').slice(-200);
  return { cv: { filename, mime: type.mime, data: file.buffer } };
}

function webAddress(value) {
  if (!value) return '';
  try {
    const url = new URL(/^[a-z][a-z0-9+.-]*:/i.test(value) ? value : `https://${value}`);
    return ['http:', 'https:'].includes(url.protocol) && url.hostname.includes('.') ? url.href : null;
  } catch {
    return null;
  }
}

// Returns errors keyed by form field; values are keys in the i18n file.
function parse(body, file, role) {
  const text = (key) => String(body[key] || '').replace(/\r\n/g, '\n').trim();
  const errors = {};
  const values = {
    name: text('name').replace(/\s+/g, ' '), email: text('email'), phone: text('phone'),
    portfolio: text('portfolio'), answer1: text('answer1'), answer2: text('answer2'),
    keep_year: body.keep_year === '1', consent: body.consent === '1',
  };
  if (!values.name || values.name.length > 160) errors.name = 'name';
  if (!/^[^\s@,;<>]+@[^\s@,;<>]+\.[^\s@,;<>]+$/.test(values.email) || values.email.length > 190) errors.email = 'email';
  if (!/^[+\d][\d\s().-]{5,38}$/.test(values.phone)) errors.phone = 'phone';
  const portfolio = webAddress(values.portfolio);
  if (portfolio === null || portfolio.length > 500) errors.portfolio = 'portfolio';
  role.questions.forEach((question, i) => {
    const answer = values[`answer${i + 1}`];
    if (question && !answer) errors[`answer${i + 1}`] = 'answer';
    else if (answer.length > 3000) errors[`answer${i + 1}`] = 'answer_long';
  });
  if (!values.consent) errors.consent = 'consent';
  const { cv, error } = checkCv(file);
  if (error) errors.cv = error;
  return { values, errors, cv, portfolio, key: UUID.test(body.submission_key) ? body.submission_key : null };
}

// Returns the new id, or null when this exact form was already sent.
async function create(pool, { role, lang, values, portfolio, cv, key }) {
  const conn = await pool.getConnection();
  try {
    await conn.beginTransaction();
    const now = new Date();
    const [result] = await conn.query('INSERT INTO applications SET ?', [{
      role_id: role.id, submission_key: key, lang,
      name: values.name, email: values.email, phone: values.phone, portfolio,
      question1: role.questions[0], answer1: role.questions[0] ? values.answer1 : '',
      question2: role.questions[1], answer2: role.questions[1] ? values.answer2 : '',
      keep_year: values.keep_year, consent_at: now, created_at: now,
    }]);
    await conn.query('INSERT INTO cvs SET ?', [{ application_id: result.insertId, ...cv }]);
    await conn.commit();
    return result.insertId;
  } catch (err) {
    await conn.rollback();
    if (err.code === 'ER_DUP_ENTRY') return null;
    throw err;
  } finally {
    conn.release();
  }
}

async function list(pool, roleId) {
  const [rows] = await pool.query(`
    SELECT a.id, a.name, a.stage, a.created_at, r.title_en AS role_title
    FROM applications a JOIN roles r ON r.id = a.role_id
    ${roleId ? 'WHERE a.role_id = ?' : ''} ORDER BY a.id DESC`, roleId ? [roleId] : []);
  return rows;
}

async function get(pool, id) {
  const [[application]] = await pool.query(`
    SELECT a.*, r.title_en, r.title_nl, r.status AS role_status, r.closed_at, c.filename AS cv_filename
    FROM applications a JOIN roles r ON r.id = a.role_id LEFT JOIN cvs c ON c.application_id = a.id
    WHERE a.id = ?`, [id]);
  if (!application) return undefined;
  application.role_title = (application.lang === 'nl' && application.title_nl) || application.title_en;
  return application;
}

async function getCv(pool, id) {
  const [[cv]] = await pool.query('SELECT * FROM cvs WHERE application_id = ?', [id]);
  return cv;
}

module.exports = { STAGES, MAX_CV_BYTES, parse, create, list, get, getCv };
