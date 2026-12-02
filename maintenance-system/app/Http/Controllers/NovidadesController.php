<?php

namespace App\Http\Controllers;

use App\Services\Novidades;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Quantas novidades a pessoa tem: para o menu, o separador e o ícone da app (web e tablet). */
class NovidadesController extends Controller
{
    public function __invoke(Request $request, Novidades $novidades): JsonResponse
    {
        return response()->json($novidades->contar($request->user()))->header('Cache-Control', 'no-store');
    }
}
