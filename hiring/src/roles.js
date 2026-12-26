const TYPES = ['job', 'freelance', 'internship'];
const TEXT_LIMITS = {
  title_en: 160, title_nl: 160, location: 120, pay_en: 160, pay_nl: 160,
  work_en: 10000, work_nl: 10000, wants_en: 10000, wants_nl: 10000,
  question1_en: 300, question1_nl: 300, question2_en: 300, question2_nl: 300,
};
const LABELS = { title_en: 'Title', pay_en: 'Pay range', work_en: 'The work', wants_en: 'What we look for' };

function slugify(text) {
  return text.normalize('NFKD').replace(/[\u0300-\u036f]/g, '').toLowerCase()
    .replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');
}

// The role as a visitor sees it in one language. Dutch falls back to English.
function localize(role, lang) {
  const pick = (field) => (lang === 'nl' && role[`${field}_nl`]) || role[`${field}_en`];
  const title = pick('title');
  const slug = slugify(title);
  return {
    id: role.id, status: role.status, type: role.type, pay: pick('pay'),
    location: role.location, remote: Boolean(role.remote),
    title, work: pick('work'), wants: pick('wants'),
    questions: [pick('question1'), pick('question2')],
    path: `/${lang}/roles/${role.id}${slug ? `-${slug}` : ''}`,
  };
}

function parse(body) {
  const role = {};
  const errors = [];
  for (const [field, max] of Object.entries(TEXT_LIMITS)) {
    role[field] = String(body[field] || '').replace(/\r\n/g, '\n').trim();
    if (role[field].length > max) errors.push(`${LABELS[field] || field} is too long (at most ${max} characters).`);
  }
  for (const [field, label] of Object.entries(LABELS)) {
    if (!role[field]) errors.push(`${label} is required (English).`);
  }
  role.type = body.type;
  if (!TYPES.includes(role.type)) errors.push('Choose job, freelance or internship.');
  role.remote = body.remote === '1';
  if (!role.location && !role.remote) errors.push('Fill in a location, or tick remote.');
  return { role, errors };
}

async function get(pool, id) {
  const [[role]] = await pool.query('SELECT * FROM roles WHERE id = ?', [id]);
  return role;
}

async function listOpen(pool, { type, location } = {}) {
  const where = ["status = 'open'"];
  const params = [];
  if (TYPES.includes(type)) { where.push('type = ?'); params.push(type); }
  if (location === 'remote') where.push('remote = 1');
  else if (typeof location === 'string' && location) { where.push('location = ?'); params.push(location); }
  const [rows] = await pool.query(`SELECT * FROM roles WHERE ${where.join(' AND ')} ORDER BY id DESC`, params);
  return rows;
}

async function listAll(pool) {
  const [rows] = await pool.query(`
    SELECT r.*, COUNT(a.id) AS applicants, COALESCE(SUM(a.stage = 'new'), 0) AS fresh
    FROM roles r LEFT JOIN applications a ON a.role_id = r.id
    GROUP BY r.id ORDER BY FIELD(r.status, 'open', 'draft', 'closed'), r.id DESC`);
  return rows;
}

async function create(pool, role) {
  const [result] = await pool.query('INSERT INTO roles SET ?', [role]);
  return result.insertId;
}

const update = (pool, id, role) => pool.query('UPDATE roles SET ? WHERE id = ?', [role, id]);

// Closing starts the privacy clock on the role's applications. Closing an
// already closed role must not restart it.
const close = (pool, id) => pool.query(
  "UPDATE roles SET status = 'closed', closed_at = UTC_TIMESTAMP() WHERE id = ? AND status = 'open'", [id]);
const open = (pool, id) => pool.query(
  "UPDATE roles SET status = 'open', closed_at = NULL WHERE id = ?", [id]);

module.exports = { TYPES, localize, parse, get, listOpen, listAll, create, update, open, close };
