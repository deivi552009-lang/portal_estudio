<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('guias:purgar-archivadas')->daily();
Schedule::command('guias:publicar-programadas')->everyMinute();
Schedule::command('calendario:enviar-notificaciones-dia')->hourly();
