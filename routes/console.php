<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('orders:send-dispatch-emails')
    ->everyFourHours()
    ->withoutOverlapping();

Schedule::command('orders:send-delivered-review-emails')
    ->everyFourHours()
    ->withoutOverlapping();
