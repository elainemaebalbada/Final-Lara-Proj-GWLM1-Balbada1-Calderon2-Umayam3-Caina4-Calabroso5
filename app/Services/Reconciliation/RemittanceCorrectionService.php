<?php

namespace App\Services\Reconciliation;

use App\Enums\CorrectionStatus;
use App\Enums\RemittanceStatus;
use App\Models\CorrectionRequest;
use App\Models\Remittance;
use App\Models\User;
use App\Services\AuditService;
use App\Services\Billing\FinancialWorkflowSupport;
use App\Services\CorrectionService;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

final class RemittanceCorrectionService
{
    public const VOID = 'REMITTANCE_VOID';

    public function __construct(
        private readonly FinancialWorkflowSupport $guard,
        private readonly ReconciliationService $reconciliation,
        private readonly AuditService $audit,
    ) {}

    public static function supports(CorrectionRequest $request): bool
    {
        return $request->entity_type === 'remittances' && $request->correction_type === self::VOID;
    }

    public function requestVoid(User $actor, int $remittanceId, string $reason, ?string $ipAddress = null): CorrectionRequest
    {
        return DB::transaction(function () use ($actor, $remittanceId, $reason, $ipAddress) {
            $actor = $this->guard->actor($actor, 'collector', 'treasurer');
            $row = $this->reconciliation->lockRemittance($remittanceId);
            if ($actor->isCollector() && (int) $row->collector_id !== (int) $actor->id) {
                throw new AuthorizationException('Collectors can request a correction only for their own remittances.');
            }
            $original = $this->snapshot($row);
            if (CorrectionRequest::query()->where('entity_type', 'remittances')->where('entity_key', (string) $row->id)
                ->where('correction_type', self::VOID)
                ->whereIn('status', [CorrectionStatus::PENDING->value, CorrectionStatus::APPROVED->value])
                ->get()->contains(fn (CorrectionRequest $request) => ($request->original_values['revision'] ?? null) === $original['revision'])) {
                $this->guard->reject('correction', 'An unresolved void request already targets this remittance.');
            }

            return app(CorrectionService::class)->submit($actor, 'remittances', (string) $row->id, self::VOID,
                $this->guard->reason($reason), ['void' => true], $original, $ipAddress);
        }, 3);
    }

    public function execute(User $actor, int $requestId, ?string $ipAddress = null): CorrectionRequest
    {
        return DB::transaction(function () use ($actor, $requestId, $ipAddress) {
            $actor = $this->guard->actor($actor, 'admin');
            $candidate = CorrectionRequest::query()->findOrFail($requestId);
            if (! self::supports($candidate) || ! ctype_digit((string) $candidate->entity_key) || (int) $candidate->entity_key < 1) {
                $this->guard->reject('correction', 'Unsupported remittance correction.');
            }
            $row = $this->reconciliation->lockRemittance((int) $candidate->entity_key);
            $request = CorrectionRequest::query()->lockForUpdate()->findOrFail($requestId);
            $time = CarbonImmutable::now('UTC');
            if (! $request->isApproved() || $request->reviewed_by === null || $request->reviewed_at === null
                || $request->reviewed_at->greaterThan($time) || (int) $request->requested_by === (int) $request->reviewed_by
                || (int) $request->requested_by === (int) $actor->id
                || (int) $row->collector_id === (int) $actor->id || (int) $row->collector_id === (int) $request->reviewed_by) {
                $this->guard->reject('status', 'Only independently approved corrections may void a remittance.');
            }
            $requester = $request->requester;
            if ($requester === null || (! $requester->isTreasurer() && (! $requester->isCollector() || (int) $requester->id !== (int) $row->collector_id))) {
                $this->guard->reject('correction', 'The requester must be a treasurer or the responsible collector.');
            }
            $original = $this->snapshot($row);
            $stored = $request->original_values ?? [];
            ksort($stored);
            ksort($original);
            if ($request->requested_changes !== ['void' => true] || $original !== $stored) {
                $this->guard->reject('correction', 'Remittance evidence changed since submission. Submit a new correction request.');
            }
            $reason = $this->guard->reason($request->reason);
            $previous = $row->status->value;
            $row->update(['status' => RemittanceStatus::VOIDED, 'correction_request_id' => $request->id,
                'void_reason' => $reason, 'voided_by' => $actor->id, 'voided_at' => $time]);
            $request->forceFill(['status' => CorrectionStatus::EXECUTED, 'executed_by' => $actor->id, 'executed_at' => $time])->save();
            $this->audit->record($actor, 'REMITTANCE_VOIDED', 'remittances', $row->id,
                'Remittance '.$row->number.' voided; customer payments and submitted evidence retained.',
                ['status' => $previous], ['status' => 'VOIDED', 'correction_request_id' => $request->id], $reason, $ipAddress);
            $this->audit->record($actor, 'CORRECTION_EXECUTED', 'correction_requests', $request->id,
                'Remittance correction '.$request->number.' executed.', ['status' => 'APPROVED'],
                ['status' => 'EXECUTED', 'executed_by' => $actor->id], $reason, $ipAddress);

            return $request->refresh();
        }, 3);
    }

    private function snapshot(Remittance $row): array
    {
        if (! in_array($row->status, [RemittanceStatus::SUBMITTED, RemittanceStatus::UNDER_REVIEW,
            RemittanceStatus::DISCREPANCY, RemittanceStatus::RECONCILED], true)) {
            $this->guard->reject('remittance', 'Only effective submitted remittances may be voided through correction.');
        }
        $links = $row->paymentLinks()->with('payment')->get()->map(fn ($link) => [
            $link->id, $link->payment_id, $link->included_amount, $link->payment->status,
        ])->all();
        $issues = $row->discrepancies()->get()->map(fn ($issue) => [$issue->id, $issue->status->value, $issue->correction_request_id])->all();
        return ['number' => $row->number, 'status' => $row->status->value,
            'revision' => hash('sha256', json_encode([$row->status->value, $row->verified_at?->toISOString(), $links, $issues], JSON_THROW_ON_ERROR))];
    }
}
