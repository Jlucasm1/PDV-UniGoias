<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\CaixaMovimento;
use App\Models\CaixaSessao;
use App\Models\Produto;
use App\Models\Schema\FrenteCaixaSchema;
use App\Repositories\VendasEmSessaoRepository;
use App\Services\Caixa\MovimentoCaixaService;
use App\Services\Pdv\FinalizarVendaService;
use PDO;
use PHPUnit\Framework\TestCase;
use System\Database\Native;

/**
 * Sangria e suprimento com MySQL real (empresa 9701, removida ao final).
 */
class CaixaMovimentoFeatureTest extends TestCase
{
    private const EMP = 9701;
    private const USU = 9711;
    private const GER = 9712;
    private const CX  = 9731;

    private static PDO $pdo;

    public static function setUpBeforeClass(): void
    {
        require_once __DIR__ . '/../../vendor/autoload.php';
        self::$pdo = Native::connect();
        FrenteCaixaSchema::reiniciar();
        new Produto();
        new CaixaMovimento();
        self::limpar();
        self::$pdo->exec("INSERT INTO empresas (id, nome, email, id_segmento) VALUES (" . self::EMP . ", 'Agro Caixa', 'cx97@teste.local', 8)");
        self::$pdo->exec("INSERT INTO usuarios (id, id_empresa, nome, email, password, id_perfil, status) VALUES
            (" . self::USU . ", " . self::EMP . ", 'Operador', 'op9711@teste.local', 'x', 4, 1),
            (" . self::GER . ", " . self::EMP . ", 'Gerente', 'ger9712@teste.local', 'x', 5, 1)");
        self::$pdo->exec("INSERT INTO caixas (id, id_empresa, nome, status) VALUES (" . self::CX . ", " . self::EMP . ", 'Caixa 1', 1)");
    }

    public static function tearDownAfterClass(): void
    {
        self::limpar();
    }

    protected function setUp(): void
    {
        $_SESSION = [];
        \System\Session\Session::set('idEmpresa', self::EMP);
        foreach (['caixa_movimentos', 'documentos_fiscais', 'vendas', 'caixa_sessoes', 'produtos'] as $t) {
            self::$pdo->exec("DELETE FROM {$t} WHERE id_empresa = " . self::EMP);
        }
    }

    private static function limpar(): void
    {
        foreach (['caixa_movimentos', 'documentos_fiscais', 'separacoes', 'vendas', 'caixa_sessoes', 'caixas', 'produtos', 'usuarios'] as $t) {
            self::$pdo->exec("DELETE FROM {$t} WHERE id_empresa = " . self::EMP);
        }
        self::$pdo->exec("DELETE FROM empresas WHERE id = " . self::EMP);
    }

    private function abrirComVenda(float $abertura, float $vendaDinheiro): int
    {
        $sessao = (new CaixaSessao())->abrir(self::EMP, self::USU, self::CX, $abertura);
        $this->assertTrue($sessao->status);
        $idProduto = (int) (new Produto())->save([
            'id_empresa' => self::EMP, 'nome' => 'Sal mineral', 'preco' => $vendaDinheiro, 'preco_minimo' => 0,
            'ativar_quantidade' => 0, 'quantidade' => 0, 'mostrar_em_vendas' => 1, 'unidade' => 'SC', 'permite_fracionado' => 0,
        ]);
        $carrinho = new VendasEmSessaoRepository();
        $carrinho->colocarProdutosNaMesa($idProduto, '1');
        $r = (new FinalizarVendaService($carrinho))->finalizar([
            'id_empresa' => self::EMP, 'id_usuario' => self::USU, 'id_meio_pagamento' => 1,
            'id_caixa_sessao' => (int) $sessao->sessao->id, 'valor_recebido' => $vendaDinheiro,
        ]);
        $this->assertTrue($r['status'], $r['message'] ?? '');
        return (int) $sessao->sessao->id;
    }

    public function testSangriaESuprimentoEntramNoFechamento(): void
    {
        $sessao = $this->abrirComVenda(100.0, 400.0);
        $svc = new MovimentoCaixaService();

        $r = $svc->registrar(self::EMP, $sessao, self::USU, 'suprimento', 50.0, 'Troco vindo do cofre');
        $this->assertTrue($r['status'], $r['message']);
        $this->assertSame(550.0, $r['dinheiro_esperado']);

        $r = $svc->registrar(self::EMP, $sessao, self::GER, 'sangria', 500.0, 'Depósito no cofre');
        $this->assertTrue($r['status'], $r['message']);
        $this->assertSame(50.0, $r['dinheiro_esperado']);

        $comprovante = (new CaixaMovimento())->daEmpresa(self::EMP, $r['id']);
        $this->assertSame('Gerente', $comprovante->usuario_nome);
        $this->assertSame('Operador', $comprovante->operador_nome);

        $f = (new CaixaSessao())->fecharPorUsuario(self::EMP, self::USU, 50.0);
        $this->assertSame(50.0, $f->resumo['dinheiro_esperado']);
        $this->assertSame(0.0, $f->diferenca);
        $this->assertSame(500.0, $f->resumo['movimentos']['sangrias']);
        $this->assertSame(400.0, $f->resumo['totais']['entradas']);
    }

    public function testSangriaNaoPassaDoDinheiroDaGaveta(): void
    {
        $sessao = $this->abrirComVenda(100.0, 200.0);
        $r = (new MovimentoCaixaService())->registrar(self::EMP, $sessao, self::USU, 'sangria', 300.01, 'Depósito');
        $this->assertFalse($r['status']);
        $this->assertStringContainsString('300,00', $r['message']);
        $this->assertTrue((new MovimentoCaixaService())->registrar(self::EMP, $sessao, self::USU, 'sangria', 300.0, 'Depósito')['status']);
    }

    public function testValidacoesECaixaFechado(): void
    {
        $sessao = $this->abrirComVenda(0.0, 100.0);
        $svc = new MovimentoCaixaService();
        $this->assertFalse($svc->registrar(self::EMP, $sessao, self::USU, 'sangria', 0, 'Depósito')['status']);
        $this->assertFalse($svc->registrar(self::EMP, $sessao, self::USU, 'sangria', 10, '')['status']);
        $this->assertFalse($svc->registrar(self::EMP, $sessao, self::USU, 'saque', 10, 'Depósito')['status']);

        (new CaixaSessao())->fecharPorUsuario(self::EMP, self::USU, 100.0);
        $r = $svc->registrar(self::EMP, $sessao, self::USU, 'suprimento', 10, 'Troco');
        $this->assertFalse($r['status']);
        $this->assertStringContainsString('não está aberto', $r['message']);
        $this->assertSame(0, (int) self::$pdo->query("SELECT COUNT(*) FROM caixa_movimentos WHERE id_empresa = " . self::EMP)->fetchColumn());
    }
}
