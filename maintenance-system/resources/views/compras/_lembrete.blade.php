{{-- Uma vez por dia, aos super-admins: pedidos internos pendentes há mais de um dia, com justificação opcional --}}
@php
    $mostrarLembrete = false;
    if (auth()->check() && auth()->user()->hasRole('super-admin')
        && ! request()->routeIs('compras.justificar')
        && ! \Illuminate\Support\Facades\Cache::has('lembrete-visto:' . auth()->id() . ':' . now(\App\Services\LembretePedidosInternos::TZ)->toDateString())) {
        try {
            $pendentesLembrete = app(\App\Services\LembretePedidosInternos::class)->lista();
            $mostrarLembrete = count($pendentesLembrete) > 0;
        } catch (\Throwable) {
            $mostrarLembrete = false; // sem a tabela (servidor ainda por actualizar): não mostra
        }
    }
@endphp
@if ($mostrarLembrete)
<div class="modal fade" id="modalLembrete" tabindex="-1" aria-labelledby="lembreteTitulo" data-bs-backdrop="static">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <form method="POST" action="{{ route('compras.justificar') }}" class="modal-content border-0 shadow-lg" style="border-radius:14px;overflow:hidden;">
            @csrf
            <div class="modal-header" style="background:#fffbeb;">
                <div>
                    <h2 class="modal-title h6 fw-bold mb-0" id="lembreteTitulo"><i class="fas fa-hourglass-half me-2" style="color:#d97706;"></i>
                        {{ count($pendentesLembrete) === 1 ? '1 pedido interno pendente' : count($pendentesLembrete) . ' pedidos internos pendentes' }} há mais de um dia</h2>
                    <div class="text-muted" style="font-size:.78rem;">Se quiser, diga porque continuam parados. Quem pediu recebe a justificação.</div>
                </div>
            </div>
            <div class="modal-body" style="max-height:60vh;overflow-y:auto;">
                @foreach ($pendentesLembrete as $p)
                <div class="border rounded-3 p-3 mb-2">
                    <div class="d-flex flex-wrap justify-content-between gap-2" style="font-size:.85rem;">
                        <span><b>Nº {{ $p['id'] }}</b> · {{ $p['pedido_por'] ?? '—' }} · <span class="{{ $p['urgencia'] === 'Crítica' ? 'text-danger fw-bold' : ($p['urgencia'] === 'Alta' ? 'text-warning fw-bold' : 'text-muted') }}">{{ $p['urgencia'] }}</span></span>
                        <span class="badge {{ $p['dias'] >= 3 ? 'bg-danger' : 'bg-warning text-dark' }}">{{ $p['dias'] }} {{ $p['dias'] === 1 ? 'dia' : 'dias' }}</span>
                    </div>
                    <div class="text-muted mt-1" style="font-size:.8rem;">{{ implode(' · ', array_slice($p['artigos'], 0, 4)) }}{{ count($p['artigos']) > 4 ? ' …' : '' }}</div>
                    @if ($p['justificacao'])
                    <div class="mt-1 fst-italic" style="font-size:.78rem;color:#64748b;">Última: “{{ $p['justificacao']['texto'] }}” · {{ $p['justificacao']['quem'] }}</div>
                    @endif
                    <label class="visually-hidden" for="just{{ $p['id'] }}">Justificação do pedido {{ $p['id'] }}</label>
                    <textarea id="just{{ $p['id'] }}" name="justificacao[{{ $p['id'] }}]" class="form-control form-control-sm mt-2" rows="2" maxlength="1000" placeholder="Justificação (opcional)"></textarea>
                </div>
                @endforeach
            </div>
            <div class="modal-footer">
                <a href="{{ route('compras.index') }}" class="btn btn-link me-auto" onclick="lembreteAgoraNao()">Ver os pedidos</a>
                <button type="button" class="btn btn-light" onclick="lembreteAgoraNao(); bootstrap.Modal.getInstance(document.getElementById('modalLembrete')).hide();">Agora não</button>
                <button class="btn btn-primary fw-bold">Guardar</button>
            </div>
        </form>
    </div>
</div>
<script>
function lembreteAgoraNao() {
    fetch(@js(route('compras.agora-nao')), { method: 'POST', headers: { 'X-CSRF-TOKEN': @js(csrf_token()), Accept: 'application/json' }, keepalive: true });
}
document.addEventListener('DOMContentLoaded', function () {
    if (window.bootstrap) bootstrap.Modal.getOrCreateInstance(document.getElementById('modalLembrete')).show();
});
</script>
@endif
