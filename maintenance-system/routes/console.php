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

Artisan::command('pedidos-internos:lembrete', function (\App\Services\LembretePedidosInternos $l) {
    $this->info($l->enviarSeForHora() . ' pedido(s) pendente(s) no lembrete.');
})->purpose('Avisa os super-admins dos pedidos internos pendentes há mais de um dia (uma vez por dia)');

Artisan::command('backup:diario', function (\App\Services\BackupBaseDados $b) {
    $f = $b->diaria();
    $this->info($f ? "Cópia criada: $f" : 'A cópia de hoje já existe.');
})->purpose('Cópia diária da base de dados (guarda 14 dias)');

Schedule::command('backup:diario')->hourly()->withoutOverlapping();

Schedule::command('pedidos-internos:lembrete')->everyFiveMinutes()->withoutOverlapping();

Artisan::command('descargas:lembrete-turno', function (\App\Services\LembreteTurno $l) {
    $this->info($l->enviarSeForHora() . ' operação(ões) avisada(s) para conferir o turno.');
})->purpose('Às 07:00 e 19:00 (Maputo) pede para conferir o turno das operações em curso');

Schedule::command('descargas:lembrete-turno')->everyMinute()->withoutOverlapping();
