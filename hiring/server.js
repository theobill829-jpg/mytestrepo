const config = require('./src/config').load(process.env);
const { createPool, migrate } = require('./src/db');
const { createMailer } = require('./src/mail');
const { createApp } = require('./src/app');
const { bootstrapAdmin } = require('./src/auth');
const { purge } = require('./src/retention');

const HOUR = 60 * 60 * 1000;

async function main() {
  const pool = createPool(config.db);
  await migrate(pool);
  await bootstrapAdmin(pool, config.admin);

  const cleanUp = () => purge(pool)
    .then((n) => n && console.log(`Privacy clean-up: deleted ${n} application(s)`))
    .catch((err) => console.error('Privacy clean-up failed:', err.message));
  await cleanUp();
  setInterval(cleanUp, HOUR).unref();

  const app = createApp({ pool, mailer: createMailer(config.mail), config });
  app.listen(config.port, () => console.log(`TBZ hiring is running on port ${config.port}`));
}

main().catch((err) => {
  console.error('Could not start:', err.message);
  process.exit(1);
});
