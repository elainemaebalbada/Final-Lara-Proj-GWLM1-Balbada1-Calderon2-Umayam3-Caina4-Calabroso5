<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>AQUORA — {{ $tabs[$tab] }}</title>
    @vite('resources/css/app.css')
    <style>
        body.aq-operational-print { font: 12px/1.5 Inter, system-ui, sans-serif; background: #edf5f3; color: #243344; margin: 0; }
        .aq-print-shell { max-width: 1480px; margin: 24px auto; padding: 0 20px 24px; }
        .aq-print-toolbar { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 8px; margin-bottom: 16px; }
        .aq-print-toolbar .aq-button-primary, .aq-print-toolbar .aq-button-secondary { font-size: 12px; min-height: 36px; padding: 7px 12px; }
        .aq-print-paper { background: white; border: 1px solid #b8d6d1; border-radius: 12px; overflow: hidden; }
        .aq-print-heading { background: #cce5e1; border-bottom: 1px solid #b8d6d1; padding: 16px 20px; }
        .aq-print-heading .aq-brand { color: #115e59; font-size: 12px; font-weight: 700; letter-spacing: .05em; }
        .aq-print-heading h1 { color: #0f172a; font-size: 20px; font-weight: 700; margin: 2px 0 5px; }
        .aq-print-meta { padding: 12px 20px; border-bottom: 1px solid #d9e4df; overflow-wrap: anywhere; }
        .aq-print-meta p + p { margin-top: 4px; }
        .aq-operational-print table { width: 100%; border-collapse: collapse; text-align: left; }
        .aq-operational-print table :is(th, td) { padding: 9px 12px; font-size: 12px; line-height: 1.45; border: 0; text-align: left; vertical-align: middle; overflow-wrap: anywhere; }
        .aq-operational-print table th { background: #dfede8; color: #134e4a; border-bottom: 1px solid #cadfd5; font-size: 11px; font-weight: 600; text-transform: uppercase; }
        .aq-operational-print table tbody tr:nth-child(even) { background: #f5faf8; }
        .aq-operational-print thead { display: table-header-group; }
        .aq-operational-print tr { break-inside: avoid; }
        @media print {
            @page { size: A4 landscape; margin: 12mm; }
            body.aq-operational-print { background: white !important; color: #17252b !important; margin: 0; font-size: 10px; }
            .aq-print-shell { max-width: none; margin: 0; padding: 0; }
            .aq-print-toolbar { display: none !important; }
            .aq-print-paper { border: 0; border-radius: 0; overflow: visible; }
            .aq-print-heading { background: white; padding: 0 0 8px; border-bottom: 1px solid #9ba9a6; }
            .aq-print-heading h1 { font-size: 16px; }
            .aq-print-meta { padding: 8px 0; }
            .aq-operational-table-wrap { overflow: visible !important; }
            .aq-operational-print table { table-layout: auto; }
            .aq-operational-print table :is(th, td) { font-size: 9px; padding: 4px 5px; white-space: normal; border-bottom: 1px solid #d6ddda; }
            .aq-operational-print table th { background: #eef4f1; color: #17252b; }
        }
    </style>
</head>
<body class="aq-operational-print">
    <main class="aq-print-shell">
        <div class="aq-print-toolbar no-print">
            <a class="aq-button-secondary" href="{{ route('operational-reports.index', $query) }}">← Back to Reports</a>
            <button class="aq-button-primary" type="button" onclick="window.print()">Print / Save PDF</button>
        </div>
        <article class="aq-print-paper">
            <header class="aq-print-heading">
                <p class="aq-brand">AQUORA</p>
                <h1>{{ $tabs[$tab] }}</h1>
            </header>
            <div class="aq-print-meta">
                @if ($own)<p>My recorded operational activity</p>@endif
                <p>{{ number_format(count($rows)) }} matching records. @if ($dateReport) {{ $from }} through {{ $through }} (Asia/Manila). @if ($tab === 'audit') Employee names are current; roles and designations are as recorded. @else Displayed statuses are current. @endif @else Current records, not historical snapshots. @endif</p>
                @if ($filters)
                    <p>Filters:
                        @foreach ($filters as $key=>$value)
                            @if ($tab === 'audit')
                                {{ ['action'=>'Action', 'entity_type'=>'Module', 'actor_id'=>'Employee'][$key] ?? 'Filter' }}: {{ $auditOptions[$key][$value] ?? 'Unavailable' }};
                            @else
                                {{ str($key)->replace('_',' ')->title() }}: {{ $value }};
                            @endif
                        @endforeach
                    </p>
                @endif
            </div>
            @if ($tab === 'audit')
                @include('reports.operational.audit-table', ['printMode'=>true])
            @else
                @include('reports.operational.table', ['printMode'=>true])
            @endif
        </article>
    </main>
</body>
</html>
