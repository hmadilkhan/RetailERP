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
