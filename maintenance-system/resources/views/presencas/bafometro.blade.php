<x-app-layout>
<div class="pr-wrap">
    @include('presencas._topo', [
        'titulo' => 'Testes de bafómetro',
        'sub'    => 'Um teste positivo avisa logo todos. Imprima o auto, as testemunhas assinam e depois anexe o scan.',
        'accoes' => '<button type="button" class="pr-btn verm" onclick="bootstrap.Modal.getOrCreateInstance(document.getElementById(\'mBaf\')).show()"><i class="bi bi-plus-lg"></i>Novo teste</button>',
    ])
    <div class="pr-card">
        @if($testes->isEmpty())<div class="pr-vazio">Ainda não há testes registados.</div>@else
        <div class="table-responsive">
        <table class="pr-tab">
            <thead><tr><th>Quando</th><th>Pessoa</th><th>Resultado</th><th>Testemunhas</th><th>Registado por</th><th>Auto</th></tr></thead>
            <tbody>
            @foreach($testes as $b)
                <tr>
                    <td>{{ $b->em->setTimezone('Africa/Maputo')->format('d/m/Y H:i') }}</td>
                    <td><a class="pr-nome" href="{{ route('presencas.pessoas.ficha', $b->pessoa) }}">{{ $b->pessoa->nome }}</a><div class="pr-sub">{{ $b->pessoa->empresa->nome }}</div></td>
                    <td><span class="pr-chip {{ $b->positivo ? 'vermelho' : 'verde' }}">{{ number_format($b->valor, 2, ',', '') }} g/L · {{ $b->positivo ? 'POSITIVO' : 'negativo' }}</span></td>
                    <td class="pr-sub">{{ implode(', ', $b->testemunhas ?? []) ?: '—' }}</td>
                    <td class="pr-sub">{{ $b->feitoPor?->name }}</td>
                    <td class="text-nowrap">
                        @if($b->positivo)
                            <a class="pr-btn" style="padding:4px 10px" target="_blank" href="{{ route('presencas.bafometro.auto', $b) }}"><i class="bi bi-printer"></i>Imprimir</a>
                            @if($b->documento_path)<a class="pr-btn" style="padding:4px 10px" target="_blank" href="{{ route('presencas.bafometro.ver-documento', $b) }}"><i class="bi bi-paperclip"></i>Assinado</a>
                            @else<a class="pr-btn" style="padding:4px 10px" href="{{ route('presencas.pessoas.ficha', $b->pessoa) }}"><i class="bi bi-upload"></i>Anexar</a>@endif
                        @else — @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
        </div>
        <div class="p-3">{{ $testes->links() }}</div>
        @endif
    </div>
</div>
@include('presencas._modal_bafometro')
</x-app-layout>
