<?php

namespace App\Services\Ai;

use Anthropic\Client;
use Anthropic\Lib\Streaming\MessageAccumulator;
use Anthropic\Messages\RawContentBlockDeltaEvent;
use Anthropic\Messages\TextDelta;
use App\Models\Ai\Conversation;
use App\Models\Ai\Message;
use App\Models\Branch;
use App\Support\BranchContext;
use Closure;
use Illuminate\Support\Facades\Cache;

/**
 * Runs one question through Claude, letting it look things up with the
 * whitelisted tools until it can answer.
 *
 * The loop is written out rather than delegated to the SDK's tool runner
 * because the same code path serves both a plain request and a live SSE stream:
 * the caller passes an emitter, and text deltas and tool activity are pushed to
 * the browser as they happen. One loop means the streamed answer and the
 * non-streamed answer can't drift apart.
 *
 * Branch isolation is not enforced here. It is enforced by the tools being the
 * assistant's only route to data, and by those tools querying branch-scoped
 * models — so there is no prompt that reaches another branch's rows.
 */
class AssistantService
{
    public function __construct(
        private readonly Client $client,
        private readonly ToolRegistry $tools,
    ) {}

    /**
     * @param  Closure(array<string, mixed>): void|null  $emit  Receives progress events for SSE.
     */
    public function respond(Conversation $conversation, string $prompt, ?Closure $emit = null): Message
    {
        $branchId = app(BranchContext::class)->idOrFail();
        $this->assertWithinDailyLimit($branchId);

        // A no-op emitter keeps one code path for streamed and plain answers.
        $emit ??= static fn (array $event) => null;

        Message::create([
            'branch_id' => $branchId,
            'conversation_id' => $conversation->id,
            'role' => 'user',
            'text' => $prompt,
        ]);

        // The question is persisted first, so the history read below already ends
        // with it — appending the prompt again here would send it twice.
        $messages = $this->history($conversation);

        $exchange = [];      // API-shaped {role, content} entries produced by this answer
        $toolCalls = [];     // what ran, for the UI
        $answer = '';
        $inputTokens = 0;
        $outputTokens = 0;
        $stopReason = null;

        for ($round = 0; $round < (int) config('ai.max_tool_rounds'); $round++) {
            $reply = $this->callModel($messages, $branchId, $emit);

            $inputTokens += $reply['input_tokens'];
            $outputTokens += $reply['output_tokens'];
            $stopReason = $reply['stop_reason'];
            $answer = trim($reply['text']) !== '' ? $reply['text'] : $answer;

            $exchange[] = ['role' => 'assistant', 'content' => $reply['content']];
            $messages[] = ['role' => 'assistant', 'content' => $reply['content']];

            // Safety classifiers declined. Nothing partial is worth showing.
            if ($stopReason === 'refusal') {
                $answer = 'I can’t help with that request.';
                break;
            }

            if ($stopReason !== 'tool_use') {
                break;
            }

            // Every tool the model asked for is answered in ONE user message —
            // splitting them across messages teaches it to stop calling tools
            // in parallel.
            $results = [];
            foreach ($reply['content'] as $block) {
                if (($block['type'] ?? null) !== 'tool_use') {
                    continue;
                }

                $emit(['type' => 'tool', 'name' => $block['name']]);
                $outcome = $this->tools->run($block['name'], (array) ($block['input'] ?? []));

                $toolCalls[] = ['name' => $block['name'], 'ok' => ! $outcome['is_error']];
                $results[] = [
                    'type' => 'tool_result',
                    'tool_use_id' => $block['id'],
                    'content' => json_encode($outcome['output'], JSON_UNESCAPED_UNICODE),
                    'is_error' => $outcome['is_error'],
                ];
            }

            if ($results === []) {
                break;   // asked for tools but named none we could act on
            }

            $exchange[] = ['role' => 'user', 'content' => $results];
            $messages[] = ['role' => 'user', 'content' => $results];
        }

        if (trim($answer) === '') {
            $answer = 'I couldn’t work that out from the information I can reach.';
        }

        $message = Message::create([
            'branch_id' => $branchId,
            'conversation_id' => $conversation->id,
            'role' => 'assistant',
            'text' => $answer,
            'blocks' => $exchange,
            'tool_calls' => $toolCalls,
            'input_tokens' => $inputTokens,
            'output_tokens' => $outputTokens,
            'stop_reason' => $stopReason,
        ]);

        $conversation->forceFill([
            'title' => $conversation->title ?: str($prompt)->limit(60)->value(),
            'input_tokens' => $conversation->input_tokens + $inputTokens,
            'output_tokens' => $conversation->output_tokens + $outputTokens,
            'message_count' => $conversation->message_count + 2,
            'last_message_at' => now(),
        ])->save();

        return $message;
    }

    /**
     * One model call, streamed. Streaming is used even for the non-streaming
     * endpoint: it is the same request either way, and it keeps long answers
     * away from HTTP read timeouts.
     *
     * @param  array<int, array<string, mixed>>  $messages
     * @return array{content: array<int, array<string, mixed>>, text: string, stop_reason: string|null, input_tokens: int, output_tokens: int}
     */
    private function callModel(array $messages, int $branchId, Closure $emit): array
    {
        $accumulator = MessageAccumulator::forMessages();

        $stream = $this->client->messages->createStream(
            maxTokens: (int) config('ai.max_tokens'),
            messages: $messages,
            model: (string) config('ai.model'),
            outputConfig: ['effort' => (string) config('ai.effort')],
            system: $this->systemPrompt($branchId),
            tools: $this->tools->definitions(),
        );

        foreach ($stream as $event) {
            $accumulator->accumulate($event);

            if ($event instanceof RawContentBlockDeltaEvent && $event->delta instanceof TextDelta) {
                $emit(['type' => 'delta', 'text' => $event->delta->text]);
            }
        }

        $message = $accumulator->message();
        $payload = $message->jsonSerialize();
        $content = $payload['content'] ?? [];

        return [
            'content' => $content,
            'text' => collect($content)->where('type', 'text')->pluck('text')->implode(''),
            'stop_reason' => $payload['stop_reason'] ?? null,
            'input_tokens' => (int) ($payload['usage']['input_tokens'] ?? 0),
            'output_tokens' => (int) ($payload['usage']['output_tokens'] ?? 0),
        ];
    }

    /**
     * Prior turns, oldest first, flattened back into API messages. Assistant
     * rows carry the whole exchange they produced — including the tool results —
     * so the model sees the same conversation it had.
     *
     * @return array<int, array<string, mixed>>
     */
    private function history(Conversation $conversation): array
    {
        // reorder(), not latest(): the relation already sorts ascending, and a
        // second order-by would be ignored — leaving the limit taking the OLDEST
        // rows and the conversation replaying backwards.
        $rows = $conversation->messages()
            ->reorder('id', 'desc')
            ->limit((int) config('ai.history_turns') * 2)
            ->get()
            ->reverse();

        $messages = [];

        foreach ($rows as $row) {
            if ($row->role === 'user') {
                $messages[] = ['role' => 'user', 'content' => $row->text];

                continue;
            }

            foreach ($row->blocks ?? [] as $entry) {
                $messages[] = $entry;
            }
        }

        return $messages;
    }

    private function systemPrompt(int $branchId): string
    {
        $branch = Branch::find($branchId);

        return <<<PROMPT
        You are the assistant inside DecentEdu, a school management system, helping staff at
        {$branch?->name}. Today is {$this->today()}.

        You can only see this one branch. You have no access to any other branch, and no way to
        look anything up except the tools below — if a question needs data you cannot reach with
        them, say so plainly rather than guessing or estimating. If someone asks about another
        school or branch, tell them you can only see this one.

        The tools return summaries: counts, totals and rates. They deliberately cannot return
        names, marks, or anything else about an individual student, guardian or employee. When
        asked for details about one person, point the user at the relevant screen instead.

        Lead with the answer. Give the number first and the context after, in a sentence or two —
        this sits in a side panel, not a report. Use plain text; no markdown headings or tables.
        When a figure comes from a lookup, say which period or class it covers so nobody misreads
        a month for a year.

        You can also help draft notices, letters and class material, and explain how to do things
        in the system. For those you don't need a tool at all.
        PROMPT;
    }

    private function today(): string
    {
        return now()->format('l, j F Y');
    }

    /**
     * Blunt per-branch stop, separate from the per-user request throttle: one
     * branch cannot spend the organisation's whole day of model calls.
     */
    private function assertWithinDailyLimit(int $branchId): void
    {
        $limit = (int) config('ai.daily_call_limit');

        if ($limit <= 0) {
            return;
        }

        $key = 'ai:calls:'.$branchId.':'.now()->toDateString();
        $used = (int) Cache::get($key, 0);

        abort_if($used >= $limit, 429, 'This branch has reached its daily assistant limit. Try again tomorrow.');

        Cache::put($key, $used + 1, now()->endOfDay());
    }
}
