<?php

namespace App\Models;

use App\Models\Schema\FrenteCaixaSchema;
use System\Model\Model;

class Empresa extends Model
{
    protected string $table = 'empresas';
    protected bool $timestamps = true;

    public function __construct()
    {
        parent::__construct();
        FrenteCaixaSchema::garantir();
    }

    public function seDadoNaoPertenceAEmpresaEditado($nomeDoCampo, $valor, $idEmpresa)
    {
        $dadoEmpresa = $this->findBy("{$nomeDoCampo}", $valor);
        if ($dadoEmpresa && $idEmpresa != $dadoEmpresa->id) {
            return true;
        }

        return false;
    }

    public function verificaSeEmailExiste($email)
    {
        if (!$email) {
            return false;
        }

        $query = $this->prepare("SELECT id FROM empresas WHERE email = ? LIMIT 1", [$email]);
        if (count($query) > 0) {
            return true;
        }

        return false;
    }

    public const REGIME_SIMPLES          = 1;
    public const REGIME_SIMPLES_EXCESSO  = 2;
    public const REGIME_NORMAL           = 3;

    /**
     * Grava os dados fiscais do emitente (somente colunas conhecidas).
     */
    public function salvarDadosFiscais(int $idEmpresa, ?string $cnpj, ?string $uf, ?int $codigoMunicipio, int $regime): void
    {
        $this->update([
            'cnpj'              => $cnpj,
            'uf'                => $uf,
            'codigo_municipio'  => $codigoMunicipio,
            'regime_tributario' => $regime,
        ], $idEmpresa);
    }
}
