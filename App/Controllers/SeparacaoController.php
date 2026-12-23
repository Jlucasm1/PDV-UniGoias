<?php

namespace App\Controllers;

use App\Config\ConfigPerfil;
use App\Models\Separacao;
use App\Rules\Logged;
use App\Rules\PerfilAcessoRule;
use System\Controller\Controller;
use System\Get\Get;
use System\Post\Post;
use System\Session\Session;
use System\Session\Token;

/**
 * Separação de estoque: fila de tarefas que o estoque usa para separar e entregar os
 * itens de cada venda faturada. Cada venda vira uma separação (pendente -> concluído).
 */
class SeparacaoController extends Controller
{
    protected string $layout = 'default';
    protected int $idEmpresa;
    protected int $idUsuario;
    protected Post $post;
    protected Get $get;

    public function __construct()
    {
        parent::__construct();
        $this->post      = new Post();
        $this->get       = new Get();
        $this->idEmpresa = (int) Session::get('idEmpresa');
        $this->idUsuario = (int) Session::get('idUsuario');

        (new Logged())->isValid();
        (new PerfilAcessoRule())->negaPerfis(
            [ConfigPerfil::vendedor()],
            'home',
            'A separação de estoque está disponível para gerentes e administradores.'
        );
    }

    public function index(): void
    {
        $filtros = [
            'status' => (string) ($_GET['status'] ?? Separacao::PENDENTE),
            'de'     => (string) ($_GET['de'] ?? ''),
            'ate'    => (string) ($_GET['ate'] ?? ''),
        ];

        $separacoes = (new Separacao())->listar($this->idEmpresa, $filtros);

        $this->view('separacao/index', $this->layout, compact('separacoes', 'filtros'));
    }

    /** Itens de uma separação (modal). */
    public function itens($idSeparacao): void
    {
        $separacoes = new Separacao();
        $separacao  = $separacoes->daEmpresa($this->idEmpresa, (int) $idSeparacao);
        if (!$separacao) {
            echo '<p class="text-center" style="padding:20px">Separação não encontrada.</p>';
            return;
        }

        $itens = $separacoes->itens($this->idEmpresa, (string) $separacao->codigo_venda);

        $this->view('separacao/itens', null, compact('separacao', 'itens'));
    }

    public function concluir(): void
    {
        if (!Token::validate((string) ($_POST['_token'] ?? ''))) {
            $this->json(['status' => false, 'message' => 'Sessão expirada. Recarregue a página e tente novamente.']);
            return;
        }

        $id = (int) ($this->post->data()->id ?? 0);
        $alteradas = (new Separacao())->concluir($this->idEmpresa, $id, $this->idUsuario);

        if ($alteradas === 0) {
            $this->json(['status' => false, 'message' => 'A separação não existe ou já foi concluída.']);
            return;
        }

        $this->json(['status' => true]);
    }

    private function json($dados): void
    {
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode($dados, JSON_UNESCAPED_UNICODE);
    }
}
