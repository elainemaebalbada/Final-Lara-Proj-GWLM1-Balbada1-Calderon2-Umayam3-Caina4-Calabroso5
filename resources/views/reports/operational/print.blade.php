<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>AQUORA — {{ $tabs[$tab] }}</title>
    <style>
        body{font:12px system-ui,sans-serif;color:#17252b;margin:24px} h1{font-size:22px} h2{font-size:15px;margin-top:20px}
        table{width:100%;border-collapse:collapse;margin-bottom:12px;overflow-wrap:anywhere} th,td{border:1px solid #c5cbd0;text-align:left;padding:5px;vertical-align:top}
        th{background:#eef2f3} thead{display:table-header-group} tr{break-inside:avoid}
        @media print{.no-print{display:none}body{margin:0} @page{size:A4 landscape;margin:12mm}}
    </style>
</head>
<body>
    <div class="no-print"><button type="button" onclick="window.print()">Print / Save PDF</button></div>
    <h1>AQUORA — {{ $tabs[$tab] }}</h1>
    @if ($own)<p>My recorded operational activity</p>@endif
    <p>{{ count($rows) }} matching records. @if ($dateReport) {{ $from }} through {{ $through }} (Asia/Manila). Displayed statuses are current. @else Current records. @endif</p>
    @if ($filters)<p>Filters: @foreach ($filters as $key=>$value) {{ str($key)->replace('_',' ')->title() }}: {{ $value }}; @endforeach</p>@endif
    @include('reports.partials.table',['heading'=>$tabs[$tab],'columns'=>$columns,'rows'=>$rows])
</body>
</html>
