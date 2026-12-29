<?php

namespace App\Http\Controllers;

use App\Services\Reports\CsvExportService;
use App\Services\Reports\OperationalReportService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class OperationalReportController extends Controller
{
    public function __construct(private readonly OperationalReportService $reports) {}

    private function data(Request $request, bool $presentAudit = false): array
    {
        $data = $this->reports->report($request->user(), $request->query(), $presentAudit);
        $query = ['tab' => $data['tab'], 'filters' => $data['filters']];
        if ($data['dateReport']) {
            $query += ['from' => $data['from'], 'through' => $data['through']];
        }
        return $data + ['query' => $query];
    }

    public function index(Request $request): Response
    {
        return response()->view('reports.operational.index', $this->data($request, true))
            ->header('Cache-Control', 'private, no-store');
    }

    public function printable(Request $request): Response
    {
        return response()->view('reports.operational.print', $this->data($request, true))
            ->header('Cache-Control', 'private, no-store');
    }

    public function export(Request $request, CsvExportService $csv): Response
    {
        $data = $this->data($request);
        return response($csv->generate($data['columns'], $data['rows']), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="aquora-operational-'.$data['tab'].'.csv"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
