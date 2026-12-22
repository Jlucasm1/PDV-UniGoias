<?php

namespace App\Services\Crediario;

use App\Models\Cliente;
use App\Models\CrediarioRecebimento;
use App\Models\CrediarioTitulo;
use App\Models\MeioPagamento;
use App\Services\Pdv\VendaInvalidaException;

/**
 * Venda a prazo (crediário) para produtor/cliente cadastrado.
 *
 * Configuração (.env):
 *   CREDIARIO_MULTA_PERCENTUAL   multa por atraso, % (padrão 2 - limite do CDC)
 *   CREDIARIO_JUROS_MENSAL       juros de mora simples, % ao mês (padrão 1)
 *   CREDIARIO_TOLERANCIA_DIAS    dias de atraso tolerados antes de bloquear nova compra (padrão 0)
 *   CREDIARIO_MAX_PARCELAS       máximo de parcelas (padrão 12)
 *   CREDIARIO_PRAZO_MAXIMO_DIAS  prazo máximo do 1º vencimento, ex.: venda para a safra (padrão 365)
 */
class CrediarioService
{
    public static function multaPercentual(): float
    {
        return min(2.0, max(0.0, (float) envConfig('CREDIARIO_MULTA_PERCENTUAL', 2)));
    }

    public static function jurosMensal(): float
    {
        return max(0.0, (float) envConfig('CREDIARIO_JUROS_MENSAL', 1));
    }

    public static function toleranciaDias(): int
    {
        return max(0, (int) envConfig('CREDIARIO_TOLERANCIA_DIAS', 0));
    }

    public static function maxParcelas(): int
    {
        return max(1, (int) envConfig('CREDIARIO_MAX_PARCELAS', 12));
    }

    public static function prazoMaximoDias(): int
    {
        return max(1, (int) envConfig('CREDIARIO_PRAZO_MAXIMO_DIAS', 365));
    }

    /**
     * Situação de crédito do cliente para exibir no PDV.
     *
     * @return array{limite: float, saldo: float, disponivel: float, vencido: float, bloqueado: bool, motivo: ?string}
     */
    public function situacao(int $idEmpresa, int $idCliente): array
    {
        $cliente = (new Cliente())->daEmpresa($idEmpresa, $idCliente);
        if (!$cliente) {
            return ['limite' => 0.0, 'saldo' => 0.0, 'disponivel' => 0.0, 'vencido' => 0.0, 'bloqueado' => true, 'motivo' => 'Cliente não encontrado.'];
        }

        $titulos = new CrediarioTitulo();
        $limite  = round((float) ($cliente->limite_credito ?? 0), 2);
        $saldo   = $titulos->saldoDevedor($idEmpresa, $idCliente);
        $vencidos = $titulos->vencidos($idEmpresa, $idCliente, 0);
        $vencido = round(array_sum(array_map(fn($t) => (float) $t->valor - (float) $t->valor_pago_principal, $vencidos)), 2);

        return [
            'limite'     => $limite,
            'saldo'      => $saldo,
            'disponivel' => max(0.0, round($limite - $saldo, 2)),
            'vencido'    => $vencido,
            'bloqueado'  => $this->motivoBloqueio($idEmpresa, $cliente, $limite) !== null,
            'motivo'     => $this->motivoBloqueio($idEmpresa, $cliente, $limite),
        ];
    }

    private function motivoBloqueio(int $idEmpresa, object $cliente, float $limite): ?string
    {
        if ((int) ($cliente->credito_bloqueado ?? 0) === 1) {
            return 'Crédito bloqueado para este cliente.';
        }
        if ($limite <= 0) {
            return 'Cliente sem limite de crédito. Defina o limite em Crediário.';
        }
        $vencidos = (new CrediarioTitulo())->vencidos($idEmpresa, (int) $cliente->id, self::toleranciaDias());
        if ($vencidos) {
            $data = date('d/m/Y', strtotime($vencidos[0]->vencimento));
            return "Cliente com parcela vencida desde {$data}. Receba o atraso antes de vender a prazo.";
        }
        return null;
    }

    /**
     * Valida o plano e cria as parcelas. Deve ser chamado dentro da transação da venda.
     *
     * @param array{parcelas?: int|string, primeiro_vencimento?: ?string, intervalo_dias?: int|string} $plano
     * @return array<int, array{numero: int, valor: float, vencimento: string}>
     * @throws VendaInvalidaException
     */
    public function gerarTitulosDaVenda(int $idEmpresa, ?object $cliente, string $codigoVenda, float $total, array $plano): array
    {
        if (!$cliente) {
            throw new VendaInvalidaException('Venda a prazo exige um cliente identificado.');
        }

        // Trava o cliente: duas vendas simultâneas não podem estourar o limite.
        $clienteAtual = (new Cliente())->prepareGetOne(
            "SELECT * FROM clientes WHERE id = ? AND id_empresa = ? AND deleted_at IS NULL FOR UPDATE",
            [(int) $cliente->id, $idEmpresa]
        );
        if (!$clienteAtual) {
            throw new VendaInvalidaException('Cliente não encontrado para esta empresa.');
        }

        $limite = round((float) $clienteAtual->limite_credito, 2);
        if ($motivo = $this->motivoBloqueio($idEmpresa, $clienteAtual, $limite)) {
            throw new VendaInvalidaException($motivo);
        }

        $saldo = (new CrediarioTitulo())->saldoDevedor($idEmpresa, (int) $clienteAtual->id);
        if ($saldo + $total > $limite + 0.001) {
            $disponivel = number_format(max(0, $limite - $saldo), 2, ',', '.');
            throw new VendaInvalidaException("Limite de crédito insuficiente. Disponível: R$ {$disponivel}.");
        }

        $parcelas = $this->validarPlano($plano, $total);

        $model = new CrediarioTitulo();
        foreach ($parcelas as $parcela) {
            $model->save([
                'id_empresa'     => $idEmpresa,
                'id_cliente'     => (int) $clienteAtual->id,
                'codigo_venda'   => $codigoVenda,
                'numero_parcela' => $parcela['numero'],
                'total_parcelas' => count($parcelas),
                'valor'          => $parcela['valor'],
                'vencimento'     => $parcela['vencimento'],
                'status'         => CrediarioTitulo::ABERTO,
            ]);
        }

        return $parcelas;
    }

    /**
     * @return array<int, array{numero: int, valor: float, vencimento: string}>
     * @throws VendaInvalidaException
     */
    public function validarPlano(array $plano, float $total, ?string $hoje = null): array
    {
        $hoje       = $hoje ?? date('Y-m-d');
        $quantidade = (int) ($plano['parcelas'] ?? 1);
        $intervalo  = (int) ($plano['intervalo_dias'] ?? 30);
        $primeiro   = trim((string) ($plano['primeiro_vencimento'] ?? ''));

        if ($quantidade < 1 || $quantidade > self::maxParcelas()) {
            throw new VendaInvalidaException('Número de parcelas deve ser entre 1 e ' . self::maxParcelas() . '.');
        }
        if ($intervalo < 1 || $intervalo > 365) {
            throw new VendaInvalidaException('Intervalo entre parcelas inválido.');
        }
        if ($primeiro === '') {
            $primeiro = date('Y-m-d', strtotime($hoje . ' +' . $intervalo . ' days'));
        }

        $data = \DateTimeImmutable::createFromFormat('!Y-m-d', $primeiro);
        if (!$data || $data->format('Y-m-d') !== $primeiro) {
            throw new VendaInvalidaException('Data do primeiro vencimento inválida.');
        }
        if ($primeiro <= $hoje) {
            throw new VendaInvalidaException('O primeiro vencimento deve ser posterior a hoje.');
        }
        $limiteData = date('Y-m-d', strtotime($hoje . ' +' . self::prazoMaximoDias() . ' days'));
        if ($primeiro > $limiteData) {
            throw new VendaInvalidaException('Primeiro vencimento além do prazo máximo de ' . self::prazoMaximoDias() . ' dias.');
        }

        return CrediarioCalculadora::gerarParcelas($total, $quantidade, $primeiro, $intervalo);
    }

    /**
     * Recebe um pagamento do cliente, quitando as parcelas mais antigas primeiro.
     *
     * @return array{status: bool, message?: string, codigo?: string, alocacoes?: array, total?: float}
     */
    public function receber(int $idEmpresa, int $idCliente, float $valor, int $idMeioPagamento, int $idUsuario, ?int $idCaixaSessao, ?string $data = null): array
    {
        $data = $data ?? date('Y-m-d');
        $meios = new MeioPagamento();
        if ($idMeioPagamento <= 0 || $idMeioPagamento === $meios->idCrediario() || !$meios->find($idMeioPagamento)) {
            return ['status' => false, 'message' => 'Selecione como o cliente está pagando.'];
        }
        if (!(new Cliente())->daEmpresa($idEmpresa, $idCliente)) {
            return ['status' => false, 'message' => 'Cliente não encontrado.'];
        }

        $titulosModel = new CrediarioTitulo();
        $titulosModel->beginTransaction();
        try {
            $titulos = array_map(fn($t) => (array) $t, $titulosModel->abertos($idEmpresa, $idCliente, true));
            if (!$titulos) {
                throw new VendaInvalidaException('Cliente não possui parcelas em aberto.');
            }

            $resultado = CrediarioCalculadora::alocarPagamento($titulos, $valor, $data, self::multaPercentual(), self::jurosMensal());
            if ($resultado['erro'] !== null) {
                throw new VendaInvalidaException($resultado['erro']);
            }

            $porId  = array_column($titulos, null, 'id');
            $codigo = 'REC' . date('YmdHis') . bin2hex(random_bytes(3));
            $recebimentos = new CrediarioRecebimento();

            foreach ($resultado['alocacoes'] as $aloc) {
                $titulo = $porId[$aloc['id']];
                $encargos = round($aloc['juros'] + $aloc['multa'], 2);
                $totalAloc = round($aloc['principal'] + $encargos, 2);
                if ($totalAloc <= 0) {
                    continue;
                }

                $titulosModel->update([
                    'valor_pago_principal' => round((float) $titulo['valor_pago_principal'] + $aloc['principal'], 2),
                    'valor_pago_encargos'  => round((float) $titulo['valor_pago_encargos'] + $encargos, 2),
                    'juros_calculado_ate'  => max($data, (string) ($titulo['juros_calculado_ate'] ?? '')),
                    'encargos_pendentes'   => $aloc['encargos_pendentes'],
                    'multa_cobrada'        => ((int) $titulo['multa_cobrada'] === 1 || $aloc['multa_cobrada']) ? 1 : 0,
                    'status'               => $aloc['quita'] ? CrediarioTitulo::PAGO : CrediarioTitulo::ABERTO,
                    'pago_em'              => $aloc['quita'] ? timestamp() : null,
                ], (int) $aloc['id']);

                $recebimentos->save([
                    'id_empresa'         => $idEmpresa,
                    'id_cliente'         => $idCliente,
                    'id_titulo'          => (int) $aloc['id'],
                    'codigo_recebimento' => $codigo,
                    'valor_principal'    => $aloc['principal'],
                    'valor_juros'        => $aloc['juros'],
                    'valor_multa'        => $aloc['multa'],
                    'valor_total'        => $totalAloc,
                    'id_meio_pagamento'  => $idMeioPagamento,
                    'id_usuario'         => $idUsuario,
                    'id_caixa_sessao'    => $idCaixaSessao,
                ]);
            }

            $titulosModel->commit();
            return ['status' => true, 'codigo' => $codigo, 'alocacoes' => $resultado['alocacoes'], 'total' => round($valor, 2)];
        } catch (VendaInvalidaException $e) {
            $titulosModel->rollback();
            return ['status' => false, 'message' => $e->getMessage()];
        } catch (\Throwable $e) {
            $titulosModel->rollback();
            error_log('[PDV] Falha ao receber crediário: ' . $e->getMessage());
            return ['status' => false, 'message' => 'Não foi possível registrar o recebimento.'];
        }
    }

    /**
     * Ajusta as parcelas quando um item de venda a prazo é cancelado.
     * Abate o valor das últimas parcelas em aberto. Deve rodar na transação do cancelamento.
     *
     * @throws VendaInvalidaException se a venda já tiver recebimentos
     */
    public function abaterCancelamento(int $idEmpresa, string $codigoVenda, float $valorCancelado): void
    {
        $titulosModel = new CrediarioTitulo();
        $titulos = $titulosModel->daVenda($idEmpresa, $codigoVenda, true);
        if (!$titulos) {
            return;
        }
        if ((new CrediarioRecebimento())->existeParaVenda($idEmpresa, $codigoVenda)) {
            throw new VendaInvalidaException('Venda a prazo com parcelas já recebidas não pode ser cancelada.');
        }

        $restante = CrediarioCalculadora::centavos($valorCancelado);
        foreach (array_reverse($titulos) as $titulo) {
            if ($restante <= 0 || $titulo->status !== CrediarioTitulo::ABERTO) {
                continue;
            }
            $valor   = CrediarioCalculadora::centavos((float) $titulo->valor);
            $abatido = min($valor, $restante);
            $restante -= $abatido;
            $novo = $valor - $abatido;

            $titulosModel->update([
                'valor'  => $novo / 100,
                'status' => $novo === 0 ? CrediarioTitulo::CANCELADO : CrediarioTitulo::ABERTO,
            ], (int) $titulo->id);
        }
    }
}
