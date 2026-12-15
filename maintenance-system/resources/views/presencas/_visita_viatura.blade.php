@if($v->matricula)<span class="pr-mat">{{ $v->matricula }}</span>@endif
@if($v->foto_viatura_path)
    <a href="{{ route('presencas.visitantes.foto', $v) }}" target="_blank" title="Foto da viatura"><i class="bi bi-camera"></i></a>
@endif
@if(! $v->matricula && ! $v->foto_viatura_path)<span class="pr-sub">a pé</span>@endif
