<x-app-layout>
    <div class="aq-detail-page space-y-4">
        <x-page-heading
            title="Meter Issue Details"
            description="Review the reported issue and its resolution."
        >
            <x-slot name="actions">
                <x-detail-back :href="route('meter-issues.index')">Back to Issues</x-detail-back>
            </x-slot>
        </x-page-heading>

        @if(session('success'))
            <div class="rounded-lg border border-green-200 bg-green-50 p-3 text-sm text-green-800">
                {{ session('success') }}
            </div>
        @endif

        @if($errors->any())
            <div class="rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800">
                <p class="font-semibold mb-2">Please correct the following:</p>
                <ul class="list-disc pl-5">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <x-card title="Issue Overview">
            <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h3 class="font-semibold text-slate-900">Issue #{{ $issue->id }}</h3>
                    <p class="text-sm text-slate-500">Reported {{ $issue->reported_at?->format('F d, Y') }}</p>
                </div>
                <x-status-badge :status="$issue->status" :label="$issue->status->label()" />
            </div>
            <div class="grid grid-cols-1 gap-x-6 gap-y-3 sm:grid-cols-2">
                <div>
                    <p class="text-sm text-slate-500">Meter Number</p>
                    <p class="mt-1 font-semibold text-slate-900">{{ $issue->meter_number }}</p>
                </div>

                <div>
                    <p class="text-sm text-slate-500">Issue Type</p>
                    <p class="mt-1 font-semibold text-slate-900">{{ ucwords(strtolower(str_replace('_', ' ', $issue->issue_type))) }}</p>
                </div>

                <div>
                    <p class="text-sm text-slate-500">Concessionaire</p>
                    <p class="mt-1 font-semibold text-slate-900">{{ trim(($issue->concessionaire?->first_name ?? '') . ' ' . ($issue->concessionaire?->last_name ?? '')) ?: ($issue->concessionaire?->establishment_name ?? 'Unknown') }}</p>
                </div>

                <div>
                    <p class="text-sm text-slate-500">Service Address</p>
                    <p class="mt-1 font-semibold text-slate-900">{{ $issue->concessionaire?->serviceConnection?->service_address ?? 'Not available' }}</p>
                </div>

                <div>
                    <p class="text-sm text-slate-500">Reported By</p>
                    <p class="mt-1 font-semibold text-slate-900">{{ $issue->reportedBy?->name ?? 'Unknown' }}</p>
                </div>

                <div>
                    <p class="text-sm text-slate-500">Date Created</p>
                    <p class="mt-1 font-semibold text-slate-900">{{ $issue->created_at?->format('F d, Y h:i A') }}</p>
                </div>
            </div>
        </x-card>

        <x-card title="Issue Description">
            <p class="whitespace-pre-line break-words text-slate-700">{{ $issue->description }}</p>
        </x-card>

        @if($issue->resolution)
            <x-card title="Resolution Details">
                <p class="whitespace-pre-line break-words text-slate-700">{{ $issue->resolution }}</p>
            </x-card>
        @endif

        @if($issue->resolved_at)
            <x-card title="Resolution Record">
                <div class="grid grid-cols-1 gap-x-6 gap-y-3 sm:grid-cols-2">
                    <div>
                        <p class="text-sm text-slate-500">Resolved At</p>
                        <p class="mt-1 font-semibold text-slate-900">{{ $issue->resolved_at->format('F d, Y h:i A') }}</p>
                    </div>

                    <div>
                        <p class="text-sm text-slate-500">Resolved By</p>
                        <p class="mt-1 font-semibold text-slate-900">{{ $issue->resolvedBy?->name ?? 'Unknown' }}</p>
                    </div>
                </div>
            </x-card>
        @endif

        {{-- ADMINISTRATOR STATUS MANAGEMENT --}}
        @if(auth()->user()->role === \App\Enums\UserRole::ADMIN)
            @if(! $issue->status->isFinal())
                <x-card title="Manage Issue Status" description="Update the issue status after inspection or resolution.">
                    <form method="POST"
                          action="{{ route('meter-issues.status', $issue) }}"
                          class="space-y-4">

                        @csrf
                        @method('PATCH')

                        <div>
                            <label class="block text-sm font-medium mb-2">
                                New Status
                            </label>

                            <select name="status"
                                    id="issue_status"
                                    required
                                    class="w-full rounded-lg border-gray-300">

                                <option value="">
                                    Select new status
                                </option>

                                @foreach($statuses as $status)
                                    @if($issue->status->canTransitionTo($status))

                                        <option value="{{ $status->value }}"
                                            @selected(old('status') === $status->value)>

                                            {{ $status->label() }}

                                        </option>

                                    @endif
                                @endforeach

                            </select>

                            @error('status')
                                <p class="mt-1 text-sm text-red-600">
                                    {{ $message }}
                                </p>
                            @enderror
                        </div>

                        <div id="resolution_group">
                            <label class="block text-sm font-medium mb-2">
                                Resolution / Reason
                            </label>

                            <textarea name="resolution"
                                      id="resolution"
                                      rows="4"
                                      maxlength="5000"
                                      class="w-full rounded-lg border-gray-300"
                                      placeholder="Enter the inspection findings, resolution details, or cancellation reason.">{{ old('resolution') }}</textarea>

                            @error('resolution')
                                <p class="mt-1 text-sm text-red-600">
                                    {{ $message }}
                                </p>
                            @enderror
                        </div>

                        <div class="flex justify-end">

                            <button type="submit"
                                    class="aq-button-primary aq-detail-action">
                                Update Issue Status
                            </button>

                        </div>

                    </form>
                </x-card>
            @else
                <div class="rounded-lg border border-slate-200 bg-slate-50 p-3">
                    <p class="font-semibold text-slate-800">This issue is finalized.</p>
                    <p class="mt-1 text-sm text-slate-600">Finalized issues cannot be modified through the normal status workflow.</p>
                </div>
            @endif
        @endif
    </div>
</x-app-layout>
