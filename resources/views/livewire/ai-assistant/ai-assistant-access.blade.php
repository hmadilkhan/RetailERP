<div class="space-y-6">
    @php
        $labelClass = 'text-[11px] font-bold uppercase tracking-[0.16em] text-erp-mute';
        $managerRoles = \App\Services\AiAssistant\AssistantUser::MANAGER_ROLES;
    @endphp

    <div class="rounded-lg border border-erp-line bg-white shadow-sm">
        <div class="border-b border-erp-line px-5 py-4">
            <h2 class="text-base font-bold text-erp-ink">AI Assistant Access</h2>
            <p class="mt-0.5 text-sm text-erp-mute">
                {{ $name }} answers questions about your sales and suggests ways to sell more. Admin and Sub-Admin always have it; turn it on here for other users.
                A user sees only the branches they already have.
            </p>
        </div>

        @if (!$enabled)
            <div class="p-5 text-sm text-erp-text">The AI Assistant is not turned on for your company. Please contact support to turn it on.</div>
        @else
            <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-4">
                <input type="search" wire:model.live.debounce.300ms="search" placeholder="Search user"
                       class="h-10 w-full max-w-xs rounded-lg border-erp-line text-sm shadow-sm focus:border-erp focus:ring-erp">
                <span class="text-sm text-erp-mute">Messages today: <b class="text-erp-ink">{{ $today }}</b> / {{ $limit }}</span>
            </div>

            <div class="overflow-x-auto px-5 pb-5">
                <table class="min-w-full text-sm">
                    <thead class="text-left"><tr>
                        <th class="py-2 {{ $labelClass }}">User</th>
                        <th class="py-2 {{ $labelClass }}">Role</th>
                        <th class="py-2 {{ $labelClass }}">Branch</th>
                        <th class="py-2 text-right {{ $labelClass }}">AI Assistant</th>
                    </tr></thead>
                    <tbody class="divide-y divide-erp-line">
                        @forelse ($users as $user)
                            @php
                                $always = in_array((int) $user->role_id, $managerRoles, true);
                                $on = $always || isset($granted[(int) $user->user_id]);
                            @endphp
                            <tr wire:key="ai-user-{{ $user->user_id }}">
                                <td class="py-2.5">
                                    <div class="font-semibold text-erp-ink">{{ $user->fullname }}</div>
                                    <div class="text-xs text-erp-mute">{{ $user->username }}</div>
                                </td>
                                <td class="py-2.5 text-erp-text">{{ $user->role ?: '—' }}</td>
                                <td class="py-2.5 text-erp-text">{{ $user->branch_name ?: '—' }}</td>
                                <td class="py-2.5 text-right">
                                    @if ($always)
                                        <span class="rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-bold text-emerald-700">Always</span>
                                    @else
                                        <button type="button" wire:click="toggle({{ (int) $user->user_id }})" wire:loading.attr="disabled"
                                                role="switch" aria-checked="{{ $on ? 'true' : 'false' }}" aria-label="AI Assistant for {{ $user->fullname }}"
                                                class="relative inline-flex h-6 w-11 items-center rounded-full transition {{ $on ? 'bg-erp' : 'bg-slate-300' }}">
                                            <span class="inline-block h-5 w-5 transform rounded-full bg-white shadow transition {{ $on ? 'translate-x-5' : 'translate-x-0.5' }}"></span>
                                        </button>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="py-3 text-erp-mute">No users found.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>
