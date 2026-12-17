<?php

use Illuminate\Support\Facades\Schedule;

// Conciliação diária (decisoes-arquitetura.md 3.5), no fuso de config/app.php.
Schedule::command('firearms:reconcile')->dailyAt('12:00');
