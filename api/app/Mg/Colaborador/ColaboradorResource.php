<?php


namespace Mg\Colaborador;

use Illuminate\Http\Resources\Json\JsonResource;

class ColaboradorResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array
     */
    public function toArray($request)
    {
        $ret = parent::toArray($request);
        $ret['Ferias'] = $this->FeriasS()->orderBy('aquisitivofim', 'desc')->get();
        $ret['Filial'] = @$this->Filial->filial;
        $ret['ColaboradorCargo'] = ColaboradorCargoResource::collection($this->ColaboradorCargoS()->orderBy('inicio', 'desc')->get());
        // os relógios de ponto em que ele bate (TASK-359)
        $ret['relogios'] = $this->ColaboradorRelogioPontoS()
            ->join('tblrelogioponto', 'tblrelogioponto.codrelogioponto', '=', 'tblcolaboradorrelogioponto.codrelogioponto')
            ->orderBy('tblrelogioponto.relogioponto')
            ->get(['tblrelogioponto.codrelogioponto', 'tblrelogioponto.relogioponto'])
            ->map(fn($r) => ['codrelogioponto' => $r->codrelogioponto, 'relogioponto' => $r->relogioponto])
            ->all();
        return $ret;
    }
}
