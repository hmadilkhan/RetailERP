<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Invoice;
use App\Models\PaymentVoucher;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class PaymentVoucherService
{
    public function createVoucherNumber(Carbon $paymentDate): string
    {
        $seriesPrefix = 'PRV-' . $paymentDate->format('Ym');

        $lastVoucher = PaymentVoucher::where('voucher_no', 'like', $seriesPrefix . '%')
            ->orderByDesc('voucher_no')
            ->first();

        $sequence = 1;
        if ($lastVoucher) {
            $lastSequence = (int) substr((string) $lastVoucher->voucher_no, -4);
            $sequence = $lastSequence + 1;
        }

        return $seriesPrefix . str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
    }

    public function storeVoucherPdf(PaymentVoucher $voucher, array $options = []): array
    {
        $voucher->loadMissing(['company', 'paymentMode', 'invoicePayments.invoice', 'screenshots']);
        $yearlyInvoices = $this->getYearlyInvoiceSummary($voucher);
        $includeScreenshots = (bool) ($options['include_screenshots'] ?? true);
        $screenshots = collect();

        if ($includeScreenshots) {
            $screenshots = $voucher->screenshots->map(function ($screenshot) {
                $disk = $screenshot->disk ?: 'public';
                $path = $screenshot->file_path;

                if (!$path || !Storage::disk($disk)->exists($path)) {
                    return null;
                }

                $mimeType = $screenshot->mime_type ?: Storage::disk($disk)->mimeType($path);

                return [
                    'name' => $screenshot->original_name ?: $screenshot->file_name,
                    'url' => $screenshot->url,
                    'data_uri' => 'data:' . $mimeType . ';base64,' . base64_encode(Storage::disk($disk)->get($path)),
                ];
            })->filter()->values();
        }

        $pdf = Pdf::loadView('Admin.Billing.payments.voucher-pdf', [
            'voucher' => $voucher,
            'yearlyInvoices' => $yearlyInvoices,
            'screenshots' => $screenshots,
        ]);

        $filename = 'payment-voucher-' . preg_replace('/[^A-Za-z0-9._-]/', '-', (string) $voucher->voucher_no) . '.pdf';
        $directory = 'pdfs/payment-vouchers';
        $path = $directory . '/' . $filename;

        Storage::disk('public')->put($path, $pdf->output());

        $voucher->pdf_path = $path;
        $voucher->save();

        return [
            'filename' => $filename,
            'path' => $path,
            'url' => url(Storage::disk('public')->url($path)),
        ];
    }

    public function sendVoucherToWhatsapp(PaymentVoucher $voucher, array $options = []): array
    {
        $voucher->loadMissing(['company', 'paymentMode', 'invoicePayments.invoice', 'screenshots']);

        $company = $voucher->company;
        if (!$company) {
            throw new \RuntimeException('Payment voucher company not found.');
        }

        $to = $this->resolveWhatsAppNumber($company, $options['to'] ?? null);
        if (!$to) {
            $voucher->whatsapp_status = 'skipped';
            $voucher->save();

            return [
                'status' => 'skipped',
                'reason' => 'Company WhatsApp number is not configured.',
            ];
        }

        $templateName = (string) ($options['template'] ?? config('services.whatsapp.templates.billing_invoice', 'report'));
        $language = (string) ($options['language'] ?? config('services.whatsapp.template_lang', 'en'));
        if ($templateName === '') {
            $voucher->whatsapp_status = 'skipped';
            $voucher->save();

            return [
                'status' => 'skipped',
                'reason' => 'WhatsApp voucher template is not configured.',
            ];
        }

        $document = $this->storeVoucherPdf($voucher, [
            'include_screenshots' => (bool) ($options['include_screenshots'] ?? true),
        ]);
        $response = $this->sendWhatsAppTemplateWithDocument(
            $to,
            $templateName,
            $language,
            $document['url'],
            $document['filename'],
            [
                (string) $company->name,
                'Payment Receive Voucher',
                $voucher->voucher_no,
            ]
        );

        if (!$response->successful()) {
            $voucher->whatsapp_status = 'failed';
            $voucher->whatsapp_to = $to;
            if (self::tracksDelivery()) {
                $voucher->whatsapp_message_id = null;
                $voucher->whatsapp_error = Str::limit('(HTTP ' . $response->status() . ') '
                    . ($response->json('error.message') ?? $response->body()), 495);
                $voucher->whatsapp_status_at = now();
            }
            $voucher->save();

            Log::warning('WhatsApp payment voucher send failed', [
                'voucher_id' => $voucher->id,
                'voucher_no' => $voucher->voucher_no,
                'company_id' => $company->company_id,
                'status' => $response->status(),
                'response' => $response->body(),
            ]);

            throw new \RuntimeException('WhatsApp send failed with status ' . $response->status() . '.');
        }

        $voucher->whatsapp_status = 'sent';
        $voucher->whatsapp_to = $to;
        $voucher->whatsapp_sent_at = now();
        if (self::tracksDelivery()) {
            // Meta accepting the request is not delivery: the webhook reports
            // failed / delivered / read later against this message id.
            $voucher->whatsapp_message_id = $response->json('messages.0.id');
            $voucher->whatsapp_error = null;
            $voucher->whatsapp_status_at = now();
        }
        $voucher->save();

        return [
            'status' => 'sent',
            'to' => $to,
            'filename' => $document['filename'],
            'url' => $document['url'],
        ];
    }

    /**
     * Writes a WhatsApp webhook status (sent / delivered / read / failed) to the
     * voucher that message belongs to. Returns false when no voucher has that id.
     */
    public function applyWhatsAppStatus(array $status): bool
    {
        $messageId = (string) ($status['id'] ?? '');
        $state = (string) ($status['status'] ?? '');
        if ($messageId === '' || !self::tracksDelivery()) {
            return false;
        }

        $voucher = PaymentVoucher::where('whatsapp_message_id', $messageId)->first();
        if (!$voucher) {
            return false;
        }

        $rank = ['pending' => 0, 'sent' => 1, 'delivered' => 2, 'read' => 3];
        $at = isset($status['timestamp']) && ctype_digit((string) $status['timestamp'])
            ? Carbon::createFromTimestamp((int) $status['timestamp'])->setTimezone(config('app.timezone'))
            : now();

        if ($state === 'failed') {
            $error = $status['errors'][0] ?? [];
            $text = trim(implode(' ', array_filter([
                isset($error['code']) ? '(' . $error['code'] . ')' : null,
                $error['title'] ?? $error['message'] ?? 'Message failed',
                isset($error['error_data']['details']) ? '- ' . $error['error_data']['details'] : null,
            ])));

            $voucher->whatsapp_status = 'failed';
            $voucher->whatsapp_error = Str::limit($text, 495);
        } elseif (isset($rank[$state])) {
            // Webhooks can arrive out of order: never step back (read -> delivered),
            // and a failure stays a failure.
            $current = (string) $voucher->whatsapp_status;
            if ($current === 'failed' || ($rank[$current] ?? -1) >= $rank[$state]) {
                return true;
            }
            $voucher->whatsapp_status = $state;
        } else {
            return true;
        }

        $voucher->whatsapp_status_at = $at;
        $voucher->save();

        if ($state === 'failed') {
            Log::warning('WhatsApp payment voucher delivery failed', [
                'voucher_id' => $voucher->id,
                'voucher_no' => $voucher->voucher_no,
                'company_id' => $voucher->company_id,
                'to' => $voucher->whatsapp_to,
                'error' => $voucher->whatsapp_error,
            ]);
        }

        return true;
    }

    public static function tracksDelivery(): bool
    {
        static $has = null;

        // SHOW COLUMNS (not information_schema): cheap, and sees a session's temporary table too.
        return $has ??= !empty(DB::select("SHOW COLUMNS FROM payment_vouchers LIKE 'whatsapp_message_id'"));
    }

    private function sendWhatsAppTemplateWithDocument(
        string $to,
        string $templateName,
        string $language,
        string $documentUrl,
        string $filename,
        array $bodyParameters
    ) {
        $token = config('services.whatsapp.token');
        $phoneId = config('services.whatsapp.phone_id');

        if (!$token || !$phoneId) {
            throw new \RuntimeException('WhatsApp credentials are not configured.');
        }

        $payload = [
            'messaging_product' => 'whatsapp',
            'to' => $to,
            'type' => 'template',
            'template' => [
                'name' => $templateName,
                'language' => [
                    'code' => $language,
                ],
                'components' => [
                    [
                        'type' => 'header',
                        'parameters' => [
                            [
                                'type' => 'document',
                                'document' => [
                                    'link' => $documentUrl,
                                    'filename' => $filename,
                                ],
                            ],
                        ],
                    ],
                    [
                        'type' => 'body',
                        'parameters' => array_map(function ($value) {
                            return [
                                'type' => 'text',
                                'text' => (string) $value,
                            ];
                        }, $bodyParameters),
                    ],
                ],
            ],
        ];

        return Http::withToken($token)
            ->post("https://graph.facebook.com/v17.0/{$phoneId}/messages", $payload);
    }

    private function resolveWhatsAppNumber(Company $company, ?string $fallback = null): ?string
    {
        $candidates = [
            $fallback,
            $company->whatsapp_number ?? null,
            $company->mobile_contact ?? null,
        ];

        foreach ($candidates as $candidate) {
            $normalized = $this->normalizeWhatsAppNumber($candidate);
            if ($normalized) {
                return $normalized;
            }
        }

        return null;
    }

    private function normalizeWhatsAppNumber(?string $value): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $value);
        if ($digits === '') {
            return null;
        }

        if (str_starts_with($digits, '0092')) {
            $digits = substr($digits, 2);
        }

        if (str_starts_with($digits, '0')) {
            $digits = substr($digits, 1);
        }

        if (!str_starts_with($digits, '92')) {
            $digits = '92' . $digits;
        }

        return preg_match('/^92\d{10}$/', $digits) ? $digits : null;
    }

    private function getYearlyInvoiceSummary(PaymentVoucher $voucher)
    {
        $year = Carbon::parse($voucher->payment_date)->year;

        return Invoice::where('company_id', $voucher->company_id)
            ->whereYear('invoice_date', $year)
            ->where('status', '!=', 'void')
            ->orderBy('invoice_date')
            ->orderBy('id')
            ->get()
            ->map(function (Invoice $invoice) {
                $months = Carbon::parse($invoice->period_start)->startOfMonth()
                    ->diffInMonths(Carbon::parse($invoice->period_end)->startOfMonth()) + 1;

                return [
                    'invoice_no' => $invoice->invoice_no,
                    'period' => date('M d, Y', strtotime($invoice->period_start)) . ' to ' . date('M d, Y', strtotime($invoice->period_end)),
                    'months' => $months,
                    'total_amount' => (float) $invoice->total_amount,
                    'paid_amount' => (float) $invoice->paid_amount,
                    'balance_amount' => (float) $invoice->balance_amount,
                ];
            })
            ->values();
    }
}
