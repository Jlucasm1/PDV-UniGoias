<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Fiscal\Nfe\Cofre;
use App\Services\Fiscal\Nfe\NfeInvalidaException;
use App\Services\Fiscal\Nfe\RegrasNfe as R;
use PHPUnit\Framework\TestCase;

class RegrasNfeTest extends TestCase
{
    public function testModeloPorDestinatario(): void
    {
        $this->assertSame(65, R::modelo(null));
        $this->assertSame(65, R::modelo((object) ['inscricao_estadual' => '']));
        $this->assertSame(55, R::modelo((object) ['inscricao_estadual' => '10.123.456-7']), 'produtor rural inscrito recebe NF-e');
        $this->assertSame(55, R::modelo(null, true));
    }

    public function testFormaDePagamento(): void
    {
        $this->assertSame('01', R::tPag('Dinheiro'));
        $this->assertSame('03', R::tPag('Cartão de Crédito'));
        $this->assertSame('04', R::tPag('Cartão de débito'));
        $this->assertSame('17', R::tPag('PIX'));
        $this->assertSame('15', R::tPag('Boleto'));
        $this->assertSame('05', R::tPag('Crediário (a prazo)', true));
        $this->assertSame('99', R::tPag('Vale'));
    }

    public function testGtinECfop(): void
    {
        $this->assertSame('7891000315507', R::gtin('7891000315507'));
        $this->assertSame('SEM GTIN', R::gtin('7891000315508'), 'dígito verificador inválido');
        $this->assertSame('SEM GTIN', R::gtin('123'));
        $this->assertSame('SEM GTIN', R::gtin(null));
        $this->assertSame('5102', R::cfop(null, false));
        $this->assertSame('6101', R::cfop('5101', true));
    }

    public function testIcmsTributadoComReducao(): void
    {
        $icms = R::icms(['cst_icms' => '20', 'aliquota_icms' => 17, 'reducao_bc_icms' => 41.18, 'cbenef' => 'GO000001', 'origem' => 0], R::CRT_NORMAL, 1000.0);
        $this->assertSame('ICMS', $icms['tipo']);
        $this->assertSame('20', $icms['campos']['CST']);
        $this->assertSame(41.18, $icms['campos']['pRedBC']);
        $this->assertEqualsWithDelta(588.20, $icms['vBC'], 0.001);
        $this->assertEqualsWithDelta(99.99, $icms['vICMS'], 0.001);
    }

    public function testCstQueExigeCbenef(): void
    {
        $this->expectException(NfeInvalidaException::class);
        R::icms(['cst_icms' => '40', 'nome' => 'Adubo', 'origem' => 0], R::CRT_NORMAL, 100.0);
    }

    public function testSimplesUsaCsosn(): void
    {
        $icms = R::icms(['cst_icms' => null, 'origem' => 0], R::CRT_SIMPLES, 100.0);
        $this->assertSame('ICMSSN', $icms['tipo']);
        $this->assertSame('102', $icms['campos']['CSOSN']);
    }

    public function testPisCofins(): void
    {
        $this->assertSame(['CST' => '06'], R::pisCofins('PIS', '06', R::CRT_NORMAL, 100.0, 1.65));
        $cofins = R::pisCofins('COFINS', null, R::CRT_NORMAL, 200.0, 7.6);
        $this->assertSame('01', $cofins['CST']);
        $this->assertSame(15.2, $cofins['vCOFINS']);
        $this->assertSame('49', R::pisCofins('PIS', null, R::CRT_SIMPLES, 100.0, 0)['CST']);
    }

    public function testCofreCifraEDecifra(): void
    {
        $_ENV['NFE_CHAVE_CRIPTO'] = 'chave-de-teste-com-32-caracteres!';
        $cifrado = Cofre::cifrar('segredo do CSC');
        $this->assertStringStartsWith('v1:', $cifrado);
        $this->assertStringNotContainsString('segredo', $cifrado);
        $this->assertNotSame($cifrado, Cofre::cifrar('segredo do CSC'), 'IV aleatório');
        $this->assertSame('segredo do CSC', Cofre::decifrar($cifrado));
        $this->assertNull(Cofre::decifrar(null));

        $_ENV['NFE_CHAVE_CRIPTO'] = 'outra-chave-diferente-1234567890';
        try {
            Cofre::decifrar($cifrado);
            $this->fail('chave trocada deveria impedir a leitura');
        } catch (\App\Services\Fiscal\ConfiguracaoFiscalException $e) {
            $this->assertStringContainsString('chave de criptografia mudou', $e->getMessage());
        } finally {
            unset($_ENV['NFE_CHAVE_CRIPTO']);
        }
    }
}
