<x-app-layout>
    <div class="aq-profile">

        <x-page-heading
            title="Employee Profile"
            description="Manage your personal information and account security."
        />

        <section class="aq-profile-banner">

            <div class="aq-profile-decoration" aria-hidden="true"></div>
            <div class="aq-profile-decoration-small" aria-hidden="true"></div>

            <div class="relative z-10 flex flex-wrap items-center gap-5">

                <div class="aq-profile-avatar">
                    {{ strtoupper(mb_substr($user->first_name, 0, 1).mb_substr($user->last_name, 0, 1)) }}
                </div>

                <div class="min-w-0 flex-1">

                    <p class="text-xs font-semibold uppercase tracking-widest text-aquora-200">
                        Employee Workspace
                    </p>

                    <h2 class="mt-1 break-words text-2xl font-bold text-white">
                        {{ $user->full_name }}
                    </h2>

                    <p class="mt-1 text-sm text-aquora-100">
                        {{ $user->role_label }}
                        &middot;
                        {{ $user->employee_number }}
                    </p>

                    <div class="mt-3 inline-flex items-center gap-2 rounded-full bg-white/10 px-3 py-1 text-xs font-medium text-aquora-100">
                        <span class="h-2 w-2 rounded-full bg-emerald-300"></span>
                        {{ $user->status->label() }} Account
                    </div>

                </div>

                <svg class="hidden h-12 w-12 text-aquora-200 opacity-60 sm:block"
                     xmlns="http://www.w3.org/2000/svg"
                     viewBox="0 0 24 24"
                     fill="none"
                     stroke="currentColor"
                     stroke-width="1.4"
                     stroke-linecap="round"
                     stroke-linejoin="round"
                     aria-hidden="true">
                    <path d="M12 22s8-4 8-11V5l-8-3-8 3v6c0 7 8 11 8 11"/>
                    <path d="m9 12 2 2 4-4"/>
                </svg>

            </div>

        </section>

        <div class="aq-profile-grid">

            @include('profile.partials.update-profile-information-form')

            @include('profile.partials.update-password-form')

        </div>

    </div>
</x-app-layout>
