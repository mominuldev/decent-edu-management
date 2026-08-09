<?php

namespace App\Http\Controllers\Api\Reporting;

use App\Http\Controllers\Controller;
use App\Models\Reporting\DocumentTemplate;
use App\Support\ApiResponse;
use App\Support\BranchContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Print Settings: which shipped design this branch uses for each kind of document. */
class DocumentTemplateController extends Controller
{
    /** Every document type, its available designs, and the one currently selected. */
    public function index(): JsonResponse
    {
        $branchId = app(BranchContext::class)->idOrFail();

        $types = collect(DocumentTemplate::TYPES)->map(fn (string $type) => [
            'type' => $type,
            'label' => ucwords(str_replace('_', ' ', $type)),
            'selected' => DocumentTemplate::designFor($branchId, $type),
            'designs' => collect(DocumentTemplate::DESIGNS[$type])
                ->map(fn (string $description, string $key) => ['key' => $key, 'description' => $description])
                ->values(),
        ]);

        return ApiResponse::success($types, 'Print settings retrieved.');
    }

    /** Choose the design for one document type. */
    public function update(Request $request): JsonResponse
    {
        $branchId = app(BranchContext::class)->idOrFail();

        $data = $request->validate([
            'type' => ['required', Rule::in(DocumentTemplate::TYPES)],
            'design_key' => ['required', 'string', 'max:50'],
            'config' => ['nullable', 'array'],
        ]);

        abort_unless(
            isset(DocumentTemplate::DESIGNS[$data['type']][$data['design_key']]),
            422,
            'That design does not exist for this document type.',
        );

        DB::transaction(function () use ($branchId, $data) {
            // Exactly one default per type.
            DocumentTemplate::where('type', $data['type'])->update(['is_default' => false]);

            DocumentTemplate::updateOrCreate(
                ['branch_id' => $branchId, 'type' => $data['type'], 'design_key' => $data['design_key']],
                ['is_default' => true, 'config' => $data['config'] ?? null],
            );
        });

        return $this->index();
    }
}
