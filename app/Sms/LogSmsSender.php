<?php

namespace App\Sms;

use Illuminate\Support\Facades\Log;

/** Local development: writes the text to the log instead of sending it. */
class LogSmsSender implements SmsSender
{
    public function send(string $to, string $message): ?string
    {
        Log::info('SMS (log driver, not sent)', ['to' => $to, 'message' => $message]);

        return null;
    }
}
