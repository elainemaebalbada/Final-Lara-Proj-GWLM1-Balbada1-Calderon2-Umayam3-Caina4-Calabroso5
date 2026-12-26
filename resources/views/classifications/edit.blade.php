<x-app-layout>
    <div class="space-y-6">

        <x-page-heading
            title="Edit Classification"
            description="Update the details of an existing water service classification."
        >
            <x-slot name="actions">
                <a href="{{ route('classifications.index') }}"
                   class="aq-button-secondary">
                    Back to Classifications
                </a>
            </x-slot>
        </x-page-heading>

        <x-flash-message />

        <x-card
            title="Classification Information"
            description="Review and update the classification details."
        >

            <form method="POST"
                  action="{{ route('classifications.update', $classification) }}"
                  class="space-y-5">

                @csrf
                @method('PUT')

                <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">

                    <div>
                        <label for="code"
                               class="mb-2 block text-sm font-medium text-slate-700">
                            Classification Code
                            <span class="text-red-500">*</span>
                        </label>

                        <input
                            type="text"
                            id="code"
                            name="code"
                            value="{{ old('code', $classification->code) }}"
                            maxlength="20"
                            required
                            class="w-full rounded-lg border-slate-300 text-sm uppercase focus:border-aquora-600 focus:ring-aquora-600"
                        >

                        @error('code')
                            <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="name"
                               class="mb-2 block text-sm font-medium text-slate-700">
                            Classification Name
                            <span class="text-red-500">*</span>
                        </label>

                        <input
                            type="text"
                            id="name"
                            name="name"
                            value="{{ old('name', $classification->name) }}"
                            maxlength="100"
                            required
                            class="w-full rounded-lg border-slate-300 text-sm focus:border-aquora-600 focus:ring-aquora-600"
                        >

                        @error('name')
                            <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                </div>

                <div>
                    <label for="description"
                           class="mb-2 block text-sm font-medium text-slate-700">
                        Description
                    </label>

                    <textarea
                        id="description"
                        name="description"
                        rows="4"
                        class="w-full rounded-lg border-slate-300 text-sm focus:border-aquora-600 focus:ring-aquora-600"
                    >{{ old('description', $classification->description) }}</textarea>

                    @error('description')
                        <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                <div class="rounded-lg border border-slate-200 bg-slate-50 p-4">
                    <p class="text-sm font-medium text-slate-700">
                        Current Status
                    </p>

                    <div class="mt-2">
                        <x-status-badge
                            :status="$classification->status"
                        />
                    </div>

                    <p class="mt-2 text-xs text-slate-500">
                        Manage activation separately from classification details.
                    </p>
                </div>

                <div class="flex flex-col-reverse justify-end gap-3 border-t border-slate-100 pt-5 sm:flex-row">

                    <a href="{{ route('classifications.index') }}"
                       class="aq-button-secondary text-center">
                        Cancel
                    </a>

                    <button type="submit"
                            class="aq-button-primary">
                        Save Changes
                    </button>

                </div>

            </form>

        </x-card>

    </div>
</x-app-layout>
