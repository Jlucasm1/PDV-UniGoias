<?php

namespace App\Services\Fiscal\Nfe;

use NFePHP\Gtin\Gtin;

/**
 * Regras puras da NF-e (modelo 55) e NFC-e (modelo 65) para venda de mercadoria.
 * Os valores tributários (CST, alíquotas, cBenef) vêm do cadastro do produto e devem ser
 * definidos pelo contador; aqui só se aplicam as regras de leiaute e cálculo.
 */
final class RegrasNfe
{
    public const MODELO_NFE  = 55;
    public const MODELO_NFCE = 65;

    public const CRT_SIMPLES         = 1;
    public const CRT_SIMPLES_EXCESSO = 2;
    public const CRT_NORMAL          = 3;

    public const UF_CODIGO = [
        'RO' => 11, 'AC' => 12, 'AM' => 13, 'RR' => 14, 'PA' => 15, 'AP' => 16, 'TO' => 17,
        'MA' => 21, 'PI' => 22, 'CE' => 23, 'RN' => 24, 'PB' => 25, 'PE' => 26, 'AL' => 27, 'SE' => 28, 'BA' => 29,
        'MG' => 31, 'ES' => 32, 'RJ' => 33, 'SP' => 35, 'PR' => 41, 'SC' => 42, 'RS' => 43,
        'MS' => 50, 'MT' => 51, 'GO' => 52, 'DF' => 53,
    ];

    /** CST de ICMS (regime normal) aceitos na venda de mercadoria. */
    public const CST_ICMS = ['00', '20', '40', '41', '50', '51', '60'];
    /** CSOSN (Simples Nacional) aceitos. */
    public const CSOSN = ['102', '103', '300', '400', '500'];
    /** CST de ICMS que, em GO e em outras UF, exigem o código de benefício fiscal (cBenef). */
    public const CST_EXIGE_CBENEF = ['20', '40', '41', '50', '51'];

    public const CST_PIS_COFINS_ALIQUOTA   = ['01', '02'];
    public const CST_PIS_COFINS_NT         = ['04', '05', '06', '07', '08', '09'];
    public const CST_PIS_COFINS_OUTRAS     = ['49', '99'];

    public const TEXTO_HOMOLOGACAO_NFCE = 'NOTA FISCAL EMITIDA EM AMBIENTE DE HOMOLOGACAO - SEM VALOR FISCAL';
    public const TEXTO_HOMOLOGACAO_DEST = 'NF-E EMITIDA EM AMBIENTE DE HOMOLOGACAO - SEM VALOR FISCAL';

    public static function somenteDigitos(?string $valor): string
    {
        return preg_replace('/\D/', '', (string) $valor);
    }

    /**
     * NF-e (55) quando o comprador é contribuinte (tem IE, como o produtor rural inscrito) ou quando
     * o operador pede; NFC-e (65) para o consumidor final.
     */
    public static function modelo(?object $cliente, bool $forcarNfe = false): int
    {
        if ($forcarNfe) {
            return self::MODELO_NFE;
        }
        $ie = self::somenteDigitos($cliente->inscricao_estadual ?? '');
        return $ie !== '' ? self::MODELO_NFE : self::MODELO_NFCE;
    }

    /** Código tPag da forma de pagamento a partir da legenda cadastrada. */
    public static function tPag(string $legenda, bool $crediario = false): string
    {
        if ($crediario) {
            return '05'; // crédito loja
        }
        $l = mb_strtolower($legenda);
        $l = strtr($l, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ã' => 'a', 'ç' => 'c', 'ê' => 'e']);
        return match (true) {
            str_contains($l, 'dinheiro') => '01',
            str_contains($l, 'cheque') => '02',
            str_contains($l, 'credito') => '03',
            str_contains($l, 'debito') => '04',
            str_contains($l, 'boleto') => '15',
            str_contains($l, 'pix') => '17',
            default => '99',
        };
    }

    /** GTIN válido do produto ou "SEM GTIN". */
    public static function gtin(?string $codigo): string
    {
        $digitos = self::somenteDigitos($codigo);
        if (!in_array(strlen($digitos), [8, 12, 13, 14], true)) {
            return 'SEM GTIN';
        }
        try {
            return Gtin::check($digitos)->isValid() ? $digitos : 'SEM GTIN';
        } catch (\Throwable $e) {
            return 'SEM GTIN';
        }
    }

    /** CFOP da operação: 5xxx interna, 6xxx interestadual. */
    public static function cfop(?string $cfopProduto, bool $interestadual): string
    {
        $cfop = self::somenteDigitos($cfopProduto) ?: '5102';
        if (strlen($cfop) !== 4) {
            $cfop = '5102';
        }
        return ($interestadual ? '6' : '5') . substr($cfop, 1);
    }

    /**
     * Valores do ICMS do item.
     *
     * @return array{tipo: string, campos: array<string, mixed>, vBC: float, vICMS: float}
     * @throws NfeInvalidaException
     */
    public static function icms(array $item, int $crt, float $base): array
    {
        $origem = (int) ($item['origem'] ?? 0);
        $cst = self::somenteDigitos($item['cst_icms'] ?? '');
        $nome = $item['nome'] ?? 'produto';

        if ($crt === self::CRT_SIMPLES) {
            $cst = $cst !== '' ? $cst : '102';
            if (!in_array($cst, self::CSOSN, true)) {
                throw new NfeInvalidaException("CSOSN {$cst} não suportado em \"{$nome}\" (use " . implode(', ', self::CSOSN) . ').');
            }
            return ['tipo' => 'ICMSSN', 'campos' => ['orig' => $origem, 'CSOSN' => $cst], 'vBC' => 0.0, 'vICMS' => 0.0];
        }

        if ($cst === '') {
            throw new NfeInvalidaException("Produto \"{$nome}\" sem CST de ICMS no cadastro.");
        }
        if (!in_array($cst, self::CST_ICMS, true)) {
            throw new NfeInvalidaException("CST de ICMS {$cst} não suportado em \"{$nome}\" (use " . implode(', ', self::CST_ICMS) . ').');
        }
        $cbenef = trim((string) ($item['cbenef'] ?? ''));
        if (in_array($cst, self::CST_EXIGE_CBENEF, true) && $cbenef === '') {
            throw new NfeInvalidaException("Produto \"{$nome}\" com CST {$cst} precisa do código de benefício fiscal (cBenef).");
        }

        $campos = ['orig' => $origem, 'CST' => $cst];
        $vBC = 0.0;
        $vICMS = 0.0;
        if ($cst === '00' || $cst === '20') {
            $pICMS = round((float) ($item['aliquota_icms'] ?? 0), 2);
            if ($pICMS <= 0) {
                throw new NfeInvalidaException("Produto \"{$nome}\" com CST {$cst} precisa da alíquota de ICMS.");
            }
            $pRed = $cst === '20' ? round((float) ($item['reducao_bc_icms'] ?? 0), 2) : 0.0;
            if ($cst === '20' && ($pRed <= 0 || $pRed >= 100)) {
                throw new NfeInvalidaException("Produto \"{$nome}\" com CST 20 precisa do percentual de redução da base.");
            }
            $vBC = round($base * (1 - $pRed / 100), 2);
            $vICMS = round($vBC * $pICMS / 100, 2);
            $campos += ['modBC' => 3, 'vBC' => $vBC, 'pICMS' => $pICMS, 'vICMS' => $vICMS];
            if ($cst === '20') {
                $campos['pRedBC'] = $pRed;
            }
        }
        return ['tipo' => 'ICMS', 'campos' => $campos, 'vBC' => $vBC, 'vICMS' => $vICMS];
    }

    /**
     * ICMS próprio do item para excluir da base do IBS/CBS (calculadora RTC).
     * Sem CST cadastrado, mantém o comportamento anterior: alíquota tratada como carga efetiva.
     */
    public static function valorIcmsParaBaseRtc(object $item, float $liquido): float
    {
        $cst = self::somenteDigitos($item->cst_icms ?? '');
        if ($cst === '') {
            return round($liquido * (float) ($item->aliquota_icms ?? 0) / 100, 2);
        }
        if ($cst !== '00' && $cst !== '20') {
            return 0.0;
        }
        $red = $cst === '20' ? (float) ($item->reducao_bc_icms ?? 0) : 0.0;
        return round(round($liquido * (1 - $red / 100), 2) * (float) ($item->aliquota_icms ?? 0) / 100, 2);
    }

    /**
     * Grupo PIS ou COFINS do item.
     *
     * @return array{CST: string, vBC?: float, pPIS?: float, vPIS?: float, pCOFINS?: float, vCOFINS?: float}
     */
    public static function pisCofins(string $tributo, ?string $cstProduto, int $crt, float $base, float $aliquota): array
    {
        $cst = self::somenteDigitos($cstProduto);
        if ($cst === '') {
            $cst = $crt === self::CRT_SIMPLES ? '49' : '01';
        }
        $p = $tributo === 'PIS' ? 'pPIS' : 'pCOFINS';
        $v = $tributo === 'PIS' ? 'vPIS' : 'vCOFINS';

        if (in_array($cst, self::CST_PIS_COFINS_NT, true)) {
            return ['CST' => $cst];
        }
        if (in_array($cst, self::CST_PIS_COFINS_ALIQUOTA, true) || in_array($cst, self::CST_PIS_COFINS_OUTRAS, true)) {
            $aliq = round($aliquota, 4);
            $bc = $aliq > 0 ? round($base, 2) : 0.0;
            return ['CST' => $cst, 'vBC' => $bc, $p => $aliq, $v => round($bc * $aliq / 100, 2)];
        }
        throw new NfeInvalidaException("CST de PIS/COFINS {$cst} não suportado.");
    }

    /**
     * Campos do grupo IBSCBS do item a partir do objeto devolvido pela calculadora oficial (tribCalc.IBSCBS).
     *
     * @param array<string, mixed> $ibscbs
     * @return array<string, mixed>
     */
    public static function camposIbsCbs(array $ibscbs): array
    {
        $g = $ibscbs['gIBSCBS'] ?? [];
        $campos = [
            'CST'        => (string) ($ibscbs['CST'] ?? ''),
            'cClassTrib' => (string) ($ibscbs['cClassTrib'] ?? ''),
        ];
        if (!$g) {
            return $campos;
        }
        $campos += [
            'vBC'              => (float) ($g['vBC'] ?? 0),
            'gIBSUF_pIBSUF'    => (float) ($g['gIBSUF']['pIBSUF'] ?? 0),
            'gIBSUF_vIBSUF'    => (float) ($g['gIBSUF']['vIBSUF'] ?? 0),
            'gIBSMun_pIBSMun'  => (float) ($g['gIBSMun']['pIBSMun'] ?? 0),
            'gIBSMun_vIBSMun'  => (float) ($g['gIBSMun']['vIBSMun'] ?? 0),
            'vIBS'             => (float) ($g['vIBS'] ?? 0),
            'gCBS_pCBS'        => (float) ($g['gCBS']['pCBS'] ?? 0),
            'gCBS_vCBS'        => (float) ($g['gCBS']['vCBS'] ?? 0),
        ];
        foreach (['gIBSUF', 'gIBSMun', 'gCBS'] as $grupo) {
            if (isset($g[$grupo]['gRed'])) {
                $campos[$grupo . '_pRedAliq']  = (float) ($g[$grupo]['gRed']['pRedAliq'] ?? 0);
                $campos[$grupo . '_pAliqEfet'] = (float) ($g[$grupo]['gRed']['pAliqEfet'] ?? 0);
            }
        }
        return $campos;
    }
}
