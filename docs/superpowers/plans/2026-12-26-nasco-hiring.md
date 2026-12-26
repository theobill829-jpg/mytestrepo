# Nasco Hiring Implementation Plan

> **For agentic workers:** use superpowers:executing-plans. Executed natively in one session; the owner already approved building.

**Goal:** A WordPress plugin giving nascohotel.com a public careers page and a private Hiring section.
**Architecture:** Procedural plugin, prefix `nhr_`, matching the site's Nasco Booking plugin. Three custom tables. Public form posts back to the careers page and redirects on success (works without JavaScript). CVs are stored outside the web root and streamed through a permission-checked action.
**Tech Stack:** PHP 7.4+, WordPress 6.0+, no third-party dependencies.
**Spec:** docs/superpowers/specs/2026-12-26-nasco-hiring-design.md

## Global Constraints
- Stages, exactly: New, Shortlisted, Interview, Hired, Not selected.
- CV types: PDF, DOC, DOCX, JPG, PNG; at most 10 MB. Retention default 12 months; 0 keeps forever.
- Hiring-only role has `read` and `nasco_hiring` only.
- Do not edit any existing plugin on the site. Nothing goes live without the owner's yes.

## Findings that shape the code
- Nasco Booking redirects every user failing `nb_is_staff()` out of wp-admin, and lets them in by guest (Firebase) sign-in. Answer that one check truthfully for hiring staff through `user_has_cap`; grant no real capability.
- The main menu is full at 1440px, so the Careers link goes in the footer link rows.
- REMOTE_ADDR is the real visitor address on this host (Nasco Shield relies on it).

## Review Focus
1. Upload larger than PHP's post limit arrives as an empty form: show a clear size message.
2. File renamed to .pdf/.jpg with other content: refuse it.
3. Job closes while someone fills the form: say so, store nothing.
4. Double tap on Send: one application, same reference.
5. Applicant text starting with `=` or `+` opened in Excel: must stay text.

## Tasks
- [x] 1. `includes/core.php`, `includes/files.php`: tables, settings, jobs, applications, CV checks and storage, retention. Tests: `nasco-hiring-tests/unit.php`.
- [x] 2. `includes/access.php`: role, capability, hiring-only admin, staff check. Tests: unit.php.
- [x] 3. `includes/mail.php`, `includes/frontend.php`, `assets/hiring.css`: careers page, form, confirmation, emails. Tests: `nasco-hiring-tests/e2e.js`.
- [x] 4. `includes/admin-*.php`, `assets/admin.css`: applicants, applicant page, jobs, settings, CSV. Tests: e2e.js.
- [x] 5. Review on desktop and phone, package zip, ask the owner before going live.
