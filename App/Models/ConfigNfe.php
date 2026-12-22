<?php

namespace App\Models;

use App\Models\Schema\FrenteCaixaSchema;
use App\Services\Fiscal\Nfe\RegrasNfe;
use System\Model\Model;

/**
 * Configuração de emissão NF-e/NFC-e por empresa (certificado e CSC ficam cifrados, ver Cofre).
 */
class ConfigNfe extends Model
{
    protected string $table      = 'config_nfe';
    protected bool   $timestamps = true;

    /** Campos que o formulário pode gravar diretamente. */
    public const CAMPOS_TEXTO = [
        'razao_social', 'nome_fantasia', 'ie', 'logradouro', 'numero', 'complemento',
        'bairro', 'municipio', 'cep', 'telefone', 'csc_id',
    ];

    public function __construct()
    {
        parent::__construct();
        FrenteCaixaSchema::garantir();
    }

    public function daEmpresa(int $idEmpresa): ?object
    {
        return $this->prepareGetOne("SELECT * FROM config_nfe WHERE id_empresa = ?", [$idEmpresa]);
    }

    /** Insere ou atualiza (somente colunas conhecidas). */
    public function salvar(int $idEmpresa, array $dados): void
    {
        $permitidos = array_merge(self::CAMPOS_TEXTO, [
            'ativo', 'ambiente', 'serie_nfce', 'proximo_nfce', 'serie_nfe', 'proximo_nfe',
            'csc_cifrado', 'certificado_cifrado', 'certificado_senha_cifrada', 'certificado_titular',
            'certificado_validade', 'aliquota_pis', 'aliquota_cofins',
        ]);
        $dados = array_intersect_key($dados, array_flip($permitidos));
        if (!$dados) {
            return;
        }
        $dados['updated_at'] = date('Y-m-d H:i:s');

        $colunas = array_keys($dados);
        $sql = sprintf(
            "INSERT INTO config_nfe (id_empresa, created_at, %s) VALUES (?, NOW(), %s) ON DUPLICATE KEY UPDATE %s",
            implode(', ', $colunas),
            implode(', ', array_fill(0, count($colunas), '?')),
            implode(', ', array_map(fn($c) => "{$c} = VALUES({$c})", $colunas))
        );
        $this->db->prepare($sql)->execute(array_merge([$idEmpresa], array_values($dados)));
    }

    /**
     * Reserva o próximo número do modelo em transação própria (o número fica gravado no documento
     * e é reaproveitado nas retransmissões).
     *
     * @return array{serie: int, numero: int}
     */
    public function reservarNumero(int $idEmpresa, int $modelo): array
    {
        [$colSerie, $colNumero] = $modelo === RegrasNfe::MODELO_NFE
            ? ['serie_nfe', 'proximo_nfe']
            : ['serie_nfce', 'proximo_nfce'];

        $this->db->beginTransaction();
        try {
            $linha = $this->prepareGetOne(
                "SELECT {$colSerie} AS serie, {$colNumero} AS numero FROM config_nfe WHERE id_empresa = ? FOR UPDATE",
                [$idEmpresa]
            );
            if (!$linha) {
                throw new \RuntimeException('Configuração de NF-e não encontrada.');
            }
            $numero = max(1, (int) $linha->numero);
            if ($numero > 999999999) {
                throw new \RuntimeException('Numeração da série esgotada: crie uma nova série.');
            }
            $this->db->prepare("UPDATE config_nfe SET {$colNumero} = ?, updated_at = NOW() WHERE id_empresa = ?")
                ->execute([$numero + 1, $idEmpresa]);
            $this->db->commit();
            return ['serie' => (int) $linha->serie, 'numero' => $numero];
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }
}
