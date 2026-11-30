<?php

namespace App\Services\AiAssistant;

use App\Models\AiAssistant\AiAssistantSetting;
use App\Models\AiAssistant\AiAssistantUser;
use Illuminate\Database\QueryException;

/**
 * Where the assistant appears: an API key is set, the super admin switched it
 * on for the company, and the user is Admin / Sub-Admin or was given access.
 * Anywhere else its routes answer 404 and the widget is not drawn.
 */
class AssistantAvailability
{
    public function configured(): bool
    {
        return filled(config('ai_assistant.api_key'));
    }

    public function setting(int $companyId): ?AiAssistantSetting
    {
        return $companyId > 0 ? AiAssistantSetting::forCompany($companyId) : null;
    }

    public function enabledFor(int $companyId): bool
    {
        return $this->configured() && (bool) $this->setting($companyId)?->enabled;
    }

    public function canUse(int $companyId, int $userId, int $roleId): bool
    {
        if (! $this->enabledFor($companyId)) {
            return false;
        }

        if (in_array($roleId, AssistantUser::MANAGER_ROLES, true)) {
            return true;
        }

        try {
            return AiAssistantUser::where('company_id', $companyId)->where('user_id', $userId)->exists();
        } catch (QueryException) {
            return false;
        }
    }

    /** For the signed-in user (sidebar, widget, routes). */
    public function forSession(): bool
    {
        return $this->canUse((int) session('company_id'), (int) (auth()->id() ?? session('userid')), (int) session('roleId'));
    }

    /** receipt = sales_receipts.date, opening = the shift's date (sales_opening.date). */
    public function dateBasis(int $companyId): string
    {
        $basis = $this->setting($companyId)?->date_basis;

        return in_array($basis, AiAssistantSetting::DATE_BASES, true) ? $basis : 'receipt';
    }

    public function dailyCalls(int $companyId): int
    {
        return $this->setting($companyId)?->dailyCalls() ?? (int) config('ai_assistant.daily_calls');
    }

    public function name(): string
    {
        return (string) config('ai_assistant.name', 'Sana');
    }
}
