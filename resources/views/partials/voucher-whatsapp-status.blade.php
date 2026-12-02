{{-- WhatsApp delivery of a payment voucher; $voucher = App\Models\PaymentVoucher. Inline styles: used in both the v2 (Tailwind) and Admin (Bootstrap) invoice views. --}}
@php
    $waStatus = (string) ($voucher->whatsapp_status ?? '');
    $waStyles = [
        'read' => ['Read', '#047857', '#ecfdf5', '#a7f3d0'],
        'delivered' => ['Delivered', '#0369a1', '#f0f9ff', '#bae6fd'],
        'sent' => ['Sent', '#475569', '#f8fafc', '#e2e8f0'],
        'failed' => ['Not delivered', '#b91c1c', '#fef2f2', '#fecaca'],
        'skipped' => ['Not sent', '#b45309', '#fffbeb', '#fde68a'],
        'pending' => ['Not sent', '#b45309', '#fffbeb', '#fde68a'],
    ];
    $waStyle = $waStyles[$waStatus] ?? null;
    $waWhen = $voucher->whatsapp_status_at ?? $voucher->whatsapp_sent_at ?? null;
@endphp
@if($waStyle)
    <div style="margin-top:6px;max-width:260px;line-height:1.35;">
        <span title="{{ $voucher->whatsapp_to ? 'WhatsApp ' . $voucher->whatsapp_to : '' }}"
              style="display:inline-block;padding:2px 8px;border-radius:999px;font-size:11px;font-weight:700;color:{{ $waStyle[1] }};background:{{ $waStyle[2] }};border:1px solid {{ $waStyle[3] }};">
            WhatsApp: {{ $waStyle[0] }}
        </span>
        @if($waWhen)
            <span style="font-size:11px;color:#64748b;">{{ \Carbon\Carbon::parse($waWhen)->format('M d, h:i A') }}</span>
        @endif
        @if($waStatus === 'failed' && !empty($voucher->whatsapp_error))
            <div style="margin-top:3px;font-size:11px;color:#b91c1c;white-space:normal;word-break:break-word;">{{ \Illuminate\Support\Str::limit($voucher->whatsapp_error, 180) }}</div>
        @endif
    </div>
@endif
