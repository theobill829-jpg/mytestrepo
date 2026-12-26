// Every setting comes from an environment variable. See .env.example.
function load(env) {
  const production = env.NODE_ENV === 'production';
  for (const key of ['DB_NAME', 'DB_USER', 'DB_PASSWORD']) {
    if (!env[key]) throw new Error(`Missing environment variable ${key}`);
  }
  return {
    production,
    port: Number(env.PORT) || 3000,
    siteUrl: (env.SITE_URL || 'https://hiring.tbzadsagency.nl').replace(/\/+$/, ''),
    contactEmail: env.CONTACT_EMAIL || 'theophilus@tbzadsagency.nl',
    db: {
      host: env.DB_HOST || '127.0.0.1',
      port: Number(env.DB_PORT) || 3306,
      database: env.DB_NAME,
      user: env.DB_USER,
      password: env.DB_PASSWORD,
    },
    admin: { email: env.ADMIN_EMAIL, password: env.ADMIN_PASSWORD },
    mail: {
      host: env.SMTP_HOST,
      port: Number(env.SMTP_PORT) || 465,
      user: env.SMTP_USER,
      password: env.SMTP_PASSWORD,
      from: env.MAIL_FROM || env.SMTP_USER,
    },
  };
}

module.exports = { load };
