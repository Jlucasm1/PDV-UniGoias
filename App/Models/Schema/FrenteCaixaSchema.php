<?php

namespace App\Models\Schema;

use PDO;
use System\Database\Native;

/**
 * Garante as colunas e tabelas da frente de caixa agro (migrações 003 a 010) em bancos já
 * implantados, seguindo o mesmo padrão de Caixa::ensureSchema().
 * Executa no máximo uma verificação por requisição.
 */
class FrenteCaixaSchema
{
    private static bool $verificado = false;

    /** @var array<string, array<string, string>> tabela => [coluna => definição] */
    private const COLUNAS = [
        'produtos' => [
            'unidade'            => "VARCHAR(6) NOT NULL DEFAULT 'UN'",
            'permite_fracionado' => 'TINYINT NOT NULL DEFAULT 0',
            'preco_atacado'      => 'DECIMAL(10,2) NOT NULL DEFAULT 0.00',
            'qtd_minima_atacado' => 'DECIMAL(12,3) NOT NULL DEFAULT 0.000',
            // Reforma tributária (CBS/IBS): o CST é derivado dos 3 primeiros dígitos do cClassTrib.
            'ncm'                => 'VARCHAR(8) DEFAULT NULL',
            'cclasstrib'         => 'CHAR(6) DEFAULT NULL',
            'aliquota_icms'      => 'DECIMAL(5,2) NOT NULL DEFAULT 0.00',
            // NF-e/NFC-e (migração 006)
            'cfop'               => 'VARCHAR(4) DEFAULT NULL',
            'origem'             => 'TINYINT NOT NULL DEFAULT 0',
            'cst_icms'           => "VARCHAR(3) DEFAULT NULL COMMENT 'CST (regime normal) ou CSOSN (Simples)'",
            'reducao_bc_icms'    => 'DECIMAL(5,2) NOT NULL DEFAULT 0.00',
            'cbenef'             => 'VARCHAR(10) DEFAULT NULL',
            'cst_pis_cofins'     => 'CHAR(2) DEFAULT NULL',
        ],
        'clientes_enderecos' => [
            'codigo_municipio' => 'INT DEFAULT NULL',
        ],
        'documentos_fiscais' => self::COLUNAS_DOCUMENTO,
        'empresas' => [
            'cnpj'              => 'VARCHAR(18) DEFAULT NULL',
            'uf'                => 'CHAR(2) DEFAULT NULL',
            'codigo_municipio'  => 'INT DEFAULT NULL',
            'regime_tributario' => "TINYINT NOT NULL DEFAULT 3 COMMENT '1=Simples Nacional, 2=Simples excesso sublimite, 3=Regime normal'",
        ],
        'clientes' => [
            'limite_credito'     => 'DECIMAL(12,2) NOT NULL DEFAULT 0.00',
            'credito_bloqueado'  => 'TINYINT NOT NULL DEFAULT 0',
            'inscricao_estadual' => 'VARCHAR(20) DEFAULT NULL',
        ],
        'vendas' => [
            'id_cliente'              => 'INT DEFAULT NULL',
            'id_caixa_sessao'         => 'INT DEFAULT NULL',
            'unidade'                 => 'VARCHAR(6) DEFAULT NULL',
            'tipo_preco'              => 'VARCHAR(10) DEFAULT NULL',
            'desconto'                => 'DECIMAL(10,2) NOT NULL DEFAULT 0.00',
            'id_usuario_cancelamento' => 'INT DEFAULT NULL',
            'cclasstrib'              => 'CHAR(6) DEFAULT NULL',
            'v_bc_ibscbs'             => 'DECIMAL(12,2) DEFAULT NULL',
            'v_cbs'                   => 'DECIMAL(12,2) DEFAULT NULL',
            'v_ibs'                   => 'DECIMAL(12,2) DEFAULT NULL',
        ],
        // Pedidos (migração 009)
        'pedidos' => [
            'previsao_entrega'  => 'DATE DEFAULT NULL',
            'valor_frete'       => 'DECIMAL(10,2) NOT NULL DEFAULT 0.00',
            'valor_desconto'    => 'DECIMAL(10,2) NOT NULL DEFAULT 0.00',
            'id_meio_pagamento' => 'INT DEFAULT NULL',
            'data_compensacao'  => 'DATE DEFAULT NULL',
        ],
        // Venda balcão (migração 010): coluna que chegou depois da primeira versão da tabela.
        'pre_vendas' => [
            'id_usuario_caixa' => "INT DEFAULT NULL COMMENT 'Operador que importou no PDV'",
        ],
        'produtos_pedidos' => [],
        // Comissão (migração 011): percentual único por empresa aplicado a todos os vendedores.
        'config_pdv' => [
            'percentual_comissao' => "DECIMAL(5,2) NOT NULL DEFAULT 0.00 COMMENT '% de comissão sobre o total vendido por vendedor'",
        ],
    ];

    /** Colunas da emissão NF-e/NFC-e em documentos_fiscais (migração 006). */
    private const COLUNAS_DOCUMENTO = [
        'serie'                      => 'INT DEFAULT NULL',
        'numero'                     => 'INT DEFAULT NULL',
        'chave'                      => 'CHAR(44) DEFAULT NULL',
        'protocolo'                  => 'VARCHAR(20) DEFAULT NULL',
        'ambiente'                   => 'TINYINT DEFAULT NULL',
        'tp_emis'                    => 'TINYINT DEFAULT NULL',
        'c_stat'                     => 'INT DEFAULT NULL',
        'x_motivo'                   => 'VARCHAR(255) DEFAULT NULL',
        'xml_assinado'               => 'MEDIUMTEXT DEFAULT NULL',
        'xml_autorizado'             => 'MEDIUMTEXT DEFAULT NULL',
        'dh_autorizacao'             => 'DATETIME DEFAULT NULL',
        'xml_cancelamento'           => 'MEDIUMTEXT DEFAULT NULL',
        'justificativa_cancelamento' => 'VARCHAR(255) DEFAULT NULL',
    ];

    /** Índices criados se não existirem: tabela => [nome => definição]. */
    private const INDICES = [
        'documentos_fiscais' => [
            'uq_doc_numero' => 'UNIQUE KEY uq_doc_numero (id_empresa, modelo, serie, numero)',
            'idx_doc_chave' => 'KEY idx_doc_chave (chave)',
        ],
    ];

    private const TABELAS = [
        // Proteção contra força-bruta no login (migração de segurança): tentativas por IP+email.
        'login_tentativas' => "CREATE TABLE IF NOT EXISTS login_tentativas (
            id INT NOT NULL AUTO_INCREMENT,
            identificador VARCHAR(190) NOT NULL COMMENT 'sha1(ip|email) em minúsculas',
            tentativas INT NOT NULL DEFAULT 0,
            bloqueado_ate DATETIME DEFAULT NULL,
            updated_at TIMESTAMP NULL DEFAULT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uq_login_identificador (identificador)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        // Venda balcão / pré-venda (migração 010): o vendedor monta no balcão, o caixa importa e fatura.
        'pre_vendas' => "CREATE TABLE IF NOT EXISTS pre_vendas (
            id INT NOT NULL AUTO_INCREMENT,
            id_empresa INT NOT NULL,
            numero INT NOT NULL COMMENT 'Sequencial por empresa, informado no caixa',
            id_vendedor INT NOT NULL,
            id_cliente INT DEFAULT NULL,
            status VARCHAR(12) NOT NULL DEFAULT 'aberta' COMMENT 'aberta, no_caixa, faturada, cancelada',
            subtotal DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            desconto DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            total DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            observacao VARCHAR(255) DEFAULT NULL,
            validade DATETIME NOT NULL COMMENT 'Depois disso não reserva estoque nem pode ser importada',
            id_caixa_sessao INT DEFAULT NULL COMMENT 'Sessão de caixa que importou (vendedor com caixa aberto)',
            id_usuario_caixa INT DEFAULT NULL COMMENT 'Operador que importou no PDV',
            importada_em DATETIME DEFAULT NULL,
            codigo_venda VARCHAR(100) DEFAULT NULL,
            faturada_em DATETIME DEFAULT NULL,
            id_usuario_faturamento INT DEFAULT NULL,
            cancelada_em DATETIME DEFAULT NULL,
            id_usuario_cancelamento INT DEFAULT NULL,
            motivo_cancelamento VARCHAR(255) DEFAULT NULL,
            created_at TIMESTAMP NULL DEFAULT NULL,
            updated_at TIMESTAMP NULL DEFAULT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uq_pre_venda_numero (id_empresa, numero),
            KEY idx_pre_venda_status (id_empresa, status, validade),
            KEY idx_pre_venda_venda (id_empresa, codigo_venda),
            CONSTRAINT fk_pre_venda_empresa FOREIGN KEY (id_empresa) REFERENCES empresas (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        'pre_vendas_itens' => "CREATE TABLE IF NOT EXISTS pre_vendas_itens (
            id INT NOT NULL AUTO_INCREMENT,
            id_pre_venda INT NOT NULL,
            id_empresa INT NOT NULL,
            id_produto INT NOT NULL,
            produto VARCHAR(255) NOT NULL COMMENT 'Nome no momento da pré-venda',
            unidade VARCHAR(6) NOT NULL DEFAULT 'UN',
            quantidade DECIMAL(12,3) NOT NULL,
            preco DECIMAL(10,2) NOT NULL,
            tipo_preco VARCHAR(10) DEFAULT NULL,
            total DECIMAL(12,2) NOT NULL,
            PRIMARY KEY (id),
            KEY idx_pre_item_pre_venda (id_pre_venda),
            KEY idx_pre_item_produto (id_empresa, id_produto),
            CONSTRAINT fk_pre_item_pre_venda FOREIGN KEY (id_pre_venda) REFERENCES pre_vendas (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        // Separação de estoque (migração 011): toda venda faturada gera uma tarefa para o
        // estoque separar/entregar. Os itens são lidos de `vendas` pelo codigo_venda.
        'separacoes' => "CREATE TABLE IF NOT EXISTS separacoes (
            id INT NOT NULL AUTO_INCREMENT,
            id_empresa INT NOT NULL,
            codigo_venda VARCHAR(100) NOT NULL,
            id_vendedor INT DEFAULT NULL,
            id_cliente INT DEFAULT NULL,
            status VARCHAR(10) NOT NULL DEFAULT 'pendente' COMMENT 'pendente, concluido',
            observacao VARCHAR(255) DEFAULT NULL,
            concluido_em DATETIME DEFAULT NULL,
            id_usuario_conclusao INT DEFAULT NULL,
            created_at TIMESTAMP NULL DEFAULT NULL,
            updated_at TIMESTAMP NULL DEFAULT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uq_separacao_venda (id_empresa, codigo_venda),
            KEY idx_separacao_status (id_empresa, status, created_at),
            CONSTRAINT fk_separacao_empresa FOREIGN KEY (id_empresa) REFERENCES empresas (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        'crediario_titulos' => "CREATE TABLE IF NOT EXISTS crediario_titulos (
            id INT NOT NULL AUTO_INCREMENT,
            id_empresa INT NOT NULL,
            id_cliente INT NOT NULL,
            codigo_venda VARCHAR(100) NOT NULL,
            numero_parcela INT NOT NULL,
            total_parcelas INT NOT NULL,
            valor DECIMAL(12,2) NOT NULL,
            valor_pago_principal DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            valor_pago_encargos DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            vencimento DATE NOT NULL,
            juros_calculado_ate DATE DEFAULT NULL,
            multa_cobrada TINYINT NOT NULL DEFAULT 0,
            encargos_pendentes DECIMAL(12,2) NOT NULL DEFAULT 0.00 COMMENT 'Multa/juros apurados e ainda não pagos',
            status VARCHAR(10) NOT NULL DEFAULT 'aberto' COMMENT 'aberto, pago, cancelado',
            pago_em TIMESTAMP NULL DEFAULT NULL,
            created_at TIMESTAMP NULL DEFAULT NULL,
            updated_at TIMESTAMP NULL DEFAULT NULL,
            PRIMARY KEY (id),
            KEY idx_titulo_cliente (id_empresa, id_cliente, status, vencimento),
            KEY idx_titulo_venda (id_empresa, codigo_venda),
            CONSTRAINT fk_titulo_empresa FOREIGN KEY (id_empresa) REFERENCES empresas (id),
            CONSTRAINT fk_titulo_cliente FOREIGN KEY (id_cliente) REFERENCES clientes (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        'crediario_recebimentos' => "CREATE TABLE IF NOT EXISTS crediario_recebimentos (
            id INT NOT NULL AUTO_INCREMENT,
            id_empresa INT NOT NULL,
            id_cliente INT NOT NULL,
            id_titulo INT NOT NULL,
            codigo_recebimento VARCHAR(40) NOT NULL,
            valor_principal DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            valor_juros DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            valor_multa DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            valor_total DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            id_meio_pagamento INT NOT NULL,
            id_usuario INT NOT NULL,
            id_caixa_sessao INT DEFAULT NULL,
            created_at TIMESTAMP NULL DEFAULT NULL,
            updated_at TIMESTAMP NULL DEFAULT NULL,
            PRIMARY KEY (id),
            KEY idx_receb_cliente (id_empresa, id_cliente),
            KEY idx_receb_titulo (id_titulo),
            KEY idx_receb_codigo (codigo_recebimento),
            CONSTRAINT fk_receb_titulo FOREIGN KEY (id_titulo) REFERENCES crediario_titulos (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        'documentos_fiscais' => "CREATE TABLE IF NOT EXISTS documentos_fiscais (
            id INT NOT NULL AUTO_INCREMENT,
            id_empresa INT NOT NULL,
            codigo_venda VARCHAR(100) NOT NULL,
            modelo SMALLINT NOT NULL DEFAULT 65,
            status_tributacao VARCHAR(20) NOT NULL COMMENT 'calculado, calculo_simulado, nao_aplicavel, pendente, erro',
            status_transmissao VARCHAR(20) NOT NULL DEFAULT 'nao_transmitido',
            mensagem TEXT DEFAULT NULL,
            dh_fato_gerador DATETIME NOT NULL,
            v_bc_ibscbs DECIMAL(12,2) DEFAULT NULL,
            v_cbs DECIMAL(12,2) DEFAULT NULL,
            v_ibs_uf DECIMAL(12,2) DEFAULT NULL,
            v_ibs_mun DECIMAL(12,2) DEFAULT NULL,
            v_ibs DECIMAL(12,2) DEFAULT NULL,
            versao_calculadora VARCHAR(40) DEFAULT NULL,
            requisicao_json MEDIUMTEXT DEFAULT NULL,
            resposta_json MEDIUMTEXT DEFAULT NULL,
            grupo_ibscbs_xml MEDIUMTEXT DEFAULT NULL,
            tentativas INT NOT NULL DEFAULT 0,
            created_at TIMESTAMP NULL DEFAULT NULL,
            updated_at TIMESTAMP NULL DEFAULT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uq_doc_venda (id_empresa, codigo_venda),
            KEY idx_doc_status (id_empresa, status_tributacao)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        'config_nfe' => "CREATE TABLE IF NOT EXISTS config_nfe (
            id_empresa INT NOT NULL,
            ativo TINYINT NOT NULL DEFAULT 0,
            ambiente TINYINT NOT NULL DEFAULT 2 COMMENT '1=produção, 2=homologação',
            razao_social VARCHAR(60) DEFAULT NULL,
            nome_fantasia VARCHAR(60) DEFAULT NULL,
            ie VARCHAR(14) DEFAULT NULL,
            logradouro VARCHAR(60) DEFAULT NULL,
            numero VARCHAR(60) DEFAULT NULL,
            complemento VARCHAR(60) DEFAULT NULL,
            bairro VARCHAR(60) DEFAULT NULL,
            municipio VARCHAR(60) DEFAULT NULL,
            cep CHAR(8) DEFAULT NULL,
            telefone VARCHAR(14) DEFAULT NULL,
            serie_nfce INT NOT NULL DEFAULT 1,
            proximo_nfce INT NOT NULL DEFAULT 1,
            serie_nfe INT NOT NULL DEFAULT 1,
            proximo_nfe INT NOT NULL DEFAULT 1,
            csc_id VARCHAR(6) DEFAULT NULL,
            csc_cifrado TEXT DEFAULT NULL,
            certificado_cifrado MEDIUMTEXT DEFAULT NULL,
            certificado_senha_cifrada TEXT DEFAULT NULL,
            certificado_titular VARCHAR(150) DEFAULT NULL,
            certificado_validade DATETIME DEFAULT NULL,
            aliquota_pis DECIMAL(5,2) NOT NULL DEFAULT 0.00,
            aliquota_cofins DECIMAL(5,2) NOT NULL DEFAULT 0.00,
            created_at TIMESTAMP NULL DEFAULT NULL,
            updated_at TIMESTAMP NULL DEFAULT NULL,
            PRIMARY KEY (id_empresa),
            CONSTRAINT fk_config_nfe_empresa FOREIGN KEY (id_empresa) REFERENCES empresas (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    ];

    /** Colunas de quantidade que precisam aceitar frações (kg, litros...). */
    private const QUANTIDADES_DECIMAIS = [
        'produtos' => 'DECIMAL(12,3) DEFAULT 0',
        'vendas'   => 'DECIMAL(12,3) DEFAULT NULL',
        'produtos_pedidos' => 'DECIMAL(12,3) NOT NULL DEFAULT 1.000',
    ];

    /** Força nova verificação (usado em testes). */
    public static function reiniciar(): void
    {
        self::$verificado = false;
    }

    public static function garantir(): void
    {
        if (self::$verificado) {
            return;
        }
        self::$verificado = true;

        try {
            $pdo = Native::connect();
            foreach (self::TABELAS as $sql) {
                $pdo->exec($sql);
            }

            foreach (self::COLUNAS as $tabela => $colunas) {
                $existentes = self::colunasExistentes($pdo, $tabela);
                if (!$existentes) {
                    continue;
                }

                $alteracoes = [];
                foreach ($colunas as $coluna => $definicao) {
                    if (!isset($existentes[$coluna])) {
                        $alteracoes[] = "ADD COLUMN `{$coluna}` {$definicao}";
                    }
                }

                $tipoQtd = strtolower($existentes['quantidade'] ?? '');
                if (isset(self::QUANTIDADES_DECIMAIS[$tabela]) && $tipoQtd !== '' && strpos($tipoQtd, 'decimal') === false) {
                    $alteracoes[] = 'MODIFY COLUMN `quantidade` ' . self::QUANTIDADES_DECIMAIS[$tabela];
                }

                if ($alteracoes) {
                    $pdo->exec("ALTER TABLE `{$tabela}` " . implode(', ', $alteracoes));
                }
            }

            foreach (self::INDICES as $tabela => $indices) {
                $existentes = array_column($pdo->query("SHOW INDEX FROM `{$tabela}`")->fetchAll(PDO::FETCH_ASSOC), 'Key_name');
                foreach ($indices as $nome => $definicao) {
                    if (!in_array($nome, $existentes, true)) {
                        $pdo->exec("ALTER TABLE `{$tabela}` ADD {$definicao}");
                    }
                }
            }

            // Meio de pagamento do crediário (sem id fixo, para não colidir com bancos existentes).
            $pdo->exec("INSERT INTO meios_pagamentos (legenda)
                SELECT 'Crediário (a prazo)' FROM DUAL
                WHERE NOT EXISTS (SELECT 1 FROM meios_pagamentos WHERE legenda = 'Crediário (a prazo)')");

            // Situação inicial do pedido enquanto não é finalizado (sem id fixo).
            $pdo->exec("INSERT INTO situacoes_pedidos (descricao)
                SELECT 'Incompleto' FROM DUAL
                WHERE NOT EXISTS (SELECT 1 FROM situacoes_pedidos WHERE descricao = 'Incompleto')");
        } catch (\Throwable $e) {
            // Sem permissão de ALTER: as migrações 003 a 010 devem ser executadas manualmente.
            error_log('[PDV] FrenteCaixaSchema: ' . $e->getMessage());
        }
    }

    /** @return array<string, string> coluna => tipo */
    private static function colunasExistentes(PDO $pdo, string $tabela): array
    {
        $colunas = [];
        try {
            $linhas = $pdo->query("SHOW COLUMNS FROM `{$tabela}`")->fetchAll(PDO::FETCH_ASSOC);
        } catch (\PDOException $e) {
            return []; // tabela ainda não existe neste banco
        }
        foreach ($linhas as $linha) {
            $colunas[$linha['Field']] = (string) $linha['Type'];
        }
        return $colunas;
    }
}
