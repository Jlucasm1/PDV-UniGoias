<?php

namespace App\Services\Fiscal\Nfe;

use NFePHP\NFe\Make;

/**
 * Monta o XML (não assinado) da NF-e/NFC-e de venda de mercadoria no leiaute 4.00 / PL_010
 * (com o grupo IBSCBS da Reforma Tributária). Não acessa banco nem SEFAZ.
 *
 * Estrutura de $d:
 *  modelo, serie, numero, cNF?, dhEmi (DateTimeImmutable), tpAmb, tpEmis (1|9), dhCont?, xJust?,
 *  emitente{cnpj, xNome, xFant?, ie, crt, uf, cMun, xMun, xLgr, nro, xCpl?, xBairro, cep, fone?},
 *  destinatario?{documento, nome, ie?, email?, endereco?{xLgr, nro, xCpl?, xBairro, cMun, xMun, uf, cep}},
 *  itens[{codigo, gtin?, nome, ncm, cfop, unidade, quantidade, preco, valor_bruto, desconto,
 *         origem, cst_icms, aliquota_icms, reducao_bc_icms, cbenef?, cst_pis_cofins?, ibscbs?(array)}],
 *  pagamentos[{tPag, valor, a_prazo(bool), xPag?}], troco, parcelas[{numero, vencimento, valor}],
 *  aliquota_pis, aliquota_cofins, infCpl?, respTec?{cnpj, contato, email, fone}
 */
final class MontadorNfe
{
    public const VERSAO_PROCESSO = 'PDV Master 2.0';

    /** @return array{xml: string, chave: string, totais: array<string, float>} */
    public static function montar(array $d, string $schema = 'PL_010i'): array
    {
        $modelo = (int) $d['modelo'];
        $nfce = $modelo === RegrasNfe::MODELO_NFCE;
        $homologacao = (int) $d['tpAmb'] === 2;
        $emit = $d['emitente'];
        $crt = (int) $emit['crt'];
        $uf = strtoupper($emit['uf']);
        if (!isset(RegrasNfe::UF_CODIGO[$uf])) {
            throw new NfeInvalidaException('UF do emitente inválida.');
        }
        $dest = $d['destinatario'] ?? null;
        $destUf = strtoupper($dest['endereco']['uf'] ?? $uf);
        $interestadual = !$nfce && $destUf !== $uf;
        $destIe = RegrasNfe::somenteDigitos($dest['ie'] ?? '');

        if (!$nfce && !$dest) {
            throw new NfeInvalidaException('NF-e exige destinatário identificado.');
        }
        if (!$nfce && empty($dest['endereco'])) {
            throw new NfeInvalidaException('NF-e exige o endereço do destinatário: cadastre o endereço do cliente (com código IBGE).');
        }
        if (empty($d['itens'])) {
            throw new NfeInvalidaException('Venda sem itens.');
        }

        $make = new Make($schema);
        $make->setOnlyAscii(false);
        $make->setCheckGtin(false); // GTIN já validado em RegrasNfe::gtin

        $make->taginfNFe((object) ['versao' => '4.00', 'Id' => null, 'pk_nItem' => null]);

        $cNF = $d['cNF'] ?? str_pad((string) random_int(1, 99999998), 8, '0', STR_PAD_LEFT);
        if ($cNF === str_pad((string) $d['numero'], 8, '0', STR_PAD_LEFT)) {
            $cNF = str_pad((string) (((int) $cNF + 1) % 99999999), 8, '0', STR_PAD_LEFT);
        }
        $consumidorFinal = $nfce || $destIe === '';
        $ide = [
            'cUF'      => RegrasNfe::UF_CODIGO[$uf],
            'cNF'      => $cNF,
            'natOp'    => 'VENDA DE MERCADORIA',
            'mod'      => $modelo,
            'serie'    => (int) $d['serie'],
            'nNF'      => (int) $d['numero'],
            'dhEmi'    => $d['dhEmi']->format('Y-m-d\TH:i:sP'),
            'dhSaiEnt' => $nfce ? null : $d['dhEmi']->format('Y-m-d\TH:i:sP'),
            'tpNF'     => 1,
            'idDest'   => $interestadual ? 2 : 1,
            'cMunFG'   => (int) $emit['cMun'],
            'tpImp'    => $nfce ? 4 : 1,
            'tpEmis'   => (int) ($d['tpEmis'] ?? 1),
            'cDV'      => 0,
            'tpAmb'    => (int) $d['tpAmb'],
            'finNFe'   => 1,
            'indFinal' => $consumidorFinal ? 1 : 0,
            'indPres'  => 1,
            'indIntermed' => 0,
            'procEmi'  => 0,
            'verProc'  => self::VERSAO_PROCESSO,
        ];
        if ((int) $ide['tpEmis'] !== 1) {
            $ide['dhCont'] = ($d['dhCont'] ?? $d['dhEmi'])->format('Y-m-d\TH:i:sP');
            $ide['xJust']  = $d['xJust'] ?? 'Falha de comunicacao com a SEFAZ';
        }
        $make->tagide((object) $ide);

        $make->tagEmit((object) [
            'xNome' => $emit['xNome'],
            'xFant' => $emit['xFant'] ?? null,
            'IE'    => RegrasNfe::somenteDigitos($emit['ie']),
            'CRT'   => $crt,
            'CNPJ'  => RegrasNfe::somenteDigitos($emit['cnpj']),
        ]);
        $make->tagenderEmit((object) [
            'xLgr' => $emit['xLgr'], 'nro' => $emit['nro'], 'xCpl' => $emit['xCpl'] ?? null,
            'xBairro' => $emit['xBairro'], 'cMun' => (int) $emit['cMun'], 'xMun' => $emit['xMun'],
            'UF' => $uf, 'CEP' => RegrasNfe::somenteDigitos($emit['cep']), 'cPais' => 1058, 'xPais' => 'BRASIL',
            'fone' => RegrasNfe::somenteDigitos($emit['fone'] ?? '') ?: null,
        ]);

        if ($dest) {
            $doc = RegrasNfe::somenteDigitos($dest['documento'] ?? '');
            $std = [
                'xNome'     => $homologacao ? RegrasNfe::TEXTO_HOMOLOGACAO_DEST : mb_substr($dest['nome'], 0, 60),
                'indIEDest' => $destIe !== '' && !$nfce ? 1 : 9,
                'IE'        => $destIe !== '' && !$nfce ? $destIe : null,
                'email'     => !empty($dest['email']) && filter_var($dest['email'], FILTER_VALIDATE_EMAIL) ? $dest['email'] : null,
            ];
            if (strlen($doc) === 14) {
                $std['CNPJ'] = $doc;
            } elseif (strlen($doc) === 11) {
                $std['CPF'] = $doc;
            } elseif (!$nfce) {
                throw new NfeInvalidaException('Destinatário da NF-e sem CPF/CNPJ válido.');
            }
            if ($nfce && !isset($std['CPF']) && !isset($std['CNPJ'])) {
                $std = null; // NFC-e sem documento do consumidor: sem grupo dest
            }
            if ($std) {
                $make->tagdest((object) $std);
                if (!empty($dest['endereco'])) {
                    $e = $dest['endereco'];
                    $make->tagenderDest((object) [
                        'xLgr' => $e['xLgr'], 'nro' => (string) ($e['nro'] ?: 'SN'), 'xCpl' => $e['xCpl'] ?? null,
                        'xBairro' => $e['xBairro'], 'cMun' => (int) $e['cMun'], 'xMun' => $e['xMun'], 'UF' => $destUf,
                        'CEP' => RegrasNfe::somenteDigitos($e['cep'] ?? '') ?: null, 'cPais' => 1058, 'xPais' => 'BRASIL',
                    ]);
                }
            }
        }

        $totais = ['vProd' => 0.0, 'vDesc' => 0.0, 'vICMS' => 0.0, 'vCBS' => 0.0, 'vIBS' => 0.0];
        foreach (array_values($d['itens']) as $i => $it) {
            $n = $i + 1;
            $ncm = RegrasNfe::somenteDigitos($it['ncm'] ?? '');
            if (strlen($ncm) !== 8) {
                throw new NfeInvalidaException("Produto \"{$it['nome']}\" sem NCM válido (8 dígitos).");
            }
            $qtd = round((float) $it['quantidade'], 4);
            $bruto = round((float) $it['valor_bruto'], 2);
            $desc = round((float) $it['desconto'], 2);
            $liquido = round($bruto - $desc, 2);
            $gtin = $it['gtin'] ?? 'SEM GTIN';
            $xProd = ($homologacao && $nfce && $n === 1) ? RegrasNfe::TEXTO_HOMOLOGACAO_NFCE : mb_substr($it['nome'], 0, 120);

            $make->tagprod((object) [
                'item' => $n, 'cProd' => (string) $it['codigo'], 'cEAN' => $gtin, 'cEANTrib' => $gtin,
                'xProd' => $xProd, 'NCM' => $ncm, 'cBenef' => trim((string) ($it['cbenef'] ?? '')) ?: null, 'CFOP' => RegrasNfe::cfop($it['cfop'] ?? null, $interestadual),
                'uCom' => mb_substr((string) $it['unidade'], 0, 6), 'qCom' => $qtd, 'vUnCom' => round((float) $it['preco'], 10),
                'vProd' => $bruto, 'uTrib' => mb_substr((string) $it['unidade'], 0, 6), 'qTrib' => $qtd,
                'vUnTrib' => round((float) $it['preco'], 10), 'vDesc' => $desc > 0 ? $desc : null, 'indTot' => 1,
            ]);

            $icms = RegrasNfe::icms($it, $crt, $liquido);
            $tributos = (float) ($it['ibscbs']['gIBSCBS']['gCBS']['vCBS'] ?? 0) + (float) ($it['ibscbs']['gIBSCBS']['vIBS'] ?? 0);
            $make->tagimposto((object) ['item' => $n, 'vTotTrib' => round($icms['vICMS'] + $tributos, 2)]);
            if ($icms['tipo'] === 'ICMSSN') {
                $make->tagICMSSN((object) (['item' => $n] + $icms['campos']));
            } else {
                $make->tagICMS((object) (['item' => $n] + $icms['campos']));
            }

            $pis = RegrasNfe::pisCofins('PIS', $it['cst_pis_cofins'] ?? null, $crt, $liquido, (float) ($d['aliquota_pis'] ?? 0));
            $cofins = RegrasNfe::pisCofins('COFINS', $it['cst_pis_cofins'] ?? null, $crt, $liquido, (float) ($d['aliquota_cofins'] ?? 0));
            $make->tagPIS((object) (['item' => $n] + $pis));
            $make->tagCOFINS((object) (['item' => $n] + $cofins));

            if (!empty($it['ibscbs'])) {
                $make->tagIBSCBS((object) (['item' => $n] + RegrasNfe::camposIbsCbs($it['ibscbs'])));
                $totais['vCBS'] += (float) ($it['ibscbs']['gIBSCBS']['gCBS']['vCBS'] ?? 0);
                $totais['vIBS'] += (float) ($it['ibscbs']['gIBSCBS']['vIBS'] ?? 0);
            }

            $totais['vProd'] += $bruto;
            $totais['vDesc'] += $desc;
            $totais['vICMS'] += $icms['vICMS'];
        }
        $totais = array_map(fn($v) => round($v, 2), $totais);
        $vNF = round($totais['vProd'] - $totais['vDesc'], 2);
        $totais['vNF'] = $vNF;

        $make->tagICMSTot((object) []);
        $make->tagtransp((object) ['modFrete' => 9]);

        $parcelas = $d['parcelas'] ?? [];
        if (!$nfce && $parcelas) {
            $nFat = str_pad((string) $d['numero'], 6, '0', STR_PAD_LEFT);
            $make->tagfat((object) ['nFat' => $nFat, 'vOrig' => $vNF, 'vDesc' => 0, 'vLiq' => $vNF]);
            foreach ($parcelas as $p) {
                $make->tagdup((object) [
                    'nDup' => str_pad((string) $p['numero'], 3, '0', STR_PAD_LEFT),
                    'dVenc' => $p['vencimento'], 'vDup' => round((float) $p['valor'], 2),
                ]);
            }
        }

        $troco = round((float) ($d['troco'] ?? 0), 2);
        $make->tagpag((object) ['vTroco' => $troco > 0 ? $troco : null]);
        $somaPag = 0.0;
        foreach ($d['pagamentos'] as $pg) {
            $valor = round((float) $pg['valor'], 2);
            $somaPag += $valor;
            $make->tagdetPag((object) [
                'indPag' => !empty($pg['a_prazo']) ? 1 : 0,
                'tPag'   => $pg['tPag'],
                'xPag'   => $pg['tPag'] === '99' ? mb_substr($pg['xPag'] ?? 'Outros', 0, 60) : null,
                'vPag'   => $valor,
                // Cartão/PIX recebidos em maquininha não integrada ao PDV: grupo card com tpIntegra 2 (exigido pela SEFAZ).
                'tpIntegra' => in_array($pg['tPag'], ['03', '04', '17'], true) ? 2 : null,
            ]);
        }
        if (abs(round($somaPag - $troco, 2) - $vNF) > 0.001) {
            throw new NfeInvalidaException(sprintf('Pagamentos (R$ %.2f) não conferem com o total da nota (R$ %.2f).', $somaPag - $troco, $vNF));
        }

        if (!empty($d['infCpl'])) {
            $make->taginfAdic((object) ['infCpl' => mb_substr($d['infCpl'], 0, 5000)]);
        }
        if (!empty($d['respTec']['cnpj'])) {
            $make->taginfRespTec((object) [
                'CNPJ' => RegrasNfe::somenteDigitos($d['respTec']['cnpj']),
                'xContato' => $d['respTec']['contato'] ?? 'Suporte',
                'email' => $d['respTec']['email'] ?? null,
                'fone' => RegrasNfe::somenteDigitos($d['respTec']['fone'] ?? '') ?: null,
            ]);
        }

        $xml = $make->render();
        $erros = $make->getErrors();
        if ($erros || $xml === '') {
            throw new NfeInvalidaException('XML inválido: ' . implode(' | ', $erros));
        }

        return ['xml' => $xml, 'chave' => $make->getChave(), 'totais' => $totais];
    }
}
