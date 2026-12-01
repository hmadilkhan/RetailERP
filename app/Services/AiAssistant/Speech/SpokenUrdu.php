<?php

namespace App\Services\AiAssistant\Speech;

/**
 * Urdu-script text made ready for a voice that reads it literally.
 * ElevenLabs' Reva (first on eleven_multilingual_v2) misread "Rs 49,476" inside an
 * Urdu sentence and said بکر and منتظر wrongly; the same sentence with the
 * amount in words, an English word in English letters and منتظر with its vowel
 * marks sounded right (chosen by ear on 2026-11-27, sample 2 of 6).
 *
 * Only the spoken copy changes: the chat still shows the figures. Order
 * and sheet numbers (ORD-000031), times (10:30) and anything joined to
 * letters stay as they are.
 */
class SpokenUrdu
{
    private const ONES = [
        'صفر', 'ایک', 'دو', 'تین', 'چار', 'پانچ', 'چھ', 'سات', 'آٹھ', 'نو',
        'دس', 'گیارہ', 'بارہ', 'تیرہ', 'چودہ', 'پندرہ', 'سولہ', 'سترہ', 'اٹھارہ', 'انیس',
        'بیس', 'اکیس', 'بائیس', 'تئیس', 'چوبیس', 'پچیس', 'چھبیس', 'ستائیس', 'اٹھائیس', 'انتیس',
        'تیس', 'اکتیس', 'بتیس', 'تینتیس', 'چونتیس', 'پینتیس', 'چھتیس', 'سینتیس', 'اڑتیس', 'انتالیس',
        'چالیس', 'اکتالیس', 'بیالیس', 'تینتالیس', 'چوالیس', 'پینتالیس', 'چھیالیس', 'سینتالیس', 'اڑتالیس', 'انچاس',
        'پچاس', 'اکیاون', 'باون', 'ترپن', 'چون', 'پچپن', 'چھپن', 'ستاون', 'اٹھاون', 'انسٹھ',
        'ساٹھ', 'اکسٹھ', 'باسٹھ', 'تریسٹھ', 'چونسٹھ', 'پینسٹھ', 'چھیاسٹھ', 'سڑسٹھ', 'اڑسٹھ', 'انہتر',
        'ستر', 'اکہتر', 'بہتر', 'تہتر', 'چوہتر', 'پچہتر', 'چھہتر', 'ستتر', 'اٹھہتر', 'اناسی',
        'اسی', 'اکیاسی', 'بیاسی', 'تراسی', 'چوراسی', 'پچاسی', 'چھیاسی', 'ستاسی', 'اٹھاسی', 'نواسی',
        'نوے', 'اکانوے', 'بانوے', 'ترانوے', 'چورانوے', 'پچانوے', 'چھیانوے', 'ستانوے', 'اٹھانوے', 'ننانوے',
    ];

    /** Largest first: the South Asian grouping people say amounts in. */
    private const SCALES = [10_000_000 => 'کروڑ', 100_000 => 'لاکھ', 1000 => 'ہزار', 100 => 'سو'];

    /**
     * Words the voice says wrongly, and how it says them right: English
     * words of the system that the assistant sometimes spells in Urdu letters,
     * and Urdu words that need their vowel marks. Add to it as they come up.
     */
    private const WORDS = [
        // Said "tack" even on eleven_v4_turbo (heard 2026-11-27).
        'ٹک' => 'tick',
        'منتظر' => 'مُنتظِر',
        // Heard on the RetailERP assistant, 2026-12-01 (Snowhite): بل read as "ball", اوسط as "osat".
        // Pakistani business Urdu says these in English anyway.
        'بلوں' => 'bills',
        'بلز' => 'bills',
        'بل' => 'bill',
        'اوسطاً' => 'average',
        'اوسط' => 'average',
    ];

    /** کل meaning "total" (read as kal, "yesterday"), when an amount or a total-like word follows. */
    private const TOTAL = '/(?<!\p{L})کل(?=\s+(?:سیلز|رقم|خرچ|گاہک|آرڈر|بل|ملا|ڈسکاؤنٹ|منافع|\d))/u';

    public static function forVoice(string $text): string
    {
        // Roman Urdu and English are read well as they are.
        if (preg_match('/\p{Arabic}/u', $text) !== 1) {
            return $text;
        }

        foreach (self::WORDS as $written => $spoken) {
            $text = preg_replace('/(?<!\p{L})'.preg_quote($written, '/').'(?!\p{L})/u', $spoken, $text);
        }

        $text = preg_replace(self::TOTAL, 'ٹوٹل', $text);

        // "78.7 لاکھ" / "1.08 کروڑ": the fraction said as the next unit down (78 لاکھ 70 ہزار, ایک کروڑ آٹھ لاکھ).
        $text = preg_replace_callback('/(?<![\p{L}\d.])(\d+)\.(\d{1,2})\s*(لاکھ|کروڑ)/u', function (array $m) {
            $whole = (int) $m[1];
            $fraction = (int) str_pad($m[2], 2, '0');

            if ($m[3] === 'کروڑ') {
                return self::words($whole).' کروڑ'.($fraction > 0 ? ' '.self::words($fraction).' لاکھ' : '');
            }

            return self::words($whole).' لاکھ'.($fraction > 0 ? ' '.self::words($fraction * 1000).'' : '');
        }, $text);

        // "Rs 49,476" or "Rs. 7,440.50": rupees, and paisa when there are any.
        $text = preg_replace_callback('/\bRs\.?\s*(\d[\d,]*)(?:\.(\d{1,2}))?(?![\d\p{L}])/u', function (array $m) {
            $rupees = self::number($m[1]);
            $paisa = isset($m[2]) ? (int) str_pad($m[2], 2, '0') : 0;

            if ($rupees === null) {
                return $m[0];
            }

            return $rupees.' روپے'.($paisa > 0 ? ' '.self::ONES[$paisa].' پیسے' : '');
        }, $text);

        // "5%": percent.
        $text = preg_replace_callback('/(?<![\p{L}\d\-\/:.])(\d[\d,]*)\s?%/u', fn (array $m) => (self::number($m[1]) ?? $m[1]).' فیصد', $text);

        // Any other number standing on its own: not part of ORD-000031, 10:30, 2.5 or 25/11.
        return preg_replace_callback('/(?<![\p{L}\d\-\/:.,])\d{1,3}(?:,\d{2,3})+(?![\d\p{L}\-\/:]|[.,]\d)|(?<![\p{L}\d\-\/:.,])\d+(?![\d\p{L}\-\/:]|[.,]\d)/u', fn (array $m) => self::number($m[0]) ?? $m[0], $text);
    }

    /** "49,476" as انچاس ہزار چار سو چھہتر; null when it is too long to be an amount. */
    public static function number(string $digits): ?string
    {
        $digits = str_replace(',', '', $digits);

        if ($digits === '' || strlen($digits) > 11 || ! ctype_digit($digits)) {
            return null;
        }

        return self::words((int) $digits);
    }

    private static function words(int $n): string
    {
        if ($n < 100) {
            return self::ONES[$n];
        }

        $parts = [];

        foreach (self::SCALES as $size => $name) {
            if ($n >= $size) {
                // Above a crore the count of crores is itself a number in words.
                $parts[] = self::words(intdiv($n, $size)).' '.$name;
                $n %= $size;
            }
        }

        if ($n > 0) {
            $parts[] = self::ONES[$n];
        }

        return implode(' ', $parts);
    }
}
