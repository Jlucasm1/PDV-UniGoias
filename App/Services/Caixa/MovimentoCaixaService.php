<?php

namespace App\Services\Caixa;

use App\Models\CaixaMovimento;
use App\Models\CaixaSessao;

/**
 * Registro de sangria e suprimento numa sessão de caixa aberta.
 * A sangria não pode retirar mais dinheiro do que a gaveta deve ter naquele momento.
 */
class MovimentoCaixaService
{
    public const VALOR_MAXIMO = 1000000.00;

    /**
     * @return array{status: bool, message: string, id?: int, dinheiro_esperado?: float}
     */
    public function registrar(int $idEmpresa, int $idSessao, int $idUsuario, string $tipo, float $valor, string $motivo): array
    {
        $tipo   = strtolower(trim($tipo));
        $valor  = round($valor, 2);
        $motivo = trim(preg_replace('/\s+/', ' ', $motivo));

        if (!in_array($tipo, CaixaMovimento::TIPOS, true)) {
            return ['status' => false, 'message' => 'Tipo de movimento inválido.'];
        }
        if ($valor <= 0 || $valor > self::VALOR_MAXIMO) {
            return ['status' => false, 'message' => 'Informe um valor maior que zero.'];
        }
        if (mb_strlen($motivo) < 3) {
            return ['status' => false, 'message' => $tipo === CaixaMovimento::SANGRIA
                ? 'Informe o motivo da sangria (ex.: depósito no cofre, pagamento de frete).'
                : 'Informe a origem do suprimento (ex.: troco vindo do cofre).'];
        }
        $motivo = mb_substr($motivo, 0, 255);

        $sessoes = new CaixaSessao();
        $sessoes->beginTransaction();
        try {
            // Bloqueia a sessão: duas sangrias simultâneas não podem passar do saldo juntas.
            $sessao = $sessoes->prepareGetOne(
                "SELECT * FROM caixa_sessoes WHERE id = ? AND id_empresa = ? AND deleted_at IS NULL FOR UPDATE",
                [$idSessao, $idEmpresa]
            );
            if (!$sessao || !empty($sessao->fechado_em)) {
                $sessoes->rollback();
                return ['status' => false, 'message' => 'O caixa não está aberto.'];
            }

            $esperado = (float) (new FechamentoCaixaService())->resumo($idEmpresa, $sessao)['dinheiro_esperado'];
            if ($tipo === CaixaMovimento::SANGRIA && $valor > $esperado + 0.004) {
                $sessoes->rollback();
                return ['status' => false, 'message' => 'Sangria maior que o dinheiro na gaveta (R$ ' . real($esperado) . ').'];
            }

            $id = (int) (new CaixaMovimento())->save([
                'id_empresa'      => $idEmpresa,
                'id_caixa_sessao' => $idSessao,
                'id_usuario'      => $idUsuario,
                'tipo'            => $tipo,
                'valor'           => $valor,
                'motivo'          => $motivo,
            ]);
            $sessoes->update(['ultima_atividade_em' => timestamp()], $idSessao);
            $sessoes->commit();
        } catch (\Throwable $e) {
            $sessoes->rollback();
            error_log('[PDV] Movimento de caixa: ' . $e->getMessage());
            return ['status' => false, 'message' => 'Não foi possível registrar o movimento.'];
        }

        $novo = $tipo === CaixaMovimento::SANGRIA ? $esperado - $valor : $esperado + $valor;
        return [
            'status'            => true,
            'message'           => ($tipo === CaixaMovimento::SANGRIA ? 'Sangria' : 'Suprimento') . ' de R$ ' . real($valor)
                . ($tipo === CaixaMovimento::SANGRIA ? ' registrada' : ' registrado')
                . '. Dinheiro esperado na gaveta: R$ ' . real($novo) . '.',
            'id'                => $id,
            'dinheiro_esperado' => round($novo, 2),
        ];
    }
}
