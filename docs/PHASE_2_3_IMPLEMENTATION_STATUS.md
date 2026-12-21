# Phase 2 and 3 implementation status

## Functional architecture

The admission form in `resources/js/pages/admin/students.tsx` submits to the existing student controller. That controller creates a student and related records directly. The admission application models and tables exist separately. A submission to the student form does not establish an application review workflow.

The rules editor keeps its versions in React state. `MadrasaRulesService` implements draft creation, updates, copying, publication, archiving and document rendering. The service has no connected admin controller or page integration in the current source.

## Relationships

```text
AdmissionApplication ── has many ── AdmissionDocument
                     ── has many ── AdmissionApplicationAuditLog
                     ── belongs to ── AcademicSession / MadrasaClass
                     ── belongs to ── Student (when linked)

Student ── has many ── StudentGuardian
        ── has many ── StudentEnrollment
StudentEnrollment ── belongs to ── AcademicSession / MadrasaClass / StudentSection

MadrasaRuleVersion ── has many ── MadrasaRuleItem
```

These relationships describe the model definitions. They do not establish that any particular production database has applied every migration.

## Reusable pieces

- `MadrasaRulesService` and the rule version/item models provide the rules lifecycle foundation.
- `madrasa-rule-editor.tsx` and `madrasa-rules-preview.tsx` provide multilingual editing and preview.
- `admission-applications-panel.tsx` and `admission-applications.tsx` provide a responsive, prop-driven listing and summary dialog.
- `admission-steps.tsx` and `student-admission-form-fields.tsx` provide the existing admission form sections.
- `StudentRollNumberGenerator` and `StudentPlacementCapacity` support academic placement in the current student flow.
- `documents/madrasa-rules.blade.php` renders the selected version for A4 printing.

## Completion checklist

| Area | Status |
| --- | --- |
| Rules lifecycle service and schema | Implemented, with isolated service tests |
| Rules editor persistence and admin integration | Pending |
| Rules A4 rendering | Service and template implemented, route unconnected |
| Admission A4 rendering | Standalone template implemented, route unconnected |
| Guardian acceptance and historical records | Pending |
| Application listing and summary UI | Implemented, live data connection pending |
| Full application details and document verification | Pending |
| Review, corrections, approval and rejection | Pending |
| Student conversion and enrollment workflow | Pending |
| Responsive browser acceptance | Pending |

## Integration sequence

1. Complete the protected rules integration and connect editor mutations to the existing service.
2. Add historical guardian acceptance linked to the selected agreement version and application.
3. Connect the application listing to paginated database results and expand the details page.
4. Add document review, correction requests, decisions and status history.
5. Integrate approved applications with existing student creation and academic enrollment logic.
6. Verify the complete workflow in an isolated environment, including browser layouts and regression tests.

## Release status

The new workflows are not production-ready. Access control, tenant and branch isolation, and private document handling require separate implementation and verification by a qualified developer. No production migration has been run as part of this report.
