# TBZ Hiring Platform Implementation Plan

**Goal:** A Node.js careers site for TBZ Ads Agency with a private applicant area.

**Architecture:** One server-rendered Express app in `hiring/`. MySQL holds
roles, applications, CV files, notes, messages and sessions. CVs live in the
database so no public path can reach them and a redeploy cannot wipe them.

**Tech Stack:** Node 22, CommonJS, Express 5, EJS, mysql2, multer, nodemailer,
bcryptjs, helmet, express-rate-limit; `node:test` against a real MySQL/MariaDB.

**Spec:** docs/superpowers/specs/2026-12-26-tbz-hiring-platform-design.md

**Execution:** in this session, in order; the owner said to go ahead.

## Global Constraints
- Own folder `hiring/`; the YouTube downloader is not touched.
- No roles ship with the app. Demo data is a separate script that refuses to
  run in production.
- Nothing is deployed until the owner approves the working version.
- Secrets only from environment variables.
- Address `https://hiring.tbzadsagency.nl`; public pages under `/en` and `/nl`.

## Review Focus
1. Double-clicking Apply creates one application, not two.
2. A failing mail server never loses an application.
3. A file renamed to `.pdf` that is not a document is refused.
4. A role that closed while someone was filling in the form says so clearly.
5. A role without Dutch text shows English on `/nl`, not blanks.

## Tasks
- [ ] 1. `src/config.js`, `src/db.js` (`createPool`, `migrate`), `src/roles.js`,
      `src/applications.js`, `src/retention.js` (`purge(pool)`).
      Tests: purge deletes at 28 days, and at 1 year for those who agreed;
      keeps open roles' applicants; reopening clears the clock.
- [ ] 2. Public pages: `src/i18n.js`, `src/routes/public.js`, views, styling.
      Tests: drafts are 404; filters by type, location, remote; Dutch fallback.
- [ ] 3. Applying: validation, CV checks, confirmation email (`src/mail.js`).
      Tests: consent required; Review Focus 1 to 4.
- [ ] 4. Private area: `src/auth.js`, `src/routes/admin.js`, board, notes,
      templates, CV download, delete applicant, change password.
      Tests: every admin page needs login; POST needs the CSRF token; CV is
      unreachable without login; stage moves; message sent and recorded.
- [ ] 5. Look at every page on desktop and phone in a browser; README.
