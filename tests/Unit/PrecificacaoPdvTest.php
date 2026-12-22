<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Pdv\PrecificacaoPdv;
use PHPUnit\Framework\TestCase;

class PrecificacaoPdvTest extends TestCase
{
    private function racao(): object
    {
        // Ração 40kg: varejo 150,00 / atacado 138,00 a partir de 10 sacos / mínimo 130,00
        return (object) ['preco' => 150.00, 'preco_atacado' => 138.00, 'qtd_minima_atacado' => 10, 'preco_minimo' => 130.00];
    }

    public function testParseQuantidadeAceitaVirgulaEPonto(): void
    {
        $this->assertSame(2.5, PrecificacaoPdv::parseQuantidade('2,5'));
        $this->assertSame(2.5, PrecificacaoPdv::parseQuantidade('2.5'));
        $this->assertSame(1250.75, PrecificacaoPdv::parseQuantidade('1.250,75'));
        $this->assertSame(0.125, PrecificacaoPdv::parseQuantidade('0,125'));
        $this->assertSame(3.0, PrecificacaoPdv::parseQuantidade(3));
        $this->assertSame(1.235, PrecificacaoPdv::parseQuantidade('1,2349'));
        $this->assertNull(PrecificacaoPdv::parseQuantidade('0'));
        $this->assertNull(PrecificacaoPdv::parseQuantidade('-1'));
        $this->assertNull(PrecificacaoPdv::parseQuantidade('abc'));
        $this->assertNull(PrecificacaoPdv::parseQuantidade(''));
    }

    public function testQuantidadeFracionadaSoParaProdutoFracionado(): void
    {
        $this->assertNull(PrecificacaoPdv::validarQuantidade(2.5, true, 'KG'));
        $this->assertNull(PrecificacaoPdv::validarQuantidade(3.0, false, 'SC'));
        $this->assertStringContainsString('inteira', (string) PrecificacaoPdv::validarQuantidade(2.5, false, 'SC'));
        $this->assertNotNull(PrecificacaoPdv::validarQuantidade(0.0, true, 'KG'));
    }

    public function testAtacadoAplicadoAPartirDaQuantidadeMinima(): void
    {
        $this->assertSame(['preco' => 150.0, 'tipo' => 'varejo'], PrecificacaoPdv::precoUnitario($this->racao(), 9));
        $this->assertSame(['preco' => 138.0, 'tipo' => 'atacado'], PrecificacaoPdv::precoUnitario($this->racao(), 10));
        $this->assertSame(['preco' => 138.0, 'tipo' => 'atacado'], PrecificacaoPdv::precoUnitario($this->racao(), 25));
    }

    public function testAtacadoIgnoradoQuandoMalConfigurado(): void
    {
        $semQtd   = (object) ['preco' => 10.0, 'preco_atacado' => 8.0, 'qtd_minima_atacado' => 0];
        $maisCaro = (object) ['preco' => 10.0, 'preco_atacado' => 12.0, 'qtd_minima_atacado' => 5];
        $semCampo = (object) ['preco' => 10.0];

        $this->assertSame('varejo', PrecificacaoPdv::precoUnitario($semQtd, 100)['tipo']);
        $this->assertSame('varejo', PrecificacaoPdv::precoUnitario($maisCaro, 100)['tipo']);
        $this->assertSame('varejo', PrecificacaoPdv::precoUnitario($semCampo, 100)['tipo']);
    }

    public function testTotalItemFracionadoArredondaCentavos(): void
    {
        // 2,345 kg x R$ 4,99 = 11,70155
        $this->assertSame(11.7, PrecificacaoPdv::totalItem(4.99, 2.345));
    }

    public function testUnidadeInvalidaViraUnidade(): void
    {
        $this->assertSame('KG', PrecificacaoPdv::unidadeValida('kg'));
        $this->assertSame('UN', PrecificacaoPdv::unidadeValida('XYZ'));
        $this->assertSame('UN', PrecificacaoPdv::unidadeValida(null));
    }

    public function testRateioDescontoProporcionalFechaNoCentavo(): void
    {
        $itens = [
            ['produto' => 'A', 'total' => 100.00, 'quantidade' => 1, 'preco_minimo' => 0],
            ['produto' => 'B', 'total' => 50.00, 'quantidade' => 1, 'preco_minimo' => 0],
            ['produto' => 'C', 'total' => 33.33, 'quantidade' => 1, 'preco_minimo' => 0],
        ];

        $rateio = PrecificacaoPdv::ratearDesconto($itens, 10.00);

        $this->assertNull($rateio['erro']);
        $this->assertSame(10.0, round(array_sum(array_column($rateio['itens'], 'desconto')), 2));
        $this->assertSame(5.45, $rateio['itens'][0]['desconto']);
        $this->assertSame(2.72, $rateio['itens'][1]['desconto']);
    }

    public function testDescontoNaoPodeFurarPrecoMinimo(): void
    {
        // 2 sacos a 150 = 300; mínimo 130 x 2 = 260 -> desconto máximo 40
        $itens = [['produto' => 'Ração', 'total' => 300.00, 'quantidade' => 2, 'preco_minimo' => 130.00]];

        $this->assertSame(40.0, PrecificacaoPdv::descontoMaximo($itens));
        $this->assertNull(PrecificacaoPdv::ratearDesconto($itens, 40.00)['erro']);

        $rateio = PrecificacaoPdv::ratearDesconto($itens, 40.01);
        $this->assertNotNull($rateio['erro']);
        $this->assertStringContainsString('R$ 40,00', $rateio['erro']);
    }

    public function testDescontoMaximoLimitadoPeloItemMaisApertado(): void
    {
        $itens = [
            ['produto' => 'Sem mínimo', 'total' => 100.00, 'quantidade' => 1, 'preco_minimo' => 0],
            ['produto' => 'Margem 10%', 'total' => 100.00, 'quantidade' => 1, 'preco_minimo' => 90.00],
        ];

        // Rateio proporcional: o item com 10% de folga limita o desconto a 10% da venda.
        $this->assertSame(20.0, PrecificacaoPdv::descontoMaximo($itens));
        $this->assertNull(PrecificacaoPdv::ratearDesconto($itens, 20.00)['erro']);
        $this->assertNotNull(PrecificacaoPdv::ratearDesconto($itens, 20.02)['erro']);
    }

    public function testDescontoIgualOuMaiorQueTotalRejeitado(): void
    {
        $itens = [['produto' => 'X', 'total' => 10.00, 'quantidade' => 1, 'preco_minimo' => 0]];

        $this->assertNotNull(PrecificacaoPdv::ratearDesconto($itens, 10.00)['erro']);
        $this->assertSame(9.99, PrecificacaoPdv::descontoMaximo($itens));
    }

    public function testSemDescontoZeraCampoDesconto(): void
    {
        $itens  = [['produto' => 'X', 'total' => 10.00, 'quantidade' => 1, 'preco_minimo' => 0]];
        $rateio = PrecificacaoPdv::ratearDesconto($itens, 0);

        $this->assertNull($rateio['erro']);
        $this->assertSame(0.0, $rateio['itens'][0]['desconto']);
    }
}
