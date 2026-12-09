<?php

namespace App\Sms;

/** SMS switched off: nothing is sent. */
class NullSmsSender implements SmsSender
{
    public function send(string $to, string $message): ?string
    {
        return null;
    }
}
