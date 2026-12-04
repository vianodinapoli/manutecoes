{{-- Registar ($m = null) ou editar um motorista. Botões com data-novo (e data-nome / data-empresa) preenchem o registo.
     Em cima, a foto: a escolhida aparece logo; sem foto, as iniciais do nome. --}}
@php
    $v = fn ($campo) => old($campo, $m?->$campo);
    $temFoto = (bool) $m?->foto_path;
@endphp
<style>
    .mt-foto-zona { display:flex; align-items:center; gap:16px; padding:14px; background:#f8fafc; border:1px solid #eef1f5; border-radius:14px; margin-bottom:16px; }
    .mt-circ { width:84px; height:84px; border-radius:50%; flex-shrink:0; position:relative; background:#1a56db; color:#fff; font-weight:800; font-size:1.6rem;
        display:flex; align-items:center; justify-content:center; overflow:hidden; letter-spacing:.5px; box-shadow:0 0 0 4px #fff, 0 4px 14px rgba(15,23,42,.12); cursor:pointer; border:0; padding:0; }
    .mt-circ img { position:absolute; inset:0; width:100%; height:100%; object-fit:cover; }
    .mt-circ .mt-cam { position:absolute; right:2px; bottom:2px; width:26px; height:26px; border-radius:50%; background:#fff; color:#1a56db; font-size:.8rem;
        display:flex; align-items:center; justify-content:center; box-shadow:0 2px 6px rgba(15,23,42,.2); }
    .mt-foto-txt b { display:block; font-size:.88rem; color:#0f172a; }
    .mt-foto-txt span { font-size:.76rem; color:#64748b; }
    .mt-foto-btns { display:flex; gap:6px; flex-wrap:wrap; margin-top:8px; }
    .mt-foto-btns .btn { font-size:.76rem; padding:4px 10px; border-radius:8px; }
    .mt-sec { font-size:.68rem; font-weight:700; letter-spacing:1px; text-transform:uppercase; color:#94a3b8; margin:14px 0 8px; display:flex; align-items:center; gap:7px; }
    .mt-sec::after { content:''; flex:1; height:1px; background:#eef1f5; }
</style>
<div class="modal fade" id="modalMotorista" tabindex="-1" aria-labelledby="mt_titulo" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable" style="--bs-modal-width:580px;">
        <form method="POST" enctype="multipart/form-data" class="modal-content"
              action="{{ $m ? route('motoristas.update', $m) : route('motoristas.store') }}">
            @csrf @if($m) @method('PUT') @endif
            <div class="modal-header">
                <h2 class="modal-title" id="mt_titulo"><i class="bi {{ $m ? 'bi-person-gear' : 'bi-person-plus' }} me-2"></i>{{ $m ? 'Editar motorista' : 'Registar motorista' }}</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">

                {{-- FOTO --}}
                <div class="mt-foto-zona">
                    <button type="button" class="mt-circ" id="mt_circ" onclick="document.getElementById('mt_foto').click()" aria-label="Escolher foto">
                        <span id="mt_inic">{{ \App\Models\Motorista::iniciaisDe($v('nome')) }}</span>
                        <img id="mt_img" alt="" @if($temFoto) src="{{ route('motoristas.foto', $m) }}" @else hidden @endif>
                        <span class="mt-cam"><i class="bi bi-camera-fill"></i></span>
                    </button>
                    <div class="mt-foto-txt">
                        <b>Foto do motorista</b>
                        <span>Opcional. Sem foto, aparecem as iniciais do nome.</span>
                        <div class="mt-foto-btns">
                            <button type="button" class="btn btn-light" onclick="document.getElementById('mt_foto').click()"><i class="bi bi-image me-1"></i><span id="mt_foto_rot">{{ $temFoto ? 'Trocar foto' : 'Escolher foto' }}</span></button>
                            <button type="button" class="btn btn-light text-danger" id="mt_tirar" onclick="mtTirarFoto()" @unless($temFoto) hidden @endunless><i class="bi bi-x-lg me-1"></i>Tirar foto</button>
                        </div>
                    </div>
                    <input type="file" name="foto" id="mt_foto" accept="image/jpeg,image/png,image/webp" hidden onchange="mtVerFoto(this)">
                    <input type="hidden" name="remover_foto" id="mt_rem_foto" value="0">
                </div>

                <div class="mt-sec">Dados pessoais</div>
                <div class="row g-2">
                    <div class="col-12"><label class="form-label" for="mt_nome">Nome completo <span class="text-danger">*</span></label>
                        <input type="text" name="nome" id="mt_nome" class="form-control" maxlength="120" required value="{{ $v('nome') }}" oninput="mtIniciais()"></div>
                    <div class="col-12 col-sm-6"><label class="form-label" for="mt_tel">Telefone</label>
                        <input type="tel" name="telefone" id="mt_tel" class="form-control" maxlength="40" value="{{ $v('telefone') }}" placeholder="+258 …"></div>
                    <div class="col-12 col-sm-6"><label class="form-label" for="mt_nac">Nacionalidade</label>
                        <input type="text" name="nacionalidade" id="mt_nac" class="form-control" maxlength="60" value="{{ $v('nacionalidade') }}"></div>
                    <div class="col-12"><label class="form-label" for="mt_emp">Empresa</label>
                        <input type="text" name="empresa" id="mt_emp" class="form-control" maxlength="100" value="{{ $v('empresa') }}"></div>
                </div>

                <div class="mt-sec">Documentos</div>
                <div class="row g-2">
                    <div class="col-6"><label class="form-label" for="mt_carta">Carta de condução nº</label>
                        <input type="text" name="carta_conducao" id="mt_carta" class="form-control" maxlength="40" value="{{ $v('carta_conducao') }}"></div>
                    <div class="col-6"><label class="form-label" for="mt_carta_val">Validade da carta</label>
                        <input type="date" name="carta_validade" id="mt_carta_val" class="form-control" value="{{ old('carta_validade', $m?->carta_validade?->format('Y-m-d')) }}"></div>
                    <div class="col-6"><label class="form-label" for="mt_pass">Passaporte nº</label>
                        <input type="text" name="passaporte_numero" id="mt_pass" class="form-control" maxlength="40" value="{{ $v('passaporte_numero') }}"></div>
                    <div class="col-6"><label class="form-label" for="mt_val">Validade do passaporte</label>
                        <input type="date" name="passaporte_validade" id="mt_val" class="form-control" value="{{ old('passaporte_validade', $m?->passaporte_validade?->format('Y-m-d')) }}"></div>
                    <div class="col-12"><label class="form-label" for="mt_ficheiro">Cópia do passaporte (foto ou PDF, até 8 MB)</label>
                        <input type="file" name="passaporte" id="mt_ficheiro" class="form-control" accept="image/jpeg,image/png,image/webp,application/pdf">
                        @if($m?->passaporte_path)
                        <div class="form-check mt-1"><input class="form-check-input" type="checkbox" name="remover_passaporte" value="1" id="mt_rem">
                            <label class="form-check-label" for="mt_rem" style="font-size:.8rem;">Remover a cópia actual</label></div>
                        @endif</div>
                </div>

                <div class="mt-sec">Nos abastecimentos</div>
                <div class="row g-2">
                    <div class="col-12"><label class="form-label" for="mt_outros">Outras formas como o nome aparece</label>
                        <input type="text" name="outros_nomes" id="mt_outros" class="form-control" maxlength="500" placeholder="Ex.: J. Mavie, Joao Mavie (separe por vírgulas)"
                               value="{{ old('outros_nomes', implode(', ', $m?->outros_nomes ?? [])) }}">
                        <div class="form-text">As médias de consumo juntam os abastecimentos feitos com todos estes nomes.</div></div>
                    <div class="col-12"><label class="form-label" for="mt_notas">Notas</label>
                        <textarea name="notas" id="mt_notas" class="form-control" rows="2" maxlength="2000">{{ $v('notas') }}</textarea></div>
                </div>
            </div>
            <div class="modal-footer">
                @if($m)<button type="submit" form="formApagarMotorista" class="btn btn-link text-danger me-auto px-0"
                    data-premir="Apagar {{ $m->nome }}?" data-premir-texto="Apaga os dados, a foto e a cópia do passaporte. Os abastecimentos não mudam.">
                    <i class="bi bi-trash3 me-1"></i>Apagar</button>@endif
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                <button class="btn btn-primary fw-bold"><i class="bi bi-check-lg me-1"></i>{{ $m ? 'Guardar' : 'Registar' }}</button>
            </div>
        </form>
        @if($m)<form method="POST" action="{{ route('motoristas.destroy', $m) }}" id="formApagarMotorista" hidden>@csrf @method('DELETE')</form>@endif
    </div>
</div>
<script>
(function () {
    var CORES = ['#1a56db', '#0e9f6e', '#d97706', '#7c3aed', '#db2777', '#0891b2', '#475569', '#dc2626'];
    function iniciais(n) {
        var p = (n || '').trim().split(/\s+/).filter(Boolean);
        if (!p.length) return '?';
        return (p[0][0] + (p.length > 1 ? p[p.length - 1][0] : '')).toUpperCase();
    }
    function cor(n) { var h = 0; n = (n || '').toLowerCase(); for (var i = 0; i < n.length; i++) h = (h * 31 + n.charCodeAt(i)) >>> 0; return CORES[h % CORES.length]; }
    window.mtIniciais = function () {
        var n = document.getElementById('mt_nome').value;
        document.getElementById('mt_inic').textContent = iniciais(n);
        document.getElementById('mt_circ').style.background = cor(n);
    };
    window.mtVerFoto = function (inp) {
        if (!inp.files || !inp.files[0]) return;
        var img = document.getElementById('mt_img');
        img.src = URL.createObjectURL(inp.files[0]);
        img.hidden = false;
        document.getElementById('mt_rem_foto').value = '0';
        document.getElementById('mt_tirar').hidden = false;
        document.getElementById('mt_foto_rot').textContent = 'Trocar foto';
    };
    window.mtTirarFoto = function () {
        var img = document.getElementById('mt_img');
        img.hidden = true; img.removeAttribute('src');
        document.getElementById('mt_foto').value = '';
        document.getElementById('mt_rem_foto').value = '1';
        document.getElementById('mt_tirar').hidden = true;
        document.getElementById('mt_foto_rot').textContent = 'Escolher foto';
    };

    // Registar a partir de um nome dos abastecimentos (ou do botão "Registar motorista")
    document.addEventListener('click', function (e) {
        var b = e.target.closest('[data-novo]');
        if (!b) return;
        var f = document.querySelector('#modalMotorista form');
        if (b.dataset.nome !== undefined) { f.nome.value = b.dataset.nome; f.empresa.value = b.dataset.empresa || ''; }
        mtIniciais();
    });
    document.addEventListener('DOMContentLoaded', function () {
        mtIniciais();
        @if($errors->any() || ($m && request()->boolean('editar')))
        bootstrap.Modal.getOrCreateInstance(document.getElementById('modalMotorista')).show();
        @endif
    });
})();
</script>
