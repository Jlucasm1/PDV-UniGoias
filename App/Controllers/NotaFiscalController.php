<?php

namespace App\Controllers;

use App\Rules\Logged;
use App\Services\Fiscal\Nfe\EmissorNfeService;
use System\Controller\Controller;
use System\Session\Session;

/**
 * Impressão do DANFE/DANFCE pelo caixa (qualquer usuário logado da empresa da venda).
 */
class NotaFiscalController extends Controller
{
    public function __construct()
    {
        parent::__construct();
        (new Logged())->isValid();
    }

    public function danfe($codigoVenda): void
    {
        $codigoVenda = preg_replace('/[^0-9A-Za-z]/', '', (string) $codigoVenda);
        try {
            $pdf = (new EmissorNfeService())->danfe((int) Session::get('idEmpresa'), $codigoVenda);
        } catch (\Throwable $e) {
            error_log('[PDV] DANFE: ' . $e->getMessage());
            $pdf = null;
        }
        if (!$pdf) {
            http_response_code(404);
            header('Content-Type: text/plain; charset=UTF-8');
            echo 'Nota fiscal não disponível para impressão (não autorizada ou inexistente).';
            exit;
        }

        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="danfe-' . $codigoVenda . '.pdf"');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');
        echo $pdf;
        exit;
    }
}
