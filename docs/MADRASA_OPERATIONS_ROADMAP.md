# Madrasa operations roadmap

This proposal follows the module gaps in the owner’s review. It supplements the existing [advanced roadmap](ADVANCED_FEATURES_ROADMAP.md) and [decisions](PROGRESS.md). Confirm each workflow with the office before implementing it.

| Phase | Scope | Acceptance criteria | Dependency |
|---|---|---|---|
| 1 | Exam grading and consolidated results | Configurable Urdu grade bands, term and annual totals, printable results with explicit missing marks | Agree weighting, pass rules and attendance eligibility |
| 2 | Hijri billing | Preview and generate one bill per selected period, show both calendar ranges, preserve old bills | [Billing proposal](HIJRI_BILLING_DESIGN.md) and approved calendar rules |
| 3 | Hostel operations | Gate passes with return status, visitor register, prayer attendance and health visits with appropriate access | Agree supervision and medical record responsibilities |
| 4 | Certificates | Add darja and Dars-e-Nizami completion templates using existing certificate workflows | Agree completion criteria and signatories |
| 5 | Payroll advances | Record advances and installments, show outstanding balance and reconcile deductions with paid slips | Agree installment, cancellation and correction rules |
| 6 | Kitchen | Daily meal counts, purchases, ration receipts and issues, stock balance and reports | Agree units, wastage and valuation method |
| 7 | Assets and stores | Asset register, location, issue/return, stock movements and physical counts; link library records where appropriate | Agree asset categories and ownership |
| 8 | Sponsorship | Record sponsor commitments and actual contributions against students, with statements | Agree consent, privacy and allocation rules |
| 9 | Fundraising | Issue receipt books to collectors, record collections, returns and reconciliation | Agree receipt numbering and handover process |
| 10 | Seasonal campaigns and restricted funds | Track qurbani hides and Ramadan campaigns, waqf and construction contributions separately | Agree fund purposes, restrictions and reporting |
| 11 | Mustahiq and tamleek | Record eligibility and approved transfers with supporting evidence | Written answers from the mufti and approved financial rules |

## Financial boundaries

Keep zakat and wajib sadaqat spending locked until the questions in `PROGRESS.md` are answered and the approved workflow is implemented. Do not infer eligibility or religious rulings. Keep funds separate and retain transaction history when adding new fund types.

## Delivery for each phase

1. Confirm the office workflow and acceptance examples. Reuse existing records and screens where possible.
2. Add migrations without changing historical migrations. Implement validation, transactional updates and correction history where records affect balances.
3. Build responsive English and Urdu screens with live totals, useful empty states and clear validation. Support keyboard navigation and print layouts.
4. Test normal, boundary and repeated operations on disposable databases. Verify the workflow on phone and desktop before marking it complete.

This document is a proposal. No module implementation or database changes are included.
