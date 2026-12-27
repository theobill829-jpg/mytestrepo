# TBZ Ads Agency hiring platform

The careers site for https://hiring.tbzadsagency.nl: open roles in English and
Dutch, an application form, and a private area at `/admin`.

## Run it on your computer
Needs Node.js 22.12 or newer and a MySQL or MariaDB database.

    npm install
    cp .env.example .env     # fill in, and remove the NODE_ENV line
    node --env-file=.env scripts/demo.js   # optional: made-up roles and applicants
    node --env-file=.env server.js

Tables are created on first start. Open http://localhost:3000.

## Tests
They wipe the database they use, so give them one with "test" in its name:

    TEST_DB_NAME=hiring_test TEST_DB_USER=... TEST_DB_PASSWORD=... npm test

## Good to know
- CVs are stored in the database, not in a folder. Nobody can reach them without
  logging in, and putting a new version live does not delete them.
- Applications are deleted 4 weeks after their role closes, or after 1 year for
  people who agreed. This runs at start and every hour while the app is running.
  Hostinger pauses the app when nobody visits, so a daily cron job on the hosting
  account opens `/admin/login` at 03:41 to start it. Keep that job.
- Email goes out from the address in `SMTP_USER`. At every start the app logs whether
  it could log in to the mail server. If that mailbox's password changes, update
  `SMTP_PASSWORD` too.
- `ADMIN_EMAIL` and `ADMIN_PASSWORD` only create the first login. Change the
  password at `/admin/password` afterwards.
- Entry file for hosting: `server.js`. There is no build step.
