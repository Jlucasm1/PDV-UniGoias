<?php

namespace App\Controllers;

use App\Config\ConfigPerfil;
use App\Models\Caixa;
use App\Models\CaixaMovimento;
use App\Models\CaixaSessao;
use App\Rules\Logged;
use App\Services\Caixa\FechamentoCaixaService;
use App\Services\Caixa\MovimentoCaixaService;
use System\Controller\Controller;
use System\Get\Get;
use System\Post\Post;
use System\Session\Session;
use System\Session\Token;

class CaixaController extends Controller
{
    protected string $layout = 'default';
    protected Post $post;
    protected Get $get;
    protected int $idEmpresa;
    protected int $idUsuario;

    public function __construct()
    {
        parent::__construct();
        $this->post = new Post();
        $this->get = new Get();
        $this->idEmpresa = (int) Session::get('idEmpresa');
        $this->idUsuario = (int) Session::get('idUsuario');

        (new Logged())->isValid();
    }

    public function save(): void
    {
        if ((int) Session::get('idPerfil') !== ConfigPerfil::superAdmin()) {
            Session::flash('error', 'Somente o SuperAdmin pode cadastrar caixas.');
            $this->get->redirectTo('home');
        }

        if (!$this->post->hasPost()) {
            $this->get->redirectTo('home');
        }

        $nome = trim($this->post->data()->nome ?? '');
        $descricao = trim($this->post->data()->descricao ?? '');

        if ($nome === '') {
            Session::flash('error', 'Informe o nome do caixa.');
            $this->get->redirectTo('home');
        }

        (new Caixa())->save([
            'id_empresa' => $this->idEmpresa,
            'nome' => $nome,
            'descricao' => $descricao ?: null,
            'status' => 1,
        ]);

        Session::flash('success', 'Caixa cadastrado com sucesso.');
        $this->get->redirectTo('home');
    }

    public function abrir(): void
    {
        if ((int) Session::get('idPerfil') !== ConfigPerfil::vendedor()) {
            Session::flash('error', 'A abertura de caixa está disponível apenas para vendedores.');
            $this->get->redirectTo('home');
        }

        $idCaixa = (int) ($this->post->data()->id_caixa ?? 0);
        $valorAbertura = formataValorMoedaParaGravacao($this->post->data()->valor_abertura ?? '0');
        $observacao = trim($this->post->data()->observacao_abertura ?? '');

        $resultado = (new CaixaSessao())->abrir(
            $this->idEmpresa,
            $this->idUsuario,
            $idCaixa,
            (float) $valorAbertura,
            $observacao ?: null
        );

        if (!$resultado->status) {
            Session::flash('error', $resultado->message);
            $this->get->redirectTo('home');
        }

        $caixa = (new Caixa())->find($idCaixa);
        Session::set('idCaixaSessao', $resultado->sessao->id);
        Session::set('idCaixaAtual', $idCaixa);
        Session::set('nomeCaixaAtual', $caixa->nome ?? null);

        Session::flash('success', 'Caixa aberto com sucesso.');
        $this->get->redirectTo('home');
    }

    public function fechar(): void
    {
        if ((int) Session::get('idPerfil') !== ConfigPerfil::vendedor()) {
            Session::flash('error', 'O fechamento de caixa está disponível apenas para vendedores.');
            $this->get->redirectTo('home');
        }

        $valorFechamento = formataValorMoedaParaGravacao($this->post->data()->valor_fechamento ?? '0');
        $observacao = trim($this->post->data()->observacao_fechamento ?? '');

        $resultado = (new CaixaSessao())->fecharPorUsuario(
            $this->idEmpresa,
            $this->idUsuario,
            (float) $valorFechamento,
            $observacao ?: null
        );

        if (!$resultado->status) {
            Session::flash('error', $resultado->message);
            $this->get->redirectTo('home');
        }

        Session::delete('idCaixaSessao');
        Session::delete('idCaixaAtual');
        Session::delete('nomeCaixaAtual');

        $dif = (float) $resultado->diferenca;
        if (abs($dif) < 0.005) {
            Session::flash('success', 'Caixa fechado. Dinheiro conferido sem diferença.');
        } else {
            Session::flash('info', 'Caixa fechado com ' . ($dif < 0 ? 'falta' : 'sobra') . ' de R$ ' . real(abs($dif)) . ' em dinheiro.');
        }
        $this->get->redirectTo('caixa/fechamento/' . $resultado->id_sessao);
    }

    /** Relatório (imprimível) de uma sessão de caixa: entradas por forma de pagamento e conferência. */
    public function fechamento($idSessao): void
    {
        $sessao = (new CaixaSessao())->daEmpresa($this->idEmpresa, (int) $idSessao);
        if (!$sessao || (!$this->gerencial() && (int) $sessao->id_usuario !== $this->idUsuario)) {
            Session::flash('error', 'Fechamento não encontrado.');
            $this->get->redirectTo('home');
        }

        // Sessão fechada: usa a fotografia gravada no fechamento; aberta: calcula agora.
        $resumo = !empty($sessao->resumo_fechamento)
            ? json_decode($sessao->resumo_fechamento, true)
            : (new FechamentoCaixaService())->resumo($this->idEmpresa, $sessao);

        $movimentos = (new CaixaMovimento())->daSessao($this->idEmpresa, (int) $sessao->id);
        $podeMovimentar = true; // dono da sessão ou gerencial (checado acima)
        $this->view('caixa/fechamento', $this->layout, compact('sessao', 'resumo', 'movimentos', 'podeMovimentar'));
    }

    /**
     * Sangria ou suprimento. O operador lança no próprio caixa aberto; gerente/administrador
     * pode lançar em qualquer caixa aberto da empresa (ex.: recolher dinheiro da gaveta).
     */
    public function movimento(): void
    {
        $voltar = (string) ($_POST['voltar'] ?? '') === 'fechamento' ? 'fechamento' : 'home';
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !Token::validate((string) ($_POST['_token'] ?? ''))) {
            Session::flash('error', 'Sessão expirada. Recarregue a página e tente de novo.');
            $this->get->redirectTo('home');
        }

        $idSessao = (int) ($_POST['id_sessao'] ?? 0);
        if ($idSessao <= 0) {
            $propria = (new CaixaSessao())->sessaoAbertaDoUsuario($this->idEmpresa, $this->idUsuario);
            $idSessao = $propria ? (int) $propria->id : 0;
        }
        $sessao = $idSessao > 0 ? (new CaixaSessao())->daEmpresa($this->idEmpresa, $idSessao) : null;
        if (!$sessao || (!$this->gerencial() && (int) $sessao->id_usuario !== $this->idUsuario)) {
            Session::flash('error', 'Abra o caixa antes de lançar sangria ou suprimento.');
            $this->get->redirectTo('home');
        }

        $resultado = (new MovimentoCaixaService())->registrar(
            $this->idEmpresa,
            (int) $sessao->id,
            $this->idUsuario,
            (string) ($_POST['tipo'] ?? ''),
            (float) formataValorMoedaParaGravacao((string) ($_POST['valor'] ?? '0')),
            (string) ($_POST['motivo'] ?? '')
        );

        Session::flash($resultado['status'] ? 'success' : 'error', $resultado['message']);
        if ($resultado['status'] && !empty($_POST['imprimir'])) {
            $this->get->redirectTo('caixa/comprovanteMovimento/' . $resultado['id']);
        }
        $this->get->redirectTo($voltar === 'fechamento' ? 'caixa/fechamento/' . (int) $sessao->id : 'home');
    }

    /** Comprovante de sangria/suprimento para assinar e guardar junto com o dinheiro. */
    public function comprovanteMovimento($id): void
    {
        $movimento = (new CaixaMovimento())->daEmpresa($this->idEmpresa, (int) $id);
        if (!$movimento || (!$this->gerencial() && (int) $movimento->id_operador !== $this->idUsuario)) {
            Session::flash('error', 'Movimento não encontrado.');
            $this->get->redirectTo('home');
        }
        $this->view('caixa/comprovanteMovimento', $this->layout, compact('movimento'));
    }

    public function fechamentos(): void
    {
        $gerencial = $this->gerencial();
        $fechamentos = (new CaixaSessao())->fechamentos($this->idEmpresa, $gerencial ? null : $this->idUsuario, 60);
        $this->view('caixa/fechamentos', $this->layout, compact('fechamentos', 'gerencial'));
    }

    private function gerencial(): bool
    {
        return in_array((int) Session::get('idPerfil'), [
            ConfigPerfil::superAdmin(), ConfigPerfil::adiministrador(), ConfigPerfil::gerente(),
        ], true);
    }

    public function ping(): void
    {
        (new CaixaSessao())->atualizarAtividade($this->idEmpresa, $this->idUsuario);
        echo json_encode(['status' => true]);
    }
}
