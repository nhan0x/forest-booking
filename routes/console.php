<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('forest:sync-sample-sheets')
    ->dailyAt((string) config('sample_sheets.schedule_time', '22:00'))
    ->timezone((string) config('sample_sheets.timezone', 'Asia/Ho_Chi_Minh'))
    ->withoutOverlapping(15);

Schedule::command('payments:prune-proofs')
    ->dailyAt('03:00')
    ->timezone('Asia/Ho_Chi_Minh')
    ->withoutOverlapping(15);
