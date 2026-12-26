const KEEP_DAYS = 28;

// The promise on the privacy page: 4 weeks after the role closes, or 1 year for
// people who agreed. CVs, notes and messages go too (foreign keys cascade).
async function purge(pool) {
  const [result] = await pool.query(`
    DELETE a FROM applications a JOIN roles r ON r.id = a.role_id
    WHERE r.status = 'closed' AND (
      (a.keep_year = 0 AND r.closed_at <= UTC_TIMESTAMP() - INTERVAL ${KEEP_DAYS} DAY) OR
      (a.keep_year = 1 AND r.closed_at <= UTC_TIMESTAMP() - INTERVAL 1 YEAR))`);
  return result.affectedRows;
}

function deletionDate(application) {
  if (application.role_status !== 'closed') return null;
  const date = new Date(application.closed_at);
  if (application.keep_year) date.setUTCFullYear(date.getUTCFullYear() + 1);
  else date.setUTCDate(date.getUTCDate() + KEEP_DAYS);
  return date;
}

module.exports = { purge, deletionDate };
