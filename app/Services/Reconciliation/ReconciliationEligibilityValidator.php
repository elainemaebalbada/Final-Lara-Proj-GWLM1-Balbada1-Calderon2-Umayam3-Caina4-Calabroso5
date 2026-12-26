<?php

declare(strict_types=1);

namespace App\Services\Reconciliation;

use DomainException;

final class ReconciliationEligibilityValidator
{
    public function __construct(
        private readonly ChannelVarianceCalculator $calculator = new ChannelVarianceCalculator,
        private readonly SelfReconciliationGuard $guard = new SelfReconciliationGuard,
    ) {}

    /**
     * Standalone preview only. No authorization, proof of receipt or status changes.
     * Details are local fixtures keyed by noncash channel, each containing a list of receipts.
     * Invalid identifiers and malformed channel amounts raise InvalidArgumentException.
     *
     * @return array{ready_for_review: bool, issues: list<string>, variances: array, net_variance: ?string}
     */
    public function assess(int $collectorId, int $reviewerId, array $amounts, array $details = []): array
    {
        $issues = [];

        try {
            $this->guard->assertIndependent($collectorId, $reviewerId);
        } catch (DomainException) {
            $issues[] = 'self_reconciliation';
        }

        $result = $this->calculator->calculate($amounts);

        foreach ($result['variances'] as $channel => $difference) {
            if ($difference === null) {
                $issues[] = $channel.'.pending';

                continue;
            }

            if ($difference !== '0.00') {
                $issues[] = $channel.'.variance';
            }

            if ($channel === 'cash') {
                continue;
            }

            $verified = $amounts['verified_'.$channel];
            $rows = array_key_exists($channel, $details) ? $details[$channel] : [];

            if (! $this->validDetails($rows, $verified)) {
                $issues[] = $channel.'.verification_details';
            }
        }

        return [
            'ready_for_review' => $issues === [],
            'issues' => $issues,
            'variances' => $result['variances'],
            'net_variance' => $result['net_variance'],
        ];
    }

    private function validDetails(mixed $rows, string $verified): bool
    {
        if (! is_array($rows) || ! array_is_list($rows)) {
            return false;
        }

        $sum = '0.00';

        foreach ($rows as $row) {
            if (! is_array($row)) {
                return false;
            }

            foreach (['provider', 'reference', 'amount', 'verification_date'] as $field) {
                if (! is_string($row[$field] ?? null) || trim($row[$field]) === '') {
                    return false;
                }
            }

            if (! is_int($row['verifier_id'] ?? null) || $row['verifier_id'] < 1) {
                return false;
            }

            $date = $row['verification_date'];
            if (! preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/', $date)
                || ! checkdate((int) substr($date, 5, 2), (int) substr($date, 8), (int) substr($date, 0, 4))) {
                return false;
            }

            if (! preg_match('/\A[0-9]{1,12}(?:\.[0-9]{1,2})?\z/', $row['amount'])) {
                return false;
            }

            $sum = bcadd($sum, $row['amount'], 2);
        }

        return bccomp($sum, $verified, 2) === 0;
    }
}
