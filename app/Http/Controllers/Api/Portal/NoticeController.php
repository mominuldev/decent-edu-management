<?php

namespace App\Http\Controllers\Api\Portal;

use App\Enums\Cms\ContentStatus;
use App\Http\Controllers\Controller;
use App\Models\Cms\Notice;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Branch notices, published ones only. Not student-specific — every guardian in the branch sees
 * the same board — but still branch-scoped, so a notice never crosses to another school.
 */
class NoticeController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $notices = Notice::where('status', ContentStatus::Published)
            ->where(fn ($q) => $q->whereNull('published_at')->orWhere('published_at', '<=', now()))
            ->orderByDesc('is_important')
            ->orderByDesc('notice_date')
            ->limit(min((int) $request->query('limit', 30), 100))
            ->get();

        return ApiResponse::success(
            $notices->map(fn (Notice $n) => [
                'id' => $n->id,
                'title' => $n->title,
                'slug' => $n->slug,
                'body' => $n->body,
                'notice_date' => $n->notice_date?->toDateString(),
                'is_important' => $n->is_important,
                'published_at' => $n->published_at?->toIso8601String(),
            ])->values(),
            'Notices retrieved.',
        );
    }
}
