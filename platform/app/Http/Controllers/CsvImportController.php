<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\CsvImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class CsvImportController extends Controller
{
    public function __construct(private readonly CsvImportService $csvImport) {}

    public function downloadDemo(Request $request, string $resource): Response
    {
        /** @var User $actor */
        $actor = $request->user();
        $this->csvImport->authorize($actor, $resource);

        $csv = $this->csvImport->buildDemoCsv($resource);
        $filename = "shieldpass-{$resource}-demo.csv";

        return response("\xEF\xBB\xBF".$csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Cache-Control' => 'no-store, no-cache',
        ]);
    }

    public function preflight(Request $request, string $resource): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $this->csvImport->authorize($actor, $resource);

        $validated = $request->validate([
            'csv_file' => ['required', 'file', 'extensions:csv,txt', 'max:5120'],
            'overrides' => ['nullable', 'string', 'max:262144'],
        ]);

        $overrides = [];
        if (! empty($validated['overrides'])) {
            $decoded = json_decode((string) $validated['overrides'], true);
            if (is_array($decoded)) {
                $overrides = $decoded;
            }
        }

        try {
            $report = $this->csvImport->preflight($actor, $resource, $validated['csv_file'], [
                'overrides' => $overrides,
            ]);
        } catch (\InvalidArgumentException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'errors' => [
                    'csv_file' => [$e->getMessage()],
                ],
            ], 422);
        }

        return response()->json($report);
    }

    public function import(Request $request, string $resource): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $this->csvImport->authorize($actor, $resource);

        $validated = $request->validate([
            'csv_file' => ['required', 'file', 'extensions:csv,txt', 'max:5120'],
            'duplicate_mode' => ['sometimes', 'in:skip,update,require_unique'],
            'default_company_id' => ['nullable', 'integer', 'exists:companies,id'],
            'default_branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'overrides' => ['nullable', 'string', 'max:262144'],
        ]);

        $overrides = [];
        if (! empty($validated['overrides'])) {
            $decoded = json_decode((string) $validated['overrides'], true);
            if (is_array($decoded)) {
                $overrides = $decoded;
            }
        }

        try {
            $summary = $this->csvImport->import($actor, $resource, $validated['csv_file'], [
                'duplicate_mode' => $validated['duplicate_mode'] ?? 'skip',
                'default_company_id' => $validated['default_company_id'] ?? null,
                'default_branch_id' => $validated['default_branch_id'] ?? null,
                'overrides' => $overrides,
            ], $request);
        } catch (\InvalidArgumentException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'errors' => [
                    'csv_file' => [$e->getMessage()],
                ],
            ], 422);
        }

        return response()->json([
            'status' => 'completed',
            'summary' => $summary,
        ]);
    }
}
