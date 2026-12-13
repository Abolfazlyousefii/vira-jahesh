<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Modules\Sales\Actions\ManageProforma;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('vira:proformas:expire', function (): void {
    $this->info((string) app(ManageProforma::class)->expire());
})->purpose('Close expired sales reservations');

Schedule::command('vira:proformas:expire')->everyMinute()->withoutOverlapping();
