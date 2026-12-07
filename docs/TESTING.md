# Testing & Quality Assurance Strategy

## 1. Test Pyramid

| Layer | Tooling | Scope |
|---|---|---|
| Backend Unit & Feature | Pest v4 / PHPUnit 12 | Models, TotpService, HashChain, Auth/Lockout/MFA, RBAC, Tenancy/PG RLS (`hms_app`), Super Admin, Hospital Admin, Idempotency, OpenAPI |
| Frontend Unit & Component | Vitest + Testing Library | Design-token WCAG AA contrast checks, `@hms/ui` (`DataTable`, `StatusBadge`, `ConfirmDialog`, `AppShell`), app forms & routing |
| End-to-End & Responsive | Playwright (Chromium) | Super Admin & Hospital Admin full journeys across `1440x900`, `768x1024`, `390x844`; zero console/page errors; zero horizontal overflow; visual screenshot inspection |
| Rust Services | `cargo test` | Contract serialization, health/readiness, protocol parsers (requires Rust toolchain / Docker) |

## 2. Critical Security & Integrity Test Cases (Phase 1)

1. **Cross-Tenant Isolation**: Authenticated Hospital Admin from Tenant A receives `404`/`403` when reading or mutating Tenant B branches, departments, services, or users; `X-Tenant-Id` header spoofing is ignored/rejected.
2. **PostgreSQL RLS Enforcement**: Direct SQL queries executed as non-superuser `hms_app` with `app.current_tenant_id` set to Tenant A return zero rows from Tenant B.
3. **Audit Log Immutability**: Attempting `UPDATE` or `DELETE` on `audit_logs` throws a PostgreSQL exception; `AuditService::verifyChain()` detects any simulated corruption.
4. **Account Lockout & MFA**: 5 consecutive failed logins lock the account; valid TOTP codes verify MFA login and issue Sanctum session tokens.
5. **Concurrent Numbering Sequences**: Sequential/atomic `SELECT ... FOR UPDATE` produces monotonic, collision-free codes.
6. **Provider Credential Confidentiality**: API responses for `provider_configs` mask secrets and never emit plaintext `credentials_encrypted`.
