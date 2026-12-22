<?php

namespace App\Services\Caixa;

use App\Models\CaixaMovimento;
use App\Models\CaixaSessao;
use App\Models\MeioPagamento;
use App\Services\Pdv\FinalizarVendaService;

/**
 * Conferência do caixa: o que entrou por forma de pagamento (vendas à vista + recebimentos
 * do crediário), o que foi vendido a prazo (não entra na gaveta), sangrias e suprimentos
 * e o dinheiro esperado na gaveta.
 */
class FechamentoCaixaService
{
    /**
     * @return array{
     *   linhas: array<int, array{id_meio: int, meio: string, vendas: float, qtd_vendas: int, recebimentos: float, qtd_recebimentos: int, total: float}>,
     *   a_prazo: array{total: float, qtd: int},
     *   totais: array{vendas_a_vista: float, recebimentos_crediario: float, entradas: float, faturamento: float},
     *   movimentos: array{suprimentos: float, qtd_suprimentos: int, sangrias: float, qtd_sangrias: int},
     *   valor_abertura: float, dinheiro_esperado: float
     * }
     */
    public function resumo(int $idEmpresa, object $sessao): array
    {
        $model = new CaixaSessao();
        $idCrediario = (new MeioPagamento())->idCrediario();

        // Vendas da sessão; vendas antigas sem id_caixa_sessao entram pelo usuário e horário.
        $vendas = $model->prepare(
            "SELECT v.id_meio_pagamento AS id_meio, m.legenda AS meio,
                    COUNT(DISTINCT COALESCE(NULLIF(v.codigo_venda, ''), CONCAT('VENDA-', v.id))) AS qtd,
                    COALESCE(SUM(v.valor), 0) AS total
             FROM vendas v
             INNER JOIN meios_pagamentos m ON m.id = v.id_meio_pagamento
             WHERE v.id_empresa = ? AND v.deleted_at IS NULL
               AND (v.id_caixa_sessao = ?
                    OR (v.id_caixa_sessao IS NULL AND v.id_usuario = ?
                        AND v.created_at BETWEEN ? AND COALESCE(?, NOW())))
             GROUP BY v.id_meio_pagamento, m.legenda",
            [$idEmpresa, (int) $sessao->id, (int) $sessao->id_usuario, $sessao->aberto_em, $sessao->fechado_em ?? null]
        );

        $recebimentos = $model->prepare(
            "SELECT r.id_meio_pagamento AS id_meio, m.legenda AS meio,
                    COUNT(DISTINCT r.codigo_recebimento) AS qtd, COALESCE(SUM(r.valor_total), 0) AS total
             FROM crediario_recebimentos r
             INNER JOIN meios_pagamentos m ON m.id = r.id_meio_pagamento
             WHERE r.id_empresa = ? AND r.id_caixa_sessao = ?
             GROUP BY r.id_meio_pagamento, m.legenda",
            [$idEmpresa, (int) $sessao->id]
        );

        $movimentos = (new CaixaMovimento())->totaisDaSessao($idEmpresa, (int) $sessao->id);

        return self::consolidar($vendas, $recebimentos, $idCrediario, (float) ($sessao->valor_abertura ?? 0), $movimentos);
    }

    /**
     * Parte pura do resumo (testável sem banco).
     *
     * @param array<int, object> $vendas       id_meio, meio, qtd, total
     * @param array<int, object> $recebimentos id_meio, meio, qtd, total
     * @param array<int, object> $movimentos   tipo (sangria|suprimento), qtd, total
     */
    public static function consolidar(array $vendas, array $recebimentos, int $idCrediario, float $valorAbertura, array $movimentos = []): array
    {
        $linhas = [];
        $aPrazo = ['total' => 0.0, 'qtd' => 0];

        $linha = static function (array &$linhas, object $l): string {
            $id = (int) $l->id_meio;
            $linhas[$id] ??= [
                'id_meio' => $id, 'meio' => (string) $l->meio,
                'vendas' => 0.0, 'qtd_vendas' => 0, 'recebimentos' => 0.0, 'qtd_recebimentos' => 0, 'total' => 0.0,
            ];
            return (string) $id;
        };

        foreach ($vendas as $v) {
            if ((int) $v->id_meio === $idCrediario) {
                $aPrazo = ['total' => round((float) $v->total, 2), 'qtd' => (int) $v->qtd];
                continue;
            }
            $id = (int) $linha($linhas, $v);
            $linhas[$id]['vendas'] = round((float) $v->total, 2);
            $linhas[$id]['qtd_vendas'] = (int) $v->qtd;
        }
        foreach ($recebimentos as $r) {
            $id = (int) $linha($linhas, $r);
            $linhas[$id]['recebimentos'] = round((float) $r->total, 2);
            $linhas[$id]['qtd_recebimentos'] = (int) $r->qtd;
        }
        foreach ($linhas as &$l) {
            $l['total'] = round($l['vendas'] + $l['recebimentos'], 2);
        }
        unset($l);
        ksort($linhas);
        $linhas = array_values($linhas);

        $vendasVista  = round(array_sum(array_column($linhas, 'vendas')), 2);
        $receb        = round(array_sum(array_column($linhas, 'recebimentos')), 2);
        $dinheiro     = 0.0;
        foreach ($linhas as $l) {
            if ($l['id_meio'] === FinalizarVendaService::MEIO_DINHEIRO) {
                $dinheiro = $l['total'];
            }
        }

        $mov = ['suprimentos' => 0.0, 'qtd_suprimentos' => 0, 'sangrias' => 0.0, 'qtd_sangrias' => 0];
        foreach ($movimentos as $m) {
            if ($m->tipo === CaixaMovimento::SUPRIMENTO) {
                $mov['suprimentos'] = round($mov['suprimentos'] + (float) $m->total, 2);
                $mov['qtd_suprimentos'] += (int) $m->qtd;
            } elseif ($m->tipo === CaixaMovimento::SANGRIA) {
                $mov['sangrias'] = round($mov['sangrias'] + (float) $m->total, 2);
                $mov['qtd_sangrias'] += (int) $m->qtd;
            }
        }

        return [
            'linhas'  => $linhas,
            'a_prazo' => $aPrazo,
            'totais'  => [
                'vendas_a_vista'         => $vendasVista,
                'recebimentos_crediario' => $receb,
                'entradas'               => round($vendasVista + $receb, 2),
                'faturamento'            => round($vendasVista + $aPrazo['total'], 2),
            ],
            'movimentos'        => $mov,
            'valor_abertura'    => round($valorAbertura, 2),
            'dinheiro_esperado' => round($valorAbertura + $dinheiro + $mov['suprimentos'] - $mov['sangrias'], 2),
        ];
    }
}
