<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Fiscal\ConfiguracaoFiscalException;
use App\Services\Fiscal\TributacaoRtcService as T;
use PHPUnit\Framework\TestCase;

/**
 * Formato da requisição/resposta da calculadora oficial (ReceitaFederal/calculadora-rtc-regime-regular).
 * A resposta de fixture foi obtida da própria calculadora (versão 1.7.3, base V0074).
 */
class TributacaoRtcServiceTest extends TestCase
{
    private function empresa(): object
    {
        return (object) ['uf' => 'go', 'codigo_municipio' => 5208707, 'regime_tributario' => 3];
    }

    private function itens(): array
    {
        return [
            (object) ['id' => 11, 'id_produto' => 1, 'produto_nome' => 'Ração', 'ncm' => '2309.90.10', 'cclasstrib' => '200038',
                'quantidade' => '2.000', 'unidade' => 'SC', 'valor' => '290.00', 'desconto' => '10.00', 'aliquota_icms' => '0'],
            (object) ['id' => 12, 'id_produto' => 2, 'produto_nome' => 'Arame', 'ncm' => '73130000', 'cclasstrib' => '000001',
                'quantidade' => '1.000', 'unidade' => 'RL', 'valor' => '420.00', 'desconto' => '0', 'aliquota_icms' => '12'],
        ];
    }

    public function testMontaOperacaoNoFormatoDaCalculadora(): void
    {
        $op = T::montarOperacao($this->empresa(), $this->itens(), new \DateTimeImmutable('2026-12-22 10:00:00-03:00'), '20261222100000ab-cd', null);

        $this->assertSame('20261222100000abcd', $op['id']);
        $this->assertSame('GO', $op['uf']);
        $this->assertSame(5208707, $op['municipio']);
        $this->assertSame(65, $op['tpDoc']);
        $this->assertSame('2026-12-22T10:00:00-03:00', $op['dhFatoGerador']);

        [$a, $b] = $op['itens'];
        $this->assertSame(['23099010', '200', '200038'], [$a['ncm'], $a['cst'], $a['cClassTrib']]);
        $this->assertSame(['vProd' => 300.0, 'vDesc' => 10.0, 'vICMS' => 0.0], $a['gComponentesBC']);
        $this->assertSame('000', $b['cst']);
        $this->assertSame(50.4, $b['gComponentesBC']['vICMS']);
        $this->assertArrayNotHasKey('aliquotasNominais', $a, 'antes de 2027 a calculadora recusa alíquotas nominais');
    }

    public function testA2027ExigeAliquotasNominais(): void
    {
        $this->expectException(ConfiguracaoFiscalException::class);
        $this->expectExceptionMessage('2027');
        T::montarOperacao($this->empresa(), $this->itens(), new \DateTimeImmutable('2027-01-02'), 'x', null);
    }

    public function testA2027EnviaAliquotasPorItem(): void
    {
        $aliq = ['cbs' => 8.8, 'ibsEstadual' => 0.1, 'ibsMunicipal' => 0.0];
        $op = T::montarOperacao($this->empresa(), $this->itens(), new \DateTimeImmutable('2027-01-02'), 'x', $aliq);
        $this->assertSame($aliq, $op['itens'][0]['aliquotasNominais']);
    }

    public function testEmpresaSemMunicipioFicaPendenteDeConfiguracao(): void
    {
        $this->expectException(ConfiguracaoFiscalException::class);
        T::montarOperacao((object) ['uf' => 'GO'], $this->itens(), new \DateTimeImmutable('2026-12-22'), 'x', null);
    }

    public function testProdutoSemClassificacaoEApontado(): void
    {
        $itens = $this->itens();
        $itens[1]->cclasstrib = null;
        $this->expectException(ConfiguracaoFiscalException::class);
        $this->expectExceptionMessage('Arame');
        T::montarOperacao($this->empresa(), $itens, new \DateTimeImmutable('2026-12-22'), 'x', null);
    }

    public function testInterpretaRespostaRealDaCalculadora(): void
    {
        $corpo = json_decode((string) file_get_contents(__DIR__ . '/../fixtures/rtc_resposta_2026.json'), true);
        $r = T::interpretarResposta($corpo, $this->itens());

        $this->assertSame(T::CALCULADO, $r['status']);
        $this->assertCount(2, $r['itens']);
        $this->assertSame(11, $r['itens'][0]['id_venda']);
        $this->assertSame(290.0, $r['itens'][0]['v_bc']);
        $this->assertSame(1.04, $r['itens'][0]['v_cbs']);
        $this->assertSame(0.12, $r['itens'][0]['v_ibs']);
        $this->assertSame(60.0, $r['itens'][0]['reducao']);
        $this->assertSame(369.6, $r['itens'][1]['v_bc'], 'ICMS sai da base do IBS/CBS');
        $this->assertSame(['v_bc' => 659.6, 'v_cbs' => 4.37, 'v_ibs_uf' => 0.49, 'v_ibs_mun' => 0.0, 'v_ibs' => 0.49], $r['totais']);
    }

    public function testEmpresaDoSimplesNaoChamaCalculadora(): void
    {
        $r = (new T())->calcular((object) ['regime_tributario' => 1], $this->itens(), new \DateTimeImmutable(), 'x');
        $this->assertSame(T::NAO_APLICAVEL, $r['status']);
    }
}
