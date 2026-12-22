<?php

namespace App\Services\Pdv;

/**
 * Regras de preço da frente de caixa (atacado/varejo agropecuário).
 * Classe pura, sem banco nem sessão, para ser testada isoladamente.
 */
class PrecificacaoPdv
{
    public const TIPO_VAREJO  = 'varejo';
    public const TIPO_ATACADO = 'atacado';

    /** Unidades comerciais usadas no varejo agro. */
    public const UNIDADES = [
        'UN'  => 'Unidade',
        'KG'  => 'Quilo',
        'SC'  => 'Saco',
        'L'   => 'Litro',
        'GL'  => 'Galão',
        'CX'  => 'Caixa',
        'FD'  => 'Fardo',
        'MT'  => 'Metro',
        'RL'  => 'Rolo',
        'DZ'  => 'Dúzia',
        'PC'  => 'Peça',
        'TON' => 'Tonelada',
    ];

    public static function unidadeValida(?string $unidade): string
    {
        $unidade = strtoupper(trim((string) $unidade));
        return isset(self::UNIDADES[$unidade]) ? $unidade : 'UN';
    }

    /**
     * Converte quantidade digitada ("2,5", "2.5", "1.250,75") em número.
     * Com vírgula, o ponto é separador de milhar; sem vírgula, o ponto é decimal.
     */
    public static function parseQuantidade($valor): ?float
    {
        if (is_int($valor) || is_float($valor)) {
            $numero = (float) $valor;
        } else {
            $texto = trim((string) $valor);
            if (strpos($texto, ',') !== false) {
                $texto = str_replace(['.', ','], ['', '.'], $texto);
            }
            if (!preg_match('/^\d+(\.\d+)?$/', $texto)) {
                return null;
            }
            $numero = (float) $texto;
        }

        $numero = round($numero, 3);
        return $numero > 0 ? $numero : null;
    }

    /** Retorna mensagem de erro ou null se a quantidade é aceita para o produto. */
    public static function validarQuantidade(float $quantidade, bool $permiteFracionado, string $unidade = 'UN'): ?string
    {
        if ($quantidade <= 0) {
            return 'Informe uma quantidade maior que zero.';
        }
        if (!$permiteFracionado && abs($quantidade - round($quantidade)) > 0.0001) {
            return "Este produto é vendido apenas em quantidade inteira ({$unidade}).";
        }
        return null;
    }

    /**
     * Preço unitário conforme a quantidade: atacado quando atinge a quantidade mínima.
     *
     * @param object|array $produto precisa de preco, preco_atacado, qtd_minima_atacado
     * @return array{preco: float, tipo: string}
     */
    public static function precoUnitario($produto, float $quantidade): array
    {
        $produto   = (object) $produto;
        $varejo    = round((float) ($produto->preco ?? 0), 2);
        $atacado   = round((float) ($produto->preco_atacado ?? 0), 2);
        $qtdMinima = (float) ($produto->qtd_minima_atacado ?? 0);

        if ($atacado > 0 && $atacado < $varejo && $qtdMinima > 0 && $quantidade + 0.0001 >= $qtdMinima) {
            return ['preco' => $atacado, 'tipo' => self::TIPO_ATACADO];
        }

        return ['preco' => $varejo, 'tipo' => self::TIPO_VAREJO];
    }

    public static function totalItem(float $precoUnitario, float $quantidade): float
    {
        return round($precoUnitario * $quantidade, 2);
    }

    public static function paraCentavos(float $valor): int
    {
        return (int) round($valor * 100);
    }

    /**
     * Maior desconto (R$) aplicável sobre a venda sem que nenhum item fique
     * abaixo do seu preço mínimo, com rateio proporcional ao total de cada item.
     *
     * @param array<int, array<string, mixed>> $itens com total, quantidade e preco_minimo
     */
    public static function descontoMaximo(array $itens): float
    {
        $subtotal = 0;
        $razao    = 1.0;

        foreach ($itens as $item) {
            $total = self::paraCentavos((float) $item['total']);
            $subtotal += $total;
            $minimo = self::paraCentavos((float) ($item['preco_minimo'] ?? 0) * (float) $item['quantidade']);
            if ($total > 0 && $minimo > 0) {
                $razao = min($razao, max(0, ($total - $minimo) / $total));
            }
        }

        $maximo = (int) floor($subtotal * $razao);
        // Uma venda não pode ter desconto de 100%.
        $maximo = min($maximo, max(0, $subtotal - 1));
        return $maximo / 100;
    }

    /**
     * Rateia o desconto proporcionalmente entre os itens.
     *
     * @param array<int, array<string, mixed>> $itens
     * @return array{itens: array<int, array<string, mixed>>, erro: ?string}
     */
    public static function ratearDesconto(array $itens, float $desconto): array
    {
        $descontoCent = self::paraCentavos($desconto);
        foreach ($itens as $i => $item) {
            $itens[$i]['desconto'] = 0.0;
        }

        if ($descontoCent <= 0) {
            return ['itens' => $itens, 'erro' => null];
        }

        $totais   = array_map(fn($item) => self::paraCentavos((float) $item['total']), $itens);
        $subtotal = array_sum($totais);

        if ($subtotal <= 0 || $descontoCent >= $subtotal) {
            return ['itens' => $itens, 'erro' => 'O desconto deve ser menor que o total da venda.'];
        }

        $restante = $descontoCent;
        $chaves   = array_keys($itens);
        $ultima   = end($chaves);

        foreach ($itens as $i => $item) {
            $parcela  = $i === $ultima ? $restante : (int) floor($descontoCent * $totais[$i] / $subtotal);
            $restante -= $parcela;

            $liquido = $totais[$i] - $parcela;
            $minimo  = self::paraCentavos((float) ($item['preco_minimo'] ?? 0) * (float) $item['quantidade']);
            if ($minimo > 0 && $liquido < $minimo) {
                $maximo = number_format(self::descontoMaximo($itens), 2, ',', '.');
                return [
                    'itens' => $itens,
                    'erro'  => "Desconto deixa \"{$item['produto']}\" abaixo do preço mínimo. Desconto máximo permitido: R$ {$maximo}.",
                ];
            }

            $itens[$i]['desconto'] = $parcela / 100;
        }

        return ['itens' => $itens, 'erro' => null];
    }
}
