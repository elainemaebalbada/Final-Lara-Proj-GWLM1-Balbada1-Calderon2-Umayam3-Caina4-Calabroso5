<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>AQUORA — {{ $tabs[$activeTab] }}</title>
    @vite('resources/css/app.css')
    <style>
        body.aq-financial-print { font: 12px/1.5 Inter, system-ui, sans-serif; background: #edf5f3; color: #243344; margin: 0; }
        .aq-financial-print-shell { max-width: 1480px; margin: 24px auto; padding: 0 20px 24px; }
        .aq-financial-print-toolbar { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 8px; margin-bottom: 16px; }
        .aq-financial-print-toolbar :is(.aq-button-primary,.aq-button-secondary) { font-size: 12px; min-height: 36px; padding: 7px 12px; }
        .aq-financial-paper { border: 1px solid #b8d6d1; background: white; border-radius: 12px; overflow: hidden; }
        .aq-financial-print-heading { background: #e8f4f0; padding: 16px 20px; border-bottom: 1px solid #b8d6d1; }
        .aq-financial-print-heading img { width: 150px; max-width: 100%; height: auto; }
        .aq-financial-print-heading h1 { font-size: 20px; font-weight: 700; margin-top: 8px; color: #134e4a; }
        .aq-financial-print-meta { padding: 12px 20px; border-bottom: 1px solid #d9e4df; overflow-wrap: anywhere; }
        .aq-financial-print-results { padding: 16px 20px; display: grid; gap: 12px; min-width: 0; }
        .aq-financial-print .aq-financial-heading { padding: 10px 12px; font-size: 13px; font-weight: 600; color: #134e4a; background: #cce3df; border-bottom: 1px solid #b8d6d1; }
        .aq-financial-print .aq-financial-table { width: 100%; border-collapse: collapse; }
        .aq-financial-print .aq-financial-table :is(th,td) { padding: 8px 10px; font-size: 11px; line-height: 1.45; text-align: left; overflow-wrap: anywhere; vertical-align: middle; border: 0; }
        .aq-financial-print .aq-financial-table th { background: #e2eee8; color: #134e4a; font-weight: 600; text-transform: uppercase; white-space: normal; }
        .aq-financial-print .aq-financial-table td[colspan] { text-align: center; }
        .aq-financial-print .aq-financial-table .aq-financial-number { text-align: left; font-variant-numeric: tabular-nums; }
        .aq-financial-print .aq-financial-table tbody tr:nth-child(even) { background: #f5faf8; }
        .aq-financial-print .aq-status-badge { font-size: 10px; line-height: 14px; padding: 2px 7px; white-space: normal; }
        .aq-financial-print thead { display: table-header-group; }
        .aq-financial-print tr { break-inside: avoid; }
        @media print {
            @page { size: A4 landscape; margin: 12mm; }
            body.aq-financial-print { background: white !important; color: #17252b !important; margin: 0; font-size: 10pt; }
            .aq-financial-print-shell { max-width: none; margin: 0; padding: 0; }
            .aq-financial-print-toolbar { display: none !important; }
            .aq-financial-paper { border: 0; border-radius: 0; overflow: visible; }
            .aq-financial-print-heading { background: white; padding: 0 0 8px; border-bottom: 1px solid #9ba9a6; }
            .aq-financial-print-heading img { width: 125px; }
            .aq-financial-print-heading h1 { font-size: 15pt; }
            .aq-financial-print-meta { padding: 8px 0; }
            .aq-financial-print-results { display: block; padding: 0; }
            .aq-financial-print-results > * { margin-bottom: 10px; }
            .aq-financial-print .aq-financial-summary { display: flex; flex-wrap: wrap; gap: 8px; }
            .aq-financial-print .aq-financial-tile { flex: 1 1 26%; padding: 6px 8px; break-inside: avoid; box-shadow: none; }
            .aq-financial-print .aq-financial-tile .tabular-nums { font-size: 13pt; }
            .aq-financial-print .aq-financial-section { overflow: visible; border: 0; border-radius: 0; box-shadow: none; }
            .aq-financial-print .aq-financial-heading { break-after: avoid; font-size: 11pt; padding: 6px 0; background: white; }
            .aq-financial-print .aq-financial-table-wrap { overflow: visible !important; }
            .aq-financial-print .aq-financial-table :is(th,td) { font-size: 8pt; padding: 4px 5px; white-space: normal; border-bottom: 1px solid #d6ddda; }
            .aq-financial-print .aq-financial-table th { background: #eef4f1; color: #17252b; }
            .aq-financial-print .aq-status-badge { font-size: 8pt; border: 1px solid #cbd5e1; }
            .aq-financial-print { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        }
    </style>
</head>
<body class="aq-financial-print">
    <main class="aq-financial-print-shell">
        <div class="aq-financial-print-toolbar no-print">
            <x-detail-back :href="route('reports.index', $query)">Back to Reports</x-detail-back>
            <button class="aq-button-primary" type="button" onclick="window.print()">Print / Save PDF</button>
        </div>
        <article class="aq-financial-paper">
            <header class="aq-financial-print-heading">
                <img src="{{ asset('images/aquora-logo-dark.png') }}" alt="AQUORA">
                <h1>{{ $tabs[$activeTab] }}</h1>
            </header>
            <div class="aq-financial-print-meta">
                @if ($collectorOnly)<p>My collections and reconciliation records</p>@endif
                <p>@if ($activeTab !== 'aging') Period: {{ $from }} through {{ $through }}. @endif Cutoff: {{ $asOf ?? 'Current at report generation' }} (Asia/Manila). All amounts in PHP.</p>
                @if ($filters)
                    <p>Filters:
                        @foreach ($filters as $key=>$value)
                            {{ ['collector_id'=>'Collector ID','classification_id'=>'Classification ID','meter_number'=>'Meter Number','owner'=>'Owner Name','payment_method'=>'Payment Channel','status'=>'Status'][$key] ?? str($key)->replace('_',' ')->title() }}:
                            @if ($key === 'status') {{ str($value)->replace('_',' ')->title() }}
                            @elseif ($key === 'payment_method') {{ match ($value) {'CASH'=>'Cash','EWALLET'=>'E-wallet','BANK_TRANSFER'=>'Bank Transfer',default=>$value} }}
                            @else {{ $value }} @endif;
                        @endforeach
                    </p>
                @endif
            </div>
            <div class="aq-financial-print-results">
                @include('reports.partials.results')
            </div>
        </article>
    </main>
</body>
</html>
