<?php

namespace App\Http\Controllers;

use App\Enums\RemittanceStatus;
use App\Enums\DiscrepancyStatus;
use App\Models\Remittance;
use App\Models\ReconciliationDiscrepancy;
use App\Models\ActivityLog;
use App\Services\Reconciliation\RemittanceService;
use App\Services\Reconciliation\ReconciliationService;
use App\Services\Reconciliation\RemittanceCorrectionService;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ReconciliationController extends Controller
{
    private function authorizeRead(Request $request, ?Remittance $remittance = null): void
    {
        $actor = $request->user();
        abort_unless($actor->isCollector() || $actor->isTreasurer() || $actor->isAdmin(), 403);
        if ($remittance && $actor->isCollector()) {
            abort_unless((int) $remittance->collector_id === (int) $actor->id, 403);
        }
    }

    private function authorizeOwn(Request $request, ?Remittance $remittance = null): void
    {
        $actor = $request->user();
        abort_unless($actor->isCollector() || $actor->isAdmin(), 403);
        if ($remittance) {
            abort_unless((int) $remittance->collector_id === (int) $actor->id, 403);
        }
    }

    private function authorizeReview(Request $request, Remittance $remittance): void
    {
        $actor = $request->user();
        abort_unless(($actor->isTreasurer() || $actor->isAdmin())
            && (int) $actor->id !== (int) $remittance->collector_id
            && (int) $actor->id !== (int) $remittance->submitted_by, 403);
    }

    private function preparationLink(Request $request, array $extra = []): array
    {
        return ['tab' => $request->user()->isAdmin() ? 'override' : 'preparation', ...$extra];
    }

    public function index(Request $request, RemittanceService $service): View
    {
        $this->authorizeRead($request);
        $employee = $request->user();
        $isCollector = $employee->isCollector();
        $isAdmin = $employee->isAdmin();
        $tabs = $isCollector ? ['preparation'=>'Preparation','history'=>'History'] : ['verification'=>'Verification','history'=>'History'];
        if ($isAdmin) {
            $tabs['override'] = 'Own Collection Override';
        }
        $activeTab = $request->query('tab', $isCollector ? 'preparation' : 'verification');
        abort_unless(is_string($activeTab) && in_array($activeTab,['preparation','verification','history','override'],true), 404);
        abort_unless(isset($tabs[$activeTab]), 403);
        $channels = ['cash'=>'Cash','ewallet'=>'E-wallet','bank_transfer'=>'Bank Transfer'];
        $data = compact('employee','tabs','activeTab','isCollector','isAdmin','channels') + ['dataAvailable'=>true];
        if (in_array($activeTab,['preparation','override'],true)) {
            $filters = $request->validate(['collection_date'=>'nullable|date_format:Y-m-d','draft_id'=>'nullable|integer']);
            $draft = isset($filters['draft_id']) ? Remittance::query()->findOrFail($filters['draft_id']) : null;
            if ($draft) {
                $this->authorizeOwn($request,$draft);
                abort_unless($draft->status === RemittanceStatus::DRAFT, 404);
            }
            $date = $draft ? $draft->collection_date->toDateString() : ($filters['collection_date'] ?? now('Asia/Manila')->toDateString());
            $eligible = $service->getEligiblePayments($employee,$date);
            $drafts = Remittance::query()->where('collector_id',$employee->id)->where('status',RemittanceStatus::DRAFT->value)->latest('id')->paginate(15)->withQueryString();
            return view('reconciliation.index',$data + compact('draft','date','eligible','drafts'));
        }
        $filters = $request->validate(['search'=>'nullable|string|max:150','status'=>'nullable|in:DRAFT,SUBMITTED,UNDER_REVIEW,DISCREPANCY,RECONCILED,VOIDED','date'=>'nullable|date_format:Y-m-d']);
        $query = Remittance::query()->with('collector');
        if ($isCollector) {
            $query->where('collector_id',$employee->id);
        }
        if ($activeTab === 'verification') {
            $query->whereIn('status',[RemittanceStatus::SUBMITTED->value,RemittanceStatus::UNDER_REVIEW->value,RemittanceStatus::DISCREPANCY->value]);
        }
        if (!empty($filters['search'])) {
            $query->where('number','like','%'.$filters['search'].'%');
        }
        if (!empty($filters['status'])) {
            $query->where('status',$filters['status']);
        }
        if (!empty($filters['date'])) {
            $query->whereDate('collection_date',$filters['date']);
        }
        $rows = $query->latest('id')->paginate(25)->withQueryString();
        $issues = $activeTab === 'verification'
            ? ReconciliationDiscrepancy::query()->with('remittance')->where('status','<>',DiscrepancyStatus::RESOLVED->value)
                ->whereHas('remittance',fn ($q)=>$q->where('status',RemittanceStatus::DISCREPANCY->value))
                ->latest('id')->paginate(15,['*'],'issues_page')->withQueryString()
            : null;
        return view('reconciliation.index',$data + compact('rows','filters','issues'));
    }

    private function declarations(Request $request): array
    {
        return $request->validate([
            'collection_date'=>'required|date_format:Y-m-d',
            'declared'=>'required|array:declared_cash,declared_ewallet,declared_bank_transfer',
            'declared.declared_cash'=>'required|string|max:15',
            'declared.declared_ewallet'=>'required|string|max:15',
            'declared.declared_bank_transfer'=>'required|string|max:15',
            'remarks'=>'nullable|string|max:5000',
            'override_reason'=>'nullable|string|max:1000',
        ]);
    }

    private function paymentIds(Request $request): array
    {
        $input = $request->validate(['payment_ids'=>'required|array|min:1|max:2000','payment_ids.*'=>'required|integer|min:1|distinct']);
        return array_map('intval',array_values($input['payment_ids']));
    }

    public function saveDraft(Request $request, RemittanceService $service): RedirectResponse
    {
        $this->authorizeOwn($request);
        $input = $this->declarations($request);
        $draft = $service->createDraft($request->user(),$input['collection_date'],$input['declared'],$input['remarks'] ?? null,$input['override_reason'] ?? null,$request->ip());
        return redirect()->route('remittances.index',$this->preparationLink($request,['draft_id'=>$draft->id]))->with('success','Remittance draft saved.');
    }

    public function updateDraft(Request $request, Remittance $remittance, RemittanceService $service): RedirectResponse
    {
        $this->authorizeOwn($request,$remittance);
        $input = $this->declarations($request);
        $service->updateDraft($request->user(),$remittance->id,$input['collection_date'],$input['declared'],$input['remarks'] ?? null,$input['override_reason'] ?? null,$request->ip());
        return redirect()->route('remittances.index',$this->preparationLink($request,['draft_id'=>$remittance->id]))->with('success','Remittance draft updated.');
    }

    public function deleteDraft(Request $request, Remittance $remittance, RemittanceService $service): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(),403);
        $reason = $request->validate(['reason'=>'required|string|min:5|max:1000'])['reason'];
        $service->deleteDraft($request->user(),$remittance->id,$reason,$request->ip());
        return redirect()->route('remittances.index',['tab'=>'history'])->with('success','Unused draft deleted.');
    }

    public function preview(Request $request, RemittanceService $service): View
    {
        $this->authorizeOwn($request);
        $ids = $this->paymentIds($request);
        $input = $this->declarations($request);
        $draftId = $request->validate(['draft_id'=>'nullable|integer'])['draft_id'] ?? null;
        if ($draftId) {
            $draft = Remittance::query()->findOrFail($draftId);
            $this->authorizeOwn($request,$draft);
            $plan = $service->previewDraft($request->user(),$draft->id,$ids,$input['override_reason'] ?? null);
        } else {
            $plan = $service->preview($request->user(),$input['collection_date'],$ids,$input['declared'],$input['remarks'] ?? null,$input['override_reason'] ?? null);
        }
        return view('reconciliation.confirm',compact('plan','draftId','ids'));
    }

    public function submit(Request $request, RemittanceService $service): RedirectResponse
    {
        $this->authorizeOwn($request);
        $input = $this->declarations($request);
        $ids = $this->paymentIds($request);
        $fingerprint = $request->validate(['fingerprint'=>'required|string|size:64'])['fingerprint'];
        $draftId = $request->validate(['draft_id'=>'nullable|integer'])['draft_id'] ?? null;
        try {
            if ($draftId) {
                $draft = Remittance::query()->findOrFail($draftId);
                $this->authorizeOwn($request,$draft);
                $row = $service->submitDraft($request->user(),$draft->id,$ids,$fingerprint,$input['override_reason'] ?? null,$request->ip());
            } else {
                $row = $service->submit($request->user(),$input['collection_date'],$ids,$input['declared'],$fingerprint,$input['remarks'] ?? null,$input['override_reason'] ?? null,$request->ip());
            }
        } catch (ValidationException $exception) {
            return redirect()->route('remittances.index',$this->preparationLink($request,['collection_date'=>$input['collection_date'],'draft_id'=>$draftId]))
                ->withErrors($exception->errors())->withInput($input);
        }
        return redirect()->route('remittances.show',$row)->with('success','Remittance submitted for independent review.');
    }

    public function show(Request $request, Remittance $remittance): View
    {
        $this->authorizeRead($request,$remittance);
        $remittance->load(['collector','verifier','paymentLinks.payment','discrepancies']);
        $actor = $request->user();
        $own = (int) $actor->id === (int) $remittance->collector_id;
        $canReview = ($actor->isAdmin() || $actor->isTreasurer()) && !$own && (int) $actor->id !== (int) $remittance->submitted_by;
        $history = ActivityLog::query()->where('entity_type','reconciliation_discrepancies')
            ->whereIn('entity_key',$remittance->discrepancies->pluck('id')->map(fn ($id)=>(string)$id))
            ->whereIn('action',['DISCREPANCY_EXPLAINED','DISCREPANCY_REVIEWED','DISCREPANCY_RESOLVED'])
            ->oldest('id')->get()->groupBy('entity_key');
        return view('reconciliation.show',compact('remittance','own','canReview','history','actor'));
    }

    public function begin(Request $request, Remittance $remittance, ReconciliationService $service): RedirectResponse
    {
        $this->authorizeReview($request,$remittance);
        $input = $request->validate(['override_reason'=>'nullable|string|max:1000']);
        $service->beginReview($request->user(),$remittance->id,$input['override_reason'] ?? null,$request->ip());
        return back()->with('success','Independent review started.');
    }

    public function verify(Request $request, Remittance $remittance, ReconciliationService $service): RedirectResponse
    {
        $this->authorizeReview($request,$remittance);
        $input = $request->validate([
            'cash_count'=>'required|string|max:15','override_reason'=>'nullable|string|max:1000',
            'evidence'=>'nullable|array:ewallet,bank_transfer',
            'evidence.*'=>'array|max:2000','evidence.*.*'=>'array:provider,reference,amount,verification_date,source',
            'evidence.*.*.provider'=>'nullable|string|max:100','evidence.*.*.reference'=>'nullable|string|max:150',
            'evidence.*.*.amount'=>'nullable|string|max:15','evidence.*.*.verification_date'=>'nullable|date_format:Y-m-d','evidence.*.*.source'=>'nullable|in:PROVIDER_LEDGER,BANK_STATEMENT',
        ]);
        $evidence = [];
        foreach (['ewallet','bank_transfer'] as $channel) {
            $evidence[$channel] = [];
            foreach ($input['evidence'][$channel] ?? [] as $entry) {
                if (count(array_filter($entry,fn ($value)=>$value !== null && $value !== '')) === 0) {
                    continue;
                }
                $evidence[$channel][] = $entry;
            }
        }
        $service->verify($request->user(),$remittance->id,$input['cash_count'],$evidence,$input['override_reason'] ?? null,$request->ip());
        return back()->with('success','Verification recorded.');
    }

    public function discrepancy(Request $request, ReconciliationDiscrepancy $discrepancy, ReconciliationService $service): RedirectResponse
    {
        $row = $discrepancy->remittance;
        $action = $request->validate(['action'=>'required|in:explain,review,resolve'])['action'];
        if ($action === 'explain') {
            $this->authorizeOwn($request,$row);
        } else {
            $this->authorizeReview($request,$row);
        }
        $input = $request->validate(['notes'=>'required|string|min:5|max:1000','evidence_reference'=>'required_if:action,resolve|nullable|string|min:5|max:1000','correction_id'=>'nullable|integer|exists:correction_requests,id','override_reason'=>'nullable|string|max:1000']);
        $actor = $request->user();
        match ($action) {
            'explain' => $service->explain($actor,$discrepancy->id,$input['notes'],$request->ip()),
            'review' => $service->reviewDiscrepancy($actor,$discrepancy->id,$input['notes'],$input['override_reason'] ?? null,$request->ip()),
            'resolve' => $service->resolve($actor,$discrepancy->id,$input['notes'],$input['evidence_reference'],isset($input['correction_id']) ? (int) $input['correction_id'] : null,$input['override_reason'] ?? null,$request->ip()),
        };
        return back()->with('success','Discrepancy workflow updated.');
    }

    public function requestVoid(Request $request, Remittance $remittance, RemittanceCorrectionService $service): RedirectResponse
    {
        $this->authorizeRead($request,$remittance);
        abort_unless($request->user()->isCollector() || $request->user()->isTreasurer(),403);
        $reason = $request->validate(['reason'=>'required|string|min:5|max:1000'])['reason'];
        $service->requestVoid($request->user(),$remittance->id,$reason,$request->ip());
        return back()->with('success','Void request submitted for independent approval.');
    }
}
