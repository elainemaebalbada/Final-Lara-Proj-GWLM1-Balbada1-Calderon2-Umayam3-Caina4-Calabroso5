
# AQUORA — Member 3 Billing and Payment Service Contract

**Owner:** Member 3 — Umayam
**Scope:** Independent billing, payment, receipt, reversal, and refund foundations.

## 1. Purpose

This document describes the independent billing and payment services prepared by Member 3.

The services currently support validation and calculation using controlled sample data. They do not represent completed integration with the other members' modules.

## 2. Billing Services

### 2.1 BillNumberService

Location: `app/Services/Billing/BillNumberService.php`

Public methods:

- `generate(int $year, int $month, int $sequence): string`
  - Generates a bill number using the supplied sequence.
- `isValid(string $billNumber): bool`
  - Checks the bill number format.
- `validate(string $billNumber): string`
  - Returns the valid bill number or throws `InvalidArgumentException`.

Current format:

`AQ-BIL-YYYYMM-NNNNN`

Note: Persistent sequence allocation and database uniqueness are not implemented.

### 2.2 BillValidationService

Location: `app/Services/Billing/BillValidationService.php`

Public method:

- `validate(array $data): array`
  - Validates bill fields and returns validated data.
  - Invalid input produces a Laravel `ValidationException`.

Database duplicate checks and permitted status transitions remain pending approved persistence rules.

### 2.3 BillBalanceService

Location: `app/Services/Billing/BillBalanceService.php`

Public methods:

- `calculateAdjustedBill(string $originalAmount, string $debitAdjustments, string $creditAdjustments): string`
  - Calculates original amount plus debit adjustments minus credit adjustments.
- `calculateOutstandingBalance(string $adjustedBill, string $effectiveSettlement): string`
  - Calculates outstanding balance.
  - Negative results are capped at zero.

Amounts must be valid non-negative decimal strings.

### 2.4 BillHistoryService

Location: `app/Services/Billing/BillHistoryService.php`

Provides collection-based bill history retrieval with:

- Search by bill number, meter number, and owner name.
- Filters for billing period, bill type, and issue status.
- Whitelisted sorting.
- Pagination.

This currently uses supplied collections and does not retrieve live database records.

## 3. Payment Services

### 3.1 PaymentValidationService

Location: `app/Services/Billing/PaymentValidationService.php`

Public method:

- `validate(array $data): array`
  - Validates payment reference, bill number, amount, payment date, payment method, and status.
  - Returns validated data.
  - Invalid input produces a Laravel `ValidationException`.

### 3.2 PaymentAllocationService

Location: `app/Services/Billing/PaymentAllocationService.php`

Public method:

- `allocate(string $paymentAmount, array $bills): array`

Each bill requires:
- `bill_number`
- `outstanding_balance`

Returns:
- `allocations`
- `unapplied_amount`

Allocation follows the exact order supplied by the caller. No automatic oldest-first priority is assumed.

### 3.3 PartialPaymentService

Location: `app/Services/Billing/PartialPaymentService.php`

Public method:

- `apply(string $billNumber, string $currentOutstandingBalance, string $paymentAmount): array`

Returns:
- `bill_number`
- `previous_balance`
- `payment_amount`
- `applied_amount`
- `remaining_balance`
- `unapplied_amount`
- `is_partially_paid`
- `is_fully_settled`

Calculation only. Does not persist payments or change bill status.

### 3.4 FullSettlementService

Location: `app/Services/Billing/FullSettlementService.php`

Public method:

- `settle(string $billNumber, string $outstandingBalance, string $paymentAmount): array`

Returns:
- `bill_number`
- `previous_balance`
- `payment_amount`
- `settled_amount`
- `remaining_balance`
- `unapplied_amount`
- `is_fully_settled`

Rejects insufficient payments. Excess payment is returned as unapplied.

## 4. Receipt Service

### ReceiptService

Location: `app/Services/Billing/ReceiptService.php`

Public method:

`generate(array $payment, int $year, int $sequence, string $issuedAt, ?int $issuedBy = null): array`

Returns a receipt record containing:
- `receipt_number`
- `payment_reference`
- `bill_number`
- `amount`
- `issued_at`
- `issued_by`

Current receipt number format:

`AQ-REC-YYYY-NNNNNN`

Persistent receipt sequence allocation and database uniqueness remain pending integration.

## 5. Payment Reversal Service

Location: `app/Services/Billing/PaymentReversalService.php`

Public method:

`reverse(array $payment, string $reversalAmount, string $reason, string $reversedAt, ?int $reversedBy = null, string $previouslyReversedAmount = '0.00'): array`

Returns:
- `payment_reference`
- `bill_number`
- `reversal_amount`
- `previously_reversed_amount`
- `total_reversed_amount`
- `remaining_reversible_amount`
- `reason`
- `reversed_at`
- `reversed_by`

Rejects cumulative reversals exceeding the original payment.

The original payment record is not modified or deleted.

## 6. Refund Service

Location: `app/Services/Billing/RefundService.php`

### Create refund

`create(array $payment, string $refundAmount, string $reason, string $refundedAt, ?int $refundedBy = null, string $previouslyRefundedAmount = '0.00'): array`

Prepares a refund record and validates cumulative refund amounts.

### Allocate refund

`allocate(string $refundAmount, array $billAllocations): array`

Each allocation requires:
- `bill_number`
- `paid_amount`

Optional:
- `previously_refunded_amount`

Returns:
- `allocations`
- `unapplied_amount`

Allocation follows the order supplied by the caller. It rejects duplicate bill numbers and refunds exceeding refundable amounts.

## 7. Monetary Handling

Location: `app/Support/DecimalAmount.php`

Uses `Brick\Math\BigDecimal`.

Available methods:
- `of(string|int $amount): BigDecimal`
- `add(string|int $left, string|int $right): string`
- `subtract(string|int $left, string|int $right): string`
- `multiply(string|int $left, string|int $right): string`
- `compare(string|int $left, string|int $right): int`

Floating-point inputs are intentionally not accepted.

## 8. Integration Requirements and Dependencies

The following must be coordinated before production integration:

1. Member 2 must provide the approved meter-reading retrieval and eligibility contract.
2. Member 5 must provide the approved classification, tariff, effective-date, and rate calculation contracts.
3. Member 4 must coordinate payment, remittance, and reconciliation integration.
4. Member 1 must coordinate shared activity logging, correction, and authorization requirements.
5. Database fields, foreign keys, indexes, unique constraints, and migrations must follow the approved shared schema.

Do not assume that provisional standalone fields are final production database fields.

## 9. Important Implementation Boundaries

- Services currently perform validation and/or calculations using supplied data.
- No live billing or payment database persistence is implemented by these standalone services.
- No unapproved billing or payment migrations should be added.
- Original payment and reversal history must be preserved.
- Database transactions must be coordinated during persistence integration.
- Allocation order is supplied by the caller unless an approved business rule specifies otherwise.
- Final statuses and authorization rules must follow approved project requirements.

## 10. Test Verification

Latest reported complete test-suite result:

- 228 tests passed.
- 697 assertions.
- Duration: 11.48 seconds.

Individual service tests cover billing periods, numbering, validation, balances, payment allocation, receipts, partial payments, full settlement, reversals, refunds, and decimal arithmetic.

## 11. Integration Handoff

Member 3's independent service foundations are prepared for review by the relevant members.

Before integration, members should review the public methods, input requirements, returned structures, validation behavior, and outstanding dependencies documented above.

No GitHub merge or push is included in this independent-work phase.
