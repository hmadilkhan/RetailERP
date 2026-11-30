<?php

namespace App\Models\AiAssistant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;

/** AI Sales Assistant: company-wise on / off (super admin), date basis default, daily limit. */
class AiAssistantSetting extends Model
{
    public const DATE_BASES = ['receipt', 'opening'];

    protected $guarded = [];

    protected $casts = [
        'enabled' => 'boolean',
        'enabled_at' => 'datetime',
        'daily_calls' => 'integer',
    ];

    public static function forCompany($companyId): ?self
    {
        // Har page pe poocha jata hai — migration se pehle deploy ho to site na gire
        try {
            return static::where('company_id', $companyId)->first();
        } catch (QueryException $e) {
            return null;
        }
    }

    public function dailyCalls(): int
    {
        return $this->daily_calls ?: (int) config('ai_assistant.daily_calls');
    }
}
