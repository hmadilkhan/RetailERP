<?php

namespace App\Services\AiAssistant\Speech;

use Psr\Http\Message\StreamInterface;

/** The assistant's voice: text read aloud, as MP3. Languages: `ur` or `en`. */
interface TextToSpeech
{
    public function speak(string $text, string $lang): string;

    /**
     * The same audio as a stream that can be passed on while the service is
     * still producing it, so playback starts on the first bytes.
     */
    public function open(string $text, string $lang): StreamInterface;
}
