<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\ApiResponse;
use App\Support\AuthPayload;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class BranchController extends Controller
{
    /** Switch the active branch context (must be one the user belongs to). */
    public function switch(Request $request): JsonResponse
    {
        $data = $request->validate(['branch_id' => ['required', 'integer']]);

        // A portal login belongs to exactly one branch, so this is a no-op for it at best and a
        // rejection at worst — either way the membership check is the same question.
        if (! $request->user()->canAccessBranch((int) $data['branch_id'])) {
            throw ValidationException::withMessages([
                'branch_id' => ['You do not have access to this branch.'],
            ]);
        }

        $request->session()->put('active_branch_id', $data['branch_id']);

        return ApiResponse::success(AuthPayload::for($request->user(), $request), 'Branch switched.');
    }
}
