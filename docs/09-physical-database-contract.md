# AQUORA Physical Database Contract

Document ID: AQUORA-PDB-009
Version: 1.1
Database: PostgreSQL
Database name: aquora

## 1. Authority and Scope

This contract implements the approved AQUORA business rules,
Stage 2 refinements R01-R11 and approved physical database
decisions DB-01 through DB-12.

The database contains 29 planned business tables and eight
Laravel infrastructure tables.

This is an implementation specification, not executable DDL.
Actual migrations must be tested and reviewed.

Existing applied foundation migrations must not be rewritten.

## 2. Field Notation

PK = Primary key
FK = Foreign key
UQ = Unique
NN = Not null
NULL = Nullable
AI = Auto-generated identity
DEF = Default value

Unless explicitly marked NULL, listed fields are required.

Standard id fields use BIGINT PK AI.

User attribution fields reference users.id.

All foreign keys use RESTRICT on deletion unless a specific
approved disposable-record exception is documented.

Standard mutable tables include created_at and updated_at
timestamps with timezone.

Append-only records use created_at and explicit event timestamps.

Billing periods are DATE values representing the first day
of the corresponding calendar month.

Event timestamps use TIMESTAMPTZ.

Business dates and reporting boundaries use Asia/Manila.

Laravel application time and the PostgreSQL application connection use UTC. Event timestamps represent absolute instants.

Convert timestamps to Asia/Manila for operational display. When filtering timestamp records by Manila calendar date, use the UTC start of the selected day as an inclusive lower bound and the UTC start of the following day as an exclusive upper bound.

The shared App\Support\ManilaDay utility provides these boundaries.

The existing Laravel timestamp-without-time-zone columns in users are retained and application-generated values are interpreted as UTC. No historical timestamp conversion or schema rewrite is introduced by this implementation note.

Historical demonstration timestamps created before the PostgreSQL connection timezone correction may require separate assessment. Preserve the original records unless an evidence-based remediation is explicitly reviewed.

## 3. Numeric Standards

Water readings and consumption: NUMERIC(14,3).
Water tariff rates: NUMERIC(12,4).
Intermediate charges: NUMERIC(26,7).
Financial amounts: NUMERIC(14,2).

Use exact decimal arithmetic through BCMath or an equivalent
reviewed decimal implementation.

Do not use binary floating-point arithmetic for authoritative
financial calculations.

Round final financial amounts half-up to two decimal places.

## 4. Member 1 - Balbada

### 4.1 users

Existing implemented table.

Fields:

- id: BIGINT PK AI
- employee_number: VARCHAR(30) UQ
- name: VARCHAR(320)
- first_name: VARCHAR(100)
- middle_name: VARCHAR(100) NULL
- last_name: VARCHAR(100)
- email: VARCHAR(255) UQ
- contact_number: VARCHAR(20) NULL
- password: VARCHAR(255)
- role: VARCHAR(20)
- designation: VARCHAR(30) NULL
- status: VARCHAR(20) DEF INACTIVE
- must_change_password: BOOLEAN DEF true
- last_login_at: TIMESTAMPTZ NULL
- email_verified_at: existing Laravel timestamp NULL
- remember_token: VARCHAR(100) NULL
- created_at: existing Laravel timestamp
- updated_at: existing Laravel timestamp

Roles:

ADMIN
STAFF

Staff designations:

COLLECTOR
TREASURER
METER_READER

Statuses:

ACTIVE
INACTIVE

Constraints:

- ADMIN requires designation NULL.
- STAFF requires one valid designation.
- Employee number and email are unique.
- Last active administrator must remain protected.
- No public registration.
- Passwords must be hashed.
- No employee may delete their own account.

Existing timestamp types are preserved until a reviewed
migration explicitly changes them.

### 4.2 activity_logs

Fields:

- id: BIGINT PK AI
- user_id: BIGINT FK users.id NULL
- actor_role: VARCHAR(20) NULL
- actor_designation: VARCHAR(30) NULL
- action: VARCHAR(80)
- entity_type: VARCHAR(80)
- entity_key: VARCHAR(100) NULL
- description: TEXT
- old_values: JSONB NULL
- new_values: JSONB NULL
- reason: TEXT NULL
- ip_address: VARCHAR(45) NULL
- created_at: TIMESTAMPTZ

Rules:

- Application-level append-only records.
- Preserve historical actor role and designation.
- Never log passwords, tokens or financial credentials.
- No application update or delete operation.
- Index user_id, entity_type/entity_key and created_at.
- Discrepancy explanations and reviews are recorded here.

### 4.3 correction_requests

Fields:

- id: BIGINT PK AI
- number: VARCHAR(40) UQ
- requested_by: BIGINT FK users.id
- entity_type: VARCHAR(80)
- entity_key: VARCHAR(100)
- correction_type: VARCHAR(80)
- reason: TEXT
- requested_changes: JSONB
- original_values: JSONB
- status: VARCHAR(30) DEF PENDING
- reviewed_by: BIGINT FK users.id NULL
- review_notes: TEXT NULL
- reviewed_at: TIMESTAMPTZ NULL
- executed_by: BIGINT FK users.id NULL
- executed_at: TIMESTAMPTZ NULL
- created_at: TIMESTAMPTZ
- updated_at: TIMESTAMPTZ

Statuses:

PENDING
APPROVED
REJECTED
EXECUTED

Rules:

- Approval does not automatically execute a correction.
- Execution requires an approved request.
- Preserve original values and requested changes.
- One approved request may authorize multiple related
  billing adjustments when required.
- Entity references are validated by the application.
- Execution must be transactional and audited.

### 4.4 system_settings

Fields:

- id: BIGINT PK AI
- setting_key: VARCHAR(100) UQ
- setting_value: JSONB
- description: TEXT NULL
- is_editable: BOOLEAN DEF false
- updated_by: BIGINT FK users.id NULL
- created_at: TIMESTAMPTZ
- updated_at: TIMESTAMPTZ

Initial settings:

payment_allowance_days = 15
application_name = AQUORA
currency = PHP
timezone = Asia/Manila
consumption_unit = m3
abnormal_consumption_multiplier = 2
abnormal_consumption_periods = 3

Only payment_allowance_days is initially editable.

Validate setting values according to their individual types.
Changes must not retroactively modify issued bills.

## 5. Member 5 - Calabroso

### 5.1 concessionaire_classifications

Fields:

- id: BIGINT PK AI
- code: VARCHAR(20) UQ
- name: VARCHAR(100) UQ
- description: TEXT NULL
- status: VARCHAR(20) DEF ACTIVE
- created_by: BIGINT FK users.id
- created_at: TIMESTAMPTZ
- updated_at: TIMESTAMPTZ

Statuses:

ACTIVE
INACTIVE

Initial classifications:

RES - Residential
COM - Commercial
INS - Institutional
IND - Industrial

Inactive classifications cannot receive new assignments.
Existing valid billing remains supported.

### 5.2 water_rates

Fields:

- id: BIGINT PK AI
- classification_id: BIGINT FK concessionaire_classifications.id
- name: VARCHAR(150)
- version: INTEGER
- effective_from: DATE
- effective_until: DATE NULL
- status: VARCHAR(20) DEF DRAFT
- description: TEXT NULL
- created_by: BIGINT FK users.id
- activated_by: BIGINT FK users.id NULL
- activated_at: TIMESTAMPTZ NULL
- created_at: TIMESTAMPTZ
- updated_at: TIMESTAMPTZ

Statuses:

DRAFT
SCHEDULED
ACTIVE
SUPERSEDED
CANCELLED

Constraints:

- Unique classification_id and version.
- Version must be positive.
- Effective dates represent month boundaries.
- effective_until is exclusive.
- End date must be later than start date.
- Applicable tariff intervals must not overlap.
- Effective historical tariffs are immutable.
- Only eligible unused drafts may be deleted.

### 5.3 water_rate_tiers

Fields:

- id: BIGINT PK AI
- water_rate_id: BIGINT FK water_rates.id
- tier_order: INTEGER
- lower_bound: NUMERIC(14,3)
- upper_bound: NUMERIC(14,3) NULL
- rate_per_m3: NUMERIC(12,4)
- created_at: TIMESTAMPTZ
- updated_at: TIMESTAMPTZ

Constraints:

- Unique water_rate_id and tier_order.
- Tier order must be positive.
- Lower bound and rate must be nonnegative.
- Upper bound must exceed lower bound when present.
- First tier starts at zero.
- Adjacent tiers must be contiguous.
- Rates must be nondecreasing.
- Only the final tier may have a NULL upper bound.
- Every activated tariff requires at least one tier.

Initial demonstration rates:

Residential: 15, 20, 25, 30
Commercial: 25, 30, 40, 50
Institutional: 20, 25, 30, 35
Industrial: 35, 45, 55, 65

Initial boundaries:

0-10
10-20
20-30
30-unlimited

### 5.4 classification_histories

Fields:

- id: BIGINT PK AI
- meter_number: VARCHAR(50) FK concessionaires.meter_number
- previous_classification_id: BIGINT FK concessionaire_classifications.id
- new_classification_id: BIGINT FK concessionaire_classifications.id
- effective_period: DATE
- reason: TEXT
- authorized_by: BIGINT FK users.id
- created_at: TIMESTAMPTZ

Rules:

- Previous and new classifications must differ.
- Unique meter_number and effective_period.
- Changes normally apply to future billing periods.
- Existing issued bill snapshots remain unchanged.
- Preserve classification history permanently.

Migration dependency:

Create this table after concessionaires.

## 6. Member 2 - Calderon

### 6.1 service_connections

Fields:

- id: BIGINT PK AI
- connection_number: VARCHAR(40) UQ
- service_address: TEXT
- barangay: VARCHAR(100)
- connection_date: DATE
- status: VARCHAR(20) DEF ACTIVE
- registered_by: BIGINT FK users.id
- current_ownership_version: INTEGER DEF 1
- created_at: TIMESTAMPTZ
- updated_at: TIMESTAMPTZ

Statuses:

ACTIVE
DISCONNECTED
INACTIVE

Rules:

- Ownership version must be positive.
- Stable connection identity survives meter replacement.
- Connection status changes require authorization.
- Preserve existing debt and historical records.

### 6.2 concessionaires

Fields:

- meter_number: VARCHAR(50) PK
- service_connection_id: BIGINT FK service_connections.id
- classification_id: BIGINT FK concessionaire_classifications.id
- first_name: VARCHAR(100)
- middle_name: VARCHAR(100) NULL
- last_name: VARCHAR(100)
- establishment_name: VARCHAR(150) NULL
- contact_number: VARCHAR(20) NULL
- installation_date: DATE
- initial_reading: NUMERIC(14,3)
- status: VARCHAR(20) DEF ACTIVE
- registered_by: BIGINT FK users.id
- registered_at: TIMESTAMPTZ
- created_at: TIMESTAMPTZ
- updated_at: TIMESTAMPTZ

Statuses:

ACTIVE
DISCONNECTED
INACTIVE
REPLACED

Constraints:

- Meter number is immutable and never reused.
- Preserve leading zeros.
- Initial reading must be nonnegative.
- One non-replaced current meter per service connection.
- Multiple meters belonging to one person remain separate.
- Establishment name is required when applicable.
- Only unused erroneous registrations may be deleted.

Eloquent configuration:

primaryKey = meter_number
incrementing = false
keyType = string

### 6.3 meter_readings

Fields:

- id: BIGINT PK AI
- meter_number: VARCHAR(50) FK concessionaires.meter_number
- billing_period: DATE
- reading_type: VARCHAR(30)
- previous_reading_id: BIGINT FK meter_readings.id NULL
- replaces_reading_id: BIGINT FK meter_readings.id NULL
- previous_reading: NUMERIC(14,3)
- current_reading: NUMERIC(14,3)
- consumption: NUMERIC(14,3)
- reading_date: DATE
- status: VARCHAR(20) DEF DRAFT
- is_abnormal: BOOLEAN DEF false
- remarks: TEXT NULL
- recorded_by: BIGINT FK users.id
- verified_by: BIGINT FK users.id NULL
- verified_at: TIMESTAMPTZ NULL
- created_at: TIMESTAMPTZ
- updated_at: TIMESTAMPTZ

Reading types:

INITIAL
REGULAR
REPLACEMENT_FINAL
OWNERSHIP_TRANSFER
DISCONNECTION_FINAL
RECONNECTION
CLOSURE_FINAL
RECOVERY

Statuses:

DRAFT
SUBMITTED
FLAGGED
BILLED
VOIDED

Constraints:

- Nonnegative reading values.
- Current reading cannot be less than previous reading
  for a normal consumption observation.
- Consumption is calculated by the server.
- Baseline readings establish a starting value and are
  not independently billable.
- Reject future and invalid chronological observations.
- One non-voided regular reading per meter and period.
- Replacement links must reference the same meter.
- Only eligible unused drafts may be deleted.
- Protect baselines referenced by later readings or bills.
- Postbilling corrections require formal authorization.

### 6.4 meter_replacements

Fields:

- id: BIGINT PK AI
- service_connection_id: BIGINT FK service_connections.id
- old_meter_number: VARCHAR(50) FK concessionaires.meter_number UQ
- new_meter_number: VARCHAR(50) FK concessionaires.meter_number UQ
- final_reading_id: BIGINT FK meter_readings.id
- replacement_date: DATE
- old_final_reading: NUMERIC(14,3)
- new_initial_reading: NUMERIC(14,3)
- reason: TEXT
- authorized_by: BIGINT FK users.id
- created_at: TIMESTAMPTZ

Rules:

- Old and new meter numbers must differ.
- Both meters must belong to the same service connection.
- New meter number must never have been used previously.
- Old meter becomes REPLACED.
- Preserve old meter debt and history.
- Combine same-period consumption without restarting tiers.
- Unreadable final reading blocks replacement completion.
- Create a meter issue for unresolved final observations.

### 6.5 ownership_histories

Fields:

- id: BIGINT PK AI
- meter_number: VARCHAR(50) FK concessionaires.meter_number
- previous_owner: JSONB
- new_owner: JSONB
- previous_ownership_version: INTEGER
- new_ownership_version: INTEGER
- final_reading_id: BIGINT FK meter_readings.id
- effective_date: DATE
- reason: TEXT
- authorized_by: BIGINT FK users.id
- created_at: TIMESTAMPTZ

Rules:

- Retain the existing meter number.
- Increment service connection ownership version.
- Previous obligations must be settled before transfer.
- Record actual transfer reading.
- Preserve issued bill owner snapshots.
- Transfer and ownership update must be atomic.

### 6.6 connection_status_histories

Fields:

- id: BIGINT PK AI
- service_connection_id: BIGINT FK service_connections.id
- meter_number: VARCHAR(50) FK concessionaires.meter_number
- previous_status: VARCHAR(20)
- new_status: VARCHAR(20)
- effective_at: TIMESTAMPTZ
- final_reading_id: BIGINT FK meter_readings.id NULL
- baseline_reading_id: BIGINT FK meter_readings.id NULL
- reason: TEXT
- authorized_by: BIGINT FK users.id
- created_at: TIMESTAMPTZ

Rules:

- Previous and new statuses must differ.
- Disconnection and closure require final observations.
- Reconnection requires an actual baseline.
- Preserve outstanding obligations.
- Payment does not automatically reconnect a meter.

### 6.7 meter_issues

Fields:

- id: BIGINT PK AI
- meter_number: VARCHAR(50) FK concessionaires.meter_number
- reading_id: BIGINT FK meter_readings.id NULL
- billing_period: DATE
- type: VARCHAR(30)
- description: TEXT
- status: VARCHAR(20) DEF OPEN
- reported_by: BIGINT FK users.id
- reported_at: TIMESTAMPTZ
- resolved_by: BIGINT FK users.id NULL
- resolution_notes: TEXT NULL
- resolved_at: TIMESTAMPTZ NULL
- created_at: TIMESTAMPTZ
- updated_at: TIMESTAMPTZ

Issue types:

INACCESSIBLE
UNREADABLE
DEFECTIVE
LEAK
TAMPERING
MISMATCH
ABNORMAL_CONSUMPTION
OTHER

Statuses:

OPEN
UNDER_REVIEW
RESOLVED

Rules:

- Do not fabricate missing readings.
- Resolution requires appropriate authorization.
- Preserve issue history and resolution evidence.

## 7. Member 3 - Umayam

### 7.1 bills

Fields:

- id: BIGINT PK AI
- number: VARCHAR(40) UQ
- service_connection_id: BIGINT FK service_connections.id
- meter_number: VARCHAR(50) FK concessionaires.meter_number
- classification_id: BIGINT FK concessionaire_classifications.id
- water_rate_id: BIGINT FK water_rates.id
- ownership_version: INTEGER
- billing_period: DATE
- bill_type: VARCHAR(30)
- owner_snapshot: JSONB
- address_snapshot: JSONB
- classification_snapshot: JSONB
- tariff_snapshot: JSONB
- reading_breakdown: JSONB
- presentation_snapshot: JSONB
- consumption: NUMERIC(14,3)
- unrounded_amount: NUMERIC(26,7)
- rounding_adjustment: NUMERIC(26,7)
- total_amount: NUMERIC(14,2)
- issue_status: VARCHAR(20) DEF DRAFT
- issued_at: TIMESTAMPTZ NULL
- due_date: DATE NULL
- generated_by: BIGINT FK users.id
- issued_by: BIGINT FK users.id NULL
- replaces_bill_id: BIGINT FK bills.id NULL
- cancelled_by: BIGINT FK users.id NULL
- cancelled_at: TIMESTAMPTZ NULL
- cancellation_reason: TEXT NULL
- created_at: TIMESTAMPTZ
- updated_at: TIMESTAMPTZ

Bill types:

REGULAR
CATCH_UP
FINAL
OWNERSHIP_SEGMENT

Issue statuses:

DRAFT
ISSUED
CANCELLED

Derived settlement statuses:

UNPAID
PARTIALLY_PAID
PAID

Rules:

- Bill number format AQ-BIL-YYYYMM-NNNNN.
- Preserve original bill amounts and snapshots.
- Due date is required for issued bills.
- Settlement and overdue status are derived.
- Prevent overlapping effective bill coverage.
- Only eligible unissued drafts may be deleted.
- Cancellation requires authorization and reason.
- No cancellation with effective payment settlement.
- Corrected replacement bills receive new numbers.

### 7.2 bill_rate_details

Fields:

- id: BIGINT PK AI
- bill_id: BIGINT FK bills.id
- tier_id: BIGINT FK water_rate_tiers.id
- tier_order: INTEGER
- lower_bound: NUMERIC(14,3)
- upper_bound: NUMERIC(14,3) NULL
- quantity: NUMERIC(14,3)
- rate: NUMERIC(12,4)
- unrounded_charge: NUMERIC(26,7)
- display_charge: NUMERIC(14,2)
- created_at: TIMESTAMPTZ

Constraints:

- Unique bill_id and tier_order.
- Nonnegative quantity and rates.
- Preserve original tariff details.
- Issued bill rate details are immutable.

### 7.3 bill_meter_readings

Fields:

- id: BIGINT PK AI
- bill_id: BIGINT FK bills.id
- meter_reading_id: BIGINT FK meter_readings.id
- included_consumption: NUMERIC(14,3)
- created_at: TIMESTAMPTZ

Constraints:

- Unique bill_id and meter_reading_id.
- Included consumption must be nonnegative.
- Prevent duplicate effective charging.
- Preserve cancelled historical associations.
- Baseline readings may be referenced for evidence but
  must not introduce independent billable consumption.

### 7.4 bill_periods

Fields:

- id: BIGINT PK AI
- bill_id: BIGINT FK bills.id
- service_connection_id: BIGINT FK service_connections.id
- billing_period: DATE
- coverage_type: VARCHAR(20)
- coverage_start: TIMESTAMPTZ
- coverage_end: TIMESTAMPTZ
- created_at: TIMESTAMPTZ

Coverage types:

FULL_PERIOD
PARTIAL_SEGMENT

Rules:

- Coverage intervals are half-open.
- End must exceed start.
- Prevent overlapping effective issued coverage.
- Cancelled coverage remains historical.
- Serialize coverage validation using connection locks.
- Catch-up bills may cover multiple billing periods.

### 7.5 payments

Fields:

- id: BIGINT PK AI
- number: VARCHAR(40) UQ
- service_connection_id: BIGINT FK service_connections.id
- meter_number: VARCHAR(50) FK concessionaires.meter_number
- ownership_version: INTEGER
- payer_snapshot: JSONB
- amount: NUMERIC(14,2)
- method: VARCHAR(20)
- payment_provider: VARCHAR(100) NULL
- external_reference: VARCHAR(150) NULL
- cash_tender: NUMERIC(14,2) NULL
- cash_change: NUMERIC(14,2) NULL
- status: VARCHAR(20) DEF RECORDED
- received_by: BIGINT FK users.id
- received_at: TIMESTAMPTZ
- remarks: TEXT NULL
- created_at: TIMESTAMPTZ
- updated_at: TIMESTAMPTZ

Payment methods:

CASH
EWALLET
BANK_TRANSFER

Statuses:

RECORDED
REVERSED

Constraints:

- Payment number format AQ-PAY-YYYYMM-NNNNN.
- Amount must be positive.
- Noncash provider and reference are required.
- Unique noncash method/provider/reference combination.
- Cash tender must cover the recorded payment amount.
- Cash change equals tender minus payment.
- No ordinary overpayment or advance wallet.
- Payment amount equals total allocation amount.
- Payment recording is transactional.
- No direct financial record deletion.

### 7.6 payment_allocations

Fields:

- id: BIGINT PK AI
- payment_id: BIGINT FK payments.id
- bill_id: BIGINT FK bills.id
- amount: NUMERIC(14,2)
- allocation_order: INTEGER
- created_at: TIMESTAMPTZ

Constraints:

- Amount must be positive.
- Unique payment_id and bill_id.
- Unique payment_id and allocation_order.
- Allocate within the responsible ownership version.
- Default FIFO by billing period, issue date and number.
- Prevent concurrent overpayment using row locks.
- Preserve original allocations after reversal.

### 7.7 receipts

Fields:

- id: BIGINT PK AI
- number: VARCHAR(40) UQ
- payment_id: BIGINT FK payments.id
- issued_by: BIGINT FK users.id
- issued_at: TIMESTAMPTZ
- snapshot: JSONB
- status: VARCHAR(20) DEF VALID
- supersedes_receipt_id: BIGINT FK receipts.id NULL
- void_reason: TEXT NULL
- voided_by: BIGINT FK users.id NULL
- voided_at: TIMESTAMPTZ NULL
- created_at: TIMESTAMPTZ

Statuses:

VALID
VOIDED

Rules:

- Receipt number format AQ-RCT-YYYYMM-NNNNN.
- One current valid receipt per payment.
- Reprint the original receipt number and snapshot.
- Reversed payments invalidate the corresponding receipt.
- Preserve voided receipts.
- Replacement receipts require authorized correction.
- Academic payment acknowledgement, not a tax invoice.

### 7.8 billing_adjustments

Fields:

- id: BIGINT PK AI
- number: VARCHAR(40) UQ
- bill_id: BIGINT FK bills.id
- correction_request_id: BIGINT FK correction_requests.id
- type: VARCHAR(10)
- amount: NUMERIC(14,2)
- reason: TEXT
- computation_snapshot: JSONB
- authorized_by: BIGINT FK users.id
- executed_by: BIGINT FK users.id
- executed_at: TIMESTAMPTZ
- created_at: TIMESTAMPTZ

Types:

DEBIT
CREDIT

Rules:

- Amount must be positive.
- Require an approved correction request.
- One request may produce multiple related adjustments.
- Prevent duplicate execution through request locking.
- Preserve original bill amount.
- Adjusted payable amount cannot become negative.
- Credit-created excess may qualify for a refund.

### 7.9 payment_reversals

Fields:

- id: BIGINT PK AI
- number: VARCHAR(40) UQ
- payment_id: BIGINT FK payments.id UQ
- correction_request_id: BIGINT FK correction_requests.id UQ
- amount: NUMERIC(14,2)
- reason: TEXT
- authorized_by: BIGINT FK users.id
- executed_by: BIGINT FK users.id
- executed_at: TIMESTAMPTZ
- created_at: TIMESTAMPTZ

Rules:

- Full reversal only.
- Reversal amount equals original payment amount.
- Require approved correction request.
- Preserve original payment and allocations.
- Update effective settlement and receipt validity atomically.
- A reversal is not a physical refund.
- Block conflicting reversal and refund operations.

### 7.10 refunds

Fields:

- id: BIGINT PK AI
- number: VARCHAR(40) UQ
- payment_id: BIGINT FK payments.id
- correction_request_id: BIGINT FK correction_requests.id
- billing_adjustment_id: BIGINT FK billing_adjustments.id
- amount: NUMERIC(14,2)
- method: VARCHAR(20) NULL
- external_reference: VARCHAR(150) NULL
- reason: TEXT
- status: VARCHAR(30) DEF PENDING_APPROVAL
- authorized_by: BIGINT FK users.id NULL
- authorized_at: TIMESTAMPTZ NULL
- processed_by: BIGINT FK users.id NULL
- processed_at: TIMESTAMPTZ NULL
- verified_by: BIGINT FK users.id NULL
- verified_at: TIMESTAMPTZ NULL
- created_at: TIMESTAMPTZ
- updated_at: TIMESTAMPTZ

Statuses:

PENDING_APPROVAL
APPROVED
COMPLETED
REJECTED
CANCELLED

Rules:

- Refund amount must be positive.
- Refund only correction-created excess on valid payments.
- Pending refunds reserve available entitlement.
- Approval does not represent actual disbursement.
- Administrator authorizes the refund.
- Treasurer records actual disbursement.
- Completed refunds require processing details.
- Completed refunds reduce effective settlement once.
- Prevent duplicate refunds and excess allocation.
- No reversal-based automatic refund.

### 7.11 refund_allocations

Fields:

- id: BIGINT PK AI
- refund_id: BIGINT FK refunds.id
- payment_allocation_id: BIGINT FK payment_allocations.id
- amount: NUMERIC(14,2)
- created_at: TIMESTAMPTZ

Constraints:

- Amount must be positive.
- Unique refund_id and payment_allocation_id.
- Allocation must belong to the refunded payment.
- Sum of allocations equals refund amount.
- Reserved and completed allocations cannot exceed
  available refundable entitlement.
- Only completed refunds affect actual settlement.

## 8. Member 4 - Caina

### 8.1 remittances

Fields:

- id: BIGINT PK AI
- number: VARCHAR(40) UQ
- collector_id: BIGINT FK users.id
- collection_date: DATE
- expected_cash: NUMERIC(14,2) DEF 0
- declared_cash: NUMERIC(14,2) DEF 0
- verified_cash: NUMERIC(14,2) NULL
- expected_ewallet: NUMERIC(14,2) DEF 0
- declared_ewallet: NUMERIC(14,2) DEF 0
- verified_ewallet: NUMERIC(14,2) NULL
- expected_bank_transfer: NUMERIC(14,2) DEF 0
- declared_bank_transfer: NUMERIC(14,2) DEF 0
- verified_bank_transfer: NUMERIC(14,2) NULL
- verification_details: JSONB NULL
- status: VARCHAR(20) DEF DRAFT
- submitted_by: BIGINT FK users.id NULL
- submitted_at: TIMESTAMPTZ NULL
- verified_by: BIGINT FK users.id NULL
- verified_at: TIMESTAMPTZ NULL
- remarks: TEXT NULL
- original_remittance_id: BIGINT FK remittances.id NULL
- correction_request_id: BIGINT FK correction_requests.id NULL
- voided_by: BIGINT FK users.id NULL
- voided_at: TIMESTAMPTZ NULL
- void_reason: TEXT NULL
- created_at: TIMESTAMPTZ
- updated_at: TIMESTAMPTZ

Statuses:

DRAFT
SUBMITTED
UNDER_REVIEW
DISCREPANCY
RECONCILED
VOIDED

Rules:

- Remittance number format AQ-RMT-YYYYMM-NNNNN.
- Combine daily collection channels in one header.
- All channel amounts must be nonnegative.
- Expected amounts come from included payment records.
- Channel variance equals verified minus expected.
- Totals and variances are derived independently.
- Net zero variance alone is insufficient.
- Noncash verification details include provider,
  reference, amount, verification date and verifier.
- Do not store bank or payment credentials.
- Collector cannot reconcile their own collection.
- Submitted records are protected from direct editing.
- Late and supplementary remittances are supported.
- Follow-up corrections preserve original records.
- Voiding a remittance does not reverse customer payments.

### 8.2 remittance_payments

Fields:

- id: BIGINT PK AI
- remittance_id: BIGINT FK remittances.id
- payment_id: BIGINT FK payments.id
- included_amount: NUMERIC(14,2)
- created_at: TIMESTAMPTZ

Constraints:

- Unique remittance_id and payment_id.
- Included amount must be positive.
- Include each eligible payment once effectively.
- Payment must belong to the responsible collector.
- Prevent concurrent duplicate inclusion.
- Voided remittance associations remain historical.
- Eligible payments from voided remittances may be
  included in a subsequent valid remittance.

### 8.3 reconciliation_discrepancies

Fields:

- id: BIGINT PK AI
- remittance_id: BIGINT FK remittances.id
- type: VARCHAR(40)
- payment_method: VARCHAR(20) NULL
- expected_amount: NUMERIC(14,2) NULL
- actual_amount: NUMERIC(14,2) NULL
- variance: NUMERIC(14,2) NULL
- description: TEXT
- status: VARCHAR(20) DEF OPEN
- identified_by: BIGINT FK users.id
- identified_at: TIMESTAMPTZ
- resolved_by: BIGINT FK users.id NULL
- resolution_notes: TEXT NULL
- resolved_at: TIMESTAMPTZ NULL
- correction_request_id: BIGINT FK correction_requests.id NULL
- created_at: TIMESTAMPTZ
- updated_at: TIMESTAMPTZ

Discrepancy types:

SHORTAGE
OVERAGE
MISSING_REFERENCE
UNVERIFIED_NONCASH
INCORRECT_RECORD
DUPLICATE_RECORD
MISSING_REMITTANCE
OTHER

Statuses:

OPEN
UNDER_REVIEW
RESOLVED

Rules:

- Preserve independent channel discrepancies.
- Record collector explanations in activity logs.
- Record Treasurer review and resolution history.
- Financial corrections require approved requests.
- Discrepancies do not automatically restore customer debt.
- Preserve resolved discrepancy records.

## 9. Laravel Infrastructure Tables

Existing framework-managed tables:

1. migrations
2. password_reset_tokens
3. sessions
4. cache
5. cache_locks
6. jobs
7. job_batches
8. failed_jobs

These are not assigned business CRUD modules.

## 10. Database Integrity Requirements

Use PostgreSQL CHECK constraints for valid status values,
nonnegative measurements, positive financial allocations,
valid role/designation combinations and applicable bounds.

Use unique constraints or partial unique indexes for:

- Employee numbers and email addresses.
- Classification codes and names.
- Connection numbers and meter numbers.
- One current meter per service connection.
- Effective regular readings.
- Tariff version numbers.
- Tariff tier ordering.
- Bill, payment, receipt and remittance numbers.
- Noncash payment references.
- Allocation and junction table combinations.
- One valid receipt per payment.

Rules depending on another table's status or aggregated
amounts require coordinated transactional service logic,
or reviewed PostgreSQL constraints/triggers where appropriate.

Do not attempt cross-table validation using unsupported
PostgreSQL CHECK constraint expressions.

Use transaction-level locking for:

- Tariff activation.
- Meter replacement.
- Ownership transfer.
- Bill coverage validation.
- Payment allocation.
- Correction execution.
- Refund entitlement.
- Remittance inclusion.
- Financial document number generation.
- Last active administrator protection.

## 11. Financial Calculation Contract

Original bill amount = sum of unrounded progressive charges,
rounded half-up to two decimal places.

Adjusted payable = original amount + debits - credits.

Effective settlement = valid payment allocations minus
completed refund allocations.

Reversed payment allocations do not contribute to settlement.

Outstanding balance = max(0, adjusted payable - effective settlement).

Refundable excess = max(0, effective settlement - adjusted payable),
less applicable pending refund reservations.

Pending refunds do not reduce actual settlement.

Overdue = outstanding balance greater than zero and
operational date later than the original due date.

Do not charge additional penalties or minimum fees.

## 12. Required Indexes

Index foreign key columns and commonly filtered fields.

Priority indexes:

- users role, designation and status.
- concessionaires service_connection_id and classification_id.
- concessionaires status and owner names.
- meter_readings meter_number, billing_period and status.
- water_rates classification_id and effective dates.
- bills service_connection_id, ownership_version and billing_period.
- bills issue_status and due_date.
- payments received_at, received_by, method and status.
- payment_allocations bill_id.
- remittances collector_id, collection_date and status.
- reconciliation_discrepancies remittance_id and status.
- activity_logs entity_type, entity_key and created_at.
- correction_requests status and requested_by.

Review indexes against actual PostgreSQL query plans.

## 13. Deletion and Historical Protection

Permanent deletion is restricted to authorized administrators
and eligible unused records.

Issued financial records, completed payments, historical
tariffs, lifecycle records, audit logs and referenced
baseline readings must remain protected.

Disposable draft children may be removed in an authorized
transaction when the parent is eligible for deletion.

No cascading deletion of historical financial records.

No employee self-deletion.

No deletion or deactivation of the last active administrator.

## 14. Implementation Acceptance

Each table owner must provide:

- Laravel migrations.
- Eloquent models and relationships.
- Appropriate casts and enum handling.
- Server-side authorization and validation.
- Meaningful seed records.
- Unit and feature tests.
- PostgreSQL integration tests.
- Reviewed cross-module relationships.

Migration execution order follows
docs/10-migration-coordination.md.

## 15. Verification Status

The existing users table is implemented and verified.

The remaining 28 business tables are planned.

This contract has not yet been converted into executable
migrations or tested as a complete PostgreSQL schema.

Additional implementation conventions must be reviewed
during migration development without silently changing
approved business rules.

The final physical ERD must be generated from the
implemented and verified PostgreSQL database.
