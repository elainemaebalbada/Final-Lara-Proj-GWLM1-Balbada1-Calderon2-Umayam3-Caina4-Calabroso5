<div class="aq-operational-table-wrap min-w-0 overflow-x-auto">
    <table class="aq-table aq-operational-table w-full"
    @unless($printMode)
        style="table-layout: fixed; min-width: 1050px;"
    @endunless
>
    @unless($printMode)
        <colgroup>
            <col style="width: 14%">
            <col style="width: 16%">
            <col style="width: 12%">
            <col style="width: 15%">
            <col style="width: 16%">
            <col style="width: 13%">
            <col style="width: 14%">
        </colgroup>
    @endunless
        <thead>
            <tr>
                <th scope="col">Date &amp; Time (Manila)</th>
                <th scope="col">Employee</th>
                <th scope="col">Role</th>
                <th scope="col">Designation</th>
                <th scope="col">Action</th>
                <th scope="col">Module</th>
                <th scope="col">Record Reference</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($auditViewRows as $activity)
                <tr>
                    <td>
                        <span class="block whitespace-nowrap">{{ $activity['date'] }}</span>
                        <span class="block whitespace-nowrap text-[11px] text-slate-500">{{ $activity['time'] }}</span>
                    </td>
                    <td>
                        <span class="block font-medium text-slate-900">{{ $activity['employee'] }}</span>
                        @if ($activity['employee_number'])
                            <span class="block text-[11px] text-slate-500">{{ $activity['employee_number'] }}</span>
                        @endif
                    </td>
                    <td>
                        @if ($printMode)
                            {{ match ($activity['role']) { 'ADMIN'=>'Administrator', 'STAFF'=>'Staff', default=>'Unassigned' } }}
                        @else
                            <x-role-badge :role="$activity['role']" />
                        @endif
                    </td>
                    <td>{{ $activity['designation'] }}</td>
                    <td>
                        @if ($printMode)
                            {{ $activity['action'] }}
                        @else
                            <span @class(['aq-badge max-w-full break-words text-[11px]', $activity['action_color']])>{{ $activity['action'] }}</span>
                        @endif
                    </td>
                    <td>{{ $activity['module'] }}</td>
                    <td>
                        <span class="block">{{ $activity['reference'] }}</span>
                        @unless ($printMode)
                            <a class="mt-0.5 inline-block text-[11px] font-medium text-aquora-800 hover:underline" href="{{ route('activity-logs.show', $activity['id']) }}">View activity</a>
                        @endunless
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="!text-center py-6 text-slate-500">No records match your filters.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
