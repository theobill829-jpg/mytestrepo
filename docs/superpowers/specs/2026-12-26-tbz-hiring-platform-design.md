# TBZ Ads Agency hiring platform: design

Status: approved in conversation on 2026-12-26.

## Intent
TBZ Ads Agency has no jobs page. People looking for work should be able to see
its open roles and apply; the agency should manage roles and applicants in a
private area. It is for TBZ's own hiring only.

Address: `hiring.tbzadsagency.nl` (the agency owns `tbzadsagency.nl`).

## Goals
- **Public site**, English and Dutch, matching the look of tbzadsagency.nl.
  Lists open roles, filtered by type (job, freelance, internship) and by
  location or remote.
- **Role page**: the work, what we look for, pay range, Apply button.
- **Applying**: name, email, phone, portfolio link, CV upload, one or two
  questions set per role. No applicant account. Confirmation email.
- **Private area**: log in; create, edit and close roles; applicant board
  New > Reviewing > Interview > Offer > Hired / Rejected; notes; open CVs;
  send emails from templates.
- **Privacy (GDPR)**: consent on applying; CVs never publicly reachable;
  applications deleted 4 weeks after a role closes, or after 1 year if the
  applicant agreed to that.

## Non-goals
Client companies posting jobs, company accounts, payments, applicant accounts.

## Anti-goals
- Publishing invented roles. It launches with none.
- Going live before the owner has seen a working version and approved it.
- Changing the YouTube downloader already in this repository.

## Constraints
- Node.js app (owner's decision), with MySQL, on the existing Hostinger plan.
- Lives in its own folder, `hiring/`.
- Secrets come from environment variables, never from the repository.

## Approaches
1. **Careers site plus private area for TBZ only** (picked by the owner).
   Smallest thing that does the whole job.
2. **Multi-company job platform.** Needs company accounts, approvals and maybe
   payments; the owner confirmed it is not wanted.
3. **WordPress jobs plugin on the main site.** Less to build, but not a Node.js
   app and not a separate address.

## Left to the builder
Libraries, database layout, page structure, wording of email templates, and how
the first admin login is created.
