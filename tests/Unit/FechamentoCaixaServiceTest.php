<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Caixa\FechamentoCaixaService;
use PHPUnit\Framework\TestCase;

class FechamentoCaixaServiceTest extends TestCase
{
    private const CREDIARIO = 6;

    private static function l(int $id, string $meio, float $total, int $qtd): object
    {
        return (object) ['id_meio' => $id, 'meio' => $meio, 'total' => $total, 'qtd' => $qtd];
    }

    public function testSomaRecebimentosDoCrediarioNasEntradasEDinheiroEsperado(): void
    {
        $vendas = [
            self::l(1, 'Dinheiro', 300.00, 3),
            self::l(3, 'Pix', 120.50, 1),
            self::l(self::CREDIARIO, 'Crediário (a prazo)', 900.00, 2),
        ];
        $receb = [
            self::l(1, 'Dinheiro', 155.30, 1),
            self::l(5, 'Cartão de débito', 200.00, 1),
        ];

        $r = FechamentoCaixaService::consolidar($vendas, $receb, self::CREDIARIO, 100.0);

        $this->assertSame(['total' => 900.0, 'qtd' => 2], $r['a_prazo']);
        $this->assertSame([1, 3, 5], array_column($r['linhas'], 'id_meio'), 'crediário não entra nas linhas da gaveta');
        $dinheiro = $r['linhas'][0];
        $this->assertSame(300.0, $dinheiro['vendas']);
        $this->assertSame(155.3, $dinheiro['recebimentos']);
        $this->assertSame(455.3, $dinheiro['total']);
        $this->assertSame(0.0, $r['linhas'][2]['vendas']);
        $this->assertSame(200.0, $r['linhas'][2]['recebimentos']);

        $this->assertSame(420.5, $r['totais']['vendas_a_vista']);
        $this->assertSame(355.3, $r['totais']['recebimentos_crediario']);
        $this->assertSame(775.8, $r['totais']['entradas']);
        $this->assertSame(1320.5, $r['totais']['faturamento'], 'faturamento = à vista + a prazo (recebimento não é venda nova)');
        $this->assertSame(555.3, $r['dinheiro_esperado'], 'abertura + dinheiro de vendas e recebimentos');
    }

    public function testSangriaESuprimentoAjustamODinheiroEsperado(): void
    {
        $vendas = [self::l(1, 'Dinheiro', 500.00, 4)];
        $movimentos = [
            (object) ['tipo' => 'suprimento', 'total' => 50.00, 'qtd' => 1],
            (object) ['tipo' => 'sangria', 'total' => 300.00, 'qtd' => 2],
        ];

        $r = FechamentoCaixaService::consolidar($vendas, [], self::CREDIARIO, 100.0, $movimentos);

        $this->assertSame(['suprimentos' => 50.0, 'qtd_suprimentos' => 1, 'sangrias' => 300.0, 'qtd_sangrias' => 2], $r['movimentos']);
        $this->assertSame(350.0, $r['dinheiro_esperado'], '100 + 500 + 50 - 300');
        $this->assertSame(500.0, $r['totais']['entradas'], 'sangria/suprimento não é venda nem recebimento');
    }

    public function testCaixaSemMovimento(): void
    {
        $r = FechamentoCaixaService::consolidar([], [], self::CREDIARIO, 50.0);
        $this->assertSame([], $r['linhas']);
        $this->assertSame(0.0, $r['totais']['entradas']);
        $this->assertSame(50.0, $r['dinheiro_esperado']);
    }
}
