/**
 * balanca.js — Lê o peso de um indicador de balança pelo cabo série/USB (Web Serial, Chrome ou Edge).
 *
 * Descobre sozinho a velocidade (baud) e o formato, e guarda o que funcionou neste computador.
 * Formatos: Toledo (P03 e "ST,GS"), Mettler, indicadores chineses XK3190 / Yaohua A9 / A12 / Keli
 * ("=" com os dígitos ao contrário e trama STX…ETX), e qualquer indicador que envie o número em texto.
 * Lê em 8N1 e ignora o 8.º bit, por isso também funciona com indicadores 7E1 / 7O1.
 * Se a balança só responde a pedido, envia os pedidos mais comuns (ENQ, P, SI, R).
 *
 * Uso: const kg = await Balanca.lerPeso({ baudRate, onStatus, novaPorta });
 */
const Balanca = (() => {
    const CHAVE = 'balanca.cfg.v2';
    const BAUDS = [9600, 4800, 2400, 1200, 19200, 38400, 115200];
    const POR_TENTATIVA_MS = 3500;   // tempo de escuta por velocidade
    const PEDIR_APOS_MS = 900;       // sem dados → pede o peso à balança
    const PEDIDOS = ['\x05', 'P', 'SI\r\n', 'R', 'W\r\n'];

    let reader = null;
    let cancelado = false;
    let ocupado = false;
    let bruto = '';                  // o que chegou na última tentativa (para diagnóstico)

    const dorme = ms => new Promise(r => setTimeout(r, ms));
    const cfg = () => { try { return JSON.parse(localStorage.getItem(CHAVE)) || {}; } catch (_) { return {}; } };
    const guardar = c => localStorage.setItem(CHAVE, JSON.stringify({ ...cfg(), ...c }));

    // ── Mostra os bytes de forma legível: <STX>, <CR>… ──
    const NOMES = { 2: 'STX', 3: 'ETX', 5: 'ENQ', 6: 'ACK', 10: 'LF', 13: 'CR' };
    function visivel(txt, max = 90) {
        let s = '';
        for (const ch of txt.slice(-max)) {
            const c = ch.charCodeAt(0);
            s += c >= 32 && c < 127 ? ch : `<${NOMES[c] || c.toString(16).padStart(2, '0')}>`;
        }
        return s;
    }

    // ── Interpretar uma trama ──
    const UNID = { kg: 1, g: 0.001, t: 1000, lb: 0.45359237 };
    const TOLEDO_DEC = { 0: 100, 1: 10, 2: 1, 3: 0.1, 4: 0.01, 5: 0.001 };

    function lerTrama(raw, invertido) {
        const s = raw.replace(/[\x00-\x1f\x7f]/g, '').trim();
        if (!s) return null;

        // Indicador chinês em modo "=": dígitos ao contrário (ex.: "=05.2100" = 12,50 kg)
        if (invertido) {
            const m = s.match(/^([\d.]{4,9})(-?)$/);
            if (!m) return null;
            let d = m[1];
            if (!(d.startsWith('0') && !d.endsWith('0'))) d = [...d].reverse().join('');
            const v = parseFloat(d);
            return isNaN(v) ? null : { v: m[2] ? -v : v, estavel: null };
        }

        // Yaohua / XK3190 tf0: sinal + 6 dígitos + casas decimais + 2 de verificação
        let m = s.match(/^([+-])(\d{6})([0-4])[0-9A-Fa-f]{2}$/);
        if (m) return { v: (m[1] === '-' ? -1 : 1) * parseInt(m[2], 10) / 10 ** +m[3], estavel: null };

        // Toledo P03: 3 bytes de estado + 6 dígitos de peso + 6 de tara
        m = s.match(/^([\x20-\x7e])([\x20-\x7e])([\x20-\x7e])(\d{6})(\d{6})$/);
        if (m) {
            const a = m[1].charCodeAt(0), b = m[2].charCodeAt(0);
            const f = TOLEDO_DEC[a & 7] ?? 1;
            return { v: (b & 2 ? -1 : 1) * parseInt(m[4], 10) * f, estavel: !(b & 8) };
        }

        // Texto: "ST,GS,+  00012345.60 kg", "N.W 1234 kg", "+001234", "WT:12.50kg"…
        const estavel = /\b(US|MO)\b|motion/i.test(s) ? false : (/\bST\b|stable/i.test(s) ? true : null);
        const toks = [...s.matchAll(/(-)?\s*(\d+(?:[.,]\d+)?)\s*(kg|lb|g|t)?(?![a-z])/gi)];
        if (!toks.length) return null;
        const comUnid = toks.filter(t => t[3]);
        const t = (comUnid.length ? comUnid : toks).reduce((a, b) => (b[2].length > a[2].length ? b : a));
        const v = parseFloat(t[2].replace(',', '.')) * UNID[(t[3] || 'kg').toLowerCase()];
        return isNaN(v) ? null : { v: t[1] ? -v : v, estavel };
    }

    // ── Separar o que chegou em leituras ──
    function analisar(texto, parado) {
        const iguais = (texto.match(/=/g) || []).length;
        const invertido = iguais >= 2 && /=[\d.]{4,9}-?(?==|$)/.test(texto);
        const partes = texto.split(invertido ? /=/ : /[\r\n\x02\x03]+/);
        // a última parte pode estar a meio; só conta se a balança já parou de enviar
        if (!parado) partes.pop();
        if (invertido) partes.shift();
        return partes.map(p => lerTrama(p, invertido)).filter(Boolean);
    }

    function escolher(leituras, parado) {
        if (!leituras.length) return null;
        const ult = leituras[leituras.length - 1];
        if (ult.estavel === false) return null;
        if (ult.estavel === true) return ult.v;
        const n = leituras.length;
        if (n >= 3 && leituras[n - 2].v === ult.v && leituras[n - 3].v === ult.v) return ult.v;
        if (parado && n <= 2) return ult.v;            // balança que responde a pedido
        return null;
    }

    // ── Ouvir a balança numa velocidade ──
    async function ouvir(porta, baud, onStatus, outraVez) {
        try {
            await porta.open({ baudRate: baud, dataBits: 8, stopBits: 1, parity: 'none', bufferSize: 4096 });
        } catch (e) {
            if (!outraVez && /already open/i.test(e.message)) { try { await porta.close(); } catch (_) {} return ouvir(porta, baud, onStatus, true); }
            const err = new Error('A porta da balança está ocupada ou desligou-se. Feche o programa da balança (ou outro separador que a esteja a usar), confirme o cabo e tente de novo.');
            err.fatal = true;
            throw err;
        }

        let texto = '';
        let ultimoByte = 0;
        let pedidos = 0;
        reader = porta.readable.getReader();
        const r = reader;
        const lendo = (async () => {
            try {
                while (true) {
                    const { value, done } = await r.read();
                    if (done) break;
                    for (const b of value) texto += String.fromCharCode(b & 0x7f);
                    ultimoByte = Date.now();
                    if (texto.length > 4000) texto = texto.slice(-2000);
                }
            } catch (_) { /* cancelado ou cabo desligado */ }
        })();

        const inicio = Date.now();
        let valor = null;
        try {
            while (!cancelado && Date.now() - inicio < POR_TENTATIVA_MS) {
                await dorme(120);
                const parado = ultimoByte > 0 && Date.now() - ultimoByte > 350;
                valor = escolher(analisar(texto, parado), parado);
                if (valor !== null) break;

                // nada chegou: a balança pode estar à espera de um pedido
                if (!texto && Date.now() - inicio > PEDIR_APOS_MS + pedidos * 450 && pedidos < PEDIDOS.length && porta.writable) {
                    try {
                        const w = porta.writable.getWriter();
                        await w.write(new TextEncoder().encode(PEDIDOS[pedidos]));
                        w.releaseLock();
                    } catch (_) {}
                    pedidos++;
                }
            }
        } finally {
            try { await r.cancel(); } catch (_) {}
            await lendo;
            try { r.releaseLock(); } catch (_) {}
            reader = null;
            try { await porta.close(); } catch (_) {}
        }
        return { valor, texto, pedido: pedidos > 0 ? PEDIDOS[pedidos - 1] : null };
    }

    // ── Porta: a mesma da última vez, senão pede para escolher ──
    async function obterPorta(novaPorta) {
        const c = cfg();
        if (!novaPorta) {
            const portas = await navigator.serial.getPorts();
            const igual = portas.find(p => {
                const i = p.getInfo();
                return c.porta && i.usbVendorId === c.porta.usbVendorId && i.usbProductId === c.porta.usbProductId;
            });
            if (igual || portas.length === 1) return igual || portas[0];
        }
        try {
            return await navigator.serial.requestPort();
        } catch (e) {
            throw new Error('Não escolheu a porta da balança. Ligue o cabo e escolha a porta (ex.: «USB Serial», «CH340», «Prolific» ou «COM»).');
        }
    }

    async function lerPeso(opts = {}) {
        const onStatus = opts.onStatus || (() => {});
        if (!('serial' in navigator)) {
            throw new Error('Este navegador não lê a balança. Abra a central no Google Chrome ou no Microsoft Edge, no computador ligado à balança.');
        }
        if (ocupado) throw new Error('Já está a ler a balança.');
        ocupado = true;
        cancelado = false;
        bruto = '';

        try {
            onStatus('A abrir a porta da balança…');
            const porta = await obterPorta(opts.novaPorta);
            const c = cfg();
            const preferida = c.baud || parseInt(opts.baudRate, 10) || 9600;
            const ordem = [preferida, ...BAUDS.filter(b => b !== preferida)];
            let algumDado = false;

            for (const [i, baud] of ordem.entries()) {
                if (cancelado) throw new Error('Leitura cancelada.');
                onStatus(i === 0 ? 'À espera do peso da balança…' : `A experimentar outra velocidade (${baud})…`);
                const res = await ouvir(porta, baud, onStatus);
                if (res.texto) { algumDado = true; bruto = res.texto; }

                if (res.valor !== null) {
                    guardar({ baud, porta: porta.getInfo() });
                    if (opts.aoDetectar) opts.aoDetectar(baud);
                    if (res.valor <= 0) throw new Error(`A balança está a marcar ${res.valor} kg. Ponha o camião na balança e espere o peso estabilizar.`);
                    return Math.round(res.valor * 100) / 100;
                }
                // na velocidade certa chegam letras e números legíveis; se for o caso e não há peso estável, não vale a pena trocar
                if (res.texto && /^[\x20-\x7e\r\n\x02\x03]*$/.test(res.texto) && /\d{3}/.test(res.texto)) {
                    throw new Error('O peso não estabilizou. Espere o camião ficar parado e leia de novo.\nRecebido: ' + visivel(res.texto));
                }
            }

            if (!algumDado) {
                throw new Error('A balança não enviou nada. Confirme: o cabo está ligado ao indicador e ao computador, escolheu a porta certa (use «Outra porta»), e no indicador a saída de dados (comunicação / RS232) está ligada em modo contínuo.');
            }
            throw new Error('Chegam dados da balança mas em formato desconhecido. Envie uma foto desta mensagem ao suporte.\nRecebido: ' + visivel(bruto));
        } finally {
            ocupado = false;
        }
    }

    async function cancelar() {
        cancelado = true;
        try { if (reader) await reader.cancel(); } catch (_) {}
    }

    return {
        lerPeso,
        cancelar,
        velocidade: () => cfg().baud || null,
        esquecer: () => localStorage.removeItem(CHAVE),
        ultimoRecebido: () => visivel(bruto, 200),
        _lerTrama: lerTrama, _analisar: analisar, _escolher: escolher,   // para testes
    };
})();
