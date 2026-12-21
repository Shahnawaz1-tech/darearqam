# Admission Applications integration handoff

## Status

The listing service and page data contract exist. No live admission listing controller or route has been connected. The page is not a production-ready workflow.

| Category | State |
| --- | --- |
| Implemented and tested | Listing filter validation, pagination and display formatting in isolated SQLite tests |
| Implemented but not integrated | `AdmissionApplicationListing` and the Inertia page's server-driven filter interface |
| Not implemented | Live listing controller and route, controller response assembly, and end-to-end application retrieval |
| Not verified | Live Inertia navigation, MySQL integration, and authenticated application access |
| Requires qualified developer review | Authorization, tenant and branch isolation, and protected application access |

## Listing service

`app/Services/AdmissionApplicationListing.php` contains two public methods.

### `paginate(Builder $query, array $filters): LengthAwarePaginator`

The caller supplies an Eloquent application query. The service clones it, validates filters, applies the listing conditions and returns a paginator with 15 records per page. Results are ordered by descending creation time and ID.

| Input | Meaning |
| --- | --- |
| `search` | Up to 150 characters, matched against student name, Urdu student name, father name and admission number |
| `status` | `draft`, `pending`, `under_review`, `correction_requested`, `approved` or `rejected` |
| `academic_session_id`, `class_id` | Positive integer identifiers |
| `date_from`, `date_to` | Optional inclusive admission-date bounds in `YYYY-MM-DD` format |
| `page` | Positive, one-based page number, defaulting to 1 |

Empty strings are treated as null. Invalid filters raise a Laravel validation exception. The service does not register a route or establish the caller's access context.

### `forDisplay(AdmissionApplication $application): array`

Returns the page's summary fields, a `details` object, and `history` when `auditLogs` has already been loaded. Session and class names come from already-loaded `academicSession` and `madrasaClass` relations. Document status is currently `pending` when documents exist and `incomplete` otherwise. Actual verification results are not yet represented. Loading relationships and assembling the paginator response are caller responsibilities.

## Inertia contract

The component is `admin/admission-applications`, implemented in `resources/js/pages/admin/admission-applications.tsx`. Its expected props are

```ts
{
  applications: {
    data: AdmissionSummary[];
    current_page: number;
    last_page: number;
    total: number;
  };
  filters: {
    search: string;
    status: string;
    academic_session_id: string;
    class_id: string;
    date_from: string;
    date_to: string;
  };
  sessions: { id: number; name: string }[];
  classes: { id: number; name: string }[];
  counts: Partial<Record<AdmissionSummary['status'], number>>;
  listingUrl: string;
}
```

`AdmissionSummary` is defined in `resources/js/components/admin/admission-applications-panel.tsx`. The page submits filters and the page number to `listingUrl` with Inertia GET navigation. Empty filter values should be returned to the page as empty strings. Counts represent the full available listing rather than just the current page. The detail view currently uses the selected summary, including any supplied history.

## Tests and verification

`tests/Feature/AdmissionApplicationListingTest.php` exercises search and filters, pagination ordering, invalid and empty filters, and display formatting. The most recent run passed 6 tests with 12 assertions using in-memory SQLite. TypeScript and the production frontend build also passed in the previous implementation turn. These results do not establish live controller behavior or access-control correctness.

## Pending integration

- A qualified Laravel developer must determine the appropriate controller and route within the existing application and complete the required security review before exposing the listing.
- Assemble the paginator, filter values, option lists and counts in the documented shape. Load the relationships needed for display and history.
- Verify controller responses, filter validation, pagination, history and Inertia navigation against an isolated application database.
- Document the qualified review's outcome and independent verification results, including authenticated, unauthorized, cross-tenant and cross-branch scenarios where applicable. Security verification remains outstanding.
- Document any unresolved findings and keep the endpoint unavailable until the required review is complete.

No production database changes or route registration are part of this handoff.
