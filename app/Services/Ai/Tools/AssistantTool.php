<?php

namespace App\Services\Ai\Tools;

/**
 * One thing the assistant is allowed to look up.
 *
 * Every tool is read-only and answers with a small summary — counts, totals,
 * rates — never rows. The assistant is deliberately given no way to receive a
 * table dump: a summary it cannot page through is a summary it cannot leak.
 *
 * Branch isolation is not each tool's job to remember. Tools query ordinary
 * models, which carry the BelongsToBranch global scope, so a tool physically
 * cannot see another branch's rows even if its own code is careless.
 */
interface AssistantTool
{
    /** Wire name, as the model calls it. */
    public function name(): string;

    /** Told to the model — say when to use it, not just what it does. */
    public function description(): string;

    /** @return array<string, mixed> JSON Schema for the tool's input. */
    public function inputSchema(): array;

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed> The summary handed back to the model.
     */
    public function run(array $input): array;
}
