<?php

use Illuminate\Foundation\Inspiring;
use App\Services\AvisosDeAtraso;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Opcional (php artisan schedule:work): sem ele, os atrasos são verificados enquanto alguém usa o sistema
Artisan::command('descargas:avisar-atrasos', function (AvisosDeAtraso $avisos) {
    $this->info($avisos->verificar() . ' aviso(s) de atraso.');
})->purpose('Avisa nos telemóveis os camiões atrasados');

Schedule::command('descargas:avisar-atrasos')->everyMinute()->withoutOverlapping();
