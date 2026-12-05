{{-- Editar um equipamento. Abre com um botão data-equip. Precisa de $nomes (empresas). --}}
<div class="modal fade" id="modalEquip" tabindex="-1" aria-labelledby="eq_titulo" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="--bs-modal-width:420px;">
        <form method="POST" class="modal-content" id="formEquip" data-url="{{ route('fuel.equipamentos.update', '__ID__') }}">
            @csrf @method('PUT')
            <div class="modal-header"><h2 class="modal-title"><i class="bi bi-pencil-square me-2"></i>Editar <span id="eq_titulo"></span></h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button></div>
            <div class="modal-body">
                <label class="form-label" for="eq_tipo">O que é <span class="text-danger">*</span></label>
                <select name="tipo" id="eq_tipo" class="form-select mb-3" required>
                    <option value="">Escolha...</option>
                    @foreach(\App\Models\FuelEquipamento::TIPOS as $k => $rotulo)<option value="{{ $k }}">{{ $rotulo }}</option>@endforeach
                </select>
                <label class="form-label" for="eq_emp">Empresa dona</label>
                <input type="text" name="empresa" id="eq_emp" class="form-control mb-3" maxlength="100" list="eq_empresas">
                <label class="form-label" for="eq_prop">Proprietário</label>
                <input type="text" name="proprietario" id="eq_prop" class="form-control" maxlength="100" placeholder="Nome da pessoa, se houver">
                <label class="form-label mt-3" for="eq_leit">Leitura inicial (km ou horas)</label>
                <input type="number" name="leitura_inicial" id="eq_leit" class="form-control" min="0" step="0.1" placeholder="Antes do primeiro abastecimento, se souber">
                <datalist id="eq_empresas">@foreach($nomes as $n)<option value="{{ $n }}">@endforeach</datalist>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button><button class="btn btn-primary fw-bold"><i class="bi bi-check-lg me-1"></i>Guardar</button></div>
        </form>
    </div>
</div>

<script>
document.addEventListener('click', e => {
    const b = e.target.closest('[data-equip]');
    if (! b) return;
    const f = document.getElementById('formEquip');
    f.action = f.dataset.url.replace('__ID__', b.dataset.equip);
    document.getElementById('eq_titulo').textContent = b.dataset.matricula;
    document.getElementById('eq_tipo').value = b.dataset.tipo;
    document.getElementById('eq_emp').value = b.dataset.empresa;
    document.getElementById('eq_leit').value = b.dataset.leitura;
    document.getElementById('eq_prop').value = b.dataset.proprietario;
    bootstrap.Modal.getOrCreateInstance(document.getElementById('modalEquip')).show();
});
</script>
