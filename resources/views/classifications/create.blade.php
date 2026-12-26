<x-app-layout>
    <div class="space-y-6">

        <x-page-heading
            title="Add Classification"
            description="Register a new water service classification."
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
            description="Enter the classification code and details."
        >

            <form method="POST"
                  action="{{ route('classifications.store') }}"
                  class="space-y-5">

                @csrf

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
                            value="{{ old('code') }}"
                            maxlength="20"
                            required
                            placeholder="e.g. RES"
                            class="w-full rounded-lg border-slate-300 text-sm uppercase focus:border-aquora-600 focus:ring-aquora-600"
                        >

                        <p class="mt-1 text-xs text-slate-500">
                            Use a unique code of up to 20 characters.
                        </p>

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
                            value="{{ old('name') }}"
                            maxlength="100"
                            required
                            placeholder="e.g. Residential"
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
                        placeholder="Provide a short description of this classification..."
                        class="w-full rounded-lg border-slate-300 text-sm focus:border-aquora-600 focus:ring-aquora-600"
                    >{{ old('description') }}</textarea>

                    @error('description')
                        <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                <div class="rounded-lg border border-blue-100 bg-blue-50 p-4">
                    <p class="text-sm font-medium text-blue-900">
                        Default status: Active
                    </p>

                    <p class="mt-1 text-xs text-blue-700">
                        Newly created classifications are automatically
                        activated and can receive new assignments.
                    </p>
                </div>

                <div class="flex flex-col-reverse justify-end gap-3 border-t border-slate-100 pt-5 sm:flex-row">

                    <a href="{{ route('classifications.index') }}"
                       class="aq-button-secondary text-center">
                        Cancel
                    </a>

                    <button type="submit"
                            class="aq-button-primary">
                        Save Classification
                    </button>

                </div>

            </form>

        </x-card>

    </div>
</x-app-layout>
