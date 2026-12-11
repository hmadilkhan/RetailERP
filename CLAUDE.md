# Sabify — Retail ERP (Laravel 11 + Livewire 3)

Multi-tenant retail / restaurant ERP: multi-company, multi-branch, POS + inventory + HR + CRM + accounting + AI sales assistant.

## Docs — pehle yahan dekho

| File | Kab padhna |
|---|---|
| [docs/plan.md](docs/plan.md) | Accounting / supply chain (Phase 0–4), Branch Availability (BA), AI Sales Assistant (AI.0–AI.6) — har item ka scope, design faisle, status. Kisi module pe kaam se **pehle** us ka hissa padho. |
| [docs/progress-log.md](docs/progress-log.md) | Har kaam ka record (date, kya hua, test, live pe kya chala, undo). Kisi purane kaam / data fix / live tabdeeli ki tafseel chahiye ho to yahan `grep` karo. |

**Har kaam ke baad:** `docs/progress-log.md` ke aakhir me ek row (date, phase, kya hua, files); plan ka item ho to `docs/plan.md` me checkbox `[x]` + scope note. Koi nayi **har-session-wali** baat (server, qaida, sabaq) ho to is file me ek line. CLAUDE.md ko chhota rakho — tafseel docs me.

## Architecture — do generations

| Layer | Kahan | Style |
|---|---|---|
| **Legacy core** | `app/*.php` (`purchase.php`, `stock.php`, `Vendor.php`, `report.php`, `order.php`), purane controllers | Raw `DB::select()`; core schema sirf live DB me — migrations me **nahi** (naya table banane se pehle live DB check karo) |
| **Naya layer** | `app/Models/`, `app/Services/` (Accounting, Purchases, Inventory, Approvals, AiAssistant, Billing, CRM, Shopify, FBR), `app/Livewire/` | Eloquent + migrations (hamesha `hasTable` / `hasColumn` guard; code migration se pehle bhi na toote) |

- Legacy chhedte waqt purane flows na toden — naya kaam services / naye raaston se.
- Sidebar DB-driven (`pages_details` + `role_settings` + `package_module_permissions`), labels `resources/lang/{en,ar}/sidebar.php`.
- PDF: FPDF / `pdfClass`; Excel: `maatwebsite/excel`.

## Live server, paths, deploy

- **SSH:** `ssh sabsoft` (Hostinger, key auth). Home `/home/u828600220`. `ssh coolify` = Oracle VPS (client Next.js sites, Sabify API callers).
- **Laravel app:** `~/domains/sabsoft.com.pk/public_html/Retail/RetailProject` (git, `main`). Web root = `Retail/` (us me `index.php`, `assets/`, `components/`) — **repo ka `public/` web root nahi**; `public/` me nayi file live pe 404 → JS / CSS inline ya Blade partial me rakho.
- **POS webservice (SOAP, live):** `~/domains/sabsoft.com.pk/public_html/webservices/` (`function.php`, `service.php`) — **git me nahi**, repo ke `webservice/` se naya (us me `$orderStatus`, `wallet_id` …). Repo ka `webservice/` purani copy hai. POS se juda masla ho to **live wali file** padho; badalni ho to backup le kar wahan badlo (aur repo me bhi). `opticals/webservice` alag.
- **Sabify API (websites):** `~/domains/sabsoft.com.pk/public_html/sabify/SabifyProject` — PHP 7.4 (artisan / tinker / lint `/opt/alt/php74/usr/bin/php`; default 8.3 CLI pe boot nahi hota), git nahi; badalne se pehle `~/backups/` me copy. Logs `storage/logs/laravel-YYYY-MM-DD.log` (daily, 14 din).
- **Static sites:** `sabsons.com.pk`, `sabsoft.com.pk` (`public_html/send-email.php`; agla Next upload isay mita sakta hai).
- **Backups:** live file / `.env` / data badalne se pehle `~/backups/<naam>.<YYYYMMDD-HHMM>-before-<kaam>`; data update se pehle ids ki JSON.
- **Deploy:** local commit → `git push origin main` → `ssh sabsoft 'cd …/RetailProject && git pull --ff-only origin main'` → migrations **har ek `--path` se** (`php artisan migrate --path=database/migrations/<file>.php --force`) — plain `migrate` kabhi nahi: ye unrelated pending hain aur inhe nahi chhedna: `2025_07_03_162035_create_chats_table`, `2026_01_08_102810_create_bookings_table`, `2026_01_14_160158_add_company_id_to_services_table`, `2026_04_08_000000_create_payment_voucher_screenshots_table`, `2026_04_20_100800_add_conversion_fields_to_crm_leads_table` → `php artisan view:clear`. Live pe **config cache nahi** (`.env` badalte hi asar).
- `composer.json` / `composer.lock` **git-ignored** — naya package live pe khud `composer require` (pehle dono ka backup). Local composer `php8.3 $(which composer) …` (default php 8.4 pe lock fail).
- **Live pe script chalana:** file `scp` → `ssh sabsoft 'cd …/RetailProject && XDG_RUNTIME_DIR=$HOME/tmp/psysh php artisan tinker --execute="require \"/home/u828600220/x.php\";"'` → file delete. (`XDG_RUNTIME_DIR` ke baghair tinker "Unable to create PsySH runtime directory".)
- **Logs:** `storage/logs/laravel-YYYY-MM-DD.log` (daily).
- **Cron (Kernel):** `app:website-schedule-command` har minute, `accounting:post` 15 min, `quickbooks:sync-journals` + token 30 min, `usage:generate-daily` 06:00, `app:date-wise-stock-command` 12:00, billing (monthly 1 @01:00, overdue 02:00), `accounting:depreciation` monthly.
- **Ijazat:** push, live DB likhna, live `.env` / files badalna, migrations — user ki saaf ijazat ke baad. Keys kabhi print / commit mat karo.
- Kai sessions ek hi repo pe kaam karte hain: doosre session ka push tumhare local commits bhi le ja sakta hai (2026-12-01 me `3dcd5ab6` aise live gaya; 2026-12-02 voucher deploy ke pull ke saath bhi — revert karna pada). Live pe pull se pehle `ssh sabsoft '… && git fetch -q && git log --oneline HEAD..origin/main'` dekho — anjaan commit ho to user se poochho — jo cheez abhi deploy nahi karni, us ka commit tab tak mat karo ya user ko batao.

## Local environment & testing

- **2026-12-09 ~23:30 Hostinger ne account `web1393` (156.67.223.142) pe shift kiya** — local `.env` `DB_HOST=srv1237.hstgr.io` purane server ki ruki copy hai jab tak naya DB host na lage; live data ke liye `ssh sabsoft` + tinker.
- **Local `.env` ka DB = live DB** (Hostinger MariaDB 11.8). Local se kabhi likhna nahi. Check sirf read-only; test = `DatabaseTransactions` + `CREATE TEMPORARY TABLE` (naye tables ki shadow) + ROLLBACK.
- Repo me asli test suite nahi; test scratch PHPUnit files (`namespace Tests\Scratch`, `extends Tests\TestCase`) se: `php8.3 vendor/bin/phpunit <file>`. `phpunit.xml` me cache / session `array`. Ek test me user badalna ho to `flushSession()` (warna `AuthenticateSession` logout).
- **Browser test:** puppeteer `/home/mak/ai-agency-saas/node_modules/puppeteer` + `~/.cache/puppeteer/chrome-headless-shell/linux-149…/chrome-headless-shell`; system libs nahi → `apt-get download libnspr4 libnss3 libasound2t64` + `dpkg -x` scratchpad me, `LD_LIBRARY_PATH`. `--dump-dom` page load pe hi utaar leta hai (async test ke liye puppeteer `waitForFunction`).
- Lambe bash me JS (`.remove()` waghera) ho to safety check rok deta hai → file Write tool se likho, bash me sirf chalao.
- Local par `tinker <file>` interactive ho kar atak jata hai → `tinker --execute='require "file";'`.

## Hostinger / live hadein

- LiteSpeed PHP request ko **~120 s** pe maar deta hai (`max_execution_time` 360 ke bawajood) — lambe kaam ≤ 60–90 s ke tukdon me.
- Ek IP se ~20 req / s → LiteSpeed 429, 15+ min ban. MySQL: poore account pe ~20 naye connections / s.
- MariaDB 11.8: query timeout `SET STATEMENT max_statement_time = N FOR …` (MySQL ka `MAX_EXECUTION_TIME` nahi).
- DB storage ~3 GB had ke qareeb (2026-11-17: 2,649 MB) — badi table pe `OPTIMIZE` khatarnaak (arzi jagah).
- SSE stream LiteSpeed pe chalta hai (`text/event-stream`, `X-Accel-Buffering: no`, har event pe `ob_flush` + `flush`).
- ElevenLabs ek waqt me kam requests leta hai (429) — awaaz ke jumle ek ek kar ke mangwao.

## Code ke qaide (sabaq)

- **Routes:** company wala page `routes/web.php` ke `statusCheck` group me (Bank Account / `view-accounts` ke paas) + `->middleware('auth')`. Sirf super admin (roleId 1) wale pages `roleChecker` group me (Terminal Permissions, Accounting Setup, AI Assistant Setup).
- **Menu page:** migration jo `pages_details` me row + kisi "mirror" page ke `role_settings` / `package_module_permissions` copy kare (pattern: `2026_10_15_100100_add_reorder_suggestions_menu_page.php`), `down()` saath. Sidebar gating **dono jagah**: `layouts/master-tailwind.blade.php` aur `app/View/Components/Sidebar.php` (`ACCOUNTING_PAGES`, `AdminHiddenFeatures`, `AssistantAvailability::filterSidebarPages`).
- **Session:** `company_id`, `branch`, `roleId`, `userid`. Roles: 1 super admin, 2 Sub-Admin (company admin), 17 Admin jaisa; branch scope `order::allowedBranchIds()` (2/17/19/20/10 = saari branches, baaqi apni + `user_branches`).
- **Livewire full page:** `->layout('layouts.master-tailwind')`; pagination `->links()` / `livewire::*` (`pagination::*` nahi).
- **`master-tailwind`:** Alpine **alag se mat daalo** (Livewire laata hai); sidebar plain JS (Alpine block ho to bhi chale); har `<select>` khud select2 (`partials/v2-select2-script`) — listener `addEventListener('change')` ya jQuery `.on('change')`, khud select2 lagane ki zaroorat nahi; `.no-select2` se bahar.
- **Login:** custom logic (`username` field, session `company_id` / `branch` / `roleId`, `user_authentication` row) `Auth/LoginController` me — live ka `vendor/laravel/ui/.../AuthenticatesUsers.php` bhi haath se badla hua hai (purana tareeqa), vendor pe bharosa mat karo. Local login bhi live DB me `user_authentication` row likhta hai.
- **Class naam ka case:** live Linux pe autoload case-sensitive — legacy files chhote harf me (`app/report.php` = `App\report`, `App\order` …); `App\Report` likha to "Class not found" (usage cron 10 mahine fail raha).
- **Accounting manual run:** Posting Rules ka "Post Now", local tinker / command nahi.
- Customer ledger screen (`v2/customer/ledger`) ki Debit / Credit headings ulti; company 120 isi hisaab se likhti hai (`accounting_settings.customer_ledger_reversed`).

## Sales data — jaal

- **Sale:** `status = 4 AND void_receipt = 0` (Delivered); web return `status = 14 AND is_sale_return = 1` (minus); void `status = 12` ya `4 + void_receipt = 1`; open / booked 1, 2, 3, 6, 9, 10; cancel 5; hold 7 / 8.
- **Business date** `sales_receipts.date` (varchar `Y-m-d`; ek junk row `20221007` → `date LIKE '____-__-__'`). Purani reports shift date (`sales_opening.date` via `opening_id`) use karti hain — dono me farq. `created_at` columns UTC.
- `sales_account_subdetails` kuch receipts pe 2 rows → sirf `MAX(id)`. `actual_amount` (gross) 2023 se pehle NULL → `net + discount − tax − charges`. `sales_receipt_details.total_amount` = line total. `total_cost` bharosemand nahi → `ValuationService` / `ReportCostService`.
- Laundry (Snowhite 74): order delivery pe status 4 — "booked" orders asal pending. **ALL BURGER CUISINE (124):** SV2 terminal (367) ke orders hamesha Pending aate (live webservice `sync_salesReceipt` app ka `$orderStatus` save karta, `$mode` nahi) — 2026-12-02 ko 2 Sep–1 Dec ke 4,278 Delivered kiye; naye phir Pending aayenge jab tak webservice / app theek na ho.
- `customers.company_id` kai companies me khali; "Walk In" naam se pehchano. Customer 785 (company 4 ka Walk In) doosri companies ke orders pe bhi lagta hai.

## Modules — kahan kya

- **Accounting** (`app/Services/Accounting`, Livewire `app/Livewire/Accounting`): pull-based `PostingService` (har poster source tables padh kar JV; badla = reverse + repost), `ValuationService` moving average, `BackfillService`, statements, bank rec, budgets, fixed assets, cost centers, QuickBooks journal sync, sales tax, health. On: Wild (7), Al Zakaria (134 — posting start NULL). Tafseel: `docs/plan.md` Phase 1–4.
- **Purchases / Inventory:** Vendor Bills (PO ke baghair), batch / expiry FEFO (`Custom_Helper::lotOrder`, POS `lot_order()`), reorder + forecast, approvals, landed cost, RFQ, PO match, multi-currency, Branch Availability (BA.0 / BA.5 band hissa baaki).
- **AI Sales Assistant** (`app/Services/AiAssistant`, `AiAssistantController`, `AiAssistantSpeechController`, widget `resources/views/partials/ai-assistant-widget.blade.php` dono layouts me, `config/ai_assistant.php`): ssis demo guide ka port — Sonnet 5.5 (`ANTHROPIC_API_KEY`), read-only tools (`Tools/*`, sab `SalesInsightService` / `GrowthInsightService` pe), voice ElevenLabs (`ELEVENLABS_API_KEY`) + OpenAI listen (`AI_ASSISTANT_OPENAI_KEY`; image generation wali `OPENAI_API_KEY` alag). On: 7, 74, 4, 124 (super admin: Operations → AI Assistant Setup; users: AI Assistant Access). Sale = sirf Delivered (status 4, accounting jaisa) — `sale_rule` (Pending ko sale ginna) 2026-12-02 ko user ke kehne pe revert (ABC ne orders Delivered kiye; qaida nahi badalna). Page tools (navigate / highlight / click / read_page) browser me chalte hain — `PageAccess` server pe check karta hai (detail screens `/order-detail`, `/ledgerDetails`, `/edit-invent` khud ownership check nahi karti). Tafseel: `docs/plan.md` "AI Sales Assistant".
- **Website item timing:** `website_products.status` 1 dikhe, 0 unlink, 3 haath se chhupa, **4 = timing ke bahar** (cron `app:website-product-schedule`, `ProductScheduleService`) — "linked" check me 1 aur 4 dono (`WebsiteVisibilityService::ACTIVE`).
- **Order Punch** (`/order-punch`, `app/Services/OrderPunch`): ERP se simple order (Pending ya Delivered; Delivered pe stock POS jaisa katta). Sirf jis company pe super admin ne `/order-punch-setup` se on kiya (`order_punch_settings`). Har user ka branch me apna web terminal (`terminal_details.terminal_type = 'web'`, baaqi `device`; `order_punch_terminals`) + apna shift (Open / Close Shift) — device wale kaam (lock, POS refresh) `web` pe nahi. Branch / Order type / Status form me company-wise optional (`show_*`, Setup page); chhupe = session branch, Take Away, Delivered. Customer Credit pe advance (POS jaisa `customer_account`). Purana `/pre-order-booking` alag, waisa hi.
- **Billing (SaaS):** `InvoiceSettlementService`, invoice setup, vouchers — retail accounting nahi.

## Khule masle (pehle se maujood, nahi chhede)

- Live webservice SV2 / order-calling status bug (upar); terminal 392 (124) bhi Pending.
- `SalesPoster` / P&L Standard / forecast / reorder sirf status 4 ginte hain.
- `SalesPurgeService` ka "customer_account by opening" doosri company ka data pakad sakta hai.
- `PremiumDashboard` ke `getProfitMargin` / `getTopCustomers` / `getSalesComparison` bina company filter; `Livewire/Chat` (`/chat`) saari companies ke messages.
- `getWebsiteOrdersFilter` (purana) non-admin branch scope; restaurant purane web orders pe order-detail `count(): null`.
- POS Products screen me price `Math.round`; customers list Admin ko poori company ek page pe (Snowhite 11 s).
