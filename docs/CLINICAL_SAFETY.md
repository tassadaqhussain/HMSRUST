# Clinical Safety Standards

1. **Human Clinical Authority**: The HMS assists qualified healthcare professionals and never autonomously generates diagnoses, medication dosages, triage dispositions, or clinical reference ranges.
2. **Authorship & Immutability**: Clinical encounters, notes, prescriptions, and lab verifications record explicit author identity and UTC timestamps. Signed records are immutable; corrections use versioned, signed amendments preserving prior versions.
3. **Patient-Device Association**: Incoming telemetry from `rust-device-gateway` requires an explicit, time-bounded patient-device binding and preserves measurement provenance (`device_id`, raw timestamp, ingestion timestamp).
4. **Vital Freshness & Critical Alerts**: ICU/monitoring views must always display last-received observation timestamps and device connectivity state; critical lab/vital alerts require explicit clinician acknowledgment.
5. **High-Risk Action Confirmations**: Destructive operations, tenant suspensions, break-glass access, signed amendments, and billing reversals require explicit confirmation dialogs and recorded reasons.
6. **Synthetic Data Policy**: Only synthetic data is used in development, seeders, screenshots, and automated test suites.
