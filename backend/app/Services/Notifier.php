<?php

namespace App\Services;

use App\Models\DemoMail;
use Illuminate\Support\Facades\Mail;
use Throwable;

class Notifier
{
    public function send(string $to, string $subject, string $body): void
    {
        // Copy for the in-app demo mailbox (only when demo mode is on).
        if (config('ciphergate.demo')) {
            DemoMail::create(['to' => $to, 'subject' => $subject, 'body' => $body]);
        }
        try {
            Mail::raw($body, fn ($m) => $m->to($to)->subject($subject));
        } catch (Throwable $e) {
            report($e); // a mail outage must not break login
        }
    }
}
