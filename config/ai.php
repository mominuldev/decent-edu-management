<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Claude API
    |--------------------------------------------------------------------------
    | The key lives here and only here. It is never exposed per-branch or to the
    | client: the SPA talks to our own endpoints, and this application is the
    | only thing that talks to Anthropic.
    */
    'key' => env('ANTHROPIC_API_KEY'),

    /*
    | Interactive chat runs on Sonnet 5 (docs/13 W10 names it for the latency).
    | Set ANTHROPIC_MODEL=claude-opus-5 for the more capable model where answer
    | quality matters more than how fast the first token arrives.
    */
    'model' => env('ANTHROPIC_MODEL', 'claude-sonnet-5'),

    /*
    | Thinking depth and output ceiling. Sampling parameters (temperature/top_p)
    | are deliberately absent — current models reject them.
    */
    'effort' => env('ANTHROPIC_EFFORT', 'low'),
    'max_tokens' => (int) env('ANTHROPIC_MAX_TOKENS', 4096),

    /*
    | How many model round trips one question may take. Each trip is one model
    | call plus the tools it asked for; the cap stops a loop from running away
    | on a question the assistant cannot answer.
    */
    'max_tool_rounds' => (int) env('ANTHROPIC_MAX_TOOL_ROUNDS', 6),

    /*
    | Conversation history replayed to the model. Older turns fall out of the
    | window rather than growing the request forever.
    */
    'history_turns' => (int) env('ANTHROPIC_HISTORY_TURNS', 20),

    /*
    | Per-branch daily ceiling on model calls. Cost visibility is per
    | conversation (token totals are stored); this is the blunt stop.
    */
    'daily_call_limit' => (int) env('ANTHROPIC_DAILY_CALL_LIMIT', 500),
];
