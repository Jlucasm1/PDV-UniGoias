<?php

namespace App\Services\Fiscal;

use App\Models\Empresa;

/**
 * Comprovante de venda exibido/impresso no caixa.
 *
 * Substitui a antiga "nota fiscal mock": não gera número nem chave de acesso,
 * porque esses dados só existem após autorização da SEFAZ. Traz os valores
 * reais de CBS/IBS calculados pela Calculadora RTC da Receita.
 */
class ComprovanteVenda
{
    private const DESCRICAO_STATUS = [
        TributacaoRtcService::CALCULADO        => 'CBS/IBS calculados pela Calculadora RTC da Receita Federal.',
        TributacaoRtcService::CALCULO_SIMULADO => 'CBS/IBS calculados com alíquotas nominais informadas (marcado como simulado pela Receita).',
        TributacaoRtcService::NAO_APLICAVEL    => 'CBS/IBS do regime regular não se aplica.',
        TributacaoRtcService::PENDENTE         => 'Tributação CBS/IBS pendente: será recalculada automaticamente.',
        TributacaoRtcService::ERRO             => 'Tributação CBS/IBS com erro: revise o cadastro fiscal do produto.',
    ];

    /**
     * @param array<string, mixed> $venda resultado de FinalizarVendaService::finalizar
     * @param array<string, mixed> $tributacao resultado de TributacaoRtcService
     */
    public static function montar(int $idEmpresa, array $venda, array $tributacao, ?string $meioPagamento, ?array $emissao = null): array
    {
        $empresa = (new Empresa())->find($idEmpresa);

        $porProduto = [];
        foreach ($tributacao['itens'] ?? [] as $t) {
            $porProduto[$t['id_produto']] = $t;
        }

        $itens = array_map(function ($item) use ($porProduto) {
            $t = $porProduto[$item['id']] ?? null;
            return [
                'produto'    => $item['produto'],
                'quantidade' => $item['quantidade'],
                'unidade'    => $item['unidade'],
                'preco'      => $item['preco'],
                'tipo_preco' => $item['tipo_preco'],
                'total'      => $item['total'],
                'cclasstrib' => $t['cclasstrib'] ?? null,
                'v_cbs'      => $t['v_cbs'] ?? null,
                'v_ibs'      => $t['v_ibs'] ?? null,
                'reducao'    => $t['reducao'] ?? null,
            ];
        }, $venda['itens']);

        $cliente = $venda['cliente'] ?? null;
        $documento = $cliente ? preg_replace('/\D/', '', (string) (($cliente->cnpj ?? '') ?: ($cliente->cpf ?? ''))) : '';

        $comNota = $emissao && in_array($emissao['status'] ?? null, ['autorizada', 'contingencia'], true);

        return [
            'tipo'          => $comNota ? 'documento_fiscal' : 'comprovante_venda',
            'documento_fiscal' => $comNota,
            'nota'          => $emissao ? self::dadosDaNota($emissao, (string) $venda['codigo_venda']) : null,
            'codigo_venda'  => $venda['codigo_venda'],
            'emitida_em'    => date('Y-m-d H:i:s'),
            'emitente'      => [
                'nome'     => normalizaTexto((string) ($empresa->nome ?? '')),
                'cnpj'     => (string) ($empresa->cnpj ?? ''),
                'telefone' => normalizaTexto((string) (($empresa->telefone ?? '') ?: ($empresa->celular ?? ''))),
                'uf'       => (string) ($empresa->uf ?? ''),
            ],
            'consumidor'    => $cliente
                ? ['nome' => normalizaTexto((string) $cliente->nome), 'documento' => $documento]
                : ['nome' => 'Consumidor não identificado', 'documento' => ''],
            'meio_pagamento' => $meioPagamento,
            'itens'         => $itens,
            'totais'        => [
                'subtotal' => $venda['subtotal'],
                'desconto' => $venda['desconto'],
                'total'    => $venda['total'],
            ],
            'troco'         => $venda['troco'] ?? null,
            'parcelas'      => $venda['parcelas'] ?? [],
            'tributacao'    => [
                'status'    => $tributacao['status'],
                'descricao' => self::DESCRICAO_STATUS[$tributacao['status']] ?? '',
                'mensagem'  => $tributacao['mensagem'] ?? null,
                'totais'    => $tributacao['totais'] ?? null,
            ],
        ];
    }

    /** Resumo da NF-e/NFC-e para o comprovante e link do DANFE. */
    private static function dadosDaNota(array $emissao, string $codigoVenda): array
    {
        $status = (string) ($emissao['status'] ?? '');
        $modelo = (int) ($emissao['modelo'] ?? 0);
        $temDanfe = in_array($status, ['autorizada', 'contingencia'], true);
        return [
            'status'       => $status,
            'mensagem'     => $emissao['mensagem'] ?? null,
            'modelo'       => $modelo ?: null,
            'descricao'    => $modelo === 55 ? 'NF-e' : ($modelo === 65 ? 'NFC-e' : null),
            'serie'        => $emissao['serie'] ?? null,
            'numero'       => $emissao['numero'] ?? null,
            'chave'        => $emissao['chave'] ?? null,
            'protocolo'    => $emissao['protocolo'] ?? null,
            'homologacao'  => (int) ($emissao['ambiente'] ?? 1) === 2,
            'contingencia' => !empty($emissao['contingencia']),
            'qrcode'       => $emissao['qrcode'] ?? null,
            'danfe_url'    => $temDanfe ? 'fiscal/danfe/' . rawurlencode($codigoVenda) : null,
        ];
    }
}
