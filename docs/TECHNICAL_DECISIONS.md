# Technical Decisions

## 2026-12-22: What one madrasa may change on a global account

User accounts are global; madrasa admins manage them per madrasa. The rules live in `app/Support/AccountProtection.php` and apply to other people's accounts.

| Target | Admin or teacher may |
|---|---|
| Anyone | Never change the login email. Only the account holder can, from profile settings |
| Owner of this madrasa, or platform admin | Nothing: no edit, suspension or removal |
| Account also used outside this madrasa | Change the role in this madrasa, or remove it from this madrasa. Not name, phone, suspension or deactivation |

The teacher screen (`/admin/staff`) acts only on `staff` and `member` memberships.

"Used outside this madrasa" means a membership in another madrasa, or a registration made with another madrasa.

**Consequence:** an admin who mistypes an email while creating an account cannot correct it. They create a new account with the right address and remove the wrong one.

**Not covered yet:** consent before an existing account is added (phase 1b); teacher permissions, madrasa approval and per-madrasa suspension (phase 1c).
