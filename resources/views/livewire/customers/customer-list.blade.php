@section('page_title', 'Customer List')
@section('page_subtitle', 'Search customers by branch, name, contact or membership, review balances and open ledgers.')

<div class="space-y-6">
    @php
        $inputClass = 'mt-2 h-10 w-full rounded-lg border-erp-line text-sm shadow-sm focus:border-erp focus:ring-erp';
        $labelClass = 'text-xs font-bold uppercase tracking-[0.14em] text-erp-mute';
    @endphp

    {{-- Import --}}
    <section class="rounded-lg border border-erp-line bg-white shadow-sm">
        <div class="flex flex-col gap-3 border-b border-erp-line px-4 py-4 md:flex-row md:items-center md:justify-between sm:px-5">
            <div class="min-w-0">
                <h2 class="text-base font-bold text-erp-ink">Import Customers</h2>
                <p class="mt-1 text-sm text-erp-mute">Upload a customer CSV or download the sample template.</p>
            </div>
            <div class="grid grid-cols-2 gap-2 sm:flex sm:shrink-0 sm:flex-wrap sm:items-center sm:gap-3">
                <a href="https://sabsoft.com.pk/Retail/assets/samples/sample_customer.csv" download="sample_customer.csv"
                    class="rounded-lg border border-erp-line bg-white px-3 py-2 text-center text-sm font-bold text-erp-text transition hover:border-erp hover:text-erp-dark sm:px-4">Download Sample</a>
                <a href="{{ route('customer.create') }}"
                    class="rounded-lg border border-erp bg-erp px-3 py-2 text-center text-sm font-bold text-white transition hover:bg-erp-dark sm:px-4">+ Create Customer</a>
            </div>
        </div>
        <form method="POST" action="{{ url('uploadFile') }}" enctype="multipart/form-data"
            class="grid gap-4 px-4 py-5 sm:px-5 md:grid-cols-[1fr_auto] md:items-end">
            @csrf
            <label class="block min-w-0">
                <span class="{{ $labelClass }}">Select File</span>
                <input type="file" name="file"
                    class="mt-2 block w-full min-w-0 rounded-lg border border-erp-line bg-white p-2 text-sm text-erp-text file:mr-3 file:rounded-lg file:border-0 file:bg-erp file:px-3 file:py-2 file:text-sm file:font-bold file:text-white">
            </label>
            <button type="submit"
                class="w-full rounded-lg border border-erp bg-erp px-5 py-2.5 text-sm font-bold text-white transition hover:bg-erp-dark md:w-auto">Import</button>
        </form>
    </section>

    {{-- Filters --}}
    <section class="rounded-lg border border-erp-line bg-white shadow-sm">
        <div class="border-b border-erp-line px-4 py-4 sm:px-5">
            <h2 class="text-base font-bold text-erp-ink">Filter Customers</h2>
        </div>
        <form wire:submit="applyFilter" class="p-4 sm:p-5">
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <label class="block">
                    <span class="{{ $labelClass }}">Branch</span>
                    <select wire:model="branch" class="{{ $inputClass }}">
                        <option value="">{{ session('roleId') == 2 ? 'All Branches' : 'Select Branch' }}</option>
                        @foreach ($branches ?? [] as $b)
                            <option value="{{ $b->branch_id }}">{{ $b->branch_name }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="block">
                    <span class="{{ $labelClass }}">Name</span>
                    <input type="text" wire:model="name" placeholder="Search customer" class="{{ $inputClass }}">
                </label>
                <label class="block">
                    <span class="{{ $labelClass }}">Contact</span>
                    <input type="text" wire:model="contact" placeholder="Exact mobile number" class="{{ $inputClass }}">
                </label>
                <label class="block">
                    <span class="{{ $labelClass }}">Membership</span>
                    <input type="text" wire:model="membership" placeholder="Membership card no" class="{{ $inputClass }}">
                </label>
            </div>
            <div class="mt-4 grid grid-cols-2 gap-2 sm:flex sm:justify-end sm:gap-3">
                <button type="button" wire:click="clearFilters"
                    class="rounded-lg border border-erp-line px-5 py-2 text-sm font-bold text-erp-text transition hover:border-erp hover:text-erp-dark">Clear</button>
                <button type="submit"
                    class="rounded-lg border border-erp bg-erp px-6 py-2 text-sm font-bold text-white transition hover:bg-erp-dark">Search</button>
            </div>
        </form>
    </section>

    {{-- List --}}
    <section class="rounded-lg border border-erp-line bg-white shadow-sm">
        <div class="flex flex-col gap-3 border-b border-erp-line px-4 py-4 sm:px-5 lg:flex-row lg:items-center lg:justify-between">
            <div class="grid grid-cols-2 rounded-lg border border-erp-line bg-erp-soft p-1 sm:inline-flex sm:self-start">
                <button type="button" wire:click="setStatus(1)"
                    class="rounded-md px-4 py-2 text-sm font-bold {{ $status == 1 ? 'bg-white text-erp-ink shadow-sm' : 'text-erp-mute' }}">Active</button>
                <button type="button" wire:click="setStatus(2)"
                    class="rounded-md px-4 py-2 text-sm font-bold {{ $status == 2 ? 'bg-white text-erp-ink shadow-sm' : 'text-erp-mute' }}">In-Active</button>
            </div>
            <div class="flex flex-wrap items-center gap-2 sm:gap-3">
                <label class="flex items-center gap-2 text-sm text-erp-mute">
                    Show
                    <select wire:model.live="pageNo" class="no-select2 h-10 rounded-lg border-erp-line text-sm shadow-sm focus:border-erp focus:ring-erp">
                        <option value="10">10</option>
                        <option value="25">25</option>
                        <option value="50">50</option>
                        <option value="100">100</option>
                    </select>
                </label>
                <button type="button" onclick="customerListExport('customers-report-pdf')"
                    class="flex-1 rounded-lg border border-rose-200 bg-rose-50 px-4 py-2 text-sm font-bold text-rose-700 transition hover:bg-rose-100 sm:flex-none">PDF</button>
                <button type="button" onclick="customerListExport('export-customer-balance')"
                    class="flex-1 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-2 text-sm font-bold text-emerald-700 transition hover:bg-emerald-100 sm:flex-none">Excel</button>
                @if (session('company_id') == 74)
                    <a href="{{ url('export-customers-merged-by-mobile') }}" title="Merge duplicate mobiles and list order branches"
                        class="w-full rounded-lg border border-sky-200 bg-sky-50 px-4 py-2 text-center text-sm font-bold text-sky-700 transition hover:bg-sky-100 sm:w-auto">Download All Customers</a>
                @endif
            </div>
        </div>

        <div wire:loading.delay class="px-5 py-4 text-sm font-semibold text-erp-mute">Loading...</div>

        {{-- Mobile / tablet: cards --}}
        <div wire:loading.delay.class="opacity-50" class="grid md:grid-cols-2 xl:hidden">
            @forelse ($customers as $value)
                <div wire:key="customer-card-{{ $value->id }}" class="border-b border-erp-line px-4 py-4 sm:px-5 md:odd:border-r">
                    <div class="flex items-start gap-3">
                        <img class="h-11 w-11 shrink-0 overflow-hidden rounded-lg bg-erp-soft object-cover text-[0px] ring-1 ring-erp-line"
                            src="{{ asset('storage/images/customers/' . (!empty($value->image) ? $value->image : 'placeholder.jpg')) }}"
                            alt="{{ $value->name }}">
                        <div class="min-w-0 flex-1">
                            <div class="flex items-start justify-between gap-2">
                                <div class="break-words font-bold text-erp-ink">{{ $value->name }}</div>
                                <div class="shrink-0 text-right text-sm font-semibold {{ $value->balance > 0 ? 'text-rose-700' : 'text-erp-text' }}">{{ number_format($value->balance, 2) }}</div>
                            </div>
                            <dl class="mt-2 grid grid-cols-2 gap-x-3 gap-y-1 text-xs">
                                <div class="min-w-0"><dt class="text-erp-mute">Mobile</dt><dd class="break-all text-erp-text">{{ $value->mobile ?: '-' }}</dd></div>
                                <div class="min-w-0"><dt class="text-erp-mute">CNIC</dt><dd class="break-all text-erp-text">{{ $value->nic ?: '-' }}</dd></div>
                                <div class="min-w-0"><dt class="text-erp-mute">Membership</dt><dd class="break-all text-erp-text">{{ $value->membership_card_no ?: '-' }}</dd></div>
                                @if (session('roleId') == 2)
                                    <div class="min-w-0"><dt class="text-erp-mute">Branch</dt><dd class="break-words text-erp-text">{{ $value->userauthorization->branch->branch_name ?? '-' }}</dd></div>
                                @endif
                            </dl>
                        </div>
                    </div>
                    <div class="mt-3 grid grid-cols-3 gap-2 sm:grid-cols-5 md:grid-cols-3">
                        @if ($status == 1)
                            <a href="{{ url('/discount-panel') }}/{{ $value->slug }}" class="rounded-lg border border-emerald-200 bg-emerald-50 px-2 py-2 text-center text-xs font-bold text-emerald-700">Discount</a>
                            <a href="{{ url('/ledgerDetails') }}/{{ $value->slug }}" class="rounded-lg border border-sky-200 bg-sky-50 px-2 py-2 text-center text-xs font-bold text-sky-700">Ledger</a>
                            <a href="{{ url('/editcustomers') }}/{{ $value->slug }}" class="rounded-lg border border-amber-200 bg-amber-50 px-2 py-2 text-center text-xs font-bold text-amber-700">Edit</a>
                            <a href="{{ url('get-customer-receipts', $value->slug) }}" class="rounded-lg border border-slate-200 bg-slate-50 px-2 py-2 text-center text-xs font-bold text-slate-700">Invoices</a>
                            <button type="button" onclick="customerListRemove('{{ $value->id }}')" class="rounded-lg border border-rose-200 bg-rose-50 px-2 py-2 text-xs font-bold text-rose-700">Delete</button>
                        @else
                            <button type="button" onclick="customerListActivate('{{ $value->id }}')" class="col-span-3 rounded-lg border border-emerald-200 bg-emerald-50 px-2 py-2 text-xs font-bold text-emerald-700 sm:col-span-2 md:col-span-3">Activate</button>
                        @endif
                    </div>
                </div>
            @empty
                <div class="px-4 py-8 text-center text-sm text-erp-mute md:col-span-2">No customers found.</div>
            @endforelse
        </div>

        {{-- Desktop: table --}}
        <div wire:loading.delay.class="opacity-50" class="hidden overflow-x-auto xl:block">
            <table class="min-w-full divide-y divide-erp-line text-sm">
                <thead class="bg-erp-soft">
                    <tr class="text-left text-xs font-bold uppercase tracking-[0.12em] text-erp-mute">
                        <th class="px-5 py-3">Customer</th>
                        @if (session('roleId') == 2)
                            <th class="px-5 py-3">Branch</th>
                        @endif
                        <th class="px-5 py-3">Balance</th>
                        <th class="px-5 py-3">Mobile</th>
                        <th class="px-5 py-3">CNIC</th>
                        <th class="px-5 py-3">Membership</th>
                        <th class="px-5 py-3 text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-erp-line">
                    @forelse ($customers as $value)
                        <tr wire:key="customer-{{ $value->id }}">
                            <td class="px-5 py-3">
                                <div class="flex items-center gap-3">
                                    <img class="h-11 w-11 shrink-0 overflow-hidden rounded-lg bg-erp-soft object-cover text-[0px] ring-1 ring-erp-line"
                                        src="{{ asset('storage/images/customers/' . (!empty($value->image) ? $value->image : 'placeholder.jpg')) }}"
                                        alt="{{ $value->name }}">
                                    <div class="font-bold text-erp-ink">{{ $value->name }}</div>
                                </div>
                            </td>
                            @if (session('roleId') == 2)
                                <td class="px-5 py-3 text-erp-text">{{ $value->userauthorization->branch->branch_name ?? '' }}</td>
                            @endif
                            <td class="px-5 py-3 font-semibold {{ $value->balance > 0 ? 'text-rose-700' : 'text-erp-text' }}">{{ number_format($value->balance, 2) }}</td>
                            <td class="px-5 py-3 text-erp-text">{{ $value->mobile }}</td>
                            <td class="px-5 py-3 text-erp-text">{{ $value->nic ?: '-' }}</td>
                            <td class="px-5 py-3 text-erp-text">{{ $value->membership_card_no ?: '-' }}</td>
                            <td class="px-5 py-3 text-right">
                                <div class="flex flex-nowrap items-center justify-end gap-2 whitespace-nowrap">
                                    @if ($status == 1)
                                        <a href="{{ url('/discount-panel') }}/{{ $value->slug }}" class="rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-1.5 text-xs font-bold text-emerald-700">Discount</a>
                                        <a href="{{ url('/ledgerDetails') }}/{{ $value->slug }}" class="rounded-lg border border-sky-200 bg-sky-50 px-3 py-1.5 text-xs font-bold text-sky-700">Ledger</a>
                                        <a href="{{ url('/editcustomers') }}/{{ $value->slug }}" class="rounded-lg border border-amber-200 bg-amber-50 px-3 py-1.5 text-xs font-bold text-amber-700">Edit</a>
                                        <a href="{{ url('get-customer-receipts', $value->slug) }}" class="rounded-lg border border-slate-200 bg-slate-50 px-3 py-1.5 text-xs font-bold text-slate-700">Invoices</a>
                                        <button type="button" onclick="customerListRemove('{{ $value->id }}')" class="rounded-lg border border-rose-200 bg-rose-50 px-3 py-1.5 text-xs font-bold text-rose-700">Delete</button>
                                    @else
                                        <button type="button" onclick="customerListActivate('{{ $value->id }}')" class="rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-1.5 text-xs font-bold text-emerald-700">Activate</button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-5 py-8 text-center text-sm text-erp-mute">No customers found.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($customers->hasPages())
            <div class="border-t border-erp-line px-4 py-4 sm:px-5">
                {{ $customers->links('livewire::tailwind') }}
            </div>
        @endif
    </section>
</div>

@script
    <script>
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '{{ csrf_token() }}';

        window.customerListExport = function (path) {
            const params = new URLSearchParams({
                branch: $wire.branch || '',
                name: $wire.name || '',
                contact: $wire.contact || '',
                membership: $wire.membership || '',
            });
            window.open("{{ url('/') }}/" + path + "?" + params.toString());
        };

        window.customerListRemove = function (id) {
            if (!confirm('Do you want to remove this customer?')) return;
            fetch("{{ url('/inactivecustomer') }}", {
                method: 'PUT',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken },
                body: JSON.stringify({ id: id })
            }).then(res => res.text()).then(() => $wire.$refresh());
        };

        window.customerListActivate = function (id) {
            if (!confirm('Do you want to activate this customer?')) return;
            fetch("{{ url('active-customer') }}", {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken },
                body: JSON.stringify({ id: id })
            }).then(res => res.text()).then(() => $wire.$refresh());
        };
    </script>
@endscript
