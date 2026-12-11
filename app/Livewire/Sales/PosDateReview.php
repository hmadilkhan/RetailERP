<?php

namespace App\Livewire\Sales;

use App\Services\PosDate\PosDateCheckService;
use App\Services\PosDate\PosDateReviewService;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * POS Date Review (PD.4): POS bills / shifts jin ki date machine ki ghalat ghadi se aayi (webservice ne sirf note kiya).
 * Admin asli din chun kar approve kare tab `sales_receipts.date` (aur chahe to `sales_opening.date`) badalti hai; Undo bhi.
 */
class PosDateReview extends Component
{
    public const ROLES = [1, 2, 17];
    public const PER_PAGE = 10;

    public string $status = 'pending';
    public string $branchId = '';
    public int $page = 1;
    public ?string $open = null;

    /** @var array<string,string> group key => Y-m-d */
    public array $groupDate = [];
    /** @var array<string,bool> group key => shift bhi theek karo */
    public array $fixShift = [];
    /** @var array<int,string> receipt id => Y-m-d (har bill alag) */
    public array $billDate = [];
    /** @var array<int,string> shift flag id => Y-m-d */
    public array $shiftDate = [];

    public function mount(): void
    {
        $this->authorizeRole();
    }

    public function updatedStatus(): void
    {
        $this->page = 1;
        $this->open = null;
    }

    public function updatedBranchId(): void
    {
        $this->page = 1;
        $this->open = null;
    }

    public function goToPage(int $page): void
    {
        $this->page = max(1, $page);
        $this->open = null;
    }

    public function toggle(string $key): void
    {
        $this->open = $this->open === $key ? null : $key;
    }

    public function approveGroup(string $key): void
    {
        $this->authorizeRole();
        $group = $this->findGroup($key);
        if (!$group) {
            return;
        }
        $date = (string) ($this->groupDate[$key] ?? '');
        $dates = [];
        foreach ($group->bills as $b) {
            $dates[(int) $b->receipt_id] = $date;
        }
        $this->runApprove($dates, (bool) ($this->fixShift[$key] ?? false), $key);
    }

    /** "Yes, fix it": mashwara wali date (server pe dobara nikali — form ki value nahi). */
    public function approveSuggested(string $key): void
    {
        $this->authorizeRole();
        $group = $this->findGroup($key);
        if (!$group) {
            return;
        }
        $s = $this->service()->suggest($group);
        if (!$s->date || $s->mixed || $s->certainty === 'Confirm karo') {
            session()->flash('pdr_error', 'We are not sure of the day for these bills. Choose the day yourself.');
            return;
        }
        $dates = [];
        foreach ($group->bills as $b) {
            $dates[(int) $b->receipt_id] = $s->date;
        }
        $this->runApprove($dates, (bool) ($this->fixShift[$key] ?? $group->shift_wrong), $key);
    }

    /** Saare "Pakka" (ek hi din, dono taraf sahi bill usi din) groups ek saath — baaqi user ke liye. */
    public function approveAllSure(): void
    {
        $this->authorizeRole();
        $branch = $this->branchId !== '' ? (int) $this->branchId : null;
        $started = microtime(true);
        $bills = 0;
        $cards = 0;
        $left = 0;
        $accounting = [];
        foreach ($this->service()->groups($this->companyId(), 'pending', $branch) as $group) {
            if (microtime(true) - $started > 60) {
                $left++;
                continue; // LiteSpeed ~120 s — baaqi agli dafa
            }
            $s = $this->service()->suggest($group);
            if ($s->certainty !== 'Pakka' || !$s->date || $s->mixed) {
                $left++;
                continue;
            }
            $dates = [];
            foreach ($group->bills as $b) {
                $dates[(int) $b->receipt_id] = $s->date;
            }
            try {
                $res = $this->service()->approve($this->companyId(), $dates, (bool) ($this->fixShift[$group->key] ?? $group->shift_wrong), $this->userId());
            } catch (InvalidArgumentException) {
                $left++;
                continue;
            }
            $bills += $res['bills'];
            $cards++;
            $accounting = array_merge($accounting, $res['accounting_dates']);
            unset($this->groupDate[$group->key], $this->fixShift[$group->key]);
        }
        $this->open = null;
        $this->page = 1;
        $msg = $cards
            ? "Fixed {$bills} " . ($bills === 1 ? 'bill' : 'bills') . " in {$cards} " . ($cards === 1 ? 'card' : 'cards') . '.'
            : 'No card was sure enough to fix by itself.';
        $msg .= $left ? " {$left} " . ($left === 1 ? 'card needs' : 'cards need') . ' you to check.' : '';
        if ($accounting) {
            $msg .= ' Accounting: re-post ' . implode(', ', array_unique($accounting)) . ' from Posting Rules (Post Now).';
        }
        session()->flash('pdr_message', $msg);
    }

    public function approveEach(string $key): void
    {
        $this->authorizeRole();
        $group = $this->findGroup($key);
        if (!$group) {
            return;
        }
        $dates = [];
        foreach ($group->bills as $b) {
            $dates[(int) $b->receipt_id] = (string) ($this->billDate[(int) $b->receipt_id] ?? ($this->groupDate[$key] ?? ''));
        }
        $this->runApprove($dates, (bool) ($this->fixShift[$key] ?? false), $key);
    }

    public function ignoreGroup(string $key): void
    {
        $this->authorizeRole();
        $group = $this->findGroup($key);
        if (!$group) {
            return;
        }
        $n = $this->service()->ignore($this->companyId(), array_map(fn ($b) => (int) $b->id, $group->bills), $this->userId());
        $this->open = null;
        session()->flash('pdr_message', "{$n} bills marked as correct. Their dates were not changed.");
    }

    public function undoGroup(string $key): void
    {
        $this->authorizeRole();
        $group = $this->findGroup($key);
        if (!$group) {
            return;
        }
        $n = $this->service()->undo($this->companyId(), array_map(fn ($b) => (int) $b->id, $group->bills), $this->userId());
        session()->flash('pdr_message', "{$n} bills are back in To check" . ($this->status === 'approved' ? ' with their old machine date.' : '.'));
    }

    public function approveShift(int $flagId): void
    {
        $this->authorizeRole();
        try {
            $ok = $this->service()->approveShift($this->companyId(), $flagId, (string) ($this->shiftDate[$flagId] ?? ''), $this->userId());
        } catch (InvalidArgumentException $e) {
            session()->flash('pdr_error', $e->getMessage());
            return;
        }
        if ($ok) {
            session()->flash('pdr_message', 'Shift date updated.');
        }
    }

    public function ignoreShift(int $flagId): void
    {
        $this->authorizeRole();
        $this->service()->ignore($this->companyId(), [$flagId], $this->userId());
        session()->flash('pdr_message', 'Shift marked as correct. Its date was not changed.');
    }

    public function undoShift(int $flagId): void
    {
        $this->authorizeRole();
        $this->service()->undo($this->companyId(), [$flagId], $this->userId());
        session()->flash('pdr_message', 'Shift is back in Pending.');
    }

    #[Title('POS Date Review')]
    public function render()
    {
        $ready = PosDateCheckService::ready();
        $branches = DB::table('branch')->where('company_id', $this->companyId())->orderBy('branch_name')->get(['branch_id', 'branch_name']);
        $groups = collect();
        $shifts = collect();
        $counts = ['pending' => 0, 'approved' => 0, 'ignored' => 0];
        $total = 0;

        if ($ready) {
            $branch = $this->branchId !== '' ? (int) $this->branchId : null;
            $all = $this->service()->groups($this->companyId(), $this->status, $branch);
            $total = $all->count();
            $groups = $all->slice(($this->page - 1) * self::PER_PAGE, self::PER_PAGE)->values();
            foreach ($groups as $g) {
                if ($this->status === 'pending') {
                    $g->suggestion = $this->service()->suggest($g);
                    $this->groupDate[$g->key] ??= $g->suggestion->date ?? '';
                    $this->fixShift[$g->key] ??= (bool) $g->shift_wrong;
                    foreach ($g->bills as $b) {
                        $this->billDate[(int) $b->receipt_id] ??= $g->suggestion->bills[(int) $b->receipt_id]->date ?? ($g->suggestion->date ?? '');
                    }
                }
            }
            $shifts = $this->page === 1 ? $this->service()->shiftOnly($this->companyId(), $this->status, $branch) : collect();
            foreach ($shifts as $s) {
                $this->shiftDate[(int) $s->id] ??= (string) ($s->suggested ?? '');
            }
            $counts = DB::table('pos_date_flags')->where('company_id', $this->companyId())->where('type', 'bill')
                ->groupBy('status')->selectRaw('status, COUNT(*) AS n')->pluck('n', 'status')->all() + $counts;
        }

        return view('livewire.sales.pos-date-review', [
            'ready' => $ready, 'branches' => $branches, 'groups' => $groups, 'shifts' => $shifts,
            'total' => $total, 'pages' => max(1, (int) ceil($total / self::PER_PAGE)), 'counts' => $counts,
        ])->layout('layouts.master-tailwind');
    }

    private function runApprove(array $dates, bool $fixShift, string $key): void
    {
        try {
            $res = $this->service()->approve($this->companyId(), $dates, $fixShift, $this->userId());
        } catch (InvalidArgumentException $e) {
            session()->flash('pdr_error', $e->getMessage());
            return;
        }
        $this->open = null;
        unset($this->groupDate[$key], $this->fixShift[$key]);
        $msg = "{$res['bills']} " . ($res['bills'] === 1 ? 'bill' : 'bills') . ' moved to the right day' . ($res['shift'] ? ' and the shift date was fixed' : '') . '.';
        if ($res['accounting_dates']) {
            $msg .= ' Accounting: re-post ' . implode(', ', $res['accounting_dates']) . ' from Posting Rules (Post Now); automatic posting only rechecks the last '
                . PosDateReviewService::POSTING_LOOKBACK . ' days.';
        }
        session()->flash('pdr_message', $msg);
    }

    private function findGroup(string $key): ?object
    {
        $branch = $this->branchId !== '' ? (int) $this->branchId : null;
        return $this->service()->groups($this->companyId(), $this->status, $branch)->firstWhere('key', $key);
    }

    private function service(): PosDateReviewService
    {
        return app(PosDateReviewService::class);
    }

    private function companyId(): int
    {
        return (int) session('company_id');
    }

    private function userId(): int
    {
        return (int) (session('userid') ?: auth()->id());
    }

    private function authorizeRole(): void
    {
        abort_unless(in_array((int) session('roleId'), self::ROLES, true), 403);
    }
}
