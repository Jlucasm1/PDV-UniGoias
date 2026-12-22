<?php

namespace App\Controllers;

use App\Config\ConfigPerfil;
use App\Models\Cliente;
use App\Models\CrediarioRecebimento;
use App\Models\CrediarioTitulo;
use App\Models\MeioPagamento;
use App\Rules\CaixaAbertoRule;
use App\Rules\Logged;
use App\Services\Crediario\CrediarioCalculadora;
use App\Services\Crediario\CrediarioService;
use System\Controller\Controller;
use System\Get\Get;
use System\Session\Session;
use System\Session\Token;

/**
 * Carteira de crediário (venda a prazo para produtor): títulos, recebimentos e limites.
 */
class CrediarioController extends Controller
{
    protected string $layout = 'default';
    protected int $idEmpresa;
    protected int $idUsuario;
    protected int $idPerfil;
    protected Get $get;

    public function __construct()
    {
        parent::__construct();
        $this->get       = new Get();
        $this->idEmpresa = (int) Session::get('idEmpresa');
        $this->idUsuario = (int) Session::get('idUsuario');
        $this->idPerfil  = (int) Session::get('idPerfil');

        (new Logged())->isValid();
    }

    public function index(): void
    {
        $carteira = (new CrediarioTitulo())->carteira($this->idEmpresa);
        $clientes = (new Cliente())->ativosParaVenda($this->idEmpresa);
        $podeDefinirLimite = $this->podeDefinirLimite();

        $this->view('crediario/index', $this->layout, compact('carteira', 'clientes', 'podeDefinirLimite'));
    }

    public function cliente($idCliente): void
    {
        $idCliente = (int) $idCliente;
        $cliente = (new Cliente())->daEmpresa($this->idEmpresa, $idCliente);
        if (!$cliente) {
            Session::flash('error', 'Cliente não encontrado.');
            $this->get->redirectTo('crediario');
            return;
        }

        $hoje = date('Y-m-d');
        $multa = CrediarioService::multaPercentual();
        $juros = CrediarioService::jurosMensal();

        $titulos = (new CrediarioTitulo())->historico($this->idEmpresa, $idCliente, 200);
        $totalDevidoHoje = 0.0;
        foreach ($titulos as $titulo) {
            $titulo->encargos_hoje = null;
            if ($titulo->status === CrediarioTitulo::ABERTO) {
                $titulo->encargos_hoje = CrediarioCalculadora::encargos((array) $titulo, $hoje, $multa, $juros);
                $totalDevidoHoje += $titulo->encargos_hoje['total'];
            }
        }

        $situacao      = (new CrediarioService())->situacao($this->idEmpresa, $idCliente);
        $recebimentos  = (new CrediarioRecebimento())->doCliente($this->idEmpresa, $idCliente);
        $meios         = (new MeioPagamento())->paraRecebimento();
        $totalDevidoHoje   = round($totalDevidoHoje, 2);
        $podeDefinirLimite = $this->podeDefinirLimite();
        $parametros = [
            'multa'      => $multa,
            'juros'      => $juros,
            'tolerancia' => CrediarioService::toleranciaDias(),
        ];

        $this->view('crediario/cliente', $this->layout, compact(
            'cliente', 'titulos', 'situacao', 'recebimentos', 'meios',
            'totalDevidoHoje', 'podeDefinirLimite', 'parametros'
        ));
    }

    public function receber(): void
    {
        $idCliente = (int) ($_POST['id_cliente'] ?? 0);
        if (!$this->postValido()) {
            Session::flash('error', 'Sessão expirada. Recarregue a página e tente de novo.');
            $this->voltarParaCliente($idCliente);
            return;
        }

        // Vendedor só recebe com caixa aberto, como no PDV.
        (new CaixaAbertoRule())->validate();

        $valor = (float) formataValorMoedaParaGravacao((string) ($_POST['valor'] ?? '0'));
        if ($valor <= 0) {
            Session::flash('error', 'Informe o valor recebido.');
            $this->voltarParaCliente($idCliente);
            return;
        }

        $idCaixaSessao = Session::get('idCaixaSessao');
        $resultado = (new CrediarioService())->receber(
            $this->idEmpresa,
            $idCliente,
            $valor,
            (int) ($_POST['id_meio_pagamento'] ?? 0),
            $this->idUsuario,
            $idCaixaSessao ? (int) $idCaixaSessao : null
        );

        if ($resultado['status']) {
            Session::flash('success', 'Recebimento de R$ ' . real($resultado['total']) . ' registrado (' . $resultado['codigo'] . ').');
        } else {
            Session::flash('error', $resultado['message']);
        }
        $this->voltarParaCliente($idCliente);
    }

    public function limite(): void
    {
        $idCliente = (int) ($_POST['id_cliente'] ?? 0);
        if (!$this->podeDefinirLimite()) {
            Session::flash('error', 'Somente gerente ou administrador pode alterar limite de crédito.');
            $this->voltarParaCliente($idCliente);
            return;
        }
        if (!$this->postValido()) {
            Session::flash('error', 'Sessão expirada. Recarregue a página e tente de novo.');
            $this->voltarParaCliente($idCliente);
            return;
        }

        $clientes = new Cliente();
        if (!$clientes->daEmpresa($this->idEmpresa, $idCliente)) {
            Session::flash('error', 'Cliente não encontrado.');
            $this->get->redirectTo('crediario');
            return;
        }

        $limite = (float) formataValorMoedaParaGravacao((string) ($_POST['limite_credito'] ?? '0'));
        if ($limite < 0 || $limite > 99999999.99) {
            Session::flash('error', 'Limite de crédito inválido.');
            $this->voltarParaCliente($idCliente);
            return;
        }

        $ie = preg_replace('/[^0-9A-Za-z]/', '', (string) ($_POST['inscricao_estadual'] ?? ''));
        $clientes->update([
            'limite_credito'     => round($limite, 2),
            'credito_bloqueado'  => !empty($_POST['credito_bloqueado']) ? 1 : 0,
            'inscricao_estadual' => $ie !== '' ? substr($ie, 0, 20) : null,
        ], $idCliente);

        Session::flash('success', 'Crédito do cliente atualizado.');
        $this->voltarParaCliente($idCliente);
    }

    private function podeDefinirLimite(): bool
    {
        return in_array($this->idPerfil, [
            ConfigPerfil::superAdmin(), ConfigPerfil::adiministrador(), ConfigPerfil::gerente(),
        ], true);
    }

    private function postValido(): bool
    {
        return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'
            && is_string($_POST['_token'] ?? null)
            && Token::validate($_POST['_token']);
    }

    private function voltarParaCliente(int $idCliente): void
    {
        $this->get->redirectTo($idCliente > 0 ? 'crediario/cliente/' . $idCliente : 'crediario');
    }
}
