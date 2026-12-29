<?php

namespace App\Http\Controllers;

use App\Services\ReportExportService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

class ReportExportController
{
    public function pdf(Request $request, ReportExportService $exporter): Response
    {
        abort_unless(Auth::user()?->can('export reports'), 403);

        $validated = $request->validate([
            'tab' => 'required|in:sales,products,suppliers_sales,farmers,pnl,cashbook,audit',
            'from' => 'nullable|date',
            'to' => 'nullable|date',
        ]);

        $from = $validated['from'] ?? now()->startOfMonth()->toDateString();
        $to = $validated['to'] ?? now()->toDateString();

        $binary = $exporter->generatePdf($validated['tab'], $from, $to, Auth::id());
        $filename = "market-report-{$validated['tab']}-" . now()->format('Ymd-His') . '.pdf';

        return response($binary, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    public function excel(Request $request, ReportExportService $exporter): Response
    {
        abort_unless(Auth::user()?->can('export reports'), 403);

        $validated = $request->validate([
            'tab' => 'required|in:sales,products,suppliers_sales,farmers,pnl,cashbook,audit',
            'from' => 'nullable|date',
            'to' => 'nullable|date',
        ]);

        $from = $validated['from'] ?? now()->startOfMonth()->toDateString();
        $to = $validated['to'] ?? now()->toDateString();

        $binary = $exporter->generateXlsx($validated['tab'], $from, $to, Auth::id());
        $filename = "market-report-{$validated['tab']}-" . now()->format('Ymd-His') . '.xlsx';

        return response($binary, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }
}
