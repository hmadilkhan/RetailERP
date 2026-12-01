<?php

namespace App\Providers;

use App\Services\Crm\LeadNotificationService;
use App\Services\QuickBooks\QuickBooksAuthService;
use App\Services\QuickBooks\QuickBooksCustomerService;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use Illuminate\Pagination\Paginator;
use MongoDB\Driver\Session;
use Spatie\Activitylog\ActivityLogger;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        // AI Sales Assistant: the client is built only when a chat step asks for the model.
        $this->app->bind(\App\Services\AiAssistant\AgentModel::class, fn () => new \App\Services\AiAssistant\AnthropicAgentModel(
            new \Anthropic\Client(apiKey: (string) config('ai_assistant.api_key')),
            (string) config('ai_assistant.model'),
            (string) config('ai_assistant.effort'),
            (int) config('ai_assistant.max_tokens'),
        ));

        // AI Assistant voice (AI.6): ElevenLabs speaks, OpenAI listens, a small model fixes Urdu written in Hindi script.
        $this->app->bind(\App\Services\AiAssistant\Speech\TextToSpeech::class, fn () => new \App\Services\AiAssistant\Speech\ElevenLabsSpeech(
            key: (string) config('ai_assistant.speech.elevenlabs.key'),
            model: (string) config('ai_assistant.speech.elevenlabs.model'),
            voices: (array) config('ai_assistant.speech.elevenlabs.voices'),
        ));
        $this->app->bind(\App\Services\AiAssistant\Speech\SpeechToText::class, fn () => new \App\Services\AiAssistant\Speech\OpenAiTranscriber(
            (string) config('ai_assistant.speech.openai.key'),
            (string) config('ai_assistant.speech.openai.transcription_model'),
        ));
        $this->app->bind(\App\Services\AiAssistant\Speech\UrduScript::class, fn () => new \App\Services\AiAssistant\Speech\UrduScript(
            filled(config('ai_assistant.api_key')) ? new \Anthropic\Client(apiKey: (string) config('ai_assistant.api_key')) : null,
            model: (string) config('ai_assistant.speech.script_model'),
            target: 'urdu',
        ));
    }

    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        Paginator::useBootstrap();
        
        ActivityLogger::macro('withCompany', function ($companyId) {
            $this->tap(function ($activity) use ($companyId) {
                $activity->company_id = $companyId;
            });

            return $this;
        });

        ActivityLogger::macro('withBranch', function ($branchId) {
            $this->tap(function ($activity) use ($branchId) {
                $activity->branch_id = $branchId;
            });

            return $this;
        });

        View::composer('crm.layouts.app', function ($view): void {
            $view->with(
                app(LeadNotificationService::class)->layoutData(auth()->user())
            );
        });
    }
}
