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
    // Characters of a page the browser reads back to the model (read_page,
    // navigate, click): the sidebar is left out, the page's text is cut here.
    'max_snapshot_chars' => 7000,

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

    /*
     * Voice (AI.6), ported from the ssis demo guide: ElevenLabs speaks, OpenAI
     * listens. The voice appears only when both keys are set. Keys are the
     * ssis project's (user, 2026-12-01); the OpenAI one is separate from
     * OPENAI_API_KEY, which product image generation uses.
     */
    'speech' => [
        'elevenlabs' => [
            'key' => env('ELEVENLABS_API_KEY'),
            // eleven_v4_turbo knows Urdu (multilingual_v2 misread Urdu words in ssis).
            'model' => env('AI_ASSISTANT_ELEVENLABS_MODEL', 'eleven_v4_turbo'),
            // Reva, Warm Urdu Narration (ssis, chosen by ear 2026-11-25); the same voice in English.
            'voices' => [
                'ur' => env('AI_ASSISTANT_VOICE_UR', 'UT6USLtoAlXHj5k4sOLY'),
                'en' => env('AI_ASSISTANT_VOICE_EN', 'UT6USLtoAlXHj5k4sOLY'),
            ],
        ],
        'openai' => [
            'key' => env('AI_ASSISTANT_OPENAI_KEY'),
            'transcription_model' => env('AI_ASSISTANT_STT_MODEL', 'gpt-transcribe'),
        ],
        // Rewrites Urdu that speech-to-text wrote in Hindi script (UrduScript).
        'script_model' => env('AI_ASSISTANT_SCRIPT_MODEL', 'claude-haiku-5-5'),
        // Characters a company may have spoken in a day (ElevenLabs bills by character).
        'daily_chars' => (int) env('AI_ASSISTANT_SPEECH_DAILY_CHARS', 60000),
        // Longest piece read aloud in one request (one sentence or clause).
        'max_chars' => 600,
        // Longest recording accepted (16 kHz mono WAV is 32 KB a second; 25 s ≈ 800 KB).
        'max_audio_bytes' => 2 * 1024 * 1024,
    ],
];
