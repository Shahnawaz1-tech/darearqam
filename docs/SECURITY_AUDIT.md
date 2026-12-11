# Security Audit

**Status:** Source-level findings and test coverage inventory; not a penetration test.

## Existing controls observed

- Tenant context middleware, tenant global scopes and create/update/delete guards on tenant-owned models.
- Tenant role middleware, policies and per-child parent authorization tests.
- Hashed offline device credentials, rate limiting and sync validation.
- Private student file/download endpoints and hidden/encrypted admission identity fields.
- Safe CSV helpers, signed certificate verification and throttles on public result/contact endpoints.
- Financial payment reversal model rather than ordinary posted-payment deletion.

## Findings needing action

- `BranchScope` is not registered by any model found in search, and its current null-branch logic would expose unassigned rows to branch admins/staff if applied. `StudentAccess` has stricter student filtering; do not infer all domain records are covered.
- Academic pivots have tenant IDs but no same-tenant composite foreign-key enforcement.
- Verify all exports, nested resource IDs, download routes, background jobs, offline sync and direct URLs with tenant and branch negative tests.
- Admission applicant document handling does not yet exist as a connected public workflow; implement private, scoped storage before accepting uploads.
- Public result lookup returns identity/results after a lookup and should retain throttling, independent identifiers and data-minimization protections.
- Frontend permission visibility is not a security boundary; server authorization is required for every operation.

Dashboard follow-up: branch selection is restricted to Madrasa administrators, validated against the active tenant, and applied to the student-based counts and lists (including fees, attendance, Hifz/Nazra roster counts and recent activity). Branch administrators continue to be limited by `StudentAccess`; they do not receive a branch-switch control.

## Branch rule to adopt

For records that carry a branch assignment, branch users should see only rows assigned to their authorized branch. Unassigned rows should be visible only to authorized Madrasa-level administrators unless an explicit shared-record policy is separately designed. Models with no branch column need an explicit relationship-based policy; they should not silently bypass branch filtering.

## Regression matrix

Test cross-tenant and cross-branch list/detail/create/update/delete/export/download/direct URL/nested ID cases for students, attendance, fees, reports, exams and documents. Also cover role removal, parent-child mismatch, offline device from another branch, import IDs, queue/job execution context and unassigned records. A `403` or non-disclosing `404` is acceptable if consistent; data must not be returned or mutated.
