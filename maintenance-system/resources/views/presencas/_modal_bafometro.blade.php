{{-- Registar teste de bafómetro. Recebe: $pessoaFixa (opcional) ou $pessoasLista (coleção) --}}
<div class="modal fade" id="mBaf" tabindex="-1">
  <div class="modal-dialog">
    <form class="modal-content pr-form" method="post" action="{{ route('presencas.bafometro.store') }}">@csrf
      <div class="modal-header"><h5 class="modal-title"><i class="bi bi-cup-straw me-1"></i>Teste de bafómetro</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body"><div class="row g-3">
        @if(isset($pessoaFixa))
            <input type="hidden" name="pessoa_id" value="{{ $pessoaFixa->id }}">
            <div class="col-12"><b>{{ $pessoaFixa->nome }}</b> <span class="pr-sub">{{ $pessoaFixa->empresa->nome }}</span></div>
        @else
            <div class="col-12"><label>Pessoa</label>
                <select name="pessoa_id" class="form-select" required>
                    @foreach($pessoasLista as $x)<option value="{{ $x->id }}">{{ $x->nome }} · {{ $x->empresa->codigo }}</option>@endforeach
                </select></div>
        @endif
        <div class="col-6"><label>Valor (g/L)</label><input type="number" step="0.01" min="0" max="9.99" name="valor" class="form-control" required placeholder="0,00"></div>
        <div class="col-6 pr-sub d-flex align-items-end">A partir de {{ number_format(\App\Models\PresencaBafometro::LIMITE, 2, ',', '') }} g/L conta como positivo e avisa logo todos.</div>
        <div class="col-6"><label>Testemunha 1</label><input name="testemunhas[]" class="form-control" maxlength="120"></div>
        <div class="col-6"><label>Testemunha 2</label><input name="testemunhas[]" class="form-control" maxlength="120"></div>
        <div class="col-12"><label>Observações</label><textarea name="observacoes" class="form-control" rows="2" maxlength="1000"></textarea></div>
      </div></div>
      <div class="modal-footer"><button type="button" class="pr-btn" data-bs-dismiss="modal">Cancelar</button><button class="pr-btn verm">Registar teste</button></div>
    </form>
  </div>
</div>
