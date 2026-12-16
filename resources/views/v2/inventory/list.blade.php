@extends('layouts.master-tailwind')

@section('title', 'Inventory')
@section('page_title', 'Inventory')
@section('page_subtitle', 'Manage products, prices, stock visibility, website links, vendors, tags, barcodes, and catalogue exports.')

@section('content')
    @include('partials.expiry-alert')
    @php
        $query = request()->query();
        $selectedIds = [];
        $activeCount = $inventories->where('status', 1)->count();
        $inactiveMode = request()->boolean('inactive');
        $nonStockMode = request()->boolean('nonstock');
    @endphp

    <div class="space-y-6">
        <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <div class="rounded-lg border border-erp-line bg-white p-5 shadow-sm">
                <div class="text-xs font-bold uppercase tracking-[0.16em] text-erp-mute">Total Matches</div>
                <div class="mt-4 text-3xl font-black text-erp-ink">{{ number_format($inventories->total()) }}</div>
                <p class="mt-2 text-sm text-erp-mute">Products matching current filters</p>
            </div>
            <div class="rounded-lg border border-erp-line bg-white p-5 shadow-sm">
                <div class="text-xs font-bold uppercase tracking-[0.16em] text-erp-mute">Visible Rows</div>
                <div class="mt-4 text-3xl font-black text-erp-ink">{{ number_format($inventories->count()) }}</div>
                <p class="mt-2 text-sm text-erp-mute">Showing on this page</p>
            </div>
            <div class="rounded-lg border border-erp-line bg-white p-5 shadow-sm">
                <div class="text-xs font-bold uppercase tracking-[0.16em] text-erp-mute">Mode</div>
                <div class="mt-4 text-xl font-black text-erp-ink">{{ $inactiveMode ? 'Inactive' : ($nonStockMode ? 'Non-stock' : 'Active') }}</div>
                <p class="mt-2 text-sm text-erp-mute">Current product scope</p>
            </div>
            <a href="{{ route('create-invent') }}" class="flex rounded-lg border border-erp bg-erp p-5 text-white shadow-sm transition hover:bg-erp-dark">
                <div class="self-end">
                    <div class="text-xs font-bold uppercase tracking-[0.16em] text-white/70">Action</div>
                    <div class="mt-4 text-xl font-black">Create Inventory</div>
                    <p class="mt-2 text-sm text-white/75">Add a catalogue item</p>
                </div>
            </a>
        </section>

        <section class="rounded-lg border border-erp-line bg-white shadow-sm">
            <div class="border-b border-erp-line px-5 py-4">
                <div class="flex flex-col gap-4 xl:flex-row xl:items-end xl:justify-between">
                    <div>
                        <h2 class="text-base font-bold text-erp-ink">Import and Export</h2>
                        <p class="mt-1 text-sm text-erp-mute">Upload inventory CSV / Excel files (checked before anything is saved) or export the current price sheet.</p>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <a href="{{ url('get-sample-csv') }}" class="rounded-lg border border-erp-line px-4 py-2 text-sm font-bold text-erp-text transition hover:border-erp hover:text-erp-dark">Download Sample</a>
                        <a target="_blank" href="{{ url('get-export-csv-for-retail-price') }}" class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-2 text-sm font-bold text-emerald-700 transition hover:bg-emerald-100">Export Excel</a>
                    </div>
                </div>
                <form method="POST" action="{{ url('uploadInventory') }}" enctype="multipart/form-data" class="mt-5 grid gap-3 lg:grid-cols-[minmax(0,1fr)_auto_auto] lg:items-end">
                    @csrf
                    <label class="block">
                        <span class="text-xs font-bold uppercase tracking-[0.14em] text-erp-mute">Inventory File</span>
                        <input type="file" name="file" class="mt-2 block w-full rounded-lg border border-erp-line bg-white text-sm text-erp-text file:mr-4 file:border-0 file:bg-erp file:px-4 file:py-2 file:text-sm file:font-bold file:text-white focus:border-erp focus:ring-erp">
                    </label>
                    <label class="inline-flex h-10 items-center gap-2 rounded-lg border border-erp-line px-3 text-sm font-bold text-erp-text">
                        <input type="checkbox" name="update" value="1" class="rounded border-erp-line text-erp focus:ring-erp">
                        Update retail price
                    </label>
                    <button type="submit" name="submit" value="Import" class="h-10 rounded-lg border border-erp bg-erp px-5 text-sm font-bold text-white transition hover:bg-erp-dark">Import</button>
                </form>
            </div>
        </section>

        <section class="rounded-lg border border-erp-line bg-white shadow-sm">
            <div class="border-b border-erp-line px-5 py-4">
                <form method="GET" action="{{ route('invent-list') }}" id="filterForm" class="space-y-4">
                    <div class="flex flex-col gap-4 xl:flex-row xl:items-end xl:justify-between">
                        <div>
                            <h2 class="text-base font-bold text-erp-ink">Product Catalogue</h2>
                            <p class="mt-1 text-sm text-erp-mute">Search, update, link, deactivate, clone, sync, or open product builders.</p>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <label class="inline-flex h-10 cursor-pointer items-center gap-2 rounded-lg border border-erp-line px-3 text-sm font-bold text-erp-text">
                                <input type="checkbox" name="inactive" value="1" class="rounded border-erp-line text-erp focus:ring-erp" {{ $inactiveMode ? 'checked' : '' }} onchange="document.getElementById('filterForm').submit()">
                                Inactive
                            </label>
                            <label class="inline-flex h-10 cursor-pointer items-center gap-2 rounded-lg border border-erp-line px-3 text-sm font-bold text-erp-text">
                                <input type="checkbox" name="nonstock" value="1" class="rounded border-erp-line text-erp focus:ring-erp" {{ $nonStockMode ? 'checked' : '' }} onchange="document.getElementById('filterForm').submit()">
                                Non-stock
                            </label>
                            <a href="{{ route('invent-list') }}" class="inline-flex h-10 items-center rounded-lg border border-erp-line px-4 text-sm font-bold text-erp-text transition hover:border-erp hover:text-erp-dark">Clear</a>
                            @if ($soAllowed && !$inactiveMode)
                                <button type="button" id="stockOpeningAll" class="inline-flex h-10 items-center rounded-lg border border-amber-200 bg-amber-50 px-4 text-sm font-bold text-amber-800 transition hover:bg-amber-100" title="Stock opening for all non-stock items matching the current search">Stock Opening (non-stock)</button>
                            @endif
                            <button type="button" id="generateAllImages" class="inline-flex h-10 items-center rounded-lg border border-violet-200 bg-violet-50 px-4 text-sm font-bold text-violet-700 transition hover:bg-violet-100">Generate Missing Images</button>
                            <button type="button" id="bulkMenuButton" class="hidden h-10 rounded-lg border border-erp bg-erp px-4 text-sm font-bold text-white transition hover:bg-erp-dark">Bulk Actions</button>
                        </div>
                    </div>

                    <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-6">
                        <input type="text" name="code" value="{{ request('code') }}" placeholder="Item code" class="h-10 rounded-lg border-erp-line text-sm shadow-sm focus:border-erp focus:ring-erp">
                        <input type="text" name="name" value="{{ request('name') }}" placeholder="Product name" class="h-10 rounded-lg border-erp-line text-sm shadow-sm focus:border-erp focus:ring-erp">
                        <input type="text" name="rp" value="{{ request('rp') }}" placeholder="Retail price" class="h-10 rounded-lg border-erp-line text-sm shadow-sm focus:border-erp focus:ring-erp">
                        <select name="dept" id="deptFilter" data-placeholder="All departments" class="v2-select2 h-10 rounded-lg border-erp-line text-sm shadow-sm focus:border-erp focus:ring-erp">
                            <option value="">All departments</option>
                            @foreach ($department as $depart)
                                <option value="{{ $depart->department_id }}" {{ (string) request('dept') === (string) $depart->department_id ? 'selected' : '' }}>{{ $depart->department_name }}</option>
                            @endforeach
                        </select>
                        <select name="sdept" id="subDeptFilter" data-placeholder="All sub-departments" class="v2-select2 h-10 rounded-lg border-erp-line text-sm shadow-sm focus:border-erp focus:ring-erp">
                            <option value="">All sub-departments</option>
                        </select>
                        <select name="ref" data-placeholder="All references" class="v2-select2 h-10 rounded-lg border-erp-line text-sm shadow-sm focus:border-erp focus:ring-erp">
                            <option value="">All references</option>
                            @foreach ($references as $reference)
                                <option value="{{ $reference->refrerence }}" {{ request('ref') === $reference->refrerence ? 'selected' : '' }}>{{ $reference->refrerence }}</option>
                            @endforeach
                        </select>
                        @if (count($baBranches ?? []) > 1)
                            <select name="ba_branch" data-placeholder="POS off in branch" class="v2-select2 h-10 rounded-lg border-erp-line text-sm shadow-sm focus:border-erp focus:ring-erp">
                                <option value="">POS off in branch: any</option>
                                @foreach ($baBranches as $baId => $baName)
                                    <option value="{{ $baId }}" {{ (string) request('ba_branch') === (string) $baId ? 'selected' : '' }}>POS off in {{ $baName }}</option>
                                @endforeach
                            </select>
                        @endif
                    </div>
                    <div class="flex justify-end">
                        <button type="submit" class="rounded-lg border border-erp bg-erp px-5 py-2 text-sm font-bold text-white transition hover:bg-erp-dark">Search</button>
                    </div>
                </form>
            </div>

            <div id="bulkPanel" class="hidden border-b border-erp-line bg-slate-50 px-5 py-3">
                <div class="flex flex-wrap items-center gap-2">
                    <span id="selectedCount" class="mr-2 text-sm font-bold text-erp-ink">0 selected</span>
                    <button type="button" data-bulk="website" class="bulk-action rounded-lg border border-erp-line bg-white px-3 py-2 text-xs font-bold text-erp-text hover:border-erp">Link Website</button>
                    <button type="button" data-bulk="unlinkWebsite" class="bulk-action rounded-lg border border-erp-line bg-white px-3 py-2 text-xs font-bold text-erp-text hover:border-erp">Unlink Website</button>
                    @if ($soAllowed)
                        <button type="button" data-bulk="stockOpening" class="bulk-action rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs font-bold text-amber-800 hover:bg-amber-100">Stock Opening</button>
                    @endif
                    @if ($wtReady)
                        <button type="button" data-bulk="websiteTiming" class="bulk-action rounded-lg border border-erp-line bg-white px-3 py-2 text-xs font-bold text-erp-text hover:border-erp">Website Timing</button>
                    @endif
                    <button type="button" data-bulk="brand" class="bulk-action rounded-lg border border-erp-line bg-white px-3 py-2 text-xs font-bold text-erp-text hover:border-erp">Link Brand</button>
                    <button type="button" data-bulk="tags" class="bulk-action rounded-lg border border-erp-line bg-white px-3 py-2 text-xs font-bold text-erp-text hover:border-erp">Link Tags</button>
                    <button type="button" data-bulk="department" class="bulk-action rounded-lg border border-erp-line bg-white px-3 py-2 text-xs font-bold text-erp-text hover:border-erp">Department</button>
                    <button type="button" data-bulk="subdepartment" class="bulk-action rounded-lg border border-erp-line bg-white px-3 py-2 text-xs font-bold text-erp-text hover:border-erp">Sub-Department</button>
                    <button type="button" data-bulk="uom" class="bulk-action rounded-lg border border-erp-line bg-white px-3 py-2 text-xs font-bold text-erp-text hover:border-erp">UOM</button>
                    <button type="button" data-bulk="tax" class="bulk-action rounded-lg border border-erp-line bg-white px-3 py-2 text-xs font-bold text-erp-text hover:border-erp">Tax</button>
                    <button type="button" data-bulk="price" class="bulk-action rounded-lg border border-erp-line bg-white px-3 py-2 text-xs font-bold text-erp-text hover:border-erp">Price</button>
                    @if (count($baBranches ?? []) > 1)
                        <button type="button" data-bulk="branchAvailability" class="bulk-action rounded-lg border border-erp-line bg-white px-3 py-2 text-xs font-bold text-erp-text hover:border-erp">Branch Availability</button>
                    @endif
                    <button type="button" data-bulk="images" class="bulk-action rounded-lg border border-violet-200 bg-violet-50 px-3 py-2 text-xs font-bold text-violet-700 hover:bg-violet-100">Generate Images</button>
                    <button type="button" data-bulk="sunmi" class="bulk-action rounded-lg border border-sky-200 bg-sky-50 px-3 py-2 text-xs font-bold text-sky-700 hover:bg-sky-100">Sunmi ESL</button>
                    <button type="button" data-bulk="activate" class="bulk-action rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-xs font-bold text-emerald-700 hover:bg-emerald-100">Activate</button>
                    @if (session('roleId') == 2)
                        <button type="button" data-bulk="inactive" class="bulk-action rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs font-bold text-amber-700 hover:bg-amber-100">Inactive</button>
                    @endif
                    @if (session('roleId') == 1)
                        <button type="button" data-bulk="delete" class="bulk-action rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-xs font-bold text-rose-700 hover:bg-rose-100">Delete</button>
                    @endif
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-sm">
                    <thead class="text-xs uppercase tracking-[0.14em] text-erp-mute">
                        <tr>
                            <th class="px-4 py-3 text-left font-bold"><input type="checkbox" id="selectAll" class="rounded border-erp-line text-erp focus:ring-erp"></th>
                            <th class="px-4 py-3 text-left font-bold">Product</th>
                            <th class="px-4 py-3 text-left font-bold">Department</th>
                            <th class="px-4 py-3 text-right font-bold">Prices</th>
                            <th class="px-4 py-3 text-right font-bold">Stock</th>
                            <th class="px-4 py-3 text-left font-bold">Channels</th>
                            <th class="px-4 py-3 text-right font-bold">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($inventories as $item)
                            @php
                                $imageUrl = Custom_Helper::getProductImageUrl($item);
                                $tags = collect(explode(',', $item->tags ?? ''))->map(fn ($tag) => trim($tag))->filter();
                            @endphp
                            <tr class="group bg-white transition hover:bg-emerald-50/40">
                                <td class="px-4 py-3 align-top">
                                    <input type="checkbox" class="row-check rounded border-erp-line text-erp focus:ring-erp" value="{{ $item->id }}">
                                </td>
                                <td class="px-4 py-3">
                                    <div class="flex min-w-[17rem] items-center gap-3">
                                        <a id="thumb-link-{{ $item->id }}" href="{{ $imageUrl }}" target="_blank" class="relative shrink-0">
                                            <img id="thumb-{{ $item->id }}" class="h-11 w-11 rounded-lg object-cover ring-1 ring-slate-200" src="{{ $imageUrl }}" alt="{{ $item->product_name }}">
                                            <span class="absolute -bottom-0.5 -right-0.5 h-3.5 w-3.5 rounded-full border-2 border-white {{ is_null($item->stock) ? 'bg-slate-300' : (($item->stock ?? 0) > 0 ? 'bg-emerald-500' : 'bg-rose-500') }}"></span>
                                        </a>
                                        <div class="min-w-0">
                                            <div class="truncate font-bold text-erp-ink">{{ $item->product_name }}</div>
                                            <div class="mt-1 text-xs font-bold uppercase tracking-[0.12em] text-erp-mute">{{ $item->item_code }}</div>
                                            <div class="mt-1.5 flex flex-wrap gap-1">
                                                @foreach ($tags as $tag)
                                                    <span class="rounded-md bg-rose-50 px-2 py-1 text-xs font-bold text-rose-700 ring-1 ring-rose-200">{{ $tag }}</span>
                                                @endforeach
                                                @if (!empty($item->website_name))
                                                    <span id="web-badge-{{ $item->id }}" class="rounded-md bg-sky-50 px-2 py-0.5 text-xs font-bold text-sky-700 ring-1 ring-sky-200" data-name="{{ $item->website_name }}">{{ $item->website_name }}</span>
                                                @elseif (!empty($item->website_hidden_name))
                                                    <span id="web-badge-{{ $item->id }}" class="rounded-md bg-slate-100 px-2 py-0.5 text-xs font-bold text-slate-500 ring-1 ring-slate-200" data-name="{{ $item->website_hidden_name }}" title="Linked, hidden on website">{{ $item->website_hidden_name }} · hidden</span>
                                                @endif
                                                @if ($wsReady && (!empty($item->website_name) || !empty($item->website_hidden_name)))
                                                    {{-- Website Stock In / Out: website pe dikhta hai magar Add to Cart band --}}
                                                    <span id="ws-badge-{{ $item->id }}" class="{{ isset($wsOut[$item->id]) ? '' : 'hidden ' }}rounded-md bg-rose-50 px-2 py-0.5 text-xs font-bold text-rose-700 ring-1 ring-rose-200" title="Shows on the website as out of stock; customers cannot order it">Out of stock</span>
                                                @endif
                                                @if (!empty($wtSummaries[$item->id]))
                                                    {{-- website timing: 4 = abhi waqt ke bahar (website pe nahi) --}}
                                                    @php $wtOff = (int) ($item->website_link_status ?? 0) === 4; @endphp
                                                    <span class="rounded-md px-2 py-0.5 text-xs font-bold ring-1 {{ $wtOff ? 'bg-slate-100 text-slate-500 ring-slate-200' : 'bg-emerald-50 text-emerald-700 ring-emerald-200' }}" title="Website timing{{ $wtOff ? ' (off right now)' : '' }}&#10;{{ $wtSummaries[$item->id]['title'] }}">{{ $wtOff ? 'Off now' : 'Timing' }} · {{ $wtSummaries[$item->id]['text'] }}</span>
                                                @endif
                                                @if (!empty($baCounts[$item->id]))
                                                    <span class="rounded-md bg-amber-50 px-2 py-0.5 text-xs font-bold text-amber-700 ring-1 ring-amber-200" title="POS branches where this product is on">POS {{ count($baBranches) - $baCounts[$item->id] }} / {{ count($baBranches) }} branches</span>
                                                @endif
                                            </div>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="inline-flex rounded-md bg-indigo-50 px-2 py-0.5 text-xs font-bold text-indigo-700 ring-1 ring-indigo-200">{{ $item->department_name ?? '-' }}</div>
                                    <div class="mt-1 text-sm font-semibold text-erp-text">{{ $item->sub_depart_name ?? '-' }}</div>
                                    <div class="text-xs text-erp-mute">Priority {{ $item->priority ?? 0 }}</div>
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <div class="text-base font-black text-erp-ink">{{ number_format((float) $item->retail_price, 2) }}</div>
                                    <div class="text-xs font-semibold text-erp-mute">Retail</div>
                                    <div class="mt-1 space-y-0.5 text-xs text-erp-mute">
                                        <div>Act <span class="font-semibold text-erp-text">{{ number_format((float) $item->actual_price, 2) }}</span></div>
                                        <div>Wh <span class="font-semibold text-erp-text">{{ number_format((float) $item->wholesale_price, 2) }}</span></div>
                                        <div>On <span class="font-semibold text-erp-text">{{ number_format((float) $item->online_price, 2) }}</span></div>
                                    </div>
                                </td>
                                <td class="px-4 py-3 text-right">
                                    @if (is_null($item->stock))
                                        {{-- koi stock entry nahi (in branches me kabhi stock nahi aaya) --}}
                                        <div class="inline-flex min-w-[5rem] justify-center rounded-md bg-slate-100 px-2.5 py-1.5 text-xs font-bold uppercase tracking-wider text-slate-500 ring-1 ring-slate-200" title="No stock entry for this product in your branches">Non-stock</div>
                                    @else
                                        <div class="inline-flex min-w-[5rem] justify-center rounded-md {{ ($item->stock ?? 0) > 0 ? 'bg-emerald-50 text-emerald-700 ring-emerald-200' : 'bg-rose-50 text-rose-700 ring-rose-200' }} px-2.5 py-1.5 font-black ring-1">
                                            {{ number_format((float) ($item->stock ?? 0), 2) }}
                                        </div>
                                    @endif
                                    @php $uomRate = \App\Helpers\custom_helper::uomRateLabel($item->weight_qty ?? 0, $item->name ?? '', $item->cuom_name ?? null, $item->weight_qty2 ?? null, $item->cuom2_name ?? null, $item->pack_qty ?? null, $item->pack_uom_name ?? null); @endphp
                                    <div class="mt-1 text-xs text-erp-mute">{{ $item->name ?? '-' }}@if ($uomRate) ({{ $uomRate }})@endif</div>
                                    @if ($uomRate)
                                        <div class="text-xs font-semibold text-erp-text">{{ \App\Helpers\custom_helper::formatUomQty($item->stock ?? 0, $item->weight_qty, $item->name, $item->cuom_name, $item->weight_qty2 ?? null, $item->cuom2_name ?? null, $item->pack_qty ?? null, $item->pack_uom_name ?? null) }}</div>
                                    @endif
                                    <div class="text-xs text-erp-mute">GST {{ number_format((float) ($item->tax_rate ?? 0), 2) }}%</div>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="flex items-center gap-3">
                                        <label class="flex cursor-pointer flex-col items-center gap-1" title="Show on POS">
                                            <span class="text-[10px] font-bold uppercase tracking-wider text-erp-mute">POS</span>
                                            <span class="relative inline-flex">
                                                <input type="checkbox" class="status-toggle peer sr-only" data-id="{{ $item->id }}" data-column="pos" {{ ($item->isPos ?? 0) == 1 ? 'checked' : '' }}>
                                                <span class="block h-5 w-9 rounded-full bg-slate-300 transition-colors duration-200 peer-checked:bg-erp after:absolute after:left-[2px] after:top-[2px] after:block after:h-4 after:w-4 after:rounded-full after:bg-white after:shadow after:transition-transform after:duration-200 peer-checked:after:translate-x-4"></span>
                                            </span>
                                        </label>
                                        <label class="flex cursor-pointer flex-col items-center gap-1" title="Show online">
                                            <span class="text-[10px] font-bold uppercase tracking-wider text-erp-mute">Online</span>
                                            <span class="relative inline-flex">
                                                <input type="checkbox" class="status-toggle peer sr-only" data-id="{{ $item->id }}" data-column="online" {{ ($item->isOnline ?? 0) == 1 ? 'checked' : '' }}>
                                                <span class="block h-5 w-9 rounded-full bg-slate-300 transition-colors duration-200 peer-checked:bg-erp after:absolute after:left-[2px] after:top-[2px] after:block after:h-4 after:w-4 after:rounded-full after:bg-white after:shadow after:transition-transform after:duration-200 peer-checked:after:translate-x-4"></span>
                                            </span>
                                        </label>
                                        @if (!empty($item->website_name) || !empty($item->website_hidden_name))
                                            {{-- sirf website se linked product: off = link rehta hai, website pe nahi dikhta --}}
                                            <label class="flex cursor-pointer flex-col items-center gap-1" title="Show on website ({{ $item->website_name ?: $item->website_hidden_name }}) — off = hidden, link stays">
                                                <span class="text-[10px] font-bold uppercase tracking-wider text-erp-mute">Website</span>
                                                <span class="relative inline-flex">
                                                    <input type="checkbox" class="website-toggle peer sr-only" data-id="{{ $item->id }}" {{ !empty($item->website_name) ? 'checked' : '' }}>
                                                    <span class="block h-5 w-9 rounded-full bg-slate-300 transition-colors duration-200 peer-checked:bg-sky-500 after:absolute after:left-[2px] after:top-[2px] after:block after:h-4 after:w-4 after:rounded-full after:bg-white after:shadow after:transition-transform after:duration-200 peer-checked:after:translate-x-4"></span>
                                                </span>
                                            </label>
                                            @if ($wsReady)
                                                {{-- Website Stock In / Out: off = website pe "Out of stock" (dikhta rahe, order nahi) — company ki saari websites --}}
                                                <label class="flex cursor-pointer flex-col items-center gap-1" title="In stock on website — off = shows as out of stock, cannot be ordered">
                                                    <span class="text-[10px] font-bold uppercase tracking-wider text-erp-mute">In stock</span>
                                                    <span class="relative inline-flex">
                                                        <input type="checkbox" class="website-stock-toggle peer sr-only" data-id="{{ $item->id }}" {{ isset($wsOut[$item->id]) ? '' : 'checked' }}>
                                                        <span class="block h-5 w-9 rounded-full bg-slate-300 transition-colors duration-200 peer-checked:bg-emerald-500 after:absolute after:left-[2px] after:top-[2px] after:block after:h-4 after:w-4 after:rounded-full after:bg-white after:shadow after:transition-transform after:duration-200 peer-checked:after:translate-x-4"></span>
                                                    </span>
                                                </label>
                                            @endif
                                        @endif
                                        <label class="flex cursor-pointer flex-col items-center gap-1" title="Hide item">
                                            <span class="text-[10px] font-bold uppercase tracking-wider text-erp-mute">Hidden</span>
                                            <span class="relative inline-flex">
                                                <input type="checkbox" class="status-toggle peer sr-only" data-id="{{ $item->id }}" data-column="hide" {{ ($item->isHide ?? 0) == 1 ? 'checked' : '' }}>
                                                <span class="block h-5 w-9 rounded-full bg-slate-300 transition-colors duration-200 peer-checked:bg-rose-500 after:absolute after:left-[2px] after:top-[2px] after:block after:h-4 after:w-4 after:rounded-full after:bg-white after:shadow after:transition-transform after:duration-200 peer-checked:after:translate-x-4"></span>
                                            </span>
                                        </label>
                                    </div>
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <div class="flex flex-wrap justify-end gap-2">
                                        <a href="{{ url('edit-invent/' . $item->slug) }}" target="_blank" class="rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs font-bold text-amber-700 transition hover:bg-amber-100">Edit</a>
                                        <button type="button" class="rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-bold text-erp-text transition hover:border-erp" data-action-menu="{{ $item->id }}">More</button>
                                    </div>
                                    {{-- fixed, not in flow: in the cell it stretched the row and took the whole column width --}}
                                    <div id="menu-{{ $item->id }}" class="action-menu fixed z-50 hidden max-h-[70vh] w-56 overflow-y-auto rounded-lg border border-erp-line bg-white p-1.5 text-left shadow-menu">
                                        <a href="{{ url('/inventory/' . $item->id . '/deal-products') }}" class="block rounded-md px-3 py-2 text-xs font-bold text-erp-text hover:bg-slate-50">{{ $item->is_deal == 1 ? 'View Deal' : 'Create Deal' }}</a>
                                        <a href="{{ url('/inventory/' . $item->id . '/variable-products') }}" class="block rounded-md px-3 py-2 text-xs font-bold text-erp-text hover:bg-slate-50">{{ $item->pos_product_count != 0 ? 'View variable products' : 'Create variable products' }}</a>
                                        <a href="{{ url('/inventory/' . $item->id . '/variable-products' . (($item->addon_product ?? 0) != 0 ? '/?#addonTab' : '')) }}" class="block rounded-md px-3 py-2 text-xs font-bold text-erp-text hover:bg-slate-50">{{ ($item->addon_product ?? 0) != 0 ? 'View addon products' : 'Create addon products' }}</a>
                                        <button type="button" class="block w-full rounded-md px-3 py-2 text-left text-xs font-bold text-erp-text hover:bg-slate-50" onclick="openBarcode(@js($item->item_code), @js($item->product_name), @js($item->retail_price))">Print Barcode</button>
                                        @if ($soAllowed)
                                            <button type="button" class="block w-full rounded-md px-3 py-2 text-left text-xs font-bold text-erp-text hover:bg-slate-50" onclick="openStockOpening(['{{ $item->id }}'], @js($item->product_name))">Stock Opening</button>
                                        @endif
                                        <button type="button" class="block w-full rounded-md px-3 py-2 text-left text-xs font-bold text-erp-text hover:bg-slate-50" onclick="openVendorAssign('{{ $item->id }}')">Assign Vendors</button>
                                        @if ($item->website_id != '')
                                            <button type="button" class="block w-full rounded-md px-3 py-2 text-left text-xs font-bold text-erp-text hover:bg-slate-50" onclick="unlinkWebsite('{{ $item->id }}', '{{ $item->website_id }}')">Unlink Website</button>
                                        @elseif (!empty($item->website_hidden_id))
                                            <button type="button" class="block w-full rounded-md px-3 py-2 text-left text-xs font-bold text-erp-text hover:bg-slate-50" onclick="unlinkWebsite('{{ $item->id }}', '{{ $item->website_hidden_id }}')">Unlink Website</button>
                                        @endif
                                        @if ($wtReady && ($item->website_id != '' || !empty($item->website_hidden_id)))
                                            <button type="button" class="block w-full rounded-md px-3 py-2 text-left text-xs font-bold text-erp-text hover:bg-slate-50" onclick="openWebsiteTiming(['{{ $item->id }}'], @js($item->product_name))">Website Timing</button>
                                        @endif
                                        <button type="button" class="block w-full rounded-md px-3 py-2 text-left text-xs font-bold text-erp-text hover:bg-slate-50" onclick="openUnlinkTags('{{ $item->id }}')">Unlink Tags</button>
                                        <button type="button" class="block w-full rounded-md px-3 py-2 text-left text-xs font-bold text-erp-text hover:bg-slate-50" onclick="generateSingleImage('{{ $item->id }}', this)">Generate Image</button>
                                        <button type="button" class="block w-full rounded-md px-3 py-2 text-left text-xs font-bold text-erp-text hover:bg-slate-50" onclick="cloneProduct('{{ $item->id }}', @js($item->product_name))">Clone Product</button>
                                        <button type="button" class="block w-full rounded-md px-3 py-2 text-left text-xs font-bold text-erp-text hover:bg-slate-50" onclick="syncShopify('{{ $item->id }}')">Sync Shopify</button>
                                        <button type="button" class="block w-full rounded-md px-3 py-2 text-left text-xs font-bold text-rose-700 hover:bg-rose-50" onclick="deleteProduct('{{ $item->id }}')">Inactive</button>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-5 py-14 text-center">
                                    <div class="font-bold text-erp-ink">No inventory found</div>
                                    <p class="mt-2 text-sm text-erp-mute">Change filters or create a new inventory item.</p>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="flex flex-col gap-3 border-t border-erp-line px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
                <div class="text-sm text-erp-mute">
                    Showing {{ $inventories->firstItem() ?? 0 }} to {{ $inventories->lastItem() ?? 0 }} of {{ $inventories->total() }} products
                </div>
                <div class="flex gap-2">
                    @if ($inventories->onFirstPage())
                        <span class="rounded-lg border border-slate-200 px-3 py-2 text-sm font-semibold text-slate-300">Previous</span>
                    @else
                        <a href="{{ $inventories->previousPageUrl() }}" class="rounded-lg border border-erp-line px-3 py-2 text-sm font-semibold text-erp-text transition hover:border-erp hover:text-erp-dark">Previous</a>
                    @endif

                    @if ($inventories->hasMorePages())
                        <a href="{{ $inventories->nextPageUrl() }}" class="rounded-lg border border-erp-line px-3 py-2 text-sm font-semibold text-erp-text transition hover:border-erp hover:text-erp-dark">Next</a>
                    @else
                        <span class="rounded-lg border border-slate-200 px-3 py-2 text-sm font-semibold text-slate-300">Next</span>
                    @endif
                </div>
            </div>
        </section>
    </div>

    <div id="modalBackdrop" class="fixed inset-0 z-40 hidden bg-slate-900/50"></div>
    <div id="genericModal" class="fixed left-1/2 top-1/2 z-50 hidden w-[calc(100%-2rem)] max-w-lg -translate-x-1/2 -translate-y-1/2 rounded-lg border border-erp-line bg-white shadow-menu">
        <div class="flex items-center justify-between border-b border-erp-line px-5 py-4">
            <h3 id="modalTitle" class="text-base font-bold text-erp-ink">Action</h3>
            <button type="button" class="text-erp-mute hover:text-erp-ink" onclick="closeModal()">Close</button>
        </div>
        <div id="modalBody" class="space-y-4 px-5 py-4"></div>
        <div class="flex justify-end gap-2 border-t border-erp-line px-5 py-4">
            <button type="button" class="rounded-lg border border-erp-line px-4 py-2 text-sm font-bold text-erp-text" onclick="closeModal()">Cancel</button>
            <button type="button" id="modalSave" class="rounded-lg border border-erp bg-erp px-4 py-2 text-sm font-bold text-white">Save</button>
        </div>
    </div>

    <div id="imageProgressCard" class="fixed bottom-4 right-4 z-50 hidden w-[calc(100%-2rem)] max-w-xs rounded-lg border border-erp-line bg-white shadow-menu">
        <div class="flex items-start justify-between gap-2 border-b border-erp-line px-4 py-3">
            <div class="min-w-0">
                <h3 class="text-sm font-bold text-erp-ink">Generating Product Images</h3>
                <p id="imageProgressStatus" class="mt-0.5 text-xs text-erp-mute">Starting...</p>
            </div>
            <button type="button" id="imageProgressClose" class="hidden shrink-0 px-1 text-lg leading-none text-erp-mute hover:text-erp-ink" onclick="closeImageProgress()">&times;</button>
        </div>
        <div class="space-y-2 px-4 py-3">
            <div class="flex items-center justify-between text-xs font-bold text-erp-ink">
                <span><span id="imageProgressDone">0</span> of <span id="imageProgressTotal">0</span> done</span>
                <span class="text-rose-600"><span id="imageProgressFailed">0</span> failed</span>
            </div>
            <div class="h-1.5 w-full overflow-hidden rounded-full bg-slate-100">
                <div id="imageProgressBar" class="h-full w-0 rounded-full bg-violet-500 transition-[width]"></div>
            </div>
            <div id="imageProgressLog" class="max-h-24 space-y-0.5 overflow-y-auto text-[11px] text-rose-700"></div>
            <button type="button" id="imageProgressStop" class="w-full rounded-lg border border-erp-line px-3 py-1.5 text-xs font-bold text-erp-text transition hover:border-erp" onclick="stopImageGeneration()">Stop</button>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        const csrfToken = "{{ csrf_token() }}";
        const currentUrl = "{{ route('invent-list') }}";
        const departments = @json($department);
        const uoms = @json($uom);
        const websites = @json($websites);
        const brands = @json($brandList);
        const tags = @json($tagsList);
        const vendors = @json($vendors);
        let selectedIds = [];
        let modalSubmit = null;

        function selected() {
            return Array.from(document.querySelectorAll('.row-check:checked')).map(input => input.value);
        }

        function refreshSelection() {
            selectedIds = selected();
            document.getElementById('selectedCount').textContent = selectedIds.length + ' selected';
            document.getElementById('bulkPanel').classList.toggle('hidden', selectedIds.length === 0);
            document.getElementById('bulkMenuButton').classList.toggle('hidden', selectedIds.length === 0);
        }

        function post(url, data) {
            return fetch(url, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken },
                body: JSON.stringify(data)
            });
        }

        function optionList(items, valueKey, labelKey, selectedValue = '') {
            return items.map(item => `<option value="${item[valueKey]}" ${String(item[valueKey]) === String(selectedValue) ? 'selected' : ''}>${item[labelKey]}</option>`).join('');
        }

        function openModal(title, body, onSave) {
            document.getElementById('modalTitle').textContent = title;
            document.getElementById('modalBody').innerHTML = body;
            modalSubmit = onSave;
            document.getElementById('modalBackdrop').classList.remove('hidden');
            document.getElementById('genericModal').classList.remove('hidden');
        }

        function closeModal() {
            document.getElementById('modalBackdrop').classList.add('hidden');
            document.getElementById('genericModal').classList.add('hidden');
            document.getElementById('genericModal').classList.replace('max-w-3xl', 'max-w-lg'); // Stock Opening chaura karta hai
            modalSubmit = null;
        }

        document.getElementById('modalSave').addEventListener('click', function () {
            if (modalSubmit) modalSubmit();
        });

        document.querySelectorAll('.row-check').forEach(input => input.addEventListener('change', refreshSelection));
        document.getElementById('selectAll').addEventListener('change', function () {
            document.querySelectorAll('.row-check').forEach(input => input.checked = this.checked);
            refreshSelection();
        });
        document.getElementById('bulkMenuButton').addEventListener('click', () => document.getElementById('bulkPanel').classList.toggle('hidden'));

        /*
         * The row menus are position:fixed so they overlay the page instead of stretching the
         * row, which also keeps them clear of the table's overflow-x-auto wrapper. That means
         * their coordinates have to be set by hand every time one opens, and they have to be
         * closed again on anything that moves the button under them.
         */
        const MENU_GAP = 4;

        function closeActionMenus(except) {
            document.querySelectorAll('.action-menu').forEach(menu => {
                if (menu !== except) menu.classList.add('hidden');
            });
        }

        function placeActionMenu(menu, button) {
            const anchor = button.getBoundingClientRect();

            // measure before placing, a hidden element has no size
            menu.classList.remove('hidden');
            const width = menu.offsetWidth;
            const height = menu.offsetHeight;

            // right-aligned to the button, but never off either edge of the viewport
            let left = anchor.right - width;
            left = Math.min(Math.max(MENU_GAP, left), window.innerWidth - width - MENU_GAP);

            // below the button, flipped above it when there is no room down there
            let top = anchor.bottom + MENU_GAP;
            if (top + height > window.innerHeight - MENU_GAP) {
                const above = anchor.top - height - MENU_GAP;
                top = above >= MENU_GAP ? above : Math.max(MENU_GAP, window.innerHeight - height - MENU_GAP);
            }

            menu.style.left = left + 'px';
            menu.style.top = top + 'px';
        }

        document.querySelectorAll('[data-action-menu]').forEach(button => {
            button.addEventListener('click', function (event) {
                event.stopPropagation();
                const menu = document.getElementById('menu-' + this.dataset.actionMenu);
                const wasOpen = !menu.classList.contains('hidden');

                closeActionMenus();
                if (!wasOpen) placeActionMenu(menu, this);
            });
        });

        // menu item clicks are left alone: "Generate Image" reports its progress on itself
        document.addEventListener('click', function (event) {
            if (!(event.target instanceof Element) || !event.target.closest('.action-menu')) {
                closeActionMenus();
            }
        });
        document.addEventListener('keydown', event => {
            if (event.key === 'Escape') closeActionMenus();
        });

        // a fixed menu would otherwise hang in place while the page moves under it, but the
        // menu is scrollable itself, so scrolling inside one must not close it
        window.addEventListener('resize', () => closeActionMenus());
        window.addEventListener('scroll', function (event) {
            if (event.target instanceof Element && event.target.closest('.action-menu')) return;
            closeActionMenus();
        }, true);

        document.querySelectorAll('.status-toggle').forEach(toggle => {
            toggle.addEventListener('change', function () {
                post("{{ url('/change-inventory-status') }}", {
                    table: 'inventory',
                    id: this.dataset.id,
                    columnname: this.dataset.column,
                    value: this.checked ? 1 : 0
                }).catch(() => {
                    this.checked = !this.checked;
                    alert('Unable to update product channel.');
                });
            });
        });

        // Website toggle: link rehta hai, sirf website pe dikhna / chhupna (website_products.status 1 ↔ 3)
        document.querySelectorAll('.website-toggle').forEach(toggle => {
            toggle.addEventListener('change', function () {
                const visible = this.checked;
                this.disabled = true;
                post("{{ route('inventory.website-visibility') }}", { id: this.dataset.id, value: visible ? 1 : 0 })
                    .then(async res => {
                        const data = await res.json().catch(() => ({}));
                        if (!res.ok) throw new Error(data.message || 'Unable to update website visibility.');
                        this.checked = !!data.visible;
                        const badge = document.getElementById('web-badge-' + this.dataset.id);
                        if (badge) {
                            const name = data.website_name || badge.dataset.name;
                            badge.dataset.name = name;
                            badge.textContent = data.visible ? name : name + ' · hidden';
                            badge.className = data.visible
                                ? 'rounded-md bg-sky-50 px-2 py-0.5 text-xs font-bold text-sky-700 ring-1 ring-sky-200'
                                : 'rounded-md bg-slate-100 px-2 py-0.5 text-xs font-bold text-slate-500 ring-1 ring-slate-200';
                        }
                    })
                    .catch(err => {
                        this.checked = !visible;
                        alert(err.message || 'Unable to update website visibility.');
                    })
                    .finally(() => { this.disabled = false; });
            });
        });

        // Website Stock In / Out: off = website pe "Out of stock" (item dikhta rahe, order nahi)
        document.querySelectorAll('.website-stock-toggle').forEach(toggle => {
            toggle.addEventListener('change', function () {
                const inStock = this.checked;
                this.disabled = true;
                post("{{ route('inventory.website-stock') }}", { id: this.dataset.id, value: inStock ? 1 : 0 })
                    .then(async res => {
                        const data = await res.json().catch(() => ({}));
                        if (!res.ok) throw new Error(data.message || 'Unable to update website stock.');
                        this.checked = !!data.in_stock;
                        const badge = document.getElementById('ws-badge-' + this.dataset.id);
                        if (badge) badge.classList.toggle('hidden', !!data.in_stock);
                    })
                    .catch(err => {
                        this.checked = !inStock;
                        alert(err.message || 'Unable to update website stock.');
                    })
                    .finally(() => { this.disabled = false; });
            });
        });

        // select2 apna change jQuery se trigger karta hai — native addEventListener tak nahi pohanchta
        const onDeptFilterChange = function () { loadSubDepartments(this.value, 'subDeptFilter'); };
        if (window.jQuery) {
            jQuery('#deptFilter').on('change', onDeptFilterChange);
        } else {
            document.getElementById('deptFilter').addEventListener('change', onDeptFilterChange);
        }

        function loadSubDepartments(id, targetId, selectedValue = '') {
            const target = document.getElementById(targetId);
            const refreshSelect2 = () => { if (window.jQuery) jQuery(target).trigger('change'); };
            target.innerHTML = '<option value="">All sub-departments</option>';
            refreshSelect2();
            if (!id) return;
            post("{{ url('get_sub_departments') }}", { id }).then(r => r.json()).then(rows => {
                if (!Array.isArray(rows)) return;
                target.innerHTML = '<option value="">All sub-departments</option>' + optionList(rows, 'sub_department_id', 'sub_depart_name', selectedValue);
                refreshSelect2();
            });
        }
        @if (request('dept'))
            loadSubDepartments("{{ request('dept') }}", 'subDeptFilter', "{{ request('sdept') }}");
        @endif

        document.querySelectorAll('.bulk-action').forEach(button => {
            button.addEventListener('click', function () {
                const ids = selected();
                if (!ids.length) {
                    alert('Select at least one product.');
                    return;
                }
                runBulk(this.dataset.bulk, ids);
            });
        });

        function runBulk(action, ids) {
            if (action === 'website') return selectBulk('Link Website', websites, 'id', 'name', value => post("{{ route('setProductAttribute_update') }}", { inventid: ids, website: value }));
            if (action === 'brand') return selectBulk('Link Brand', brands, 'id', 'name', value => post("{{ route('setProductAttribute_update') }}", { inventid: ids, brand: value }));
            if (action === 'tags') return multiBulk('Link Tags', tags, 'id', 'name', values => post("{{ route('setProductAttribute_update') }}", { inventid: ids, tags: values }));
            if (action === 'department') return selectBulk('Change Department', departments, 'department_id', 'department_name', value => post("{{ url('update_product_department') }}", { inventid: ids, deptId: value }));
            if (action === 'subdepartment') return subDepartmentBulk(ids);
            if (action === 'uom') return selectBulk('Change UOM', uoms, 'uom_id', 'name', value => post("{{ url('update_product_uom') }}", { inventid: ids, uomId: value }));
            if (action === 'tax') return taxBulk();
            if (action === 'price') return priceBulk(ids);
            if (action === 'branchAvailability') return branchAvailabilityBulk(ids);
            if (action === 'images') return generateImages(ids, null);
            if (action === 'sunmi') return sunmiCloud(ids);
            if (action === 'activate') return confirmPost('Activate selected products?', "{{ url('/multiple-active-invent') }}", { inventid: ids });
            if (action === 'inactive') return confirmPost('Mark selected products inactive?', "{{ url('/all_invent_remove') }}", { inventid: ids, statusid: 2 });
            if (action === 'delete') return confirmPost('Delete selected products permanently?', "{{ url('/all_invent_delete') }}", { inventid: ids });
            if (action === 'websiteTiming') return openWebsiteTiming(ids, null);
            if (action === 'stockOpening') return openStockOpening(ids, null);
            if (action === 'unlinkWebsite') return confirmPost('Unlink website for selected products?', "{{ route('all_product_unlink_website') }}", { product_id: ids });
        }

        /*
         * Images are generated a couple at a time from the browser rather than on a queue:
         * QUEUE_CONNECTION is sync, so a 1500-product run has to be driven from here to stay
         * inside PHP's execution limit and to give the user live progress they can stop.
         */
        /*
         * Images are generated from the browser rather than on a queue: QUEUE_CONNECTION is
         * sync, so a long run has to be driven from here to stay inside PHP's execution limit
         * and to give the user live progress they can stop.
         *
         * OpenAI throttles image generation per minute on lower usage tiers, so this runs one
         * at a time and treats a 429 as "slow down", not as a failure: the product goes back on
         * the queue and the gap between requests grows until the account keeps up. Out-of-credit
         * errors come back with retry=false and are recorded as real failures straight away.
         */
        const IMAGE_CHUNK = 1;
        const SECONDS_PER_IMAGE = 14;
        const MAX_ATTEMPTS = 5;
        const THROTTLE_MIN_MS = 20000;
        const THROTTLE_MAX_MS = 90000;
        let imageRun = null;

        /*
         * One product generates inline: no modal, only its own button goes dead while the
         * request is out, and the row thumbnail is swapped in when it lands.
         */
        function generateSingleImage(id, button) {
            if (button.disabled) return;

            const original = button.textContent;
            button.disabled = true;
            button.textContent = 'Generating...';
            button.classList.add('opacity-60', 'cursor-not-allowed');

            post("{{ route('inventory.generate-images') }}", { ids: [id] })
                .then(res => {
                    if (!res.ok) throw new Error('HTTP ' + res.status);
                    return res.json();
                })
                .then(payload => {
                    const result = (payload.results || [])[0];
                    if (!result || !result.ok) {
                        throw new Error(result && result.msg ? result.msg : 'Generation failed.');
                    }

                    applyGeneratedImage(id, result.image);

                    button.textContent = 'Image Generated';
                    setTimeout(() => releaseImageButton(button, original), 2500);
                })
                .catch(error => {
                    alert('Could not generate image: ' + error.message);
                    releaseImageButton(button, original);
                });
        }

        // cache buster, the file name changes but browsers still hold the old row image
        function applyGeneratedImage(id, url) {
            if (!url) return;
            const thumb = document.getElementById('thumb-' + id);
            const link = document.getElementById('thumb-link-' + id);
            if (thumb) thumb.src = url + '?t=' + Date.now();
            if (link) link.href = url;
        }

        function releaseImageButton(button, original) {
            button.disabled = false;
            button.textContent = original;
            button.classList.remove('opacity-60', 'cursor-not-allowed');
        }

        function generateImages(ids, label) {
            if (!ids.length) {
                alert('Select at least one product.');
                return;
            }
            if (imageRun && !imageRun.finished) {
                alert('An image run is already in progress.');
                return;
            }

            const minutes = Math.max(1, Math.round((ids.length * SECONDS_PER_IMAGE) / 60));
            const what = label ? '"' + label + '"' : ids.length + (ids.length > 1 ? ' products' : ' product');
            if (!confirm('Generate images for ' + what + '?\n\nEstimated time: about ' + minutes + (minutes > 1 ? ' minutes' : ' minute') + ', longer if the API throttles. Existing images on these products will be replaced.')) {
                return;
            }

            // a long run is worth a desktop ping, the tab will not be in front when it ends
            if ('Notification' in window && Notification.permission === 'default') {
                Notification.requestPermission();
            }

            imageRun = {
                queue: ids.map(id => ({ id, attempts: 0 })),
                total: ids.length,
                done: 0,
                failed: 0,
                waitMs: 0,
                finished: false,
                cancelled: false,
            };

            document.getElementById('imageProgressTotal').textContent = imageRun.total;
            document.getElementById('imageProgressDone').textContent = '0';
            document.getElementById('imageProgressFailed').textContent = '0';
            document.getElementById('imageProgressBar').style.width = '0%';
            document.getElementById('imageProgressLog').innerHTML = '';
            document.getElementById('imageProgressStop').classList.remove('hidden');
            document.getElementById('imageProgressClose').classList.add('hidden');
            document.getElementById('imageProgressCard').classList.remove('hidden');
            setImageButtonsBusy(true);

            nextImageChunk();
        }

        /*
         * The run owns every control that could start a second one, and reports its progress
         * on the buttons themselves so it stays visible even if the card is closed.
         */
        function setImageButtonsBusy(busy) {
            const label = busy ? 'Generating ' + (imageRun.done + imageRun.failed) + '/' + imageRun.total + '...' : null;

            const all = document.getElementById('generateAllImages');
            if (all) {
                all.disabled = busy;
                all.textContent = label || 'Generate Missing Images';
                all.classList.toggle('opacity-60', busy);
                all.classList.toggle('cursor-not-allowed', busy);
            }

            document.querySelectorAll('[data-bulk="images"]').forEach(button => {
                button.disabled = busy;
                button.textContent = label || 'Generate Images';
                button.classList.toggle('opacity-60', busy);
                button.classList.toggle('cursor-not-allowed', busy);
            });
        }

        function nextImageChunk() {
            if (!imageRun || imageRun.cancelled || !imageRun.queue.length) {
                return finishImageRun();
            }

            const chunk = imageRun.queue.splice(0, IMAGE_CHUNK);
            setImageStatus('Generating ' + chunk.map(entry => entry.id).join(', ') + '...');

            post("{{ route('inventory.generate-images') }}", { ids: chunk.map(entry => entry.id) })
                .then(res => {
                    if (!res.ok) throw new Error('HTTP ' + res.status);
                    return res.json();
                })
                .then(payload => {
                    let throttled = false;

                    (payload.results || []).forEach(result => {
                        const entry = chunk.find(item => String(item.id) === String(result.id)) || { id: result.id, attempts: 0 };

                        if (result.ok) {
                            imageRun.done++;
                            applyGeneratedImage(result.id, result.image);
                        } else if (result.retry && entry.attempts + 1 < MAX_ATTEMPTS) {
                            throttled = true;
                            entry.attempts++;
                            imageRun.queue.push(entry);
                        } else {
                            imageRun.failed++;
                            logImageFailure(result.id, result.msg);
                        }
                    });

                    // back off hard on a throttle, then ease off again while requests keep landing
                    imageRun.waitMs = throttled
                        ? Math.min(THROTTLE_MAX_MS, Math.max(THROTTLE_MIN_MS, imageRun.waitMs * 2))
                        : Math.floor(imageRun.waitMs / 2);

                    updateImageProgress();
                    scheduleNextImageChunk(throttled);
                })
                .catch(error => {
                    chunk.forEach(entry => {
                        imageRun.failed++;
                        logImageFailure(entry.id, error.message);
                    });
                    updateImageProgress();
                    scheduleNextImageChunk(false);
                });
        }

        function scheduleNextImageChunk(throttled) {
            if (!imageRun || imageRun.cancelled || !imageRun.queue.length) {
                return finishImageRun();
            }

            if (imageRun.waitMs > 0) {
                const seconds = Math.ceil(imageRun.waitMs / 1000);
                setImageStatus(throttled
                    ? 'Rate limited by OpenAI, waiting ' + seconds + 's before retrying...'
                    : 'Pacing requests, waiting ' + seconds + 's...');
                setTimeout(nextImageChunk, imageRun.waitMs);
                return;
            }

            nextImageChunk();
        }

        function setImageStatus(text) {
            document.getElementById('imageProgressStatus').textContent = text;
        }

        function logImageFailure(id, message) {
            const line = document.createElement('div');
            line.textContent = 'Product ' + id + ': ' + (message || 'failed');
            document.getElementById('imageProgressLog').appendChild(line);
        }

        function updateImageProgress() {
            const handled = imageRun.done + imageRun.failed;
            document.getElementById('imageProgressDone').textContent = imageRun.done;
            document.getElementById('imageProgressFailed').textContent = imageRun.failed;
            document.getElementById('imageProgressBar').style.width = Math.round((handled / imageRun.total) * 100) + '%';
            setImageButtonsBusy(true);
        }

        function finishImageRun() {
            if (!imageRun || imageRun.finished) return;
            imageRun.finished = true;

            const skipped = imageRun.total - imageRun.done - imageRun.failed;
            const summary = imageRun.cancelled
                ? 'Stopped. ' + imageRun.done + ' generated, ' + skipped + ' not started.'
                : 'Finished. ' + imageRun.done + ' generated, ' + imageRun.failed + ' failed.';

            setImageStatus(summary);
            document.getElementById('imageProgressStop').classList.add('hidden');
            document.getElementById('imageProgressClose').classList.remove('hidden');
            setImageButtonsBusy(false);
            notifyImageRunFinished(summary);
        }

        function notifyImageRunFinished(summary) {
            try {
                if ('Notification' in window && Notification.permission === 'granted') {
                    new Notification('Product images', { body: summary });
                    return;
                }
            } catch (error) {
                // notifications are a nicety, the card already carries the result
            }

            // no permission: make sure the tab title carries the news until it is read
            const original = document.title;
            document.title = 'Images done - ' + original;
            window.addEventListener('focus', () => { document.title = original; }, { once: true });
        }

        function stopImageGeneration() {
            if (imageRun) imageRun.cancelled = true;
            finishImageRun();
        }

        function closeImageProgress() {
            document.getElementById('imageProgressCard').classList.add('hidden');
        }

        // the run lives in this tab only, so leaving mid-way throws away the rest of the queue
        window.addEventListener('beforeunload', function (event) {
            if (imageRun && !imageRun.finished) {
                event.preventDefault();
                event.returnValue = '';
            }
        });

        document.getElementById('generateAllImages').addEventListener('click', function () {
            this.disabled = true;
            fetch("{{ route('inventory.missing-image-ids') }}", { headers: { 'Accept': 'application/json' } })
                .then(res => {
                    if (!res.ok) throw new Error('HTTP ' + res.status);
                    return res.json();
                })
                .then(payload => {
                    if (!payload.total) {
                        alert('Every active product already has an image.');
                        return;
                    }
                    generateImages(payload.ids.map(String), null);
                })
                .catch(() => alert('Could not load the list of products missing images.'))
                .finally(() => { this.disabled = false; });
        });

        /*
         * Website Timing: item / deal website pe sirf in waqton me, baaqi waqt bilkul ghayab
         * (cron har minute website_products.status 1 ↔ 4). Do mode: roz wahi waqt, ya din ke
         * hisaab se — din wale mode me jis din koi waqt nahi, us din poora din chhupa.
         */
        const WT_DAYS = { 1: 'Mon', 2: 'Tue', 3: 'Wed', 4: 'Thu', 5: 'Fri', 6: 'Sat', 7: 'Sun' };
        const WT_INPUT = 'w-32 rounded-lg border-erp-line text-sm shadow-sm focus:border-erp focus:ring-erp';
        let wt = null;

        function wtEmptyWeek() {
            return { 1: [], 2: [], 3: [], 4: [], 5: [], 6: [], 7: [] };
        }

        function wtList(key) {
            return key === 'daily' ? wt.daily : wt.week[key];
        }

        function openWebsiteTiming(ids, name) {
            wt = { ids: ids.map(Number), mode: 'daily', daily: [], week: wtEmptyWeek(), hasTiming: false };
            openModal(name ? 'Website Timing: ' + name : 'Website Timing: ' + ids.length + ' products', '<div class="text-sm text-erp-mute">Loading...</div>', saveWebsiteTiming);

            const load = ids.length === 1
                ? fetch("{{ url('/inventory/website-timing') }}/" + encodeURIComponent(ids[0]), { headers: { 'Accept': 'application/json' } })
                    .then(res => res.json().catch(() => ({})).then(data => {
                        if (!res.ok) throw new Error(data.message || 'Could not load website timing.');
                        return data;
                    }))
                : Promise.resolve({ slots: [] }); // bulk: nayi timing sab pe (purani hat jati hai)

            load.then(data => {
                const slots = Array.isArray(data.slots) ? data.slots : [];
                wt.hasTiming = slots.length > 0;
                if (slots.some(s => s.day !== null)) {
                    wt.mode = 'week';
                    slots.forEach(s => wt.week[s.day].push({ start: s.start, end: s.end }));
                } else {
                    wt.daily = slots.map(s => ({ start: s.start, end: s.end }));
                }
                if (!wt.daily.length) wt.daily.push({ start: '', end: '' });
                renderWebsiteTiming();
            }).catch(err => {
                const box = document.createElement('div');
                box.className = 'text-sm text-rose-700';
                box.textContent = err.message;
                document.getElementById('modalBody').replaceChildren(box);
                modalSubmit = null;
            });
        }

        function wtSlotRows(key) {
            return wtList(key).map((s, i) => `
                <div class="flex items-center gap-2">
                    <input type="time" class="wt-time ${WT_INPUT}" data-key="${key}" data-i="${i}" data-f="start" value="${s.start}">
                    <span class="text-xs text-erp-mute">to</span>
                    <input type="time" class="wt-time ${WT_INPUT}" data-key="${key}" data-i="${i}" data-f="end" value="${s.end}">
                    <button type="button" class="wt-del px-1 text-xs font-bold text-rose-600 hover:underline" data-key="${key}" data-i="${i}">Remove</button>
                </div>`).join('')
                + `<button type="button" class="wt-add text-xs font-bold text-erp hover:underline" data-key="${key}">+ Add time</button>`;
        }

        function renderWebsiteTiming() {
            const daily = wt.mode === 'daily';
            let html = `<div data-no-select2 class="space-y-4">
                <p class="text-xs text-erp-mute">The item shows on the website only during these times and is fully hidden outside them. Changes reach the website within 1–3 minutes. An end time earlier than the start runs past midnight, e.g. 20:00 to 02:00.</p>`;
            if (wt.ids.length > 1) {
                html += `<p class="rounded-lg bg-amber-50 px-3 py-2 text-xs font-bold text-amber-800 ring-1 ring-amber-200">This replaces the website timing of all ${wt.ids.length} selected products.</p>`;
            }
            html += `<div class="flex flex-wrap gap-x-5 gap-y-2 text-sm font-bold text-erp-ink">
                    <label class="flex cursor-pointer items-center gap-2"><input type="radio" name="wtMode" value="daily" class="text-erp focus:ring-erp" ${daily ? 'checked' : ''}> Same time every day</label>
                    <label class="flex cursor-pointer items-center gap-2"><input type="radio" name="wtMode" value="week" class="text-erp focus:ring-erp" ${daily ? '' : 'checked'}> Different by day</label>
                </div>`;
            if (daily) {
                html += `<div class="space-y-2">${wtSlotRows('daily')}</div>`;
            } else {
                html += `<p class="text-xs text-erp-mute">A day with no time is hidden the whole day.</p>
                    <div class="max-h-[45vh] space-y-2 overflow-y-auto pr-1">`;
                Object.keys(WT_DAYS).forEach(d => {
                    html += `<div class="rounded-lg border border-erp-line p-3">
                        <div class="mb-2 flex items-center justify-between">
                            <span class="text-sm font-bold text-erp-ink">${WT_DAYS[d]}</span>
                            ${d === '1' ? '<button type="button" id="wtCopyMon" class="text-xs font-bold text-erp hover:underline">Copy Monday to all days</button>' : ''}
                        </div>
                        <div class="space-y-2">${wtSlotRows(d)}</div>
                    </div>`;
                });
                html += `</div>`;
            }
            if (wt.hasTiming || wt.ids.length > 1) {
                html += `<div class="border-t border-erp-line pt-3">
                    <button type="button" id="wtRemove" class="text-xs font-bold text-rose-700 hover:underline">${wt.ids.length > 1 ? 'Remove timing from the selected products' : 'Remove timing (always show on website)'}</button>
                </div>`;
            }
            html += `</div>`;

            const body = document.getElementById('modalBody');
            body.innerHTML = html;

            body.querySelectorAll('input[name="wtMode"]').forEach(radio => radio.addEventListener('change', function () {
                wt.mode = this.value;
                const filled = list => list.some(s => s.start || s.end);
                if (wt.mode === 'week' && !Object.values(wt.week).some(filled) && filled(wt.daily)) {
                    // roz wala waqt har din me — phir din ke hisaab se badlo
                    Object.keys(WT_DAYS).forEach(d => { wt.week[d] = wt.daily.filter(s => s.start || s.end).map(s => ({ ...s })); });
                }
                if (wt.mode === 'daily' && !wt.daily.length) wt.daily.push({ start: '', end: '' });
                renderWebsiteTiming();
            }));
            body.querySelectorAll('.wt-time').forEach(input => input.addEventListener('input', function () {
                wtList(this.dataset.key)[this.dataset.i][this.dataset.f] = this.value;
            }));
            body.querySelectorAll('.wt-del').forEach(button => button.addEventListener('click', function () {
                wtList(this.dataset.key).splice(Number(this.dataset.i), 1);
                renderWebsiteTiming();
            }));
            body.querySelectorAll('.wt-add').forEach(button => button.addEventListener('click', function () {
                wtList(this.dataset.key).push({ start: '', end: '' });
                renderWebsiteTiming();
            }));
            const copy = document.getElementById('wtCopyMon');
            if (copy) copy.addEventListener('click', () => {
                Object.keys(WT_DAYS).forEach(d => { if (d !== '1') wt.week[d] = wt.week[1].map(s => ({ ...s })); });
                renderWebsiteTiming();
            });
            const remove = document.getElementById('wtRemove');
            if (remove) remove.addEventListener('click', () => {
                if (confirm('Remove website timing? The product(s) will show on the website at all times again.')) submitWebsiteTiming([]);
            });
        }

        function saveWebsiteTiming() {
            const slots = [];
            const add = (list, day) => list.forEach(s => { if (s.start || s.end) slots.push({ day, start: s.start, end: s.end }); });
            if (wt.mode === 'daily') {
                add(wt.daily, null);
            } else {
                Object.keys(WT_DAYS).forEach(d => add(wt.week[d], Number(d)));
            }
            for (const s of slots) {
                if (!s.start || !s.end) return alert('Enter both start and end time.');
                if (s.start === s.end) return alert("Start and end time can't be the same.");
            }
            if (!slots.length) return alert('Add at least one time, or use "Remove timing".');
            submitWebsiteTiming(slots);
        }

        function submitWebsiteTiming(slots) {
            const button = document.getElementById('modalSave');
            button.disabled = true;
            post("{{ route('inventory.website-timing.save') }}", { ids: wt.ids, slots })
                .then(async res => {
                    const data = await res.json().catch(() => ({}));
                    if (!res.ok) throw new Error(data.message || 'Could not save website timing.');
                    window.location.reload();
                })
                .catch(err => alert(err.message || 'Could not save website timing.'))
                .finally(() => { button.disabled = false; });
        }

        /*
         * Stock Opening (Stock Opening page wala logic, server pe StockOpeningService): ek item, selected items,
         * ya search ke saare non-stock items. Sirf Qty + Cost; kai items pe "sab ke liye ek" ya "har item alag".
         * Jis item ka is branch me pehle se stock hai (already opened) wo skip.
         */
        const SO_BRANCHES = @json($soBranches ?? []);
        const SO_CHUNK = 100;
        const SO_INPUT = 'h-9 w-full rounded-lg border-erp-line text-sm shadow-sm focus:border-erp focus:ring-erp';
        let so = null;

        function soEsc(value) {
            return String(value ?? '').replace(/[&<>"']/g, ch => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch]));
        }

        function openStockOpening(ids, name) {
            const all = ids === null;
            so = {
                ids: all ? null : ids.map(Number), all, rows: [], truncated: false, mode: 'each',
                same: { qty: '', cost: '' }, values: {}, saving: false,
                branch: String(SO_BRANCHES.length ? SO_BRANCHES.find(b => String(b.id) === @json((string) session('branch')))?.id ?? SO_BRANCHES[0].id : ''),
            };
            const title = all ? 'Stock Opening: all non-stock items' : (name ? 'Stock Opening: ' + name : 'Stock Opening: ' + ids.length + ' products');
            openModal(title, '<div class="text-sm text-erp-mute">Loading...</div>', saveStockOpening);
            document.getElementById('genericModal').classList.replace('max-w-lg', 'max-w-3xl');
            loadStockOpening();
        }

        function loadStockOpening() {
            const params = new URLSearchParams({ branch: so.branch });
            if (so.all) {
                params.set('all', '1');
                const current = new URLSearchParams(window.location.search); // jo search chal rahi hai
                ['code', 'name', 'dept', 'sdept', 'rp', 'ref'].forEach(key => { if (current.get(key)) params.set(key, current.get(key)); });
            } else {
                so.ids.forEach(id => params.append('ids[]', id));
            }
            document.getElementById('modalBody').innerHTML = '<div class="text-sm text-erp-mute">Loading...</div>';
            fetch("{{ route('inventory.stock-opening.items') }}?" + params.toString(), { headers: { 'Accept': 'application/json' } })
                .then(res => res.json().catch(() => ({})).then(data => {
                    if (!res.ok) throw new Error(data.message || 'Could not load items.');
                    return data;
                }))
                .then(data => {
                    so.rows = Array.isArray(data.items) ? data.items : [];
                    so.truncated = !!data.truncated;
                    so.values = {};
                    so.rows.forEach(row => { so.values[row.id] = { qty: '', cost: row.cost === null ? '' : String(row.cost) }; });
                    renderStockOpening();
                })
                .catch(err => {
                    const box = document.createElement('div');
                    box.className = 'text-sm text-rose-700';
                    box.textContent = err.message;
                    document.getElementById('modalBody').replaceChildren(box);
                });
        }

        function soOpenRows() {
            return so.rows.filter(row => !row.opened);
        }

        function renderStockOpening() {
            const open = soOpenRows();
            const opened = so.rows.length - open.length;
            let html = '<div class="space-y-4">';

            if (SO_BRANCHES.length > 1) {
                html += `<label class="block max-w-xs">
                    <span class="text-xs font-bold uppercase tracking-[0.14em] text-erp-mute">Branch</span>
                    <select id="soBranch" data-placeholder="Search branch" class="mt-1 ${SO_INPUT}">${SO_BRANCHES.map(b => `<option value="${b.id}" ${String(b.id) === so.branch ? 'selected' : ''}>${soEsc(b.name)}</option>`).join('')}</select>
                </label>`;
            }

            if (!open.length) {
                html += `<p class="rounded-lg bg-slate-50 px-3 py-3 text-sm font-bold text-erp-mute ring-1 ring-slate-200">${so.all
                    ? 'No non-stock items for the current search in this branch.'
                    : (opened ? 'Stock is already opened for ' + (opened > 1 ? 'these items' : 'this item') + ' in this branch.' : 'No items found.')}</p></div>`;
                document.getElementById('modalBody').innerHTML = html;
                soBindBranch();
                return;
            }

            html += `<p class="text-xs text-erp-mute">${open.length} item${open.length > 1 ? 's' : ''} to open${opened ? ` · ${opened} already opened in this branch (skipped)` : ''}${so.truncated ? ' · showing the first ' + so.rows.length + ', narrow the search for the rest' : ''}. Quantity is in each item's own unit.</p>`;

            if (open.length > 1) {
                html += `<div class="flex flex-wrap gap-x-5 gap-y-2 text-sm font-bold text-erp-ink">
                    <label class="flex cursor-pointer items-center gap-2"><input type="radio" name="soMode" value="each" class="text-erp focus:ring-erp" ${so.mode === 'each' ? 'checked' : ''}> Different for each item</label>
                    <label class="flex cursor-pointer items-center gap-2"><input type="radio" name="soMode" value="same" class="text-erp focus:ring-erp" ${so.mode === 'same' ? 'checked' : ''}> Same qty and cost for all</label>
                </div>`;
            }

            if (open.length === 1) {
                const row = open[0];
                html += `<div class="text-sm font-bold text-erp-ink">${soEsc(row.name)} <span class="text-xs font-semibold text-erp-mute">${soEsc(row.code)}${row.uom ? ' · ' + soEsc(row.uom) : ''}</span></div>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <label class="block"><span class="text-xs font-bold uppercase tracking-[0.14em] text-erp-mute">Qty</span>
                            <input type="number" min="0" step="any" class="so-val mt-1 ${SO_INPUT}" data-id="${row.id}" data-f="qty" value="${soEsc(so.values[row.id].qty)}"></label>
                        <label class="block"><span class="text-xs font-bold uppercase tracking-[0.14em] text-erp-mute">Cost</span>
                            <input type="number" min="0" step="any" class="so-val mt-1 ${SO_INPUT}" data-id="${row.id}" data-f="cost" value="${soEsc(so.values[row.id].cost)}"></label>
                    </div>`;
            } else if (so.mode === 'same') {
                html += `<div class="grid gap-3 sm:grid-cols-2">
                        <label class="block"><span class="text-xs font-bold uppercase tracking-[0.14em] text-erp-mute">Qty (every item)</span>
                            <input type="number" min="0" step="any" id="soSameQty" class="mt-1 ${SO_INPUT}" value="${soEsc(so.same.qty)}"></label>
                        <label class="block"><span class="text-xs font-bold uppercase tracking-[0.14em] text-erp-mute">Cost (every item)</span>
                            <input type="number" min="0" step="any" id="soSameCost" class="mt-1 ${SO_INPUT}" value="${soEsc(so.same.cost)}" placeholder="Empty = each item's own cost"></label>
                    </div>
                    <p class="text-xs text-erp-mute">Leave cost empty to use each item's own cost price.</p>`;
            } else {
                html += `<div class="max-h-[50vh] overflow-y-auto rounded-lg border border-erp-line">
                    <table class="min-w-full text-sm">
                        <thead class="sticky top-0 bg-slate-50 text-xs uppercase tracking-[0.12em] text-erp-mute">
                            <tr><th class="px-3 py-2 text-left font-bold">Product</th><th class="w-28 px-3 py-2 text-left font-bold">Qty</th><th class="w-32 px-3 py-2 text-left font-bold">Cost</th></tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">${so.rows.map(row => `
                            <tr class="${row.opened ? 'bg-slate-50 text-erp-mute' : ''}">
                                <td class="px-3 py-2"><div class="font-bold ${row.opened ? '' : 'text-erp-ink'}">${soEsc(row.name)}</div><div class="text-xs text-erp-mute">${soEsc(row.code)}${row.uom ? ' · ' + soEsc(row.uom) : ''}</div></td>
                                ${row.opened
                                    ? '<td colspan="2" class="px-3 py-2 text-xs font-bold">Already opened</td>'
                                    : `<td class="px-3 py-2"><input type="number" min="0" step="any" class="so-val ${SO_INPUT}" data-id="${row.id}" data-f="qty" value="${soEsc(so.values[row.id].qty)}"></td>
                                       <td class="px-3 py-2"><input type="number" min="0" step="any" class="so-val ${SO_INPUT}" data-id="${row.id}" data-f="cost" value="${soEsc(so.values[row.id].cost)}"></td>`}
                            </tr>`).join('')}
                        </tbody>
                    </table>
                </div>
                <p class="text-xs text-erp-mute">Rows with an empty qty are skipped.</p>`;
            }

            html += '<p id="soProgress" class="hidden text-sm font-bold text-erp-ink"></p></div>';
            const body = document.getElementById('modalBody');
            body.innerHTML = html;

            soBindBranch();
            body.querySelectorAll('input[name="soMode"]').forEach(radio => radio.addEventListener('change', function () {
                so.mode = this.value;
                renderStockOpening();
            }));
            body.querySelectorAll('.so-val').forEach(input => input.addEventListener('input', function () {
                so.values[this.dataset.id][this.dataset.f] = this.value;
            }));
            const sameQty = document.getElementById('soSameQty');
            if (sameQty) sameQty.addEventListener('input', function () { so.same.qty = this.value; });
            const sameCost = document.getElementById('soSameCost');
            if (sameCost) sameCost.addEventListener('input', function () { so.same.cost = this.value; });
        }

        function soBindBranch() {
            const branch = document.getElementById('soBranch');
            if (branch) branch.addEventListener('change', function () {
                so.branch = this.value;
                loadStockOpening(); // already opened har branch me alag
            });
        }

        function saveStockOpening() {
            if (!so || so.saving) return;
            const open = soOpenRows();
            if (!open.length) return alert('Nothing to open.');

            const items = [];
            const isNum = v => v !== '' && v !== null && !isNaN(Number(v));
            if (open.length > 1 && so.mode === 'same') {
                if (!isNum(so.same.qty) || Number(so.same.qty) <= 0) return alert('Enter a quantity greater than 0.');
                if (so.same.cost !== '' && (!isNum(so.same.cost) || Number(so.same.cost) < 0)) return alert('Cost must be 0 or more.');
                const noCost = [];
                open.forEach(row => {
                    const cost = so.same.cost !== '' ? so.same.cost : row.cost;
                    if (cost === null || cost === '') noCost.push(row.name);
                    items.push({ id: row.id, qty: so.same.qty, cost });
                });
                if (noCost.length) return alert(noCost.length + ' item(s) have no cost price (e.g. ' + noCost.slice(0, 3).join(', ') + '). Enter a cost for all, or use "Different for each item".');
            } else {
                for (const row of open) {
                    const v = so.values[row.id];
                    if (v.qty === '' || v.qty === null) continue;
                    if (!isNum(v.qty) || Number(v.qty) <= 0) return alert('Quantity must be greater than 0 (' + row.name + ').');
                    if (!isNum(v.cost) || Number(v.cost) < 0) return alert('Enter a cost of 0 or more for ' + row.name + '.');
                    items.push({ id: row.id, qty: v.qty, cost: v.cost });
                }
                if (!items.length) return alert('Enter a quantity for at least one item.');
            }

            if (items.length > 1 && !confirm('Open stock for ' + items.length + ' item(s)? This cannot be undone from here.')) return;
            submitStockOpening(items);
        }

        async function submitStockOpening(items) {
            so.saving = true;
            const button = document.getElementById('modalSave');
            const progress = document.getElementById('soProgress');
            button.disabled = true;
            progress.classList.remove('hidden');
            let opened = 0;
            const skipped = [];
            try {
                for (let i = 0; i < items.length; i += SO_CHUNK) {
                    const chunk = items.slice(i, i + SO_CHUNK);
                    progress.textContent = 'Saving ' + Math.min(i + chunk.length, items.length) + ' / ' + items.length + '...';
                    const res = await post("{{ route('inventory.stock-opening.bulk') }}", { branch: so.branch, items: chunk });
                    const data = await res.json().catch(() => ({}));
                    if (!res.ok) throw new Error((data.message || 'Could not save stock opening.') + (opened ? ' (' + opened + ' item(s) were already saved.)' : ''));
                    opened += (data.opened || []).length;
                    skipped.push(...(data.skipped || []));
                }
                alert('Stock opened for ' + opened + ' item(s).' + (skipped.length ? ' Skipped (already opened): ' + skipped.slice(0, 5).join(', ') + (skipped.length > 5 ? ' and ' + (skipped.length - 5) + ' more' : '') + '.' : ''));
                window.location.reload();
            } catch (err) {
                alert(err.message);
                if (opened) window.location.reload();
            } finally {
                so.saving = false;
                button.disabled = false;
                progress.classList.add('hidden');
            }
        }

        const stockOpeningAll = document.getElementById('stockOpeningAll');
        if (stockOpeningAll) stockOpeningAll.addEventListener('click', () => openStockOpening(null, null));

        function selectBulk(title, rows, valueKey, labelKey, submitter) {
            openModal(title, `<select id="modalValue" class="w-full rounded-lg border-erp-line text-sm shadow-sm focus:border-erp focus:ring-erp"><option value="">Select</option>${optionList(rows, valueKey, labelKey)}</select>`, () => {
                const value = document.getElementById('modalValue').value;
                if (!value) return alert('Select a value.');
                submitter(value).then(() => window.location.reload());
            });
        }

        function multiBulk(title, rows, valueKey, labelKey, submitter) {
            openModal(title, `<select id="modalValue" multiple class="h-40 w-full rounded-lg border-erp-line text-sm shadow-sm focus:border-erp focus:ring-erp">${optionList(rows, valueKey, labelKey)}</select>`, () => {
                const values = Array.from(document.getElementById('modalValue').selectedOptions).map(option => option.value);
                if (!values.length) return alert('Select at least one value.');
                submitter(values).then(() => window.location.reload());
            });
        }

        function subDepartmentBulk(ids) {
            openModal('Change Sub-Department', `
                <select id="modalDept" class="w-full rounded-lg border-erp-line text-sm shadow-sm focus:border-erp focus:ring-erp"><option value="">Select department</option>${optionList(departments, 'department_id', 'department_name')}</select>
                <select id="modalSubDept" class="w-full rounded-lg border-erp-line text-sm shadow-sm focus:border-erp focus:ring-erp"><option value="">Select sub-department</option></select>
            `, () => {
                const deptID = document.getElementById('modalDept').value;
                const subdeptId = document.getElementById('modalSubDept').value;
                if (!deptID || !subdeptId) return alert('Select department and sub-department.');
                post("{{ url('update_product_subdepartment') }}", { inventid: ids, deptID, subdeptId }).then(() => window.location.reload());
            });
            document.getElementById('modalDept').addEventListener('change', function () { loadSubDepartments(this.value, 'modalSubDept'); });
        }

        function taxBulk() {
            openModal('Change Tax', `
                <input id="prevTax" type="number" step="0.01" placeholder="Previous tax rate" class="w-full rounded-lg border-erp-line text-sm shadow-sm focus:border-erp focus:ring-erp">
                <input id="newTax" type="number" step="0.01" placeholder="New tax rate" class="w-full rounded-lg border-erp-line text-sm shadow-sm focus:border-erp focus:ring-erp">
            `, () => {
                post("{{ url('update_product_tax') }}", { prev_tax: document.getElementById('prevTax').value, new_tax: document.getElementById('newTax').value }).then(() => window.location.reload());
            });
        }

        function priceBulk(ids) {
            openModal('Change Price', `
                <select id="priceMode" class="w-full rounded-lg border-erp-line text-sm shadow-sm focus:border-erp focus:ring-erp"><option value="1">Percentage</option><option value="2">Amount</option></select>
                <input id="retailPercent" type="number" step="0.01" placeholder="Retail change" class="w-full rounded-lg border-erp-line text-sm shadow-sm focus:border-erp focus:ring-erp">
                <input id="wholesalePercent" type="number" step="0.01" placeholder="Wholesale change" class="w-full rounded-lg border-erp-line text-sm shadow-sm focus:border-erp focus:ring-erp">
                <input id="discountPercent" type="number" step="0.01" placeholder="Discount change" class="w-full rounded-lg border-erp-line text-sm shadow-sm focus:border-erp focus:ring-erp">
                <input id="onlinePercent" type="number" step="0.01" placeholder="Online change" class="w-full rounded-lg border-erp-line text-sm shadow-sm focus:border-erp focus:ring-erp">
            `, () => {
                post("{{ url('insertnewprice') }}", {
                    productid: ids,
                    pricemode: document.getElementById('priceMode').value,
                    rp: document.getElementById('retailPercent').value,
                    wp: document.getElementById('wholesalePercent').value,
                    dp: document.getElementById('discountPercent').value,
                    op: document.getElementById('onlinePercent').value,
                    departmentId: ''
                }).then(() => window.location.reload());
            });
        }

        const baBranches = @json($baBranches ?? []);

        function branchAvailabilityBulk(ids) {
            const boxes = Object.entries(baBranches).map(([id, name]) =>
                `<label class="flex items-center gap-2 py-1 text-sm"><input type="checkbox" class="ba-bulk-branch rounded border-erp-line text-erp focus:ring-erp" value="${id}"> ${name}</label>`).join('');
            openModal('Branch Availability (' + ids.length + ' products)', `
                <select id="baMode" class="w-full rounded-lg border-erp-line text-sm shadow-sm focus:border-erp focus:ring-erp">
                    <option value="only">Show on POS only in these branches (turn off everywhere else)</option>
                    <option value="disable">Turn off POS in these branches</option>
                    <option value="enable">Turn on POS in these branches</option>
                </select>
                <div class="max-h-56 overflow-y-auto rounded-lg border border-erp-line px-3 py-2">${boxes}</div>
                <p class="text-xs text-erp-mute">Stock is not changed. Products only stop showing on the POS of turned-off branches.</p>
            `, () => {
                const mode = document.getElementById('baMode').value;
                const branches = Array.from(document.querySelectorAll('.ba-bulk-branch:checked')).map(input => input.value);
                if (!branches.length && mode !== 'only') return alert('Select at least one branch.');
                if (!branches.length && !confirm('No branch selected — these products will not show on any POS. Continue?')) return;
                post("{{ route('inventory.branch-availability.bulk') }}", { ids, mode, branches })
                    .then(res => res.json().then(body => ({ ok: res.ok, body })))
                    .then(({ ok, body }) => {
                        if (!ok) throw new Error(body.message || 'Could not update branch availability.');
                        alert('Done. Turned off: ' + body.disabled + ', turned on: ' + body.enabled + '.');
                        window.location.reload();
                    })
                    .catch(error => alert(error.message));
            });
        }

        function confirmPost(message, url, data) {
            if (!confirm(message)) return;
            post(url, data).then(() => window.location.reload());
        }

        function deleteProduct(id) {
            confirmPost('Mark this product inactive?', "{{ url('delete-invent') }}", { id, status: 2 });
        }

        function unlinkWebsite(product_id, website_id) {
            confirmPost('Unlink this product from website?', "{{ route('website_product_unlink') }}", { product_id, website_id });
        }

        function cloneProduct(productId, productName) {
            confirmPost('Clone this product?', "{{ route('duplicateProductToGeneralInventory') }}", { productId, productName });
        }

        function syncShopify(inventoryId) {
            confirmPost('Sync this product to Shopify?', "{{ route('sync-product-to-shopify') }}", { inventoryId });
        }

        function openVendorAssign(productId) {
            multiBulk('Assign Vendors', vendors, 'id', 'vendor_name', values => post("{{ url('/assign-product-to-vendors') }}", { productId, vendors: values }));
        }

        function openBarcode(code, name, price) {
            openModal('Print Barcode', `
                <select id="labelSize" class="w-full rounded-lg border-erp-line text-sm shadow-sm focus:border-erp focus:ring-erp">
                    <option value="2550">25 x 50</option>
                    <option value="6040">60 x 40</option>
                    <option value="1928">19 x 28</option>
                    <option value="3828">38 x 28</option>
                    <option value="4020">40 x 20</option>
                </select>
                <select id="labelPattern" class="w-full rounded-lg border-erp-line text-sm shadow-sm focus:border-erp focus:ring-erp">
                    <option value="single">Single</option>
                    <option value="double">Double</option>
                    <option value="tripple">Triple</option>
                </select>
                <select id="printHeader" class="w-full rounded-lg border-erp-line text-sm shadow-sm focus:border-erp focus:ring-erp">
                    <option value="company">Company header</option>
                    <option value="branch">Branch header</option>
                </select>
                <input id="labelName" value="${String(name).replace(/"/g, '&quot;')}" class="w-full rounded-lg border-erp-line text-sm shadow-sm focus:border-erp focus:ring-erp">
                <input id="labelCode" value="${String(code).replace(/"/g, '&quot;')}" class="w-full rounded-lg border-erp-line text-sm shadow-sm focus:border-erp focus:ring-erp">
                <input id="labelPrice" value="${String(price).replace(/"/g, '&quot;')}" class="w-full rounded-lg border-erp-line text-sm shadow-sm focus:border-erp focus:ring-erp">
                <div class="grid grid-cols-2 gap-3">
                    <input id="nameMargin1" type="number" value="0" class="w-full rounded-lg border-erp-line text-sm shadow-sm focus:border-erp focus:ring-erp">
                    <input id="nameMargin2" type="number" value="0" class="w-full rounded-lg border-erp-line text-sm shadow-sm focus:border-erp focus:ring-erp">
                </div>
            `, () => {
                post("{{ url('printBarcode') }}", {
                    url: document.getElementById('labelSize').value + document.getElementById('labelPattern').value,
                    code: document.getElementById('labelCode').value,
                    name: document.getElementById('labelName').value,
                    price: document.getElementById('labelPrice').value,
                    margin1: document.getElementById('nameMargin1').value,
                    margin2: document.getElementById('nameMargin2').value,
                    printheader: document.getElementById('printHeader').value
                }).then(response => response.text()).then(url => window.open(url, '_blank'));
            });
        }

        function openUnlinkTags(product) {
            post("{{ route('getProduct_attribute') }}", { control: 'tag', product }).then(r => r.json()).then(rows => {
                multiBulk('Update Product Tags', Array.isArray(rows) ? rows : [], 'id', 'name', values => post("{{ route('updateProductTags') }}", { product, tags: values }));
            });
        }

        function sunmiCloud(ids) {
            post("{{ url('/sunmi-cloud') }}", { inventory: ids }).then(response => response.text()).then(text => {
                openModal('Sunmi ESL Payload', `<textarea readonly class="h-60 w-full rounded-lg border-erp-line text-xs shadow-sm">${text}</textarea>`, closeModal);
            });
        }
    </script>
@endpush
