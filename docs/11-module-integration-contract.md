# AQUORA Module Integration Contract

Document ID: AQUORA-MIC-011
Version: 1.1

## 1. Purpose

This document establishes shared implementation conventions
for all five AQUORA developers.

All modules must follow the approved business rules,
role permissions, physical database contract and
migration coordination document.

## 2. Shared Application Architecture

app/
    Enums/
    Http/
        Controllers/
        Middleware/
        Requests/
    Models/
    Policies/
    Services/

database/
    migrations/
    factories/
    seeders/

resources/
    views/
        components/
        layouts/
    css/
    js/

routes/
    web.php
    auth.php

tests/
    Feature/
    Unit/

Use Laravel MVC and Eloquent ORM.

Controllers coordinate requests and responses.
Form Requests handle input validation.
Policies and middleware enforce authorization.
Services handle reusable business logic.
Models define relationships and database casts.
Blade views handle presentation.

Do not place authoritative financial calculations
inside Blade templates or JavaScript.

## 3. Shared Authentication

The following middleware aliases are already implemented:

- auth
- account.active
- password.changed
- role
- designation

All operational module routes must require:

auth
account.active
password.changed

Use role:ADMIN for administrator-only operations.

Use designation:COLLECTOR for collector-only operations.
Use designation:TREASURER for treasurer-only operations.
Use designation:METER_READER for reader-only operations.

Designation middleware does not automatically permit
administrator access.

For operations shared by administrators and specific
staff designations, implement an appropriate policy
or reviewed authorization rule.

Never rely solely on hidden navigation links.

## 4. Member 1 - Balbada

Implemented models:

- User
- ActivityLog
- CorrectionRequest
- SystemSetting

Implemented controllers:

- DashboardController
- EmployeeController
- ProfileController
- ActivityLogController
- CorrectionRequestController
- StaffCorrectionController
- SystemSettingController

Route name prefixes:

- dashboard
- users
- profile
- activity-logs
- correction-requests
- staff-corrections
- system-settings

Implemented services:

- EmployeeManagementService
- AuditService
- CorrectionService
- SystemSettingService

Responsibilities:

- Employee account management and validated directory sorting.
- Role and designation enforcement.
- Last active administrator protection.
- Administrative account creation and password recovery.
- Audited administrator-authorized employee updates.
- Staff profile correction submission and tracking.
- Correction approval, rejection and employee correction execution.
- Shared activity logging and read-only audit viewing.
- Shared system settings and payment allowance management.
- Shared responsive interface maintenance.
- Role-specific dashboard foundation.
- Final cross-module dashboard and navigation integration.

Shared service operations:

- AuditService::record
- CorrectionService::submit
- CorrectionService::approve
- CorrectionService::reject
- CorrectionService::execute
- SystemSettingService::get
- SystemSettingService::paymentAllowanceDays
- SystemSettingService::abnormalConsumptionMultiplier
- SystemSettingService::abnormalConsumptionPeriods

Audit records must exclude passwords, tokens, session payloads and private financial credentials. Do not include secrets in descriptions or reasons. Record audit events within the same database transaction as the associated business operation where applicable.

CorrectionService currently executes supported employee profile corrections. Execution involving records owned by other modules requires coordinated implementation with their respective owners.

SystemSettingService provides the payment allowance and abnormal consumption configuration needed by dependent modules. Existing issued bills retain their original due dates.

See 13-member1-independent-implementation.md for current service conventions and independent verification evidence.

## 5. Member 2 - Calderon

Models:

- ServiceConnection
- Concessionaire
- MeterReading
- MeterReplacement
- OwnershipHistory
- ConnectionStatusHistory
- MeterIssue

Controllers:

- ConcessionaireController
- MeterReadingController
- MeterReplacementController
- OwnershipHistoryController
- ConnectionStatusController
- MeterIssueController

Route name prefixes:

- concessionaires
- meter-readings
- meter-replacements
- ownership-histories
- connection-status
- meter-issues

Proposed services:

- ConcessionaireService
- MeterReadingService
- MeterLifecycleService
- ConsumptionService

Shared service operations:

ConsumptionService::calculate
MeterReadingService::getBillableReadings
MeterLifecycleService::replaceMeter
MeterLifecycleService::transferOwnership

Concessionaire model configuration:

- Primary key: meter_number.
- Incrementing: false.
- Key type: string.

Preserve leading zeros in meter numbers.

Dependencies:

- User.
- ConcessionaireClassification.
- Applicable billing and outstanding balance services
  for lifecycle operations requiring debt verification.

Outputs required by Umayam:

- Stable service connection identity.
- Meter number.
- Ownership version.
- Valid billable readings.
- Actual consumption.
- Applicable coverage intervals.
- Classification reference.
- Owner and address information.

Do not independently calculate financial water charges.

## 6. Member 5 - Calabroso

Models:

- ConcessionaireClassification
- ClassificationHistory
- WaterRate
- WaterRateTier

Controllers:

- ConcessionaireClassificationController
- ClassificationHistoryController
- WaterRateController

Route name prefixes:

- classifications
- classification-histories
- water-rates

Proposed services:

- ClassificationService
- TariffResolverService
- TariffCalculatorService

Shared service operations:

ClassificationService::resolveForPeriod
TariffResolverService::resolve
TariffCalculatorService::calculate

Tariff resolver inputs:

- Classification identifier.
- Applicable billing period.

Tariff resolver output:

- Applicable tariff identifier.
- Tariff version.
- Effective period.
- Ordered tariff tiers.

Tariff calculator inputs:

- Consumption as a decimal string.
- Ordered applicable tariff tiers.
- Number of eligible billing periods, default 1.
- Previously consumed tier quantity, default zero,
  when continuous ownership-segment billing applies.

Tariff calculator output:

- Consumption.
- Per-tier quantities.
- Per-tier rates.
- Per-tier unrounded charges.
- Total unrounded charge.
- Rounding adjustment.
- Final amount.

Use exact decimal arithmetic.

The calculator must not create bills or payments.

Missing applicable tariffs must block billing.

Classification history depends on Calderon's
concessionaires table.

## 7. Member 3 - Umayam

Models:

- Bill
- BillRateDetail
- BillMeterReading
- BillPeriod
- Payment
- PaymentAllocation
- Receipt
- BillingAdjustment
- PaymentReversal
- Refund
- RefundAllocation

Controllers:

- BillController
- PaymentController
- ReceiptController
- BillingAdjustmentController
- PaymentReversalController
- RefundController

Route name prefixes:

- bills
- payments
- receipts
- billing-adjustments
- payment-reversals
- refunds

Proposed services:

- BillingService
- BillBalanceService
- PaymentService
- ReceiptService
- BillingAdjustmentService
- PaymentReversalService
- RefundService

Shared service operations:

BillingService::preview
BillingService::generate
BillBalanceService::calculate
BillBalanceService::getOutstandingBills
PaymentService::record
ReceiptService::issue
PaymentReversalService::reverse
RefundService::calculateEntitlement

Dependencies:

- Employee identity and authorization.
- Meter and connection information.
- Eligible meter readings.
- Classification history.
- Applicable tariff resolver.
- Progressive tariff calculator.
- Correction request authorization.
- System settings.
- Shared audit service.

Balance service output:

- Original bill amount.
- Total debit adjustments.
- Total credit adjustments.
- Adjusted payable amount.
- Effective payment settlement.
- Outstanding balance.
- Refundable excess.
- Settlement status.
- Overdue indicator.

All authoritative monetary values use decimal strings.

The balance service is the shared source of truth for
outstanding balances and effective settlement.

Caina and Balbada must not implement conflicting
independent balance formulas.

Payment recording must atomically create:

- Payment record.
- Payment allocations.
- Receipt.
- Required audit record.

Lock affected financial records during allocation.

## 8. Member 4 - Caina

Models:

- Remittance
- RemittancePayment
- ReconciliationDiscrepancy

Controllers:

- RemittanceController
- ReconciliationController
- ReconciliationDiscrepancyController
- ReportController

Route name prefixes:

- remittances
- reconciliation
- reconciliation-discrepancies
- reports

Proposed services:

- RemittanceService
- ReconciliationService
- ReportService

Shared service operations:

RemittanceService::getEligiblePayments
RemittanceService::submit
ReconciliationService::verify
ReportService::getFinancialSummary
ReportService::getCollectionSummary
ReportService::getOutstandingSummary

Dependencies:

- Employee identity and designation.
- Payment records and payment allocations.
- Bill balance service.
- Refund and reversal records.
- Concessionaire and classification information.
- Shared audit and correction services.

Report outputs must distinguish:

- Original billed amount.
- Debit adjustments.
- Credit adjustments.
- Net billed amount.
- Gross valid collections.
- Completed refunds.
- Net collections.
- Outstanding balances.
- Reconciled collections.
- Pending reconciliation.
- Refundable excess.

Report filters must use consistent date definitions.

Collector reports are restricted to authorized
individual collection records.

Treasurer cannot reconcile their own collections.

Print views must include all filtered results,
not only the current pagination page.

## 9. Shared Route Conventions

Use named routes.

Standard resource action names:

- index
- create
- store
- show
- edit
- update
- destroy

Use resource routes only for operations that are
actually permitted by the business rules.

Do not expose unrestricted update or destroy actions
for finalized financial and historical records.

Use explicit workflow actions for:

- submit
- approve
- reject
- issue
- cancel
- reverse
- reconcile
- resolve
- print

GET requests must not perform state changes.

Use POST or PATCH for authorized workflow transitions.

Use DELETE only for eligible permanent deletion.

All state-changing web forms require CSRF protection.

The leader coordinates shared route registration
to prevent duplicate route names and paths.

## 10. Shared Blade Layout

Use the existing authenticated application layout:

<x-app-layout>

    Page content

</x-app-layout>

Existing reusable Blade components:

- x-page-heading
- x-card
- x-status-badge
- x-flash-message
- x-empty-state
- x-stat-card
- x-input-label
- x-text-input
- x-input-error
- x-primary-button
- x-secondary-button
- x-danger-button
- x-compact-filters
- x-record-cards
- x-modal

The application layout renders one shared flash-message component. Keep field-specific validation errors beside their corresponding controls.

Use compact-filters with the approved responsive filter layout classes. Reuse record-cards for responsive tables with appropriate field labels and accessible record actions.

Shared CSS classes:

- aq-card
- aq-page-title
- aq-page-description
- aq-section-title
- aq-label
- aq-input
- aq-button-primary
- aq-button-secondary
- aq-button-danger
- aq-table-wrapper
- aq-table
- aq-badge

Do not replace the shared application layout.

Coordinate sidebar changes with Balbada.

Existing sidebar route names include:

dashboard
concessionaires.index
meter-readings.index
classifications.index
water-rates.index
bills.index
payments.index
remittances.index
reports.index
correction-requests.index
users.index
activity-logs.index
profile.edit

Preserve these names for navigation integration.

## 11. Shared Visual Standards

Primary font: Inter.

Brand colors:

Dark teal: #134E4A
Primary teal: #0D9488
Accent teal: #14B8A6
Light teal: #F0FDFA

Use consistent:

- Page headings.
- Cards and spacing.
- Form labels.
- Validation feedback.
- Status badges.
- Search and filter controls.
- Table pagination.
- Empty states.
- Confirmation dialogs.
- Responsive behavior.

Use Alpine.js for lightweight interactions.

Use Chart.js for data visualization.

Use existing locally installed dependencies.

Do not install additional frontend frameworks
without coordination.

## 12. Shared Validation and Security

Every module must enforce:

- Authentication.
- Active account status.
- Mandatory password change completion.
- Role and designation permissions.
- Record-level authorization.
- Input validation.
- Business rule validation.
- Database integrity.
- Safe error handling.
- Relevant audit records.

Use Form Requests for complex input validation.

Never trust client-calculated financial amounts.

Do not expose raw database exceptions to users.

Use escaped Blade output for user-supplied values.

Use explicit mass assignment protection.

Do not use raw SQL for routine CRUD operations.

PostgreSQL-specific migration constraints must
be reviewed separately.

## 13. Transaction and Locking Conventions

Use database transactions for dependent writes.

Acquire shared locks in a consistent order.

For connection-related financial operations:

1. Lock the service connection.
2. Lock relevant bills in ascending identifier order.
3. Lock relevant payments and allocations.
4. Lock related refund or correction records.
5. Validate the current business state.
6. Execute changes.
7. Record the audit event.
8. Commit the transaction.

Services must not assume that previously loaded
balances remain valid after concurrent operations.

Coordinate exceptions to the lock order before
implementation.

Do not perform irreversible external actions inside
a transaction that may be retried.

## 14. Shared Date and Numeric Conventions

Operational timezone: Asia/Manila.

Laravel application timezone and the PostgreSQL application connection timezone are UTC. Display operational timestamps in Asia/Manila.

Use App\Support\ManilaDay::startUtc and App\Support\ManilaDay::nextStartUtc to construct inclusive lower and exclusive upper timestamp boundaries for Manila calendar dates.

Keep date-only business fields and billing periods as their intended calendar dates.

Billing period: first calendar day of the month.

Water measurements: three decimal places.
Water rates: four decimal places.
Intermediate charges: seven decimal places.
Financial amounts: two decimal places.

Use exact decimal arithmetic for financial services.

Use formatted currency only for presentation.

Do not store currency symbols in numeric fields.

## 15. Integration Testing Requirements

Each member must verify:

- Authorized operations.
- Unauthorized direct requests.
- Invalid input.
- Duplicate prevention.
- Database relationships.
- Successful workflow transitions.
- Failed workflow transitions.
- Historical record protection.
- Search and pagination where applicable.
- Responsive interface behavior.
- Meaningful demonstration data.

Cross-module acceptance flow:

1. Administrator creates employee accounts.
2. Administrator configures classifications and tariffs.
3. Administrator registers a concessionaire.
4. Meter Reader submits an actual reading.
5. Treasurer generates a bill.
6. Collector records a partial payment.
7. Collector records the remaining payment.
8. System produces printable receipts.
9. Collector submits daily remittance.
10. Treasurer independently verifies remittance.
11. Treasurer generates financial reports.
12. Administrator reviews audit records.
13. Dashboards reflect actual operational data.

All financial and reporting results must agree.

## 16. Implementation Ownership

Each member owns their assigned migrations, models,
controllers, services, views, seeders and tests.

The leader owns shared authentication, authorization,
layout, master seeder, README and final integration.

Shared files require coordination before modification.

No member should duplicate another member's
authoritative business calculation service.

## 17. Contract Status

The existing authentication, middleware, shared layout,
Blade components and dashboard foundation are implemented.

The Member 1 models, controllers and services listed in Section 4 have been implemented for their independent scope.

Other module interfaces retain their documented contracts and must be compared with the responsible members' implementations during repository inspection.

Exact parameter types, return values, authorization requirements and exception behavior must be coordinated before dependent integrations are finalized.

Independent implementation and verification do not establish complete cross-module acceptance.

No approved business rule may be silently changed.
