<?php

namespace App\Http\Middleware;

use Closure;
use Mg\Pdv\PdvService;

// Rotas que exigem o dispositivo (TASK-197): o uuid vem no cabecalho X-Pdv e o dispositivo
// ativo fica na requisicao para o controller ($request->attributes->get('pdv')).
// `pdv` exige quem vende; `pdv:orcamento`, quem vende ou o quiosque; `pdv:ativo`, so' o
// dispositivo ativo (TASK-400): ver PdvService::autoriza
class AutorizaPdv
{
    public function handle($request, Closure $next, ?string $modo = null)
    {
        $request->attributes->set('pdv', PdvService::autoriza($request, $modo));
        return $next($request);
    }
}
