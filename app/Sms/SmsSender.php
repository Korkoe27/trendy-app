<?php

namespace App\Sms;

/** Sends one text message. Implementations throw on failure; callers decide whether that matters. */
interface SmsSender
{
    public function send(string $to, string $message): ?string;
}
