<?php

namespace App\Http\Controllers;

use App\Services\CodeUniquenessService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CodeCheckController extends Controller
{
    public function __construct(private readonly CodeUniquenessService $codes) {}

    public function check(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'type' => ['required', 'in:company,branch'],
            'code' => ['required', 'string', 'max:80'],
            'ignore_id' => ['nullable', 'integer', 'min:1'],
        ]);

        return response()->json(
            $this->codes->check(
                $validated['type'],
                $validated['code'],
                isset($validated['ignore_id']) ? (int) $validated['ignore_id'] : null
            )
        );
    }
}
