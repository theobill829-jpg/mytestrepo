# Nasco Hotel hiring platform: design

Approved in conversation on 2026-12-26.

## Intent
Job seekers apply online at nascohotel.com/careers. The company reviews applicants in a
private Hiring section of the website admin. Assumed purpose (stated to the owner, not
corrected): replace calls, messages and paper CVs with one organised list.

## Job seekers
- /careers lists open jobs: duties, requirements, closing date.
- Phone-friendly form: name, phone, email (optional), experience, message, CV (PDF, Word or photo). No account.
- General application when no job is open.
- Confirmation on screen, and by email when an address is given.

## Company
- Add, edit and close jobs.
- List, search, and filter applicants by job and stage: New, Shortlisted, Interview, Hired, Not selected.
- Applicant page: CV, private notes, call / WhatsApp / email links.
- Email for each new application; CSV download for Excel.
- Hiring-only login that cannot reach the rest of the website admin.

## Rules
- CVs are readable only by logged-in hiring staff, never by public URL.
- Applications and their CVs are deleted after 12 months (adjustable).
- Tested away from the live site; the owner is asked before anything goes live.

## Approaches
- **WordPress plugin (picked by owner):** uses the site's look, accounts and mail. Best when managers or HR review.
- Section in the front desk register: one login for reception staff, but the public form would need to cross two systems.
- Separate careers app: independent, but another login, database and design to maintain.

## Non-goals
Applicant accounts, interview scheduling, payroll, posting to outside job boards.

## Left to the builder
Code lives in `nasco-hiring/` in this repo, apart from the existing downloader. Follow the conventions
of the site's own Nasco plugins. PHP 7.4+, WordPress 6.0+, no new third-party dependencies.
