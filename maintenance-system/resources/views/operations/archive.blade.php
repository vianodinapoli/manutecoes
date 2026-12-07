<x-app-layout>
<link rel="stylesheet" href="{{ asset('vendor/datatables/dataTables.bootstrap5.min.css') }}">
<link rel="stylesheet" href="{{ asset('vendor/bootstrap-icons/bootstrap-icons.min.css') }}">

<style>
    .page-title{font-size:1.05rem;font-weight:700;color:#1e293b;margin:0}
    .page-sub{font-size:.72rem;color:#94a3b8;margin:2px 0 0}
    .table-card{background:#fff;border:1px solid #e9ecef;border-radius:10px;overflow:hidden}
    #aTable thead th{font-size:.6rem;font-weight:700;letter-spacing:.9px;text-transform:uppercase;
                     color:#868e96;border-bottom:1px solid #e9ecef;padding:8px 10px;white-space:nowrap}
    #aTable tbody td{padding:7px 10px;vertical-align:middle;font-size:.78rem}
    .meta-chip{display:inline-block;background:#f1f3f5;color:#475569;border-radius:4px;
               font-size:.6rem;padding:1px 6px;margin:1px 2px 1px 0}
</style>

<div class="container-fluid py-3 px-3 px-md-4">

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <div class="page-title"><i class="bi bi-archive me-2" style="color:#64748b;"></i>Arquivo de Operações</div>
            <div class="page-sub">Operações de descarga concluídas</div>
        </div>
        @can('acesso discharges')<a href="{{ route('operations.index') }}" class="btn btn-outline-secondary btn-sm fw-bold" style="border-radius:7px;font-size:.75rem;">
            <i class="bi bi-arrow-left me-1"></i>Operações activas
        </a>@endcan
    </div>

    @if(session('success'))
        <div class="alert alert-success py-2" style="font-size:.78rem;border-radius:8px;">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger py-2" style="font-size:.78rem;border-radius:8px;">{{ session('error') }}</div>
    @endif

    <div class="table-card">
        <div class="p-2 pt-3 table-responsive">
            <table class="table table-hover align-middle mb-0" id="aTable" style="width:100%">
                <thead>
                    <tr>
                        <th>NAVIO</th>
                        <th>EMPRESA</th>
                        <th>BL</th>
                        <th>FACTURA</th>
                        <th class="text-end">ESPERADO (t)</th>
                        <th class="text-end">RECEBIDO (t)</th>
                        <th class="text-center">CAMIÕES</th>
                        <th>METADATA</th>
                        <th>ARQUIVADO</th>
                        <th class="text-center" style="width:120px">AÇÕES</th>
                    </tr>
                </thead>
                <tbody>
                @foreach($operations as $op)
                    @php $rec = round(((float) $op->discharges_sum_peso_liquido) / 1000, 3); @endphp
                    <tr>
                        <td class="fw-bold">{{ $op->navio }}</td>
                        <td>{{ $op->empresa }}</td>
                        <td>{{ $op->bl ?: '—' }}</td>
                        <td>{{ $op->factura ?: '—' }}</td>
                        <td class="text-end">{{ number_format($op->quantidade_esperada, 1, ',', '.') }}</td>
                        <td class="text-end fw-bold" style="color:{{ $rec >= (float) $op->quantidade_esperada ? '#198754' : '#dc3545' }};">
                            {{ number_format($rec, 1, ',', '.') }}
                        </td>
                        <td class="text-center">{{ $op->discharges_count }}</td>
                        <td>
                            @foreach(($op->metadata ?? []) as $k => $v)
                                <span class="meta-chip"><b>{{ $k }}:</b> {{ $v }}</span>
                            @endforeach
                        </td>
                        <td data-order="{{ $op->archived_at?->timestamp }}">
                            {{ $op->archived_at?->format('d/m/Y') }}
                            @if($op->archivedBy)<div style="font-size:.62rem;color:#94a3b8;">{{ $op->archivedBy->name }}</div>@endif
                        </td>
                        <td class="text-center">
                            <div class="d-flex justify-content-center gap-1">
                                @can('acesso discharges')<a href="{{ route('operations.show', $op) }}" class="btn btn-outline-primary btn-sm py-0 px-2" title="Ver">
                                    <i class="bi bi-eye"></i>
                                </a>@endcan
                                <a href="{{ route('operations.report', $op) }}" target="_blank" class="btn btn-outline-secondary btn-sm py-0 px-2" title="Relatório">
                                    <i class="bi bi-file-earmark-text"></i>
                                </a>
                                <form action="{{ route('operations.restore', $op) }}" method="POST" class="m-0">
                                    @csrf @method('PATCH')
                                    <button class="btn btn-outline-warning btn-sm py-0 px-2" title="Reactivar"
                                            data-premir="Reactivar esta operação?" data-premir-tipo="info">
                                        <i class="bi bi-arrow-counterclockwise"></i>
                                    </button>
                                </form>
                                @if(auth()->user()->temPoderesTotais() && auth()->user()->can('acesso discharges'))
                                <form action="{{ route('operations.destroy', $op) }}" method="POST" class="m-0">
                                    @csrf @method('DELETE')
                                    <button class="btn btn-outline-danger btn-sm py-0 px-2" title="Apagar" aria-label="Apagar a operação {{ $op->navio }}"
                                            data-premir-codigo="Código para apagar" data-premir="Apagar esta operação?"
                                            data-premir-texto="{{ $op->discharges_count > 0
                                                ? 'A operação do navio '.$op->navio.' tem '.$op->discharges_count.' '.($op->discharges_count == 1 ? 'camião registado' : 'camiões registados').'. Todos os camiões, pesagens e a lista de camiões (DO) serão apagados. Não dá para desfazer.'
                                                : 'A operação do navio '.$op->navio.' será apagada. Não dá para desfazer.' }}">
                                        <i class="bi bi-trash3"></i>
                                    </button>
                                </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>

<script src="{{ asset('vendor/jquery/jquery.min.js') }}"></script>
<script src="{{ asset('vendor/datatables/jquery.dataTables.min.js') }}"></script>
<script src="{{ asset('vendor/datatables/dataTables.bootstrap5.min.js') }}"></script>
<script>
    $(function () {
        $('#aTable').DataTable({
            language: { url: '{{ asset('vendor/datatables/pt-PT.json') }}' },
            order: [[8, 'desc']],
            columnDefs: [{ orderable: false, targets: [7, 9] }],
            pageLength: 15,
        });
    });
</script>

</x-app-layout>