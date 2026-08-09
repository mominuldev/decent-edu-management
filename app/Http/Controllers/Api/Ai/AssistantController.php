<?php

namespace App\Http\Controllers\Api\Ai;

use App\Http\Controllers\Controller;
use App\Models\Ai\Conversation;
use App\Models\Ai\Message;
use App\Services\Ai\AssistantService;
use App\Services\Ai\ToolRegistry;
use App\Support\ApiResponse;
use App\Support\BranchContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * The branch assistant. Conversations belong to one user in one branch — branch
 * scoping alone would let colleagues read each other's chats, so every lookup
 * here is scoped by both.
 */
class AssistantController extends Controller
{
    public function __construct(private readonly AssistantService $assistant) {}

    public function index(): JsonResponse
    {
        app(BranchContext::class)->idOrFail();

        $conversations = Conversation::ownedBy(auth()->id())
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        return ApiResponse::success(
            $conversations->map(fn (Conversation $c) => $this->transform($c)),
            'Conversations retrieved.',
            ['tools' => app(ToolRegistry::class)->names()],
        );
    }

    public function show(int $id): JsonResponse
    {
        $conversation = $this->find($id);

        return ApiResponse::success([
            ...$this->transform($conversation),
            'messages' => $conversation->messages()->get()->map(fn (Message $m) => [
                'id' => $m->id,
                'role' => $m->role,
                'text' => $m->text,
                'tool_calls' => $m->tool_calls ?? [],
                'created_at' => $m->created_at?->toIso8601String(),
            ]),
        ], 'Conversation retrieved.');
    }

    public function store(): JsonResponse
    {
        $branchId = app(BranchContext::class)->idOrFail();

        $conversation = Conversation::create([
            'branch_id' => $branchId,
            'user_id' => auth()->id(),
            'model' => (string) config('ai.model'),
        ]);

        return ApiResponse::success($this->transform($conversation), 'Conversation started.', status: 201);
    }

    public function destroy(int $id): JsonResponse
    {
        $this->find($id)->delete();

        return ApiResponse::success(null, 'Conversation deleted.');
    }

    /** Ask a question and wait for the whole answer. */
    public function ask(Request $request, int $id): JsonResponse
    {
        $conversation = $this->find($id);
        $data = $request->validate(['prompt' => ['required', 'string', 'max:4000']]);

        $message = $this->assistant->respond($conversation, $data['prompt']);

        return ApiResponse::success([
            'id' => $message->id,
            'text' => $message->text,
            'tool_calls' => $message->tool_calls ?? [],
            'input_tokens' => $message->input_tokens,
            'output_tokens' => $message->output_tokens,
        ], 'Answered.');
    }

    /**
     * The same question, streamed.
     *
     * A GET rather than a POST because the browser's EventSource can only issue
     * GETs — it carries the session cookie, which is all the authentication this
     * needs. The prompt therefore rides in the query string; it is the user's
     * own text going to their own conversation, so nothing sensitive is exposed
     * that a POST body would have hidden.
     */
    public function stream(Request $request, int $id): StreamedResponse
    {
        $conversation = $this->find($id);
        $data = $request->validate(['prompt' => ['required', 'string', 'max:4000']]);

        // Framed by hand rather than through response()->eventStream(): the
        // emitter is a callback passed down into the assistant loop, and a
        // callback cannot `yield` into an enclosing generator.
        return response()->stream(function () use ($conversation, $data) {
            $send = function (array $event): void {
                echo 'data: '.json_encode($event)."\n\n";
                flush();
            };

            try {
                $message = $this->assistant->respond($conversation, $data['prompt'], $send);

                $send([
                    'type' => 'done',
                    'id' => $message->id,
                    'text' => $message->text,
                    'tool_calls' => $message->tool_calls ?? [],
                ]);
            } catch (\Throwable $e) {
                report($e);

                $send(['type' => 'error', 'message' => $this->clientMessage($e)]);
            }
        }, 200, [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache, no-transform',
            'Connection' => 'keep-alive',
            // Nginx buffers proxied responses by default, which would hold the
            // whole answer back until the request finished.
            'X-Accel-Buffering' => 'no',
        ]);
    }

    /** Both scopes, every time: the active branch and the signed-in user. */
    private function find(int $id): Conversation
    {
        app(BranchContext::class)->idOrFail();

        return Conversation::ownedBy(auth()->id())->findOrFail($id);
    }

    private function transform(Conversation $c): array
    {
        return [
            'id' => $c->id,
            'title' => $c->title ?? 'New conversation',
            'model' => $c->model,
            'message_count' => $c->message_count,
            'input_tokens' => $c->input_tokens,
            'output_tokens' => $c->output_tokens,
            'last_message_at' => $c->last_message_at?->toIso8601String(),
            'created_at' => $c->created_at?->toIso8601String(),
        ];
    }

    /** Don't leak provider internals to the panel; the exception is reported. */
    private function clientMessage(\Throwable $e): string
    {
        return $e instanceof HttpExceptionInterface
            ? $e->getMessage()
            : 'The assistant is unavailable right now. Please try again.';
    }
}
