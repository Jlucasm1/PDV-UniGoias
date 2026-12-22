-- ================================================================
-- 003 - Frente de caixa para atacado/varejo agropecuário
--   * Unidade de medida e venda fracionada (KG, L, SC, MT...)
--   * Preço de atacado por quantidade mínima
--   * Quantidades decimais em estoque e vendas
--   * Vínculo da venda com cliente/produtor e sessão de caixa
--   * Desconto por item e auditoria de cancelamento
--
-- Idempotente em conteúdo: o sistema também aplica estas colunas
-- automaticamente (App\Models\Schema\FrenteCaixaSchema) na primeira
-- requisição, caso este script não tenha sido executado.
-- ================================================================

ALTER TABLE `produtos`
  MODIFY COLUMN `quantidade` DECIMAL(12,3) DEFAULT 0,
  ADD COLUMN `unidade` VARCHAR(6) NOT NULL DEFAULT 'UN' AFTER `codigo_interno`,
  ADD COLUMN `permite_fracionado` TINYINT NOT NULL DEFAULT 0 AFTER `unidade`,
  ADD COLUMN `preco_atacado` DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER `preco_minimo`,
  ADD COLUMN `qtd_minima_atacado` DECIMAL(12,3) NOT NULL DEFAULT 0.000 AFTER `preco_atacado`;

ALTER TABLE `vendas`
  MODIFY COLUMN `quantidade` DECIMAL(12,3) DEFAULT NULL,
  ADD COLUMN `id_cliente` INT DEFAULT NULL AFTER `id_empresa`,
  ADD COLUMN `id_caixa_sessao` INT DEFAULT NULL AFTER `id_cliente`,
  ADD COLUMN `unidade` VARCHAR(6) DEFAULT NULL AFTER `quantidade`,
  ADD COLUMN `tipo_preco` VARCHAR(10) DEFAULT NULL AFTER `unidade`,
  ADD COLUMN `desconto` DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER `valor`,
  ADD COLUMN `id_usuario_cancelamento` INT DEFAULT NULL AFTER `deleted_at`,
  ADD KEY `idx_venda_cliente` (`id_cliente`),
  ADD KEY `idx_venda_codigo` (`id_empresa`, `codigo_venda`);
