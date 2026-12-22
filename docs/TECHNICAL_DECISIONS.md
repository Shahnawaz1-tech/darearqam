# Technical Decisions

## 2026-12-22: What one madrasa may change on a global account

User accounts are global; madrasa admins manage them per madrasa. The rules live in `app/Support/AccountProtection.php` and apply to other people's accounts.

| Target | An admin may |
|---|---|
| Anyone | Never change the login email. Only the account holder can, from profile settings |
| Owner of this madrasa, or platform admin | Nothing: no edit, suspension or removal |
| Account also used outside this madrasa | Change the role in this madrasa, or remove it from this madrasa. Not name, phone, suspension or deactivation |

The teacher screen (`/admin/staff`) acts only on `staff` and `member` memberships.

"Used outside this madrasa" means a membership in another madrasa, or a registration made with another madrasa.

**Consequence:** an admin who mistypes an email while creating an account cannot correct it. They create a new account with the right address and remove the wrong one.

**Not covered yet:** madrasa approval and per-madrasa suspension (phase 1c).

## 2026-12-22: Teachers do not change accounts

Decided by the project owner.

- Teachers may not edit, remove, suspend or reactivate any account, or cancel an invitation.
- Teachers may still see student and parent accounts, add a new one, and approve or reject a new sign-up.

## 2026-12-22: Existing accounts join by invitation

- The invitation is matched to the signed-in account's verified email, so no secret link is needed.
- `tenant_invitations` is not tenant-scoped, because the invited person is not yet a member. Every query filters by that person's email or by the authorized madrasa.
- One row per madrasa and email; inviting again renews it.
- Accounts created by a madrasa are new, so they are still added directly.
