<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Conciliação diária (decisoes-arquitetura.md 3.5), no fuso de config/app.php.
Schedule::command('firearms:reconcile')->dailyAt('12:00');
