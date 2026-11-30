<?php

namespace App\Services\AiAssistant\Tools;

use App\Services\AiAssistant\AssistantUser;
use Carbon\CarbonImmutable;

/**
 * A read-only data tool the assistant calls. It runs on the server, at once,
 * as the person signed in: their company and their allowed branches only
 * (AssistantUser), never anything taken from the model's words.
 *
 * The model's input is not validated by the API (eager input streaming), so
 * every tool checks its own input with the helpers below and throws
 * ToolRefused with a reason the model can act on.
 */
abstract class Tool
{
    public const NAME = '';

    /** Longest date range a sales tool reads in one call. */
    public const MAX_DAYS = 400;

    abstract protected function description(): string;

    /** @return array<string, array<string, mixed>> the input's properties */
    abstract protected function properties(): array;

    /** @param  array<string, mixed>  $input */
    abstract public function run(AssistantUser $user, array $input): string;

    /** @return array<int, string> */
    protected function required(): array
    {
        return [];
    }

    /** Whether this login may use the tool at all (e.g. profit only for Admin / Sub-Admin). */
    public function allows(AssistantUser $user): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'name' => static::NAME,
            'description' => $this->description(),
            'input_schema' => [
                'type' => 'object',
                'properties' => $this->properties(),
                'required' => $this->required(),
                'additionalProperties' => false,
            ],
        ];
    }

    /**
     * Branches from the input, kept to the ones this login may see. None given
     * = all of them.
     *
     * @param  array<string, mixed>  $input
     * @return array<int, int>
     */
    protected static function branches(AssistantUser $user, array $input, string $key = 'branch_ids'): array
    {
        $asked = collect(is_array($input[$key] ?? null) ? $input[$key] : [])
            ->filter(fn ($id) => is_int($id) || (is_string($id) && ctype_digit($id)))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        if ($asked->isEmpty()) {
            return $user->branchIds;
        }

        $allowed = $asked->intersect($user->branchIds)->values()->all();

        if ($allowed === []) {
            throw new ToolRefused('None of those branches belong to this login. Branches it may see: '.self::branchList($user).'.');
        }

        return $allowed;
    }

    /**
     * A date range from the input (Y-m-d), checked: from ≤ to, at most MAX_DAYS.
     *
     * @param  array<string, mixed>  $input
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    protected static function range(array $input, string $fromKey = 'from', string $toKey = 'to'): array
    {
        $from = self::date($input, $fromKey);
        $to = self::date($input, $toKey);

        if ($from > $to) {
            throw new ToolRefused("{$fromKey} is after {$toKey}.");
        }

        if ($from->diffInDays($to) + 1 > self::MAX_DAYS) {
            throw new ToolRefused('At most '.self::MAX_DAYS.' days in one call; split the period.');
        }

        return [$from, $to];
    }

    /** @param  array<string, mixed>  $input */
    protected static function date(array $input, string $key): CarbonImmutable
    {
        $value = $input[$key] ?? null;

        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) || ! checkdate((int) substr($value, 5, 2), (int) substr($value, 8, 2), (int) substr($value, 0, 4))) {
            throw new ToolRefused("{$key} must be a date like 2026-11-30.");
        }

        return CarbonImmutable::createFromFormat('!Y-m-d', $value, 'Asia/Karachi');
    }

    /** @param  array<string, mixed>  $input */
    protected static function choice(array $input, string $key, array $allowed, ?string $default = null): ?string
    {
        $value = $input[$key] ?? null;

        if ($value === null || $value === '') {
            return $default;
        }

        if (! is_string($value) || ! in_array($value, $allowed, true)) {
            throw new ToolRefused("{$key} must be one of: ".implode(', ', $allowed).'.');
        }

        return $value;
    }

    /** @param  array<string, mixed>  $input */
    protected static function int(array $input, string $key, int $default, int $min, int $max): int
    {
        $value = $input[$key] ?? null;

        if ($value === null || $value === '') {
            return $default;
        }

        if (! is_int($value) && ! (is_string($value) && ctype_digit($value))) {
            throw new ToolRefused("{$key} must be a whole number.");
        }

        return max($min, min($max, (int) $value));
    }

    protected static function rupees(float|int|string|null $amount): string
    {
        return 'Rs '.number_format((float) $amount, 0);
    }

    protected static function branchList(AssistantUser $user): string
    {
        return collect($user->branchNames)->map(fn ($name, $id) => "{$name} (id {$id})")->implode(', ');
    }
}
