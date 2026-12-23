<?php

namespace App\Controllers;

use App\Config\ConfigPerfil;
use App\Models\ConfigPdv;
use App\Models\TipoPdv;
use App\Rules\Logged;
use App\Rules\PerfilAcessoRule;
use System\Controller\Controller;
use System\Get\Get;
use System\Post\Post;
use System\Session\Session;

class ConfiguracaoController extends Controller
{
    protected $post;
    protected $get;
    protected $layout;
    protected $idEmpresa;
    protected $idUsuario;
    protected $idPerfilUsuarioLogado;

    public function __construct()
    {
        parent::__construct();
        $this->layout = 'default';

        $this->post = new Post();
        $this->get = new Get();
        $this->idEmpresa = (int) Session::get('idEmpresa');
        $this->idUsuario = (int) Session::get('idUsuario');
        $this->idPerfilUsuarioLogado = (int) Session::get('idPerfil');

        $logged = new Logged();
        $logged->isValid();
        (new PerfilAcessoRule())->exigePerfis(
            [ConfigPerfil::superAdmin()],
            'home',
            'Configurações do PDV estão disponíveis apenas para o SuperAdmin.'
        );
    }

    public function index()
    {
        $tipoPdv = new TipoPdv();
        $tiposPdv = $tipoPdv->tiposPdv();

        $configPdv = new ConfigPdv();
        $configPdv = $configPdv->ConfigPdv($this->idEmpresa);

        $this->view('configuracao/index', $this->layout,
            compact(
                'tiposPdv',
                'configPdv'
            ));
    }

    public function alterarConfigPdv()
    {
        if ($this->post->hasPost()) {

            $idConfigPdv = $this->post->data()->idConfigPdv;
            $idTipoPdv = $this->post->data()->idTipoPdv;

            $configPdv = new ConfigPdv();
            $dadosConfigPdv = $configPdv->find($idConfigPdv);
            $dados['id_tipo_pdv'] = $idTipoPdv;

            try {
                $configPdv->update($dados, $dadosConfigPdv->id);
                echo json_encode(['status' => true]);

            } catch (\Exception $e) {
                dd($e->getMessage());
            }
        }
    }

    public function alterarComissao()
    {
        if (!$this->post->hasPost()) {
            return;
        }

        if (!\System\Session\Token::validate((string) ($this->post->data()->_token ?? ''))) {
            echo json_encode(['status' => false, 'message' => 'Sessão expirada. Recarregue a página.']);
            return;
        }

        $configPdv      = new ConfigPdv();
        $dadosConfigPdv = $configPdv->configPdv($this->idEmpresa);
        if (!$dadosConfigPdv || empty($dadosConfigPdv->idConfigPdv)) {
            echo json_encode(['status' => false, 'message' => 'Configuração do PDV não encontrada.']);
            return;
        }

        $percentual = (float) str_replace(',', '.', (string) ($this->post->data()->percentual_comissao ?? '0'));
        if ($percentual < 0 || $percentual > 100) {
            echo json_encode(['status' => false, 'message' => 'Informe um percentual entre 0 e 100.']);
            return;
        }

        try {
            $configPdv->update(['percentual_comissao' => round($percentual, 2)], (int) $dadosConfigPdv->idConfigPdv);
            echo json_encode(['status' => true]);
        } catch (\Exception $e) {
            error_log('[PDV] comissão: ' . $e->getMessage());
            echo json_encode(['status' => false, 'message' => 'Não foi possível salvar o percentual.']);
        }
    }
}

