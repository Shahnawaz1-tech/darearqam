# SaaS architecture assessment

## Current architecture

- Authentication, tenant memberships, Madrasa/branch registries, and operational records currently use the application's configured default database. `config/database.php` does not define separate central and branch connections.
- Tenant-owned Eloquent models use `TenantScope` and create/update/delete guards. Branch access additionally uses `BranchScope` and policies. Before this change, `TenantScope` returned without a predicate if no tenant context was active, allowing tenant-owned reads to become unscoped.
- `Tenant` and `Madrasa` are separate records with overlapping meanings. The `tenants` table owns user memberships and preferences; `madrasas` has a slug and active state; `branches` references both through `madrasa_id` and `tenant_id`.
- `SetTenantContext` selects a tenant from authenticated membership and the session. It does not resolve subdomains, validate subscription status, or select a branch database.
- Subscription, payment, tenant-domain, branch database registry, provisioning, and platform audit models/services are absent. The existing migrations build operational schemas in the shared configured database.
- `EnsurePlatformAdmin` exists, but `User::isPlatformAdmin()` previously returned true for any tenant owner. This equated tenant ownership with platform authority.
- Branch authorization is application-level. It does not provide database-per-branch isolation.

## Changes in this increment

- Changed tenant-scoped reads to return no rows when tenant context is missing; existing write guards remain in place.
- Added an explicit `users.is_platform_admin` flag defaulting to false, and changed platform authorization to use only that flag.
- Added regression coverage distinguishing Madrasa ownership from platform-admin authority.

## Recommended migration sequence

1. Treat `tenants` as the canonical central tenant identity and map legacy `madrasas`/`branches` relationships before adding registry fields. Inventory all foreign keys, seeders, route bindings, uploaded-file paths, and raw query-builder calls. Avoid deleting or renaming existing tables during transition.
2. Keep the current database as the central identity/registry database initially. Add tenant-domain records, branch database registry/state, subscription plans, subscriptions, payment history, and platform audit records with additive migrations.
3. Add platform-domain tenant resolution and an explicitly authorized branch context. Keep root-domain platform routes distinct from tenant subdomains. Reject unknown/inactive tenants and unauthorized branches before configuring a connection.
4. Build a branch database manager/provisioner using a separate least-privilege credential profile. Configure, purge, and reconnect the branch connection only after registry validation. Add request/job cleanup and tests with two disposable databases.
5. Create a branch migration path and classify each table. Move operational schemas/data with dry-run counts, checksums, application-level reference checks, file-reference verification, backup, and recovery procedures. Keep identity and registry tables central.
6. Switch operational model/query connections behind tested tenant/branch context, then migrate existing data. Add subscription enforcement and billing workflows after tenancy resolution is stable.
7. Add Laragon subdomain routing and end-to-end tests after provisioning and connection lifecycle are verified.

## Data safety

No migration was executed and no operational records were moved. Database-per-branch is not complete: it requires central registry metadata, branch schema provisioning, data transfer/recovery procedures, and routing existing model/query access to the validated branch connection. Raw query-builder calls and background jobs must be migrated along with Eloquent models.
