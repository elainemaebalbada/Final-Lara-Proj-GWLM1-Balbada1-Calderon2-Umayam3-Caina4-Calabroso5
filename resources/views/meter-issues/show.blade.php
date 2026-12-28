<x-app-layout>
    <x-slot name="header">
        <div class="flex justify-between items-center">

            <h2 class="font-semibold text-xl text-gray-800">
                Meter Issue Details
            </h2>

            <a href="{{ route('meter-issues.index') }}"
               class="px-4 py-2 bg-gray-200 rounded-lg hover:bg-gray-300">
                Back to Issues
            </a>

        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8">

            @if(session('success'))
                <div class="mb-5 p-4 bg-green-100 text-green-800 rounded-lg">
                    {{ session('success') }}
                </div>
            @endif

            @if($errors->any())
                <div class="mb-5 p-4 bg-red-100 text-red-800 rounded-lg">

                    <p class="font-semibold mb-2">
                        Please correct the following:
                    </p>

                    <ul class="list-disc pl-5 text-sm">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>

                </div>
            @endif

            <div class="bg-white shadow-sm rounded-lg p-6 mb-6">

                <div class="flex justify-between items-start mb-6">

                    <div>
                        <h3 class="text-lg font-semibold text-gray-800">
                            Issue #{{ $issue->id }}
                        </h3>

                        <p class="text-sm text-gray-500">
                            Reported {{ $issue->reported_at?->format('F d, Y') }}
                        </p>
                    </div>

                    @php
                        $statusColor = match($issue->status) {
                            \App\Enums\MeterIssueStatus::REPORTED => 'bg-blue-100 text-blue-800',
                            \App\Enums\MeterIssueStatus::UNDER_INSPECTION => 'bg-yellow-100 text-yellow-800',
                            \App\Enums\MeterIssueStatus::RESOLVED => 'bg-green-100 text-green-800',
                            \App\Enums\MeterIssueStatus::CANCELLED => 'bg-gray-100 text-gray-800',
                        };
                    @endphp

                    <span class="px-3 py-1 rounded-full text-sm font-semibold {{ $statusColor }}">
                        {{ $issue->status->label() }}
                    </span>

                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">

                    <div>
                        <p class="text-sm text-gray-500">
                            Meter Number
                        </p>

                        <p class="font-medium text-gray-900">
                            {{ $issue->meter_number }}
                        </p>
                    </div>

                    <div>
                        <p class="text-sm text-gray-500">
                            Issue Type
                        </p>

                        <p class="font-medium text-gray-900">
                            {{ ucwords(strtolower(str_replace('_', ' ', $issue->issue_type))) }}
                        </p>
                    </div>

                    <div>
                        <p class="text-sm text-gray-500">
                            Concessionaire
                        </p>

                        <p class="font-medium text-gray-900">
                            {{ trim(($issue->concessionaire?->first_name ?? '') . ' ' . ($issue->concessionaire?->last_name ?? '')) ?: ($issue->concessionaire?->establishment_name ?? 'Unknown') }}
                        </p>
                    </div>

                    <div>
                        <p class="text-sm text-gray-500">
                            Service Address
                        </p>

                        <p class="font-medium text-gray-900">
                            {{ $issue->concessionaire?->serviceConnection?->service_address ?? 'Not available' }}
                        </p>
                    </div>

                    <div>
                        <p class="text-sm text-gray-500">
                            Reported By
                        </p>

                        <p class="font-medium text-gray-900">
                            {{ $issue->reportedBy?->name ?? 'Unknown' }}
                        </p>
                    </div>

                    <div>
                        <p class="text-sm text-gray-500">
                            Date Created
                        </p>

                        <p class="font-medium text-gray-900">
                            {{ $issue->created_at?->format('F d, Y h:i A') }}
                        </p>
                    </div>

                </div>

                <div class="mt-6 border-t pt-6">

                    <h4 class="font-semibold text-gray-800 mb-2">
                        Issue Description
                    </h4>

                    <p class="text-gray-700 whitespace-pre-line">
                        {{ $issue->description }}
                    </p>

                </div>

                @if($issue->resolution)
                    <div class="mt-6 border-t pt-6">

                        <h4 class="font-semibold text-gray-800 mb-2">
                            Resolution Details
                        </h4>

                        <p class="text-gray-700 whitespace-pre-line">
                            {{ $issue->resolution }}
                        </p>

                    </div>
                @endif

                @if($issue->resolved_at)
                    <div class="mt-6 grid grid-cols-1 md:grid-cols-2 gap-6 border-t pt-6">

                        <div>
                            <p class="text-sm text-gray-500">
                                Resolved At
                            </p>

                            <p class="font-medium text-gray-900">
                                {{ $issue->resolved_at->format('F d, Y h:i A') }}
                            </p>
                        </div>

                        <div>
                            <p class="text-sm text-gray-500">
                                Resolved By
                            </p>

                            <p class="font-medium text-gray-900">
                                {{ $issue->resolvedBy?->name ?? 'Unknown' }}
                            </p>
                        </div>

                    </div>
                @endif

            </div>

            {{-- ADMINISTRATOR STATUS MANAGEMENT --}}

            @if(auth()->user()->role === \App\Enums\UserRole::ADMIN)

                @if(! $issue->status->isFinal())

                    <div class="bg-white shadow-sm rounded-lg p-6">

                        <h3 class="text-lg font-semibold text-gray-800 mb-2">
                            Manage Issue Status
                        </h3>

                        <p class="text-sm text-gray-500 mb-5">
                            Update the issue status after inspection or resolution.
                        </p>

                        <form method="POST"
                              action="{{ route('meter-issues.status', $issue) }}"
                              class="space-y-5">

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
                                        class="px-5 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">
                                    Update Issue Status
                                </button>

                            </div>

                        </form>

                    </div>

                @else

                    <div class="bg-gray-100 rounded-lg p-5">
                        <p class="font-semibold text-gray-800">
                            This issue is finalized.
                        </p>

                        <p class="text-sm text-gray-600 mt-1">
                            Finalized issues cannot be modified through the normal status workflow.
                        </p>
                    </div>

                @endif

            @endif

        </div>
    </div>
</x-app-layout>
