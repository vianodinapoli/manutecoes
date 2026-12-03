{{-- Registar ($m = null) ou editar um motorista. Botões com data-novo (e data-nome / data-empresa) preenchem o registo. --}}
@php $v = fn ($campo) => old($campo, $m?->$campo); @endphp
<div class="modal fade" id="modalMotorista" tabindex="-1" aria-labelledby="mt_titulo" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable" style="--bs-modal-width:560px;">
        <form method="POST" enctype="multipart/form-data" class="modal-content border-0 shadow"
              action="{{ $m ? route('motoristas.update', $m) : route('motoristas.store') }}">
            @csrf @if($m) @method('PUT') @endif
            <div class="modal-header"><h2 class="modal-title h6 fw-bold" id="mt_titulo">{{ $m ? 'Editar ' . $m->nome : 'Registar motorista' }}</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button></div>
            <div class="modal-body">
                <div class="row g-2">
                    <div class="col-12"><label class="md-lbl" for="mt_nome">Nome completo *</label>
                        <input type="text" name="nome" id="mt_nome" class="form-control" maxlength="120" required value="{{ $v('nome') }}"></div>
                    <div class="col-12"><label class="md-lbl" for="mt_outros">Outras formas do nome nos abastecimentos</label>
                        <input type="text" name="outros_nomes" id="mt_outros" class="form-control" maxlength="500" placeholder="Ex.: J. Mavie, Joao Mavie (separe por vírgulas)"
                               value="{{ old('outros_nomes', implode(', ', $m?->outros_nomes ?? [])) }}">
                        <div class="form-text">As médias juntam todos os abastecimentos feitos com estes nomes.</div></div>
                    <div class="col-6"><label class="md-lbl" for="mt_emp">Empresa</label>
                        <input type="text" name="empresa" id="mt_emp" class="form-control" maxlength="100" value="{{ $v('empresa') }}"></div>
                    <div class="col-6"><label class="md-lbl" for="mt_tel">Telefone</label>
                        <input type="tel" name="telefone" id="mt_tel" class="form-control" maxlength="40" value="{{ $v('telefone') }}"></div>
                    <div class="col-12"><label class="md-lbl" for="mt_nac">Nacionalidade</label>
                        <input type="text" name="nacionalidade" id="mt_nac" class="form-control" maxlength="60" value="{{ $v('nacionalidade') }}"></div>
                    <div class="col-6"><label class="md-lbl" for="mt_carta">Carta de condução nº</label>
                        <input type="text" name="carta_conducao" id="mt_carta" class="form-control" maxlength="40" value="{{ $v('carta_conducao') }}"></div>
                    <div class="col-6"><label class="md-lbl" for="mt_carta_val">Validade da carta</label>
                        <input type="date" name="carta_validade" id="mt_carta_val" class="form-control" value="{{ old('carta_validade', $m?->carta_validade?->format('Y-m-d')) }}"></div>
                    <div class="col-6"><label class="md-lbl" for="mt_pass">Passaporte nº</label>
                        <input type="text" name="passaporte_numero" id="mt_pass" class="form-control" maxlength="40" value="{{ $v('passaporte_numero') }}"></div>
                    <div class="col-6"><label class="md-lbl" for="mt_val">Validade do passaporte</label>
                        <input type="date" name="passaporte_validade" id="mt_val" class="form-control" value="{{ old('passaporte_validade', $m?->passaporte_validade?->format('Y-m-d')) }}"></div>
                    <div class="col-12"><label class="md-lbl" for="mt_foto">Foto do motorista</label>
                        <input type="file" name="foto" id="mt_foto" class="form-control" accept="image/jpeg,image/png,image/webp" capture="user">
                        @if($m?->foto_path)
                        <div class="form-check mt-1"><input class="form-check-input" type="checkbox" name="remover_foto" value="1" id="mt_rem_foto">
                            <label class="form-check-label" for="mt_rem_foto" style="font-size:.8rem;">Remover a foto actual</label></div>
                        @endif</div>
                    <div class="col-12"><label class="md-lbl" for="mt_ficheiro">Cópia do passaporte (foto ou PDF, até 8 MB)</label>
                        <input type="file" name="passaporte" id="mt_ficheiro" class="form-control" accept="image/jpeg,image/png,image/webp,application/pdf" capture="environment">
                        @if($m?->passaporte_path)
                        <div class="form-check mt-1"><input class="form-check-input" type="checkbox" name="remover_passaporte" value="1" id="mt_rem">
                            <label class="form-check-label" for="mt_rem" style="font-size:.8rem;">Remover a cópia actual</label></div>
                        @endif</div>
                    <div class="col-12"><label class="md-lbl" for="mt_notas">Notas</label>
                        <textarea name="notas" id="mt_notas" class="form-control" rows="2" maxlength="2000">{{ $v('notas') }}</textarea></div>
                </div>
            </div>
            <div class="modal-footer">
                @if($m)<button type="submit" form="formApagarMotorista" class="btn btn-link text-danger me-auto" onclick="return confirm('Eliminar {{ e($m->nome) }}, a foto e a cópia do passaporte? Os abastecimentos não mudam.')">Eliminar</button>@endif
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button><button class="btn btn-primary fw-bold">Guardar</button>
            </div>
        </form>
        @if($m)<form method="POST" action="{{ route('motoristas.destroy', $m) }}" id="formApagarMotorista" hidden>@csrf @method('DELETE')</form>@endif
    </div>
</div>
<script>
document.addEventListener('click', e => {
    const b = e.target.closest('[data-novo]');
    if (! b) return;
    const f = document.querySelector('#modalMotorista form');
    if (b.dataset.nome !== undefined) { f.nome.value = b.dataset.nome; f.empresa.value = b.dataset.empresa || ''; }
});
@if($errors->any())
document.addEventListener('DOMContentLoaded', () => bootstrap.Modal.getOrCreateInstance(document.getElementById('modalMotorista')).show());
@endif
</script>
