<x-app-layout>
<div class="pr-wrap">
    @include('presencas._topo', [
        'titulo' => 'Empresas e horários',
        'sub'    => 'Cada empresa tem um código (início do número do cartão) e o horário que vale para as suas pessoas.',
        'accoes' => '<button type="button" class="pr-btn azul" onclick="abrirEmpresa()"><i class="bi bi-plus-lg"></i>Nova empresa</button>',
    ])

    <div class="pr-card">
        @if($empresas->isEmpty())
            <div class="pr-vazio">Ainda não há empresas. Crie a primeira (por exemplo FEM, código FEM).</div>
        @else
        <table class="pr-tab">
            <thead><tr><th>Empresa</th><th>Código</th><th>Entrada</th><th>Saída</th><th>Sábado</th><th>Tolerância</th><th>Pessoas</th><th></th></tr></thead>
            <tbody>
            @foreach($empresas as $e)
                <tr>
                    <td class="pr-nome">{{ $e->nome }}</td>
                    <td><span class="pr-mat">{{ $e->codigo }}</span> <span class="pr-sub">ex. {{ $e->codigo }}-0001</span></td>
                    <td>{{ $e->hora_entrada }}</td>
                    <td>{{ $e->hora_saida }}</td>
                    <td>{{ $e->sabado_saida ? 'até ' . $e->sabado_saida : 'não trabalha' }}</td>
                    <td>{{ $e->tolerancia_min }} min</td>
                    <td>{{ $e->pessoas_count }}</td>
                    <td class="text-end"><button type="button" class="pr-btn" style="padding:5px 9px" onclick='abrirEmpresa(@json($e))'><i class="bi bi-pencil"></i></button></td>
                </tr>
            @endforeach
            </tbody>
        </table>
        @endif
    </div>
    <p class="pr-sub mt-2">A tolerância é quantos minutos depois da hora de entrada ainda não contam como atraso. Quem entra 3 horas ou mais depois da hora fica marcado «entrou a meio do dia».</p>
</div>

<div class="modal fade" id="mEmpresa" tabindex="-1">
  <div class="modal-dialog">
    <form class="modal-content pr-form" method="post" id="fEmpresa" action="{{ route('presencas.empresas.store') }}">
      @csrf
      <input type="hidden" name="_method" id="eMetodo" value="POST">
      <div class="modal-header"><h5 class="modal-title" id="eTitulo">Nova empresa</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <div class="row g-3">
          <div class="col-8"><label>Nome</label><input name="nome" id="eNome" class="form-control" required maxlength="120"></div>
          <div class="col-4"><label>Código</label><input name="codigo" id="eCodigo" class="form-control text-uppercase" required minlength="2" maxlength="10" placeholder="FEM"></div>
          <div class="col-4"><label>Entrada</label><input type="time" name="hora_entrada" id="eEnt" class="form-control" required value="07:30"></div>
          <div class="col-4"><label>Saída</label><input type="time" name="hora_saida" id="eSai" class="form-control" required value="17:00"></div>
          <div class="col-4"><label>Tolerância (min)</label><input type="number" name="tolerancia_min" id="eTol" class="form-control" required min="0" max="120" value="10"></div>
          <div class="col-6"><label>Sábado: saída às</label><input type="time" name="sabado_saida" id="eSab" class="form-control"></div>
          <div class="col-6 pr-sub d-flex align-items-end">Vazio = não trabalha ao sábado.</div>
          <div class="col-12 pr-sub" id="eAviso" style="display:none">O código já está nos cartões impressos, por isso não muda.</div>
        </div>
      </div>
      <div class="modal-footer"><button type="button" class="pr-btn" data-bs-dismiss="modal">Cancelar</button><button class="pr-btn azul">Gravar</button></div>
    </form>
  </div>
</div>
<script>
const URL_EMP = @json(route('presencas.empresas.update', '__ID__'));
function abrirEmpresa(e) {
    const f = document.getElementById('fEmpresa');
    f.reset();
    f.action = e ? URL_EMP.replace('__ID__', e.id) : @json(route('presencas.empresas.store'));
    document.getElementById('eMetodo').value = e ? 'PUT' : 'POST';
    document.getElementById('eTitulo').textContent = e ? 'Editar ' + e.nome : 'Nova empresa';
    if (e) {
        document.getElementById('eNome').value = e.nome;
        document.getElementById('eCodigo').value = e.codigo;
        document.getElementById('eCodigo').readOnly = e.pessoas_count > 0;
        document.getElementById('eAviso').style.display = e.pessoas_count > 0 ? '' : 'none';
        document.getElementById('eEnt').value = e.hora_entrada;
        document.getElementById('eSai').value = e.hora_saida;
        document.getElementById('eTol').value = e.tolerancia_min;
        document.getElementById('eSab').value = e.sabado_saida || '';
    } else {
        document.getElementById('eCodigo').readOnly = false;
        document.getElementById('eAviso').style.display = 'none';
    }
    bootstrap.Modal.getOrCreateInstance(document.getElementById('mEmpresa')).show();
}
</script>
</x-app-layout>
