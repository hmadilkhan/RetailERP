<?php

namespace App\Services\AiAssistant;

use App\order;
use Illuminate\Support\Facades\DB;

/**
 * The person talking to the assistant, fixed when the request starts. Tools
 * read the company and branches from here, never from the session or from
 * the model's words.
 */
final class AssistantUser
{
    /** Admin / Sub-Admin: always allowed, see every branch, and profit figures. */
    public const MANAGER_ROLES = [2, 17];

    /**
     * @param  array<int, int>  $branchIds  branches this login may see (order::allowedBranchIds)
     * @param  array<int, string>  $branchNames  branch_id => name, for the same branches
     * @param  array<string, string>  $menu  the sidebar pages this login has: path => title (MenuPages)
     */
    public function __construct(
        public readonly int $userId,
        public readonly int $companyId,
        public readonly int $roleId,
        public readonly string $name,
        public readonly string $roleName,
        public readonly string $companyName,
        public readonly array $branchIds,
        public readonly array $branchNames,
        public readonly array $menu = [],
    ) {}

    /** The signed-in user, from the session (the same values every other screen uses). */
    public static function fromSession(): self
    {
        $companyId = (int) session('company_id');
        $roleId = (int) session('roleId');
        $userId = (int) (auth()->id() ?? session('userid'));

        $branchIds = (new order)->allowedBranchIds()->map(fn ($id) => (int) $id)->values()->all();
        $branchNames = DB::table('branch')->whereIn('branch_id', $branchIds)->orderBy('branch_name')
            ->pluck('branch_name', 'branch_id')->map(fn ($name) => (string) $name)->all();

        return new self(
            $userId,
            $companyId,
            $roleId,
            (string) (DB::table('user_details')->where('id', $userId)->value('fullname') ?? ''),
            (string) (DB::table('user_roles')->where('role_id', $roleId)->value('role') ?? ''),
            (string) (DB::table('company')->where('company_id', $companyId)->value('name') ?? ''),
            $branchIds,
            $branchNames,
            // A broken menu must not stop the chat: the assistant then only cannot open pages.
            rescue(fn () => MenuPages::forSession(), [], true),
        );
    }

    public function isManager(): bool
    {
        return in_array($this->roleId, self::MANAGER_ROLES, true);
    }

    public function seesAllBranches(): bool
    {
        return $this->isManager();
    }
}
