<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Crediario\CrediarioCalculadora as C;
use PHPUnit\Framework\TestCase;

class CrediarioCalculadoraTest extends TestCase
{
    private function titulo(array $dados): array
    {
        return array_merge([
            'id' => 1, 'valor' => 100.0, 'valor_pago_principal' => 0, 'vencimento' => '2026-01-10',
            'juros_calculado_ate' => null, 'multa_cobrada' => 0, 'encargos_pendentes' => 0,
        ], $dados);
    }

    public function testParcelasIguaisComCentavosNaPrimeira(): void
    {
        $p = C::gerarParcelas(100.0, 3, '2026-02-10', 30);

        $this->assertSame([33.34, 33.33, 33.33], array_column($p, 'valor'));
        $this->assertSame(['2026-02-10', '2026-03-12', '2026-04-11'], array_column($p, 'vencimento'));
        $this->assertSame(10000, array_sum(array_map(fn($x) => C::centavos($x['valor']), $p)));
    }

    public function testParcelaUnicaParaSafra(): void
    {
        $p = C::gerarParcelas(18750.55, 1, '2027-03-15', 30);
        $this->assertCount(1, $p);
        $this->assertSame(18750.55, $p[0]['valor']);
        $this->assertSame('2027-03-15', $p[0]['vencimento']);
    }

    public function testParcelasInvalidas(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        C::gerarParcelas(100, 0, '2026-02-10', 30);
    }

    public function testSemEncargosAntesDoVencimento(): void
    {
        $e = C::encargos($this->titulo([]), '2026-01-10', 2, 1);
        $this->assertSame(0, $e['dias_atraso']);
        $this->assertSame(0.0, $e['multa'] + $e['juros']);
        $this->assertSame(100.0, $e['total']);
    }

    public function testMultaEJurosProRataDia(): void
    {
        // 30 dias de atraso sobre R$ 100: multa 2% = 2,00; juros 1% a.m. = 1,00
        $e = C::encargos($this->titulo([]), '2026-02-09', 2, 1);
        $this->assertSame(30, $e['dias_atraso']);
        $this->assertSame(2.0, $e['multa']);
        $this->assertSame(1.0, $e['juros']);
        $this->assertSame(103.0, $e['total']);
    }

    public function testMultaNaoECobradaDuasVezesEJurosContamDoUltimoPagamento(): void
    {
        $e = C::encargos($this->titulo([
            'valor_pago_principal' => 50, 'multa_cobrada' => 1, 'juros_calculado_ate' => '2026-02-09',
        ]), '2026-02-24', 2, 1);

        $this->assertSame(0.0, $e['multa']);
        $this->assertSame(0.25, $e['juros']); // 50 * 1% / 30 * 15 dias
        $this->assertSame(50.25, $e['total']);
    }

    public function testEncargosPendentesEntramNoTotal(): void
    {
        $e = C::encargos($this->titulo(['multa_cobrada' => 1, 'juros_calculado_ate' => '2026-02-09', 'encargos_pendentes' => 1.5]), '2026-02-09', 2, 1);
        $this->assertSame(1.5, $e['pendente']);
        $this->assertSame(101.5, $e['total']);
    }

    public function testPagamentoQuitaMaisAntigaPrimeiroEEncargosAntesDoPrincipal(): void
    {
        $titulos = [
            $this->titulo(['id' => 2, 'vencimento' => '2026-03-10']),
            $this->titulo(['id' => 1, 'vencimento' => '2026-01-10']),
        ];

        $r = C::alocarPagamento($titulos, 110.0, '2026-02-09', 2, 1);

        $this->assertNull($r['erro']);
        $this->assertSame(203.0, $r['total_devido']);
        [$a, $b] = $r['alocacoes'];
        $this->assertSame(1, $a['id']);
        $this->assertSame([2.0, 1.0, 100.0, true], [$a['multa'], $a['juros'], $a['principal'], $a['quita']]);
        $this->assertSame(0.0, $a['encargos_pendentes']);
        $this->assertSame(2, $b['id']);
        $this->assertSame(7.0, $b['principal']);
        $this->assertFalse($b['quita']);
    }

    public function testPagamentoParcialDeEncargosFicaPendenteSemCobrarDeNovo(): void
    {
        // Devido no dia: multa 2,00 + juros 1,00. Paga só 2,50 -> fica 0,50 de encargos pendentes.
        $r = C::alocarPagamento([$this->titulo([])], 2.5, '2026-02-09', 2, 1);
        $a = $r['alocacoes'][0];
        $this->assertSame(2.0, $a['multa']);
        $this->assertSame(0.5, $a['juros']);
        $this->assertSame(0.0, $a['principal']);
        $this->assertTrue($a['multa_cobrada']);
        $this->assertSame(0.5, $a['encargos_pendentes']);

        // No mesmo dia, o título atualizado deve 100,50: nada é cobrado duas vezes.
        $depois = C::encargos($this->titulo([
            'multa_cobrada' => 1, 'juros_calculado_ate' => '2026-02-09', 'encargos_pendentes' => 0.5,
        ]), '2026-02-09', 2, 1);
        $this->assertSame(100.5, $depois['total']);
    }

    public function testPagamentoMaiorQueODevidoERecusado(): void
    {
        $r = C::alocarPagamento([$this->titulo([])], 150.0, '2026-01-05', 2, 1);
        $this->assertSame([], $r['alocacoes']);
        $this->assertStringContainsString('maior que o total devido', $r['erro']);
    }
}
