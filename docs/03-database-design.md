# AQUORA-DBS-003 — Database Contract
Version 1.1 | Logical inventory approved; physical constraints pending review

PostgreSQL aquora, 29 business tables plus 8 Laravel infrastructure tables (37 expected). Existing users table extended by new migration. BIGINT PK except concessionaires.meter_number VARCHAR(50). Snake_case, uppercase status codes, NUMERIC(14,3) measurements, NUMERIC(12,4) rates, NUMERIC(26,7) intermediate, NUMERIC(14,2) money; DATE month start, TIMESTAMPTZ events. FK restrictive by default. Fields below are logical contract, not executable DDL; id and appropriate timestamps implicit unless specified.

## Migration order and core fields
| Table | Owner | Core fields / relationships |
|---|---|---|
| users | Balbada | employee_number unique, name compatibility, first/middle/last_name, email unique, contact_number, password, role, designation, status, must_change_password, last_login_at, email_verified_at, remember_token |
| activity_logs | Balbada | user_id nullable, actor_role/designation, action, entity_type/key, description, old/new JSONB, reason, optional IP, created_at |
| correction_requests | Balbada | number, requested_by, entity_type/key, correction_type, reason, requested_changes/original_values JSONB, status, reviewed_by/notes/at, executed_by/at |
| system_settings | Balbada | setting_key unique, setting_value JSONB, description, is_editable, updated_by nullable |
| concessionaire_classifications | Calabroso | code/name unique, description, status, created_by |
| water_rates | Calabroso | classification_id, name, version, effective_from/until exclusive, status, description, created_by, activated_by/at |
| water_rate_tiers | Calabroso | water_rate_id, tier_order, lower_bound, upper_bound nullable, rate_per_m3 |
| service_connections | Calderon | connection_number unique, service_address, barangay, connection_date, status, registered_by, current_ownership_version default 1 |
| concessionaires | Calderon | meter_number PK, service_connection_id, classification_id, names, establishment_name, contact_number, installation_date, initial_reading, status, registered_by/at |
| meter_readings | Calderon | meter_number, billing_period, reading_type, previous_reading_id, previous/current_reading, consumption, reading_date, status, is_abnormal, remarks, recorded_by, verified_by/at |
| meter_replacements | Calderon | service_connection_id, old/new_meter_number, final_reading_id, replacement_date, old_final/new_initial, reason, authorized_by |
| ownership_histories | Calderon | meter_number, previous/new_owner JSONB, previous/new_ownership_version, final_reading_id, effective_date, reason, authorized_by |
| connection_status_histories | Calderon | service_connection_id, meter_number, previous/new_status, effective_at, lifecycle reading references, reason, authorized_by |
| meter_issues | Calderon | meter_number, reading_id optional, billing_period, type, description, status, reported_by/at, resolved_by/notes/at |
| classification_histories | Calabroso | meter_number, previous/new_classification_id, effective_period, reason, authorized_by |
| bills | Umayam | number unique, connection/meter/classification/tariff references, ownership_version, billing_period, bill_type, owner/address/class/tariff snapshots, reading_breakdown JSONB, original presentation snapshot, consumption, unrounded_amount, rounding_adjustment, total_amount, issue_status, issued_at, due_date, generated_by, issued_by, cancelled-bill reference |
| bill_rate_details | Umayam | bill_id, tier_id, tier_order, lower/upper bounds, quantity, rate, unrounded/display charge |
| bill_meter_readings | Umayam | bill_id, meter_reading_id, included_consumption; unique pair |
| bill_periods | Umayam | bill_id, service_connection_id, billing_period, coverage_type FULL_PERIOD/PARTIAL_SEGMENT, coverage_start/end (half-open) |
| payments | Umayam | number unique, service_connection_id, meter_number, ownership_version, payer snapshot, amount, method, external_reference, cash_tender/change, status, received_by/at, remarks |
| payment_allocations | Umayam | payment_id, bill_id, amount, allocation_order |
| receipts | Umayam | number unique, payment_id, issued_by/at, snapshot, status, supersedes_receipt_id, void reason/by/at |
| billing_adjustments | Umayam | number, bill_id, correction_request_id, type DEBIT/CREDIT, amount, reason, computation snapshot, authorized/executed_by/at |
| payment_reversals | Umayam | number, payment_id unique, correction_request_id, amount, reason, authorized/executed_by/at |
| refunds | Umayam | number, payment_id, correction_request_id, billing_adjustment_id, amount, method/reference, reason, status, authorized_by, processed_by/at, verified_by/at |
| refund_allocations | Umayam | refund_id, payment_allocation_id, amount positive; unique pair |
| remittances | Caina | number, collector_id, collection_date, expected/declared/verified amounts by channel, variance, status, submitted_by/at, verified_by/at, remarks, original_remittance_id, correction_request_id |
| remittance_payments | Caina | remittance_id, payment_id, included_amount; unique pair |
| reconciliation_discrepancies | Caina | remittance_id, type, expected/actual/variance, description, status, identified_by/at, resolved_by/notes/at, correction_request_id |

Settings seed: payment_allowance_days=15 editable; application_name=AQUORA, currency=PHP, timezone=Asia/Manila, consumption_unit=m³, abnormal_consumption_multiplier=2, abnormal_consumption_periods=3 fixed.

## Relationship diagram
```mermaid
erDiagram
 SERVICE_CONNECTIONS ||--o{ CONCESSIONAIRES : contains
 CONCESSIONAIRES ||--o{ METER_READINGS : records
 CONCESSIONAIRES ||--o{ OWNERSHIP_HISTORIES : retains
 CONCESSIONAIRES ||--o{ CLASSIFICATION_HISTORIES : retains
 CONCESSIONAIRES ||--o{ METER_ISSUES : reports
 SERVICE_CONNECTIONS ||--o{ METER_REPLACEMENTS : retains
 SERVICE_CONNECTIONS ||--o{ CONNECTION_STATUS_HISTORIES : retains
 CONCESSIONAIRE_CLASSIFICATIONS ||--o{ CONCESSIONAIRES : classifies
 CONCESSIONAIRE_CLASSIFICATIONS ||--o{ WATER_RATES : prices
 WATER_RATES ||--o{ WATER_RATE_TIERS : contains
 SERVICE_CONNECTIONS ||--o{ BILLS : receives
 WATER_RATES ||--o{ BILLS : prices
 BILLS ||--o{ BILL_RATE_DETAILS : contains
 BILLS ||--o{ BILL_METER_READINGS : includes
 METER_READINGS ||--o{ BILL_METER_READINGS : references
 BILLS ||--o{ BILL_PERIODS : covers
 BILLS ||--o{ BILLING_ADJUSTMENTS : adjusts
 SERVICE_CONNECTIONS ||--o{ PAYMENTS : receives
 PAYMENTS ||--o{ PAYMENT_ALLOCATIONS : distributes
 BILLS ||--o{ PAYMENT_ALLOCATIONS : settles
 PAYMENTS ||--o{ RECEIPTS : documents
 PAYMENTS ||--o| PAYMENT_REVERSALS : reverses
 PAYMENTS ||--o{ REFUNDS : refunds
 REFUNDS ||--o{ REFUND_ALLOCATIONS : distributes
 PAYMENT_ALLOCATIONS ||--o{ REFUND_ALLOCATIONS : references
 REMITTANCES ||--o{ REMITTANCE_PAYMENTS : includes
 PAYMENTS ||--o{ REMITTANCE_PAYMENTS : references
 REMITTANCES ||--o{ RECONCILIATION_DISCREPANCIES : identifies
 USERS ||--o{ REMITTANCES : submits
 USERS ||--o{ ACTIVITY_LOGS : generates
 USERS ||--o{ CORRECTION_REQUESTS : requests
 USERS o|--o{ SYSTEM_SETTINGS : updates
```
Conceptual diagram omits secondary and attribution FKs; physical ERD generated after migration.

## Integrity and implementation gates
Unique effective current meter, regular reading, bill coverage, noncash provider/reference and remittance inclusion. Enforce tariff interval nonoverlap and contiguous tiers; serialize financial writes using row locks and transactions. Preserve cancelled historical associations; validate active coverage under lock. Index FKs, periods, status and report filters. Concessionaire Eloquent primaryKey=meter_number, incrementing=false, keyType=string. Infrastructure: migrations, password_reset_tokens, sessions, cache, cache_locks, jobs, job_batches, failed_jobs.

Before executable migrations: reconcile exact refund/remittance status transitions with D88/D95/D121 (do not silently adopt conflicting later labels); preserve combined cash/noncash remittance and independent verification details from D94/D98; refund only correction-created excess, not reversal-based refunds; clarify pending approval nullable actor, provider reference uniqueness, reading replacement links, unreadable replacement final reading handling, cancellation metadata, baseline deletion, multi-bill correction cardinality, Breeze name compatibility and discrepancy explanation history. These are open physical design details, not new approved features. No complete original decision-by-decision traceability is claimed.
