<?php

namespace App\Services\AiAssistant;

use App\Models\AiAssistant\AiAssistantSetting;
use App\Models\AiAssistant\AiAssistantUser;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;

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

    /** @var array{request: ?int, rows: array<int, ?AiAssistantSetting>} one read per request: the widget and the sidebar both ask on every page */
    private static array $memo = ['request' => null, 'rows' => []];

    public function setting(int $companyId): ?AiAssistantSetting
    {
        if ($companyId <= 0) {
            return null;
        }

        $request = spl_object_id(request());

        if (self::$memo['request'] !== $request) {
            self::$memo = ['request' => $request, 'rows' => []];
        }

        return array_key_exists($companyId, self::$memo['rows'])
            ? self::$memo['rows'][$companyId]
            : self::$memo['rows'][$companyId] = AiAssistantSetting::forCompany($companyId);
    }

    /** After a setting is saved in this same request (setup screen). */
    public static function forget(): void
    {
        self::$memo = ['request' => null, 'rows' => []];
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
    /**
     * The business sells services, not goods (laundry, dry cleaning, salon,
     * tailoring, repair), as the super admin wrote under "About the business".
     * Its items then carry no meaningful stock: Snowhite's "Blanket" showed 1
     * in stock against 4.9 a day and the assistant called it running out
     * (2026-12-09) — it is a blanket-washing service.
     */
    public function sellsServices(int $companyId): bool
    {
        $note = (string) $this->setting($companyId)?->business_note;

        return $note !== '' && preg_match('/\b(laundry|laundries|dry[\s-]?clean\w*|salon|parlou?r|tailor\w*|repairs?|car[\s-]?wash|(cleaning|washing) services?|products are (\w+\s)?services|sells? services|service business)\b/i', $note) === 1;
    }

    public function dateBasis(int $companyId): string
    {
        $basis = $this->setting($companyId)?->date_basis;

        return in_array($basis, AiAssistantSetting::DATE_BASES, true) ? $basis : 'receipt';
    }

    public function dailyCalls(int $companyId): int
    {
        return $this->setting($companyId)?->dailyCalls() ?? (int) config('ai_assistant.daily_calls');
    }

    /** The assistant's menu pages are hidden where it is not on for the company. */
    public static function filterSidebarPages(Collection $pages, int $companyId): Collection
    {
        if (app(self::class)->enabledFor($companyId)) {
            return $pages;
        }

        return $pages->reject(fn ($page) => in_array($page->page_url ?? null, ['ai-assistant-access'], true))->values();
    }

    /** The voice (AI.6): both the speaking (ElevenLabs) and listening (OpenAI) keys are set. */
    public function speech(): bool
    {
        return filled(config('ai_assistant.speech.elevenlabs.key')) && filled(config('ai_assistant.speech.openai.key'));
    }

    /**
     * Changes whenever the voice does: the browser keeps a sentence's audio,
     * and old audio must not keep playing in the voice it was first said in.
     */
    public function voiceKey(): string
    {
        return substr(md5(json_encode([config('ai_assistant.speech.elevenlabs.model'), config('ai_assistant.speech.elevenlabs.voices'), 'spoken-urdu-1'])), 0, 8);
    }

    public function name(): string
    {
        return (string) config('ai_assistant.name', 'Sana');
    }
}
