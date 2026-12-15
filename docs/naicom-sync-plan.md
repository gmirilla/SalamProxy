# NAICOM sync: plan and tracking UI

## Context
- Odoo ("Elite" Postgres) is the source of truth. The proxy reads it and never writes sync state into it.
- Elite's existing NAICOM fields (`epgi_naicom_upload`, `naicom_policy_uid`, `niid_*`, `niip_*`) belong to the **previous** NAICOM API, which NAICOM will retire around March 2027. NAICOM has given no guidance on migrating old policies. The new API gets its own tracking, kept in this app's MySQL.

## Built (step 1): submission ledger + admin UI
- Tables (MySQL, this app): `naicom_submissions`, `naicom_identifiers`, `naicom_events`, and `users.role`.
- A submission stores the endpoint, payload, response, HTTP status, error, attempts and idempotency key. Elite rows are referenced by `subject_table` + `subject_id`, with no foreign key because they are in another DB.
- `SubmissionProcessor` sends the stored payload via `NaicomClient`, records the outcome, and saves `regClientPin / regPolicyNo / regReceiptNo / regClaimNo`.
- `SubmitToNaicomJob` is queued with `tries = 1`. Retries are explicit and always recorded.
- Filament panel at `/admin`: submissions list (filter by status/type, search by reference) and detail page with history.
- Payloads are masked by default. "Reveal payload (PII)" shows the raw data and writes a `pii_revealed` event with the user.

## Roles
| Role | See PII + NAICOM state | Retry failed |
|---|---|---|
| operations | yes | **yes** |
| it | yes | **yes** |
| audit | yes | no |
| compliance | yes | no |

`users.role` is not mass-assignable. Create users with `php artisan panel:user "Name" email role`. Assumption to confirm: IT also manages users and operational switches (user management UI not built yet).

## Next steps
1. Add UAT credentials, run a smoke test, and ask NAICOM in writing about legacy-policy migration and the cutover date.
2. Data-quality profile of Elite (aggregates only): NIN/BVN/CAC fill rates, policies by product class, top failure messages from the 376 failed legacy uploads.
3. Reference-code mapping (states, nationality, product class) in a `naicom_code_maps` table, edited from the UI.
4. First vertical slice (motor): client → policy → benefits, with pre-flight validation, dry run, and lookup-or-create (search NAICOM by policy number before creating).
5. Receipts, claims, commissions, cancellations; reconciliation report; dual-run with the legacy API until sunset.

## Not yet verified
- Migrations have only run on SQLite (tests). They use plain column types, but run them on MySQL before deploying.
- Nothing has been tested against live NAICOM UAT.

## Needs customer data queue (built 2026-12-12)
- `php artisan naicom:refresh-data-gaps` rebuilds `naicom_customer_gaps` from approved policies of every class (Elite is read-only). The "Policies" button reads a customer's approved policies live from Odoo (logged). Data is fixed in Odoo, then refreshed with the "Refresh from Odoo" button (Operations and IT) or the command. Schedule it nightly on the VPS.
- Admin panel "Needs customer data": all roles view (masked), reveal is logged; Operations and IT can export CSV (logged in `pii_access_logs`). Export permission is an assumption to confirm.
- The app database now holds customer name, phone and email for the queued customers: restrict and back it up accordingly.

## Field mapping screen (built 2026-12-15, client payload)
Panel: **Field mappings**. For each NAICOM client field a person picks a source: an Elite field from an approved list, a fixed value, a code map, or a setting; plus an optional rule (trim, phone, date, gender, client type) and "individuals only / companies only".

- **Workflow:** IT starts a draft from the active mapping, edits it, previews it on a real customer (masked) and submits it. Compliance approves (it becomes active, the old one retired) or rejects with a reason. Nobody approves their own submission. Only one draft is open at a time. Roles are checked in `MappingWorkflow`, not just hidden in the screen.
- **Safe by design:** no SQL or expressions can be typed in. The selectable Elite fields, settings, rules and code lists are fixed in `config/naicom_fields.php`, `MappingRules` and the code-map lists, and every draft is validated against them before it can be submitted. Required NAICOM fields that are not mapped show as warnings for the approver.
- **History:** every version is kept, with who did what and when. "Start a new draft from this version" rolls back (still needs approval). Saved dry runs record the client mapping version used (`naicom_submissions.mapping_version`).
- **Version 1** reproduces the previous hard-coded behaviour; on the real data the pre-flight results are identical.
- **Still code, not screen:** new Elite tables or joins, new NAICOM endpoints, the order of steps. Policy and vehicle payloads (motor, cargo, group life) are not yet mapped this way; the client payload is the pilot.
- Unmapped required fields on today's default: sector (corporate clients). Elite has no sector data; decide on a fixed value or an Elite field.
