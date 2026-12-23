<?php

namespace App\Controllers;

use App\Config\ConfigPerfil;
use App\Controllers\Concerns\OperacoesFrenteCaixa;
use App\Models\Cliente;
use App\Models\Empresa;
use App\Models\PreVenda;
use App\Models\Produto;
use App\Repositories\VendasEmSessaoRepository;
use App\Rules\Logged;
use App\Services\PreVenda\PreVendaService;
use System\Controller\Controller;
use System\Get\Get;
use System\Session\Session;
use System\Session\Token;

/**
 * Venda balcão: o vendedor monta a pré-venda sem caixa aberto e o cliente paga no caixa.
 * As ações do carrinho (adicionar, quantidade, desconto...) são as mesmas do PDV, em um
 * carrinho separado ('pre_venda'), para não misturar com a venda do caixa na mesma aba.
 */
class PreVendaController extends Controller
{
    use OperacoesFrenteCaixa;

    protected string $layout = 'default';
    protected int $idEmpresa;
    protected int $idUsuario;
    protected int $idPerfil;
    protected Get $get;
    protected VendasEmSessaoRepository $vendasEmSessaoRepository;

    public function __construct()
    {
        parent::__construct();
        $this->get       = new Get();
        $this->idEmpresa = (int) Session::get('idEmpresa');
        $this->idUsuario = (int) Session::get('idUsuario');
        $this->idPerfil  = (int) Session::get('idPerfil');
        $this->vendasEmSessaoRepository = new VendasEmSessaoRepository(null, VendasEmSessaoRepository::CHAVE_BALCAO);

        (new Logged())->isValid();
    }

    public function index(): void
    {
        $filtros = [
            'status' => (string) ($_GET['status'] ?? ''),
            'numero' => (int) ($_GET['numero'] ?? 0),
            'de'     => (string) ($_GET['de'] ?? date('Y-m-d')),
            'ate'    => (string) ($_GET['ate'] ?? date('Y-m-d')),
        ];
        if ($filtros['numero'] > 0) {
            // Busca pelo número ignora o período.
            $filtros['de'] = $filtros['ate'] = '';
        }
        if (!$this->gerencial()) {
            $filtros['id_vendedor'] = $this->idUsuario; // vendedor vê as próprias pré-vendas
        }

        $preVendas = (new PreVenda())->listar($this->idEmpresa, $filtros);
        $gerencial = $this->gerencial();
        $idUsuario = $this->idUsuario;

        $this->view('preVenda/index', $this->layout, compact('preVendas', 'filtros', 'gerencial', 'idUsuario'));
    }

    public function nova(): void
    {
        $produtos = (new Produto())->produtosNoPdv($this->idEmpresa);
        $clientes = (new Cliente())->ativosParaVenda($this->idEmpresa);
        $validadePadrao = PreVendaService::VALIDADE_PADRAO_HORAS;

        $this->view('preVenda/nova', $this->layout, compact('produtos', 'clientes', 'validadePadrao'));
    }

    public function salvar(): void
    {
        if (!Token::validate((string) ($_POST['_token'] ?? ''))) {
            Session::flash('error', 'Sessão expirada. Recarregue a página e tente novamente.');
            $this->get->redirectTo('preVenda/nova');
            return;
        }

        $resultado = (new PreVendaService())->criar(
            $this->idEmpresa,
            $this->idUsuario,
            $this->vendasEmSessaoRepository,
            (int) ($_POST['id_cliente'] ?? 0) ?: null,
            (string) ($_POST['observacao'] ?? ''),
            (int) ($_POST['validade_horas'] ?? PreVendaService::VALIDADE_PADRAO_HORAS)
        );

        if (!$resultado['status']) {
            Session::flash('error', $resultado['message']);
            $this->get->redirectTo('preVenda/nova');
            return;
        }

        Session::flash('success', "Pré-venda Nº {$resultado['numero']} gravada. Entregue o número ao cliente para pagar no caixa.");
        $this->get->redirectTo('preVenda/comprovante/' . $resultado['id']);
    }

    /** Comprovante da pré-venda (não fiscal) que o cliente leva ao caixa. */
    public function comprovante($idPreVenda): void
    {
        $preVendas = new PreVenda();
        $preVenda  = $preVendas->daEmpresa($this->idEmpresa, (int) $idPreVenda);
        if (!$preVenda) { // qualquer usuário da empresa pode reimprimir (o caixa confere o comprovante)
            Session::flash('error', 'Pré-venda não encontrada.');
            $this->get->redirectTo('preVenda');
            return;
        }

        $itens    = $preVendas->itens($this->idEmpresa, (int) $preVenda->id);
        $empresa  = (new Empresa())->find($this->idEmpresa);
        $situacao = PreVenda::situacao($preVenda);

        $this->view('preVenda/comprovante', $this->layout, compact('preVenda', 'itens', 'empresa', 'situacao'));
    }

    public function cancelar(): void
    {
        if (!Token::validate((string) ($_POST['_token'] ?? ''))) {
            $this->responderJson(['status' => false, 'message' => 'Sessão expirada. Recarregue a página e tente novamente.']);
            return;
        }

        $this->responderJson((new PreVendaService())->cancelar(
            $this->idEmpresa,
            (int) ($_POST['id'] ?? 0),
            $this->idUsuario,
            $this->idPerfil,
            (string) ($_POST['motivo'] ?? '')
        ));
    }

    public function liberar(): void
    {
        if (!Token::validate((string) ($_POST['_token'] ?? ''))) {
            $this->responderJson(['status' => false, 'message' => 'Sessão expirada. Recarregue a página e tente novamente.']);
            return;
        }

        $this->responderJson((new PreVendaService())->liberar($this->idEmpresa, (int) ($_POST['id'] ?? 0), $this->idPerfil));
    }

    private function gerencial(): bool
    {
        return in_array($this->idPerfil, ConfigPerfil::perfisComAcessoGerencial(), true);
    }
}
