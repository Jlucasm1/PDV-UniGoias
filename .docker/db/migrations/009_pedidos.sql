-- ================================================================
-- 009 - Pedidos
--   * Colunas que o módulo de pedidos usa e não existiam: previsão de
--     entrega, frete, desconto, meio de pagamento e data de compensação.
--   * Quantidade decimal nos itens do pedido (venda a granel).
--   * Situação "Incompleto": pedido criado e ainda não finalizado.
--
-- O sistema também aplica estas mudanças automaticamente
-- (App\Models\Schema\FrenteCaixaSchema) na primeira requisição.
-- Em MySQL 8 sem "ADD COLUMN IF NOT EXISTS", rode uma única vez.
-- ================================================================

SET NAMES utf8mb4;

ALTER TABLE `pedidos`
  ADD COLUMN `previsao_entrega` DATE DEFAULT NULL,
  ADD COLUMN `valor_frete` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  ADD COLUMN `valor_desconto` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  ADD COLUMN `id_meio_pagamento` INT DEFAULT NULL,
  ADD COLUMN `data_compensacao` DATE DEFAULT NULL;

ALTER TABLE `produtos_pedidos`
  MODIFY COLUMN `quantidade` DECIMAL(12,3) NOT NULL DEFAULT 1.000;

INSERT INTO `situacoes_pedidos` (`descricao`)
SELECT 'Incompleto' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `situacoes_pedidos` WHERE `descricao` = 'Incompleto');
