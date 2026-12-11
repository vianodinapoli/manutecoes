<?php

namespace App\Exports;

use App\Models\Discharge;
use Carbon\Carbon;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

final class RelatorioOperacaoXlsx
{
    public static function gerar(array $d)
    {
        $op = $d['operation'];
        $x = XlsxHelper::nova();

        $nomes = $d['nomesEtapas'] ?? collect();

        // Secções escolhidas no relatório; sem escolha, as de sempre
        $sec = ($d['secoes'] ?? []) + ['resumo' => true, 'produtos' => true, 'transportadoras' => true, 'camioes' => true,
            'tempos' => ! empty($d['comTempos']), 'divergencias' => true, 'historico' => true, 'legenda' => ! empty($d['comLegenda'])];

        self::resumo($x, $op, $d['resumo'], $d['utilizador'] ?? '—', $sec['resumo']);
        if ($sec['produtos']) self::produtos($x, $d['porProduto']);
        if ($sec['transportadoras']) self::transportadoras($x, $d['porTransp'], $d['semCamioes']);
        if ($sec['camioes']) self::camioes($x, $d['discharges'], $op);
        if ($sec['tempos']) self::tempos($x, $d['discharges'], $nomes);
        if ($sec['divergencias']) self::atrasos($x, $d['discharges']);
        if ($sec['historico']) self::historico($x, $d['historico']);
        if ($sec['legenda']) self::legenda($x);

        return XlsxHelper::descarregar($x, XlsxHelper::nome('Relatorio', $op->navio));
    }

    private static function resumo(Spreadsheet $x, $op, array $r, string $utilizador, bool $comResumo = true): void
    {
        $s = XlsxHelper::folha($x, 'Resumo', true);
        $sub = trim($op->empresa . ($op->bl ? ' · BL ' . $op->bl : '') . ($op->factura ? ' · Factura ' . $op->factura : ''));
        XlsxHelper::titulo($s, 'Relatório de Descarga — ' . $op->navio, $sub, 2);

        $estado = match ($op->status) {
            'active' => 'Em curso',
            'archived' => 'Arquivada',
            default => $op->status_label ?? $op->status,
        };
        $hora = fn ($c) => $c ? Carbon::parse($c)->timezone(XlsxHelper::TZ)->format('d/m/Y H:i') : null;

        $l = 4;
        $l = XlsxHelper::secao($s, $l, 'Identificação');
        foreach ([
            ['Navio', $op->navio], ['Empresa', $op->empresa], ['Estado', $estado],
            ['BL', $op->bl], ['Factura', $op->factura],
            ['Data de chegada', $op->data_chegada ? Carbon::parse($op->data_chegada)->format('d/m/Y') : null],
            ['Operação criada em', $hora($op->created_at)],
            ['Início da descarga', $hora($op->started_at)],
            ['Iniciada por', $op->startedBy?->name],
            ['Arquivada em', $hora($op->archived_at)],
            ['Arquivada por', $op->archivedBy?->name],
            ['Primeiro camião', $r['primeiro'] ? Carbon::parse($r['primeiro'])->format('d/m/Y') : null],
            ['Último camião', $r['ultimo'] ? Carbon::parse($r['ultimo'])->format('d/m/Y') : null],
            ['Locais previstos', $op->locations->map(fn ($l) => $l->nome . ($l->pivot->principal ? ' (principal)' : ''))->implode(', ') ?: null],
            ['Transportadoras previstas', collect($op->transportadoras ?? [])->reject(fn ($t) => ! empty($t['extra']))->pluck('nome')->implode(', ') ?: null],
            ['Observações da operação', $op->observacoes],
            ['Emitido em', now(XlsxHelper::TZ)->format('d/m/Y H:i')],
            ['Emitido por', $utilizador],
        ] as [$rot, $val]) {
            $l = XlsxHelper::par($s, $l, $rot, $val);
        }
        foreach (($op->metadata ?? []) as $k => $v) {
            $l = XlsxHelper::par($s, $l, (string) $k, is_scalar($v) ? (string) $v : json_encode($v, JSON_UNESCAPED_UNICODE));
        }

        if (! $comResumo) {
            XlsxHelper::larguras($s, [46, 50]);
            return;
        }

        $l++;
        $l = XlsxHelper::secao($s, $l, 'Resumo executivo');
        $falta = (float) $r['falta_ton'];
        $l = XlsxHelper::par($s, $l, 'Esperado (t)', (float) $r['esperado_ton'], XlsxHelper::T1);
        $l = XlsxHelper::par($s, $l, 'Lançado no porto (t)', (float) $r['porto_ton'], XlsxHelper::T1);
        $l = XlsxHelper::par($s, $l, 'Lançado no porto (% do plano)', (float) $r['lancado_pct'] / 100, '0.0%');
        $l = XlsxHelper::par($s, $l, 'Pesado na balança (t)', (float) $r['balanca_ton'], XlsxHelper::T1);
        $l = XlsxHelper::par($s, $l, 'Pesado na balança (% do plano)', (float) $r['progresso'] / 100, '0.0%');
        $l = XlsxHelper::par($s, $l, $falta >= 0 ? 'Em falta (t)' : 'Excesso (t)', abs($falta), XlsxHelper::T1, $falta > 0 ? 'B3261E' : '198754');
        $l = XlsxHelper::par($s, $l, 'Camiões', (int) $r['camioes'], XlsxHelper::INT);
        $l = XlsxHelper::par($s, $l, 'Confirmados', (int) $r['confirmados'], XlsxHelper::INT);
        $l = XlsxHelper::par($s, $l, 'Por confirmar', (int) $r['por_confirmar'], XlsxHelper::INT);
        $l = XlsxHelper::par($s, $l, 'Divergências', (int) $r['divergencias'], XlsxHelper::INT, $r['divergencias'] > 0 ? 'C2410C' : '198754');
        $l = XlsxHelper::par($s, $l, 'Tempo médio porto → balança (min)', $r['tempo_medio'] !== null ? (int) $r['tempo_medio'] : null, XlsxHelper::INT);
        $l = XlsxHelper::par($s, $l, 'Ciclo médio carregado → saída da descarga (min)', $r['ciclo_medio'], XlsxHelper::INT);
        $l = XlsxHelper::par($s, $l, 'Diferença pesado vs. estimado (kg)', (float) $r['dif_peso_kg'], XlsxHelper::DIF);
        $l = XlsxHelper::par($s, $l, 'Peso líquido médio por camião (kg)', $r['liquido_medio'], XlsxHelper::INT);
        $l = XlsxHelper::par($s, $l, 'Total de sacos lançados', $r['sacos'], XlsxHelper::INT);

        $l++;
        $l = XlsxHelper::secao($s, $l, 'Camiões por estado e origem');
        foreach ($r['por_estado'] as $e) {
            $l = XlsxHelper::par($s, $l, $e['rotulo'], (int) $e['n'], XlsxHelper::INT);
        }
        $l = XlsxHelper::par($s, $l, 'Registados no tablet (com os 4 tempos)', (int) $r['camioes'] - (int) $r['central'], XlsxHelper::INT);
        $l = XlsxHelper::par($s, $l, 'Lançados directamente da central (sem os 4 tempos)', (int) $r['central'], XlsxHelper::INT);
        $l = XlsxHelper::par($s, $l, 'Assinados pelo motorista', (int) $r['assinados'], XlsxHelper::INT);
        $l = XlsxHelper::par($s, $l, 'Sem assinatura', (int) $r['camioes'] - (int) $r['assinados'], XlsxHelper::INT);
        $l = XlsxHelper::par($s, $l, 'Atrasos justificados (vermelho)', (int) $r['atraso_just'], XlsxHelper::INT);
        $l = XlsxHelper::par($s, $l, 'Atrasos sem justificação', (int) $r['atraso_sem'], XlsxHelper::INT, $r['atraso_sem'] > 0 ? 'B3261E' : null);
        XlsxHelper::par($s, $l, 'Camiões editados depois do registo', (int) $r['editados'], XlsxHelper::INT);

        XlsxHelper::larguras($s, [46, 50]);
    }

    private static function produtos(Spreadsheet $x, $porProduto): void
    {
        $s = XlsxHelper::folha($x, 'Produtos');
        $cab = ['Produto', 'Unidade', 'Peso por saco (kg)', 'Plano', 'No porto', 'Confirmado', 'Falta lançar',
                'Dif. balança vs. porto', 'Plano (t)', 'Porto (t)', 'Balança (t)'];
        XlsxHelper::titulo($s, 'Plano vs. realizado, por produto', 'Quantidades na unidade de cada produto; toneladas nas três últimas colunas.', count($cab));
        XlsxHelper::cabecalho($s, 4, $cab);

        $r = 5;
        foreach ($porProduto as $p) {
            $it = $p['item'];
            $saco = $it->unidade === 'saco';
            XlsxHelper::escrever($s, $r, [
                $it->nome, $it->unidade_label, $saco ? (float) $it->peso_unitario_kg : null,
                (float) $p['plano'], (float) $p['registado'], (float) $p['confirmado'],
                (float) $p['falta'], (float) $p['dif'],
                $p['plano_kg'] / 1000, $p['porto_kg'] / 1000, $p['confirmado_kg'] / 1000,
            ]);
            $q = $saco ? XlsxHelper::INT : XlsxHelper::T3;
            XlsxHelper::formato($s, $r, $r, [3 => XlsxHelper::T3, 4 => $q, 5 => $q, 6 => $q, 7 => $q, 8 => $q]);
            $r++;
        }
        $fim = $r - 1;
        XlsxHelper::formato($s, 5, $fim, [9 => XlsxHelper::T3, 10 => XlsxHelper::T3, 11 => XlsxHelper::T3]);
        XlsxHelper::grelha($s, 5, $fim, count($cab));

        XlsxHelper::celula($s, 1, $r, 'TOTAL');
        foreach ([9, 10, 11] as $c) {
            XlsxHelper::soma($s, $r, $c, 5, $fim, XlsxHelper::T3);
        }
        XlsxHelper::totais($s, $r, count($cab));
        XlsxHelper::tabela($s, 4, $fim, count($cab));
        XlsxHelper::larguras($s, [26, 12, 14, 12, 12, 12, 13, 16, 12, 12, 12]);
    }

    private static function transportadoras(Spreadsheet $x, $porTransp, $semCamioes): void
    {
        $s = XlsxHelper::folha($x, 'Transportadoras');
        $cab = ['Transportadora', 'Fora da lista prevista', 'Camiões', 'Confirmados', 'Atrelado normal', 'Atrelado link',
                'Sacos', 'Peso estimado (kg)', 'Peso líquido (kg)', 'Tempo médio (min)', 'Divergências'];
        XlsxHelper::titulo($s, 'Transportadoras', 'Camiões, pesos e tempos por transportadora.', count($cab));
        XlsxHelper::cabecalho($s, 4, $cab);

        $r = 5;
        foreach ($porTransp as $t) {
            XlsxHelper::escrever($s, $r, [
                $t['nome'], $t['extra'] ? 'Sim' : 'Não', (int) $t['camioes'], (int) $t['confirmados'],
                (int) $t['normal'], (int) $t['link'], (int) $t['sacos'],
                (float) $t['estimado_kg'], (float) $t['liquido_kg'],
                $t['tempo_medio'] !== null ? (int) $t['tempo_medio'] : null, (int) $t['divergencias'],
            ]);
            if ($t['extra']) {
                $s->getStyle("B{$r}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('FFEDD5');
            }
            $r++;
        }
        $fim = $r - 1;
        XlsxHelper::formato($s, 5, $fim, array_fill_keys(range(3, 11), XlsxHelper::INT));
        XlsxHelper::grelha($s, 5, $fim, count($cab));

        XlsxHelper::celula($s, 1, $r, 'TOTAL');
        foreach ([3, 4, 5, 6, 7, 8, 9, 11] as $c) {
            XlsxHelper::soma($s, $r, $c, 5, $fim, XlsxHelper::INT);
        }
        XlsxHelper::totais($s, $r, count($cab));

        if ($semCamioes->isNotEmpty()) {
            XlsxHelper::celula($s, 1, $r + 2, 'Previstas na operação sem camiões: ' . $semCamioes->implode(', '));
        }
        XlsxHelper::tabela($s, 4, $fim, count($cab));
        XlsxHelper::larguras($s, [28, 14, 10, 12, 12, 12, 10, 16, 16, 12, 12]);
    }

    private static function camioes(Spreadsheet $x, $discharges, $op): void
    {
        $s = XlsxHelper::folha($x, 'Camiões');
        $produtos = $op->items;

        $cab = ['Nº', 'Data', 'Guia', 'Motorista', 'Matrícula', 'Atrelado', 'Transportadora', 'Fora da lista', 'Local de descarga',
                'Origem', 'Estado', 'Registado por', 'Registado em'];
        foreach ($produtos as $p) {
            $cab[] = $p->nome . ' · porto (' . $p->unidade_label . ')';
            $cab[] = $p->nome . ' · balança (' . $p->unidade_label . ')';
        }
        $cab = array_merge($cab, [
            'Sacos', 'Estimado (kg)', 'Peso cheio (kg)', 'Pesado cheio em', 'Peso vazio (kg)', 'Pesado vazio em', 'Líquido (kg)', 'Dif. (kg)', 'Ticket balança',
            'Saída do porto', 'Chegada à balança', 'Porto → balança (min)', 'Atraso (min)', 'Nível de atraso', 'Motivo do atraso',
            'Divergência', 'Confirmado por', 'Última edição', 'Observações',
        ]);
        $n = count($cab);
        $col = fn (string $nome) => array_search($nome, $cab, true) + 1;

        XlsxHelper::titulo($s, 'Detalhe dos camiões (' . $discharges->count() . ')', 'Um camião por linha, com tudo o que foi registado.', $n);
        XlsxHelper::cabecalho($s, 4, $cab);

        $nivelTxt = ['danger' => 'Vermelho', 'warn' => 'Laranja'];
        $extras = $op->transportadorasExtra();
        $r = 5;

        foreach ($discharges as $d) {
            $apos = in_array($d->status, ['in_transit', 'pending', 'weighing', 'confirmed'], true);
            $min = $apos && ! $d->lancado_central ? $d->atrasoMinutos() : null;
            $nivel = $min === null ? '' : $d->nivelAtraso($min);
            $dif = $d->status === 'confirmed' && $d->peso_liquido !== null
                ? (float) $d->peso_liquido - (float) $d->peso_total_estimado : null;
            $linhas = $d->items->keyBy('operation_item_id');

            $v = [
                (int) $d->id,
                XlsxHelper::dia($d->data),
                $d->numero_guia,
                $d->motorista,
                $d->matricula,
                ['normal' => 'Normal', 'link' => 'Link'][$d->tipo_atrelado] ?? null,
                $d->transportadora,
                in_array(mb_strtolower((string) $d->transportadora), $extras, true) ? 'Sim' : 'Não',
                $d->localTexto(),
                $d->origemTexto(),
                Discharge::$statusLabels[$d->status] ?? $d->status,
                $d->registeredBy?->name,
                XlsxHelper::dataHora($d->created_at),
            ];
            foreach ($produtos as $p) {
                $l = $linhas->get($p->id);
                $v[] = $l ? (float) $l->quantidade : null;
                $v[] = $l && $l->quantidade_confirmada !== null ? (float) $l->quantidade_confirmada : null;
            }
            $ultima = $d->edicoes->first();
            $v = array_merge($v, [
                (int) $d->total_sacos,
                (float) $d->peso_total_estimado,
                $d->peso_bruto !== null ? (float) $d->peso_bruto : null,
                XlsxHelper::dataHora($d->peso_bruto_em),
                $d->tara !== null ? (float) $d->tara : null,
                XlsxHelper::dataHora($d->tara_em),
                $d->peso_liquido !== null ? (float) $d->peso_liquido : null,
                $dif,
                $d->ticket_balanca,
                $d->hora_saida_porto ? substr((string) $d->hora_saida_porto, 0, 5) : null,
                $d->hora_chegada_balanca ? substr((string) $d->hora_chegada_balanca, 0, 5) : null,
                $d->tempo_transporte !== null ? (int) $d->tempo_transporte : null,
                $min,
                $min === null ? null : ($nivelTxt[$nivel] ?? 'Normal'),
                $d->atrasoMotivoTexto() ?? ($d->atrasoSemJustificacao() ? 'Sem justificação' : null),
                $d->hasDivergence() ? 'Sim' : 'Não',
                $d->confirmedBy?->name,
                $ultima ? trim(($ultima->user_nome ?: '—') . ' · ' . $ultima->created_at->timezone(XlsxHelper::TZ)->format('d/m/Y H:i')) . ($d->edicoes->count() > 1 ? ' (' . $d->edicoes->count() . ' edições)' : '') : null,
                $d->observacoes,
            ]);
            XlsxHelper::escrever($s, $r, $v);
            $r++;
        }
        $fim = $r - 1;

        $fmt = [1 => '0', 2 => XlsxHelper::DATA, $col('Registado em') => XlsxHelper::DATA_HORA,
                $col('Pesado cheio em') => XlsxHelper::DATA_HORA, $col('Pesado vazio em') => XlsxHelper::DATA_HORA,
                $col('Dif. (kg)') => XlsxHelper::DIF];
        foreach (['Sacos', 'Estimado (kg)', 'Peso cheio (kg)', 'Peso vazio (kg)', 'Líquido (kg)', 'Porto → balança (min)', 'Atraso (min)'] as $c) {
            $fmt[$col($c)] = XlsxHelper::INT;
        }
        foreach ($produtos as $i => $p) {
            $fmt[14 + $i * 2] = $fmt[15 + $i * 2] = $p->unidade === 'saco' ? XlsxHelper::INT : XlsxHelper::T3;
        }
        XlsxHelper::formato($s, 5, $fim, $fmt);
        XlsxHelper::grelha($s, 5, $fim, $n);

        // a grelha pinta linhas alternadas: as cores vão por cima
        $L = fn ($c) => \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($col($c));
        for ($i = 5; $i <= $fim; $i++) {
            $v = (string) $s->getCell($L('Nível de atraso') . $i)->getValue();
            if ($v === 'Vermelho') self::pintar($s, $L('Nível de atraso') . $i, 'FDECEA', 'B3261E');
            if ($v === 'Laranja') self::pintar($s, $L('Nível de atraso') . $i, 'FFEDD5', 'C2410C');
            if ($s->getCell($L('Divergência') . $i)->getValue() === 'Sim') self::pintar($s, $L('Divergência') . $i, 'FFF3CD', '856404');
            if ($s->getCell($L('Origem') . $i)->getValue() === 'Lançado da central') self::pintar($s, $L('Origem') . $i, 'E8F0FE', '1A56DB');
            if ($s->getCell($L('Fora da lista') . $i)->getValue() === 'Sim') self::pintar($s, $L('Fora da lista') . $i, 'FFEDD5', 'C2410C');
        }

        XlsxHelper::celula($s, 1, $r, 'TOTAL');
        $somar = [];
        foreach ($produtos as $i => $p) { $somar[] = 14 + $i * 2; $somar[] = 15 + $i * 2; }
        foreach (['Sacos', 'Estimado (kg)', 'Peso cheio (kg)', 'Peso vazio (kg)', 'Líquido (kg)', 'Dif. (kg)'] as $c) { $somar[] = $col($c); }
        foreach ($somar as $c) {
            XlsxHelper::soma($s, $r, $c, 5, $fim, $fmt[$c] ?? XlsxHelper::INT);
        }
        XlsxHelper::totais($s, $r, $n);
        XlsxHelper::tabela($s, 4, $fim, $n);

        $larg = [7, 12, 14, 22, 13, 9, 22, 9, 20, 17, 12, 18, 16];
        foreach ($produtos as $p) { $larg[] = 13; $larg[] = 13; }
        XlsxHelper::larguras($s, array_merge($larg, [8, 12, 12, 16, 12, 16, 12, 10, 14, 9, 10, 11, 9, 11, 26, 10, 18, 28, 30]));
        $s->freezePane('E5');
    }

    /** Os 4 tempos de cada camião, com a hora e quem marcou. */
    private static function tempos(Spreadsheet $x, $discharges, $nomes): void
    {
        $s = XlsxHelper::folha($x, 'Tempos');
        $cab = ['Nº', 'Guia', 'Matrícula', 'Origem',
                '① Carregado', 'Marcado por', '② Saiu do porto', 'Marcado por',
                '③ Chegou à balança', 'Marcado por', '④ Saiu da descarga', 'Marcado por',
                'Carregado → porto (min)', 'Porto → balança (min)', 'Balança → saída (min)', 'Ciclo total (min)'];
        XlsxHelper::titulo($s, 'Os 4 tempos de cada camião', 'Hora do servidor (Maputo). Vazio = ainda não aconteceu. Os camiões lançados da central não passam pelos 4 tempos.', count($cab));
        XlsxHelper::cabecalho($s, 4, $cab);

        $mins = fn ($a, $b) => $a && $b ? (int) $a->diffInMinutes($b) : null;
        $r = 5;
        foreach ($discharges as $d) {
            $v = [(int) $d->id, $d->numero_guia, $d->matricula, $d->origemTexto()];
            foreach (Discharge::ETAPAS as $e) {
                $v[] = XlsxHelper::dataHora($d->{$e . '_em'});
                $v[] = $d->{$e . '_por'} ? ($nomes[$d->{$e . '_por'}] ?? null) : null;
            }
            $v[] = $mins($d->carregado_em, $d->saiu_porto_em);
            $v[] = $mins($d->saiu_porto_em, $d->chegou_balanca_em);
            $v[] = $mins($d->chegou_balanca_em, $d->saiu_descarga_em);
            $v[] = $d->cicloMinutos();
            XlsxHelper::escrever($s, $r, $v);
            if ($d->lancado_central && ! $d->carregado_em) {   // lançados antes de se registarem as horas
                XlsxHelper::celula($s, 5, $r, 'Lançado da central: sem os 4 tempos');
                $s->mergeCells("E{$r}:L{$r}");
                $s->getStyle("E{$r}")->getFont()->setItalic(true)->getColor()->setRGB('1A56DB');
            }
            $r++;
        }
        $fim = $r - 1;
        XlsxHelper::formato($s, 5, $fim, [1 => '0', 5 => XlsxHelper::DATA_HORA, 7 => XlsxHelper::DATA_HORA, 9 => XlsxHelper::DATA_HORA,
            11 => XlsxHelper::DATA_HORA, 13 => XlsxHelper::INT, 14 => XlsxHelper::INT, 15 => XlsxHelper::INT, 16 => XlsxHelper::INT]);
        XlsxHelper::grelha($s, 5, $fim, count($cab));
        XlsxHelper::tabela($s, 4, $fim, count($cab));
        XlsxHelper::larguras($s, [7, 14, 13, 18, 16, 18, 16, 18, 16, 18, 16, 18, 12, 12, 12, 11]);
        $s->freezePane('D5');
    }

    private static function atrasos(Spreadsheet $x, $discharges): void
    {
        $s = XlsxHelper::folha($x, 'Atrasos e divergências');
        $cab = ['Nº', 'Data', 'Guia', 'Motorista', 'Matrícula', 'Divergência por produto (porto → balança)', 'Observações',
                'Atraso (min)', 'Motivo do atraso', 'Justificado por', 'Justificado em', 'Confirmado por'];
        XlsxHelper::titulo($s, 'Atrasos, divergências e observações', 'Só os camiões com alguma ocorrência.', count($cab));
        XlsxHelper::cabecalho($s, 4, $cab);

        $qtd = fn ($v) => rtrim(rtrim(number_format((float) $v, 3, ',', '.'), '0'), ',');
        $lista = $discharges
            ->filter(fn ($d) => $d->hasDivergence() || filled($d->observacoes) || $d->atrasoJustificado() || $d->atrasoSemJustificacao())
            ->sortBy('id');

        XlsxHelper::larguras($s, [8, 12, 14, 22, 14, 40, 30, 12, 26, 20, 17, 20]);

        if ($lista->isEmpty()) {
            XlsxHelper::celula($s, 1, 5, 'Sem divergências, atrasos nem observações registadas.');
            $s->getStyle('A5')->getFont()->getColor()->setRGB('198754');
            return;
        }

        $r = 5;
        foreach ($lista as $d) {
            $div = $d->items
                ->filter(fn ($l) => $l->quantidade_confirmada !== null && abs($l->quantidade_confirmada - $l->quantidade) > 0.0005)
                ->map(fn ($l) => ($l->operationItem->nome ?? '—') . ': ' . $qtd($l->quantidade) . ' → ' . $qtd($l->quantidade_confirmada)
                    . ' (' . ($l->quantidade_confirmada - $l->quantidade > 0 ? '+' : '') . $qtd($l->quantidade_confirmada - $l->quantidade) . ')')
                ->implode(' | ');

            XlsxHelper::escrever($s, $r, [
                (int) $d->id,
                XlsxHelper::dia($d->data),
                $d->numero_guia,
                $d->motorista,
                $d->matricula,
                $div ?: null,
                $d->observacoes,
                ($d->atrasoJustificado() || $d->atrasoSemJustificacao()) ? $d->atrasoMinutos() : null,
                $d->atrasoMotivoTexto() ?? ($d->atrasoSemJustificacao() ? 'Sem justificação' : null),
                $d->atrasoJustificadoPor?->name,
                XlsxHelper::dataHora($d->atraso_justificado_em),
                $d->confirmedBy->name ?? null,
            ]);
            $r++;
        }
        $fim = $r - 1;
        XlsxHelper::formato($s, 5, $fim, [1 => '0', 2 => XlsxHelper::DATA, 8 => XlsxHelper::INT, 11 => XlsxHelper::DATA_HORA]);
        XlsxHelper::grelha($s, 5, $fim, count($cab));
        $s->getStyle("F5:G{$fim}")->getAlignment()->setWrapText(true);
        XlsxHelper::tabela($s, 4, $fim, count($cab));
    }

    private static function historico(Spreadsheet $x, $historico): void
    {
        $s = XlsxHelper::folha($x, 'Histórico');
        XlsxHelper::titulo($s, 'Histórico da operação', 'Por ordem cronológica.', 2);
        XlsxHelper::cabecalho($s, 4, ['Data e hora', 'Evento']);

        $r = 5;
        foreach ($historico as $h) {
            XlsxHelper::escrever($s, $r, [XlsxHelper::dataHora($h['quando']), $h['texto']]);
            $r++;
        }
        XlsxHelper::formato($s, 5, $r - 1, [1 => XlsxHelper::DATA_HORA]);
        XlsxHelper::grelha($s, 5, $r - 1, 2);
        XlsxHelper::tabela($s, 4, $r - 1, 2);
        XlsxHelper::larguras($s, [18, 90]);
    }

    /** O que quer dizer cada termo do relatório. */
    private static function legenda(Spreadsheet $x): void
    {
        $s = XlsxHelper::folha($x, 'Legenda');
        XlsxHelper::titulo($s, 'Legenda', 'O que quer dizer cada termo deste relatório.', 2);
        XlsxHelper::cabecalho($s, 4, ['Termo', 'Significado']);
        $r = 5;
        foreach (self::legendaItens() as [$t, $sig]) {
            XlsxHelper::escrever($s, $r++, [$t, $sig]);
        }
        XlsxHelper::grelha($s, 5, $r - 1, 2);
        $s->getStyle('B5:B' . ($r - 1))->getAlignment()->setWrapText(true);
        XlsxHelper::larguras($s, [30, 110]);
    }

    public static function legendaItens(): array
    {
        $la = (int) config('operacoes.atraso_laranja_min', 60);
        $ve = (int) config('operacoes.atraso_vermelho_min', 80);

        return [
        ['Plano', 'Quantidade prevista de cada produto na operação (sacos ou toneladas).'],
        ['No porto / Estimado', 'O que foi lançado no porto ao carregar o camião. Peso estimado = sacos × kg por saco do BL (ou toneladas × 1000).'],
        ['Balança / Confirmado', 'Quantidade confirmada na pesagem, por produto.'],
        ['Peso cheio (bruto)', 'Peso do camião carregado, na balança.'],
        ['Peso vazio (tara)', 'Peso do camião depois de descarregar.'],
        ['Líquido', 'Peso cheio − peso vazio: o que o camião trouxe de facto.'],
        ['Dif. (kg)', 'Líquido da balança − estimado no porto. Só nos camiões confirmados. Negativo = chegou menos do que o estimado.'],
        ['Divergência', 'A quantidade confirmada na balança é diferente da lançada no porto (em pelo menos um produto).'],
        ['Em falta / Excesso', 'Plano − pesado na balança. Excesso quando a balança passa o plano.'],
        ['① Carregado', 'Hora em que o camião foi registado no porto (1.º agente, no tablet).'],
        ['② Saiu do porto', 'Hora em que o 2.º agente confirmou a saída do porto.'],
        ['③ Chegou à balança', 'Hora do 1.º peso registado na balança.'],
        ['④ Saiu da descarga', 'Hora em que ficaram registados os dois pesos (cheio e vazio): o camião fica Confirmado.'],
        ['Porto → balança', 'Minutos entre ② e ③. É o tempo de transporte usado nas médias.'],
        ['Ciclo total', 'Minutos entre ① e ④.'],
        ['Nível de atraso', "Normal até " . ($la - 1) . " min entre a saída do porto e a balança; Laranja a partir de {$la} min; Vermelho a partir de {$ve} min (exige justificação)."],
        ['Lançado da central', 'Camião lançado directamente na Central: entra já Confirmado, sem os 4 tempos. Assinatura e pesos são opcionais nestes registos.'],
        ['Tablet (4 tempos)', 'Camião registado no tablet e que passou (ou está a passar) pelos 4 tempos.'],
        ['Fora da lista', 'Transportadora que não estava na lista prevista da operação.'],
        ['Estados', 'Carregado (①) → Em trânsito (②) → A pesar (③) → Confirmado (④).'],
        ['Horas', 'Todas as horas são do servidor, no fuso de Maputo.'],
        ];
    }

    private static function pintar(Worksheet $s, string $celula, string $fundo, string $letra): void
    {
        $s->getStyle($celula)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($fundo);
        $s->getStyle($celula)->getFont()->setBold(true)->getColor()->setRGB($letra);
    }
}
