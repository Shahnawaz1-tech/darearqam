# Hijri monthly billing proposal

## Current behavior

`ChallanMaker` accepts a Gregorian `Y-m` value and uses Gregorian month boundaries for fee eligibility, hostel stays, concessions and yearly intervals. Invoice lookups, reports and duplicate prevention also depend on `billing_month`. Existing invoices must retain their meaning.

## Proposed behavior

- Add a madrasa-level billing calendar setting, defaulting to Gregorian. Show the setting in fee setup with a short explanation and an effective date.
- For Hijri mode, select a Hijri year and month. Resolve its start and the next month's start to Gregorian dates on the server. Use the resulting half-open interval for eligibility and hostel stays. Keep Gregorian dates for due dates and stored event timestamps.
- Use the existing `islamic-umalqura` convention in `resources/js/lib/hijri.ts` as the initial candidate. Confirm the calendar convention and local moon-sighting adjustment with the madrasa before enabling it. Keep billing adjustments separate from prayer display offsets unless explicitly approved.
- Store the calendar, period identifier and resolved start and end dates on new invoices. Preserve the existing Gregorian month field for old invoices and compatibility. Use the calendar and period identifier for duplicate prevention, with a database uniqueness constraint appropriate to live invoices. Check overlap with previously billed periods before allowing a calendar change.
- Make monthly charge keys calendar-aware. Define yearly charges as every 12 months in the selected calendar after the fee starts. Once-only charges remain once per fee structure. Agree how fee start dates map into Hijri periods before implementation.
- Show the selected Hijri period alongside its Gregorian date range in preview, invoice lists, print views and exports. Use responsive controls, translated month names and RTL layout support. The preview and generation must use the same server-resolved interval.

## Decisions to confirm

1. Which Hijri calendar and local adjustment rule should govern billing?
2. Are fee starts and ends inclusive by day, or does any overlap charge the full period? The proposal preserves the current overlap approach.
3. When can a calendar change take effect, and how should overlapping periods be handled?
4. Are yearly fees anchored to the first eligible Hijri month? Should due dates remain manually entered?

## Delivery and verification

1. Implement and test a shared server-side period resolver with month and year boundaries, 29/30-day months and adjustment cases. Compare its output with the frontend calendar.
2. Add new migrations and settings with Gregorian defaults. Backfill existing periods without rewriting invoice amounts or payment history.
3. Update challan planning, generation, invoice lookup, reporting and printing to use the resolved period. Test repeat generation, concurrent requests, concessions and hostel stays at boundaries.
4. Verify Gregorian regression cases and Hijri year rollover using disposable databases. Check English and Urdu layouts on narrow and wide screens.

This is a design proposal. Billing behavior and database schema have not been changed.
