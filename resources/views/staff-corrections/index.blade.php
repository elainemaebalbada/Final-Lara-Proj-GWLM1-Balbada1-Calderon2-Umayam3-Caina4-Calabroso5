<x-app-layout>
    <div class="space-y-5">
        <x-page-heading title="My Corrections" description="Request a change to your employee profile and track its review." />
        <div class="grid gap-5 lg:grid-cols-3">
            <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                <h2 class="text-sm font-bold text-slate-900">Current profile</h2>
                <dl class="mt-3 divide-y divide-slate-100">
                    @foreach ($fields as $key => $label)
                        <div class="py-2">
                            <dt class="text-xs text-slate-500">{{ $label }}</dt>
                            <dd class="break-words text-sm font-medium text-slate-800">{{ $employee->{$key} ?? 'Not provided' }}</dd>
                        </div>
                    @endforeach
                </dl>
            </section>
            <form method="POST" action="{{ route('staff-corrections.store') }}"
                  class="space-y-4 rounded-xl border border-slate-200 bg-white p-5 shadow-sm lg:col-span-2">
                @csrf
                <h2 class="text-sm font-bold text-slate-900">Request a correction</h2>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="field" class="aq-label mb-2 block">Profile field</label>
                        <select id="field" name="field" required class="aq-input w-full">
                            <option value="">Choose one field</option>
                            @foreach ($fields as $key => $label)
                                <option value="{{ $key }}" @selected(old('field') === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="value" class="aq-label mb-2 block">Requested value</label>
                        <input id="value" name="value" maxlength="100" class="aq-input w-full"
                               value="{{ is_string(old('value')) ? old('value') : '' }}">
                        <p class="mt-1 text-xs text-slate-500">For mobile numbers, use 09171234567 or +639171234567. Leave blank only to remove a middle name or contact number.</p>
                    </div>
                </div>
                <div>
                    <label for="reason" class="aq-label mb-2 block">Reason for correction</label>
                    <textarea id="reason" name="reason" required rows="2" maxlength="2000" class="aq-input w-full">{{ is_string(old('reason')) ? old('reason') : '' }}</textarea>
                </div>
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <p class="text-xs text-slate-600">Your profile changes only after an administrator executes an approved request.</p>
                    <button type="submit" class="aq-button-primary">Submit Request</button>
                </div>
            </form>
        </div>
        <section class="rounded-xl border border-slate-200 bg-white shadow-sm">
            <h2 class="border-b border-slate-100 p-5 text-sm font-bold text-slate-900">My request history</h2>
            <div class="divide-y divide-slate-100">
                @forelse ($requests as $entry)
                    @php
                        $key = strtolower($entry->correction_type);
                    @endphp
                    <article class="space-y-2 break-words p-5 text-sm text-slate-700">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <h3 class="font-semibold">{{ $fields[$key] }} · {{ $entry->number }}</h3>
                            <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold">{{ $entry->status->label() }}</span>
                        </div>
                        <p class="text-xs text-slate-500">{{ $entry->created_at->timezone('Asia/Manila')->format('M j, Y · g:i A') }} Manila time</p>
                        <p>Original: {{ $entry->original_values[$key] ?? 'Not provided' }}</p>
                        <p>Requested: {{ $entry->requested_changes[$key] ?? 'Remove value' }}</p>
                        <p>Reason: {{ $entry->reason }}</p>
                        @if ($entry->review_notes)
                            <p>Review notes: {{ $entry->review_notes }}</p>
                        @endif
                    </article>
                @empty
                    <p class="p-5 text-sm text-slate-500">You have no profile correction requests yet.</p>
                @endforelse
            </div>
            @if ($requests->hasPages())
                <div class="border-t border-slate-100 p-4">{{ $requests->links() }}</div>
            @endif
        </section>
    </div>
</x-app-layout>
