<?php

namespace App\Http\Controllers;

use App\Report;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function index(): Response
    {
        $reports = array_filter(Report::TYPES, fn (array $definition): bool => Gate::allows($definition['gate']));

        return response()->view('reports.index', compact('reports'), 200, ['Cache-Control' => 'private, no-store']);
    }

    public function show(Request $request, string $report): Response
    {
        $report = $this->validatedReport($request, $report);
        $records = $report->query()->paginate(20)->withQueryString();

        return response()->view('reports.show', [
            'report' => $report, 'definition' => $report->definition(), 'records' => $records,
            'summary' => $report->summary(),
        ], 200, ['Cache-Control' => 'private, no-store']);
    }

    public function print(Request $request, string $report): Response
    {
        $report = $this->validatedReport($request, $report);

        return response()->view('reports.print', [
            'report' => $report, 'definition' => $report->definition(), 'summary' => $report->summary(),
            'records' => $report->query()->limit(500)->get(), 'total' => $report->query()->count(),
            'generatedAt' => now('Asia/Manila'),
        ], 200, ['Cache-Control' => 'private, no-store']);
    }

    public function export(Request $request, string $report): StreamedResponse
    {
        $report = $this->validatedReport($request, $report);
        $filename = 'bibms-'.$report->type.'-'.$report->from->toDateString().'-to-'.$report->to->toDateString().'.csv';

        return response()->streamDownload(function () use ($report): void {
            $output = fopen('php://output', 'w');
            try {
                fwrite($output, "\xEF\xBB\xBF");
                fputcsv($output, $report->headings(), ',', '"', '', "\r\n");
                foreach ($report->query()->lazy(500) as $record) {
                    $cells = array_map(function (string $cell): string {
                        if (preg_match('/^[\s\p{Z}\x{FEFF}]*[=+\-@]/u', $cell) || preg_match('/^[\t\r\n]/', $cell)) {
                            return "'".$cell;
                        }

                        return $cell;
                    }, $report->row($record));
                    fputcsv($output, $cells, ',', '"', '', "\r\n");
                }
            } finally {
                fclose($output);
            }
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function validatedReport(Request $request, string $type): Report
    {
        abort_unless(array_key_exists($type, Report::TYPES), 404);
        Gate::authorize(Report::TYPES[$type]['gate']);
        $today = CarbonImmutable::now('Asia/Manila');
        $dates = Validator::make([
            'from' => $request->input('from', $today->startOfMonth()->toDateString()),
            'to' => $request->input('to', $today->toDateString()),
        ], [
            'from' => ['required', 'date_format:Y-m-d', 'after_or_equal:1900-01-01', 'before_or_equal:9999-12-31'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from', 'before_or_equal:9999-12-31'],
        ])->validate();

        return new Report(
            $type,
            CarbonImmutable::createFromFormat('!Y-m-d', $dates['from'], 'Asia/Manila'),
            CarbonImmutable::createFromFormat('!Y-m-d', $dates['to'], 'Asia/Manila'),
        );
    }
}
