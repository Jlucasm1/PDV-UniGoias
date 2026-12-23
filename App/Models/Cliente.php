<?php

namespace App\Models;

use App\Models\Schema\FrenteCaixaSchema;
use System\Model\Model;

class Cliente extends Model
{
    protected string $table = 'clientes';
    protected bool $timestamps = true;

    public function __construct()
    {
        parent::__construct();
        FrenteCaixaSchema::garantir();
    }

    public function clientes($idEmpresa)
    {
        if ((int) $idEmpresa <= 0) {
            return [];
        }

        return $this->query("SELECT(
            SELECT COUNT(*) FROM clientes_enderecos WHERE id_cliente = cl.id
            ) AS quantidadeEnderecos,
            cl.id, cl.nome, cl.email, cl.cnpj, cl.cpf, cl.telefone, cl.celular, cl.deleted_at,
            cs.id AS idSegmento, cs.descricao AS descricaoSegmento,
            ct.id AS idClienteTipo, ct.descricao AS descricaoClienteTipo
            FROM clientes AS cl
            LEFT JOIN clientes_segmentos AS cs ON cl.id_cliente_segmento = cs.id
            LEFT JOIN clientes_tipos AS ct ON cl.id_cliente_tipo = ct.id
            WHERE cl.id_empresa = {$idEmpresa} ORDER BY cl.nome");
    }

    /**
     * Clientes ativos para seleção rápida na frente de caixa.
     */
    public function ativosParaVenda(int $idEmpresa): array
    {
        if ($idEmpresa <= 0) {
            return [];
        }

        return $this->prepare(
            "SELECT id, nome, cpf, cnpj FROM clientes
             WHERE id_empresa = ? AND deleted_at IS NULL
             ORDER BY nome",
            [$idEmpresa]
        );
    }

    public function daEmpresa(int $idEmpresa, int $idCliente): ?object
    {
        if ($idEmpresa <= 0 || $idCliente <= 0) {
            return null;
        }

        return $this->prepareGetOne(
            "SELECT id, nome, cpf, cnpj, email, limite_credito, credito_bloqueado, inscricao_estadual FROM clientes
             WHERE id = ? AND id_empresa = ? AND deleted_at IS NULL",
            [$idCliente, $idEmpresa]
        );
    }

    public function verificaSeEmailExiste($email)
    {
        if (!$email) {
            return false;
        }

        $query = $this->prepare("SELECT id FROM clientes WHERE email = ? LIMIT 1", [$email]);
        if (count($query) > 0) {
            return true;
        }

        return false;
    }

    public function verificaSeCnpjExiste($cnpj)
    {
        if (!$cnpj) {
            return false;
        }

        $query = $this->prepare("SELECT id FROM clientes WHERE cnpj = ? LIMIT 1", [$cnpj]);
        if (count($query) > 0) {
            return true;
        }

        return false;
    }

    public function verificaSeCpfExiste($cpf)
    {
        if (!$cpf) {
            return false;
        }

        $query = $this->prepare("SELECT id FROM clientes WHERE cpf = ? LIMIT 1", [$cpf]);
        if (count($query) > 0) {
            return true;
        }

        return false;
    }

    public function seDadoNaoPertenceAoClienteEditado($nomeDoCampo, $valor, $idCliente)
    {
        $dadosCliente = $this->findBy("{$nomeDoCampo}", $valor);
        if ($dadosCliente && $idCliente != $dadosCliente->id) {
            return true;
        }

        return false;
    }

    public function quantidadeDeClientesCadastrados($idEmpresa)
    {
        if ((int) $idEmpresa <= 0) {
            return (object) [
                'ativos' => 0,
                'inativos' => 0
            ];
        }

        $ativos = $this->queryGetOne("
            SELECT COUNT(*) quantidade FROM clientes WHERE id_empresa = {$idEmpresa} AND deleted_at IS NULL
        ");

        $inativos = $this->queryGetOne("
            SELECT COUNT(*) quantidade FROM clientes WHERE id_empresa = {$idEmpresa} AND deleted_at IS NOT NULL
        ");

        return (object)[
            'ativos' => $ativos->quantidade,
            'inativos' => $inativos->quantidade
        ];
    }
}
