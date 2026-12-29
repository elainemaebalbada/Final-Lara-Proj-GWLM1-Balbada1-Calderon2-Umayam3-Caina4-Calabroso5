<div class="aq-operational-table-wrap overflow-x-auto">
    <table class="aq-table aq-operational-table w-full">
        <thead>
            <tr>
                @foreach ($columns as $label)
                    <th scope="col">
                        @if (str_ends_with($label, ' (m³)'))
                            {{ substr($label, 0, -strlen(' (m³)')) }} (<span class="normal-case">m³</span>)
                        @else
                            {{ $label === "Resolved (Manila)" ? "Resolved" : $label }}
                        @endif
                    </th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                <tr>
                    @foreach ($columns as $key=>$label)
                        @php
                            // Presentation only. The original report and CSV values remain untouched.
                            $value = $row[$key] ?? null;
                            $isStatus = in_array($key, ['status', 'connection_status'], true);
                            $display = $value ?? '—';

                            if ($value !== null && $value !== '') {
                                if ($isStatus || $key === 'designation') {
                                    $display = \Illuminate\Support\Str::headline(strtolower((string) $value));
                                } elseif ($key === 'role') {
                                    $display = strtoupper((string) $value) === 'ADMIN' ? 'Administrator' : \Illuminate\Support\Str::headline(strtolower((string) $value));
                                } elseif ($tab === 'readings' && $key === 'type') {
                                    $display = \App\Enums\ReadingType::tryFrom((string) $value)?->label() ?? \Illuminate\Support\Str::headline(strtolower((string) $value));
                                } elseif ($tab === 'issues' && $key === 'type') {
                                    $display = \Illuminate\Support\Str::headline(strtolower((string) $value));
                                } elseif ($key === 'period') {
                                    $display = \Carbon\CarbonImmutable::parse($value, 'Asia/Manila')->format('F Y');
                                } elseif ($key === 'resolved') {
                                    $display = \Carbon\CarbonImmutable::parse($value, 'Asia/Manila')->format('M d, Y h:i A');
                                } elseif ($key === 'date' && $tab === 'audit') {
                                    $display = \Carbon\CarbonImmutable::parse($value, 'Asia/Manila')->format('M d, Y h:i:s A');
                                } elseif (in_array($key, ['date', 'installation'], true)) {
                                    $display = \Carbon\CarbonImmutable::parse($value, 'Asia/Manila')->format('M d, Y');
                                }
                            }
                        @endphp
                        <td @class(['font-medium text-slate-900'=>in_array($key, ['meter_number', 'connection', 'owner'], true),
                            'tabular-nums'=>in_array($key, ['previous', 'current', 'consumption'], true)])
                            @if ($value !== null) title="{{ $value }}" @endif>
                            @if (!$printMode && $value !== null && $value !== '' && $isStatus)
                                <x-status-badge :status="$value" :label="$display" />
                            @elseif (!$printMode && $value !== null && $value !== '' && $key === 'role')
                                <x-role-badge :role="$value" :label="$display" />
                            @elseif (!$printMode && $value !== null && $value !== '' && $key === 'action')
                                <x-audit-action-badge :action="$value" />
                            @elseif (!$printMode && $key === 'abnormal' && $value === 'Yes')
                                <span class="aq-badge aq-badge-warning">Yes</span>
                            @else
                                {{ $display }}
                            @endif
                        </td>
                    @endforeach
                </tr>
            @empty
                <tr><td colspan="{{ count($columns) }}" class="!text-center py-6 text-slate-500">No records match your filters.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
