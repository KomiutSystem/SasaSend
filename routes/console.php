<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| Scheduled tasks
|--------------------------------------------------------------------------
|
| SMS delivery-receipt (DLR) polling keeps sms_messages.dlr_status fresh for
| recently-sent messages. Monthly invoice generation rolls usage_meters into
| provider invoices for the previous billing period.
|
*/

// Poll the SMS gateway for delivery receipts every ten minutes.
Schedule::command('sms:poll-dlr')
    ->everyTenMinutes()
    ->withoutOverlapping()
    ->runInBackground();

// Generate provider invoices for the previous month, early on the 1st.
Schedule::command('billing:generate-invoices')
    ->monthlyOn(1, '02:00')
    ->withoutOverlapping();
