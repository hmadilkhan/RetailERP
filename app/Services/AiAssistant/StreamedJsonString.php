<?php

namespace App\Services\AiAssistant;

/**
 * Reads one string field out of a JSON object while the object is still
 * arriving in pieces, and hands back the field's text as it grows.
 *
 * The assistant's message travels inside its offer_replies call, and the call's
 * input streams in as raw JSON fragments; this lets the message be shown
 * and spoken word by word instead of when the whole call is finished.
 */
class StreamedJsonString
{
    private string $buffer = '';

    /** Where the field's value starts in the buffer, once found. */
    private ?int $start = null;

    /** How far into the value has been decoded and handed out. */
    private int $read = 0;

    private bool $closed = false;

    public function __construct(private string $field) {}

    /** Takes the next fragment; returns the field's newly decoded text (possibly ''). */
    public function feed(string $fragment): string
    {
        if ($this->closed) {
            return '';
        }

        $this->buffer .= $fragment;

        if ($this->start === null) {
            if (! preg_match('/"'.preg_quote($this->field, '/').'"\s*:\s*"/', $this->buffer, $match, PREG_OFFSET_CAPTURE)) {
                return '';
            }

            $this->start = $match[0][1] + strlen($match[0][0]);
            $this->read = $this->start;
        }

        $out = '';
        $length = strlen($this->buffer);
        $i = $this->read;

        while ($i < $length) {
            $char = $this->buffer[$i];

            if ($char === '"') {
                $this->closed = true;
                $i++;

                break;
            }

            if ($char !== '\\') {
                // Copy a run of plain bytes (multi-byte characters arrive whole).
                $next = strcspn($this->buffer, '"\\', $i);
                $out .= substr($this->buffer, $i, $next);
                $i += $next;

                continue;
            }

            // An escape: wait for the rest of it if it has not arrived.
            if ($i + 1 >= $length) {
                break;
            }

            $escape = $this->buffer[$i + 1];

            if ($escape === 'u') {
                if ($i + 6 > $length) {
                    break;
                }

                $code = hexdec(substr($this->buffer, $i + 2, 4));

                // A surrogate pair needs its second half before it can be decoded.
                if ($code >= 0xD800 && $code <= 0xDBFF) {
                    if ($i + 12 > $length) {
                        break;
                    }

                    $low = hexdec(substr($this->buffer, $i + 8, 4));
                    $code = 0x10000 + (($code - 0xD800) << 10) + ($low - 0xDC00);
                    $i += 6;
                }

                $out .= mb_chr($code, 'UTF-8');
                $i += 6;

                continue;
            }

            $out .= match ($escape) {
                'n' => "\n",
                't' => "\t",
                'r' => "\r",
                'b' => "\x08",
                'f' => "\f",
                default => $escape, // \" \\ \/
            };
            $i += 2;
        }

        $this->read = $i;

        return $out;
    }
}
