# Interoperability & Provider Integrations

## 1. Adapter-Based Platform Providers (Phase 1)

Platform integration providers are configured via `provider_configs` (`payment`, `email`, `sms`, `storage`, `push`) using encrypted credentials:
- **Email**: `smtp` (Mailpit locally), `ses`, `postmark`
- **SMS**: `log` (dev), `twilio`, `vonage`
- **Payment**: `stripe`, `manual_pos`
- **Storage**: `s3` (MinIO locally)
- **Push**: `fcm`, `expo`

## 2. Rust Specialized Service Integrations

- **`rust-device-gateway` (Port 9101)**: MLLP/HL7 & serial medical device adapters; publishes `device.observation.ingested` (`v1`) to RabbitMQ.
- **`rust-fhir-engine` (Port 9102)**: HL7 FHIR R4 resource validation & HL7 v2 translation; publishes `fhir.resource.validated` (`v1`).
- **`rust-scheduler` (Port 9103)**: Appointment & staff duty roster constraint optimization over HTTP internal API.
- **`rust-analytics` (Port 9104)**: High-volume clinical/financial aggregations.
- **`rust-data-processor` (Port 9105)**: Streaming CSV/XLSX/PDF export & bulk import jobs.
