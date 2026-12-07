# Security & Healthcare Privacy Architecture

## 1. Security Controls Implemented (Phase 1)

- **Authentication**: Bcrypt/Argon2 password hashing, TOTP Multi-Factor Authentication (`TotpService` with RFC 6238 6-digit codes + encrypted recovery codes), brute-force account lockout (`5` failed attempts -> `15 minute` lock), rate-limited login endpoints.
- **Session & Device Tracking**: Every Sanctum token maps to a `user_sessions` row storing IP, User-Agent, device label, and `last_active_at`, enabling users and admins to revoke individual or all sessions immediately.
- **Tenant Isolation**: Authentication-derived `TenantContext` + Eloquent `BelongsToTenant` global scope + PostgreSQL `FORCE ROW LEVEL SECURITY` running under non-superuser `hms_app`.
- **Secret Protection**: Provider credentials (`provider_configs.credentials_encrypted`), MFA secrets, and dedicated DB configs are encrypted with Laravel `Crypt` (AES-256-CBC + MAC) and NEVER returned in plaintext via API responses.
- **Tamper-Evident Audit Trail**: `audit_logs` records actor, action, resource, IP, User-Agent, correlation ID, and SHA-256 hash chain (`previous_hash`, `entry_hash`) protected by PostgreSQL triggers rejecting `UPDATE` and `DELETE`.
- **HTTP Security Headers**: `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy: strict-origin-when-cross-origin`, and strict CSP applied on API/Nginx responses.
- **Platform Admin PHI Separation**: Platform admins cannot access tenant clinical endpoints and have no unrestricted clinical access; emergency support grants are explicitly scoped, time-limited, and audited.

## 2. Regulatory Alignment Note

This architecture implements technical safeguards aligned with HIPAA Security Rule and GDPR principles (encryption at rest/in transit, least privilege, audit controls, integrity verification). Software implementation alone does not constitute legal compliance certification; deployment environments must complete organizational BAA, TLS termination, key rotation, and penetration testing prior to handling live PHI.
