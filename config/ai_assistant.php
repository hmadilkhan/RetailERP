<?php

/*
 * AI Sales Assistant (CLAUDE.md "AI Sales Assistant", AI.0–AI.5): a chat that
 * gives a sales overview for any dates and suggests ways to raise sales.
 * The engine is ported from the ssis project's demo guide (Anthropic, through the
 * official `anthropic-ai/sdk` package).
 *
 * It appears only where all hold: an API key is set here, the super admin
 * switched it on for the company, and the user is Admin / Sub-Admin or was
 * given access.
 */
return [
    'api_key' => env('ANTHROPIC_API_KEY'),

    // Same model and effort as the ssis guide (Sonnet 5.5, low): first words
    // in about 1 s on the live server (tested 2026-11-30).
    'model' => env('AI_ASSISTANT_MODEL', 'claude-sonnet-5-5'),
    'effort' => env('AI_ASSISTANT_EFFORT', 'low'),
    'max_tokens' => 16000,

    // The name the assistant introduces itself with.
    'name' => env('AI_ASSISTANT_NAME', 'Sana'),

    /*
     * Cost guards: each is a ceiling on money spent with the AI provider.
     */
    // Messages in one chat before a new one starts (a long chat is resent in full).
    'max_turns' => 40,
    // Data tool rounds the model may chain before it has to answer.
    'max_tool_rounds' => 6,
    // Model calls a company may make in a day, across all its users
    // (a company can have its own number in ai_assistant_settings).
    'daily_calls' => (int) env('AI_ASSISTANT_DAILY_CALLS', 300),
    // Messages a user may send in a minute.
    'per_minute' => 20,
    // Characters kept of what the person types.
    'max_message_chars' => 2000,

    /*
     * Hostinger's LiteSpeed kills a PHP request at about 120 s even though
     * max_execution_time is 360 (live test, 2026-11-30). A turn does not start
     * another model call once this many seconds have passed: it saves where it
     * is and the browser asks for the next step. A model call takes 5–40 s, so
     * the request ends well before 120 s.
     */
    'request_budget_seconds' => 60,

    // Longest a single sales query may run (MySQL MAX_EXECUTION_TIME, ms).
    'query_timeout_ms' => 15000,
];
