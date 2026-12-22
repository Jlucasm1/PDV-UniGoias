<?php

namespace App\Services\Crediario;

/**
 * Regras financeiras do crediário (venda a prazo para produtor).
 * Classe pura: sem banco, sem sessão. Valores tratados em centavos.
 *
 * - Parcelas iguais; a diferença de centavos fica na primeira.
 * - Multa por atraso (limite legal de 2% para consumidor - CDC art. 52 §1º),
 *   cobrada uma única vez por título.
 * - Juros de mora simples, pro rata die, sobre o principal em aberto,
 *   contados do vencimento (ou do último pagamento, se posterior).
 */
class CrediarioCalculadora
{
    public static function centavos(float $valor): int
    {
        return (int) round($valor * 100);
    }

    public static function reais(int $centavos): float
    {
        return $centavos / 100;
    }

    /**
     * @return array<int, array{numero: int, valor: float, vencimento: string}>
     */
    public static function gerarParcelas(float $total, int $quantidade, string $primeiroVencimento, int $intervaloDias): array
    {
        if ($quantidade < 1) {
            throw new \InvalidArgumentException('Quantidade de parcelas inválida.');
        }
        if ($intervaloDias < 1) {
            throw new \InvalidArgumentException('Intervalo entre parcelas inválido.');
        }

        $totalCent = self::centavos($total);
        if ($totalCent <= 0) {
            throw new \InvalidArgumentException('Total da venda inválido.');
        }

        $base  = intdiv($totalCent, $quantidade);
        $resto = $totalCent - $base * $quantidade;
        $data  = new \DateTimeImmutable($primeiroVencimento);

        $parcelas = [];
        for ($i = 1; $i <= $quantidade; $i++) {
            $valor = $base + ($i === 1 ? $resto : 0);
            $parcelas[] = [
                'numero'     => $i,
                'valor'      => self::reais($valor),
                'vencimento' => $data->modify('+' . (($i - 1) * $intervaloDias) . ' days')->format('Y-m-d'),
            ];
        }

        return $parcelas;
    }

    /**
     * Encargos de um título na data do pagamento.
     *
     * @param array{valor: float|string, valor_pago_principal: float|string, vencimento: string,
     *              juros_calculado_ate?: ?string, multa_cobrada?: int|string|bool} $titulo
     * @return array{principal: float, dias_atraso: int, multa: float, juros: float, total: float}
     */
    public static function encargos(array $titulo, string $dataPagamento, float $multaPercentual, float $jurosMensalPercentual): array
    {
        $principal = self::centavos((float) $titulo['valor']) - self::centavos((float) $titulo['valor_pago_principal']);
        $principal = max(0, $principal);

        $pagamento  = new \DateTimeImmutable(substr($dataPagamento, 0, 10));
        $vencimento = new \DateTimeImmutable(substr((string) $titulo['vencimento'], 0, 10));

        $diasAtraso = $pagamento > $vencimento ? (int) $vencimento->diff($pagamento)->days : 0;

        // Encargos já apurados em recebimentos parciais anteriores e ainda não pagos.
        $pendente = self::centavos((float) ($titulo['encargos_pendentes'] ?? 0));

        $multa = 0;
        $juros = 0;
        if ($diasAtraso > 0 && $principal > 0) {
            if (empty($titulo['multa_cobrada'])) {
                $multa = (int) round($principal * $multaPercentual / 100);
            }

            $inicioJuros = $vencimento;
            if (!empty($titulo['juros_calculado_ate'])) {
                $ultimo = new \DateTimeImmutable(substr((string) $titulo['juros_calculado_ate'], 0, 10));
                if ($ultimo > $inicioJuros) {
                    $inicioJuros = $ultimo;
                }
            }
            $diasJuros = $pagamento > $inicioJuros ? (int) $inicioJuros->diff($pagamento)->days : 0;
            $juros = (int) round($principal * ($jurosMensalPercentual / 100) / 30 * $diasJuros);
        }

        return [
            'principal'   => self::reais($principal),
            'dias_atraso' => $diasAtraso,
            'pendente'    => self::reais($pendente),
            'multa'       => self::reais($multa),
            'juros'       => self::reais($juros),
            'total'       => self::reais($principal + $pendente + $multa + $juros),
        ];
    }

    /**
     * Distribui um pagamento entre os títulos, do vencimento mais antigo ao mais novo.
     * Em cada título quita primeiro multa, depois juros, depois principal.
     *
     * @param array<int, array<string, mixed>> $titulos com id, valor, valor_pago_principal, vencimento...
     * @return array{alocacoes: array<int, array{id: int, principal: float, juros: float, multa: float,
     *               quita: bool, multa_cobrada: bool, encargos_pendentes: float}>, erro: ?string, total_devido: float}
     */
    public static function alocarPagamento(array $titulos, float $valorPago, string $dataPagamento, float $multaPercentual, float $jurosMensalPercentual): array
    {
        usort($titulos, fn($a, $b) => [$a['vencimento'], $a['id']] <=> [$b['vencimento'], $b['id']]);

        $restante  = self::centavos($valorPago);
        $devido    = 0;
        $alocacoes = [];

        if ($restante <= 0) {
            return ['alocacoes' => [], 'erro' => 'Informe o valor recebido.', 'total_devido' => 0.0];
        }

        foreach ($titulos as $titulo) {
            $enc = self::encargos($titulo, $dataPagamento, $multaPercentual, $jurosMensalPercentual);
            $devido += self::centavos($enc['total']);

            if ($restante <= 0) {
                continue;
            }

            $encargosDevidos = self::centavos($enc['pendente']) + self::centavos($enc['multa']) + self::centavos($enc['juros']);

            $pendente = min($restante, self::centavos($enc['pendente']));
            $restante -= $pendente;
            $multa = min($restante, self::centavos($enc['multa']));
            $restante -= $multa;
            $juros = min($restante, self::centavos($enc['juros']));
            $restante -= $juros;
            $principal = min($restante, self::centavos($enc['principal']));
            $restante -= $principal;

            $alocacoes[] = [
                'id'                 => (int) $titulo['id'],
                'principal'          => self::reais($principal),
                // Encargos pendentes de recebimentos anteriores são juros/multa já apurados: entram como juros.
                'juros'              => self::reais($pendente + $juros),
                'multa'              => self::reais($multa),
                'quita'              => $principal === self::centavos($enc['principal']),
                // A multa passa a constar como apurada: o que não foi pago fica em encargos_pendentes.
                'multa_cobrada'      => self::centavos($enc['multa']) > 0,
                'encargos_pendentes' => self::reais($encargosDevidos - $pendente - $multa - $juros),
            ];
        }

        if ($restante > 0) {
            return [
                'alocacoes'    => [],
                'erro'         => 'Valor recebido maior que o total devido (R$ ' . number_format(self::reais($devido), 2, ',', '.') . ').',
                'total_devido' => self::reais($devido),
            ];
        }

        return ['alocacoes' => $alocacoes, 'erro' => null, 'total_devido' => self::reais($devido)];
    }
}
