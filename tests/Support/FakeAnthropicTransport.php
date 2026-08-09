<?php

namespace Tests\Support;

use Nyholm\Psr7\Response;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * Stands in for the network under the Anthropic SDK.
 *
 * Faking at the PSR-18 transport rather than mocking the SDK means the tests
 * run the real client, the real SSE parser and the real message accumulator —
 * so a test that passes here is evidence about our loop, not about a mock.
 */
class FakeAnthropicTransport implements ClientInterface
{
    /** @var list<string> Server-sent-event bodies, returned in order. */
    private array $responses = [];

    /** @var list<array<string, mixed>> Decoded request bodies, for assertions. */
    public array $requests = [];

    /** Queue one streamed assistant turn that asks for a tool. */
    public function queueToolUse(string $toolName, array $input = [], string $id = 'toolu_1'): self
    {
        return $this->queue([
            ['type' => 'content_block_start', 'index' => 0, 'content_block' => [
                'type' => 'tool_use', 'id' => $id, 'name' => $toolName, 'input' => [],
            ]],
            ['type' => 'content_block_delta', 'index' => 0, 'delta' => [
                'type' => 'input_json_delta', 'partial_json' => json_encode((object) $input),
            ]],
            ['type' => 'content_block_stop', 'index' => 0],
        ], 'tool_use');
    }

    /** Queue one streamed assistant turn that answers in text. */
    public function queueText(string $text, string $stopReason = 'end_turn'): self
    {
        return $this->queue([
            ['type' => 'content_block_start', 'index' => 0, 'content_block' => ['type' => 'text', 'text' => '']],
            ['type' => 'content_block_delta', 'index' => 0, 'delta' => ['type' => 'text_delta', 'text' => $text]],
            ['type' => 'content_block_stop', 'index' => 0],
        ], $stopReason);
    }

    /** Queue a turn the safety classifiers declined. */
    public function queueRefusal(): self
    {
        return $this->queue([], 'refusal');
    }

    /** @param list<array<string, mixed>> $blockEvents */
    private function queue(array $blockEvents, string $stopReason): self
    {
        $events = [
            ['type' => 'message_start', 'message' => [
                'id' => 'msg_'.count($this->responses),
                'type' => 'message',
                'role' => 'assistant',
                'model' => 'claude-sonnet-5',
                'content' => [],
                'stop_reason' => null,
                'stop_sequence' => null,
                'usage' => ['input_tokens' => 100, 'output_tokens' => 0],
            ]],
            ...$blockEvents,
            ['type' => 'message_delta',
                'delta' => ['stop_reason' => $stopReason, 'stop_sequence' => null],
                'usage' => ['output_tokens' => 25]],
            ['type' => 'message_stop'],
        ];

        $body = '';
        foreach ($events as $event) {
            $body .= 'event: '.$event['type']."\n".'data: '.json_encode($event)."\n\n";
        }

        $this->responses[] = $body;

        return $this;
    }

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $this->requests[] = json_decode((string) $request->getBody(), true) ?? [];

        $body = array_shift($this->responses)
            ?? throw new \RuntimeException('The assistant made more model calls than the test queued.');

        return new Response(200, ['Content-Type' => 'text/event-stream'], $body);
    }

    /** The tool definitions sent on the first call. */
    public function toolNamesSent(): array
    {
        return array_column($this->requests[0]['tools'] ?? [], 'name');
    }

    public function systemPromptSent(): string
    {
        return (string) ($this->requests[0]['system'] ?? '');
    }
}
