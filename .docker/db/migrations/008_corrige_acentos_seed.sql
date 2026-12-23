-- ================================================================
-- 008 - Corrige acentos gravados quebrados pelo seed do Docker
--   O 02_seed.sql era importado sem SET NAMES utf8mb4: o cliente mysql
--   lia o arquivo UTF-8 como latin1 e gravava, por exemplo,
--   "CartÃ£o de CrÃ©dito" em vez de "Cartão de Crédito".
--
--   Só altera linhas que estão exatamente na forma quebrada; textos
--   corretos ou renomeados pelo usuário ficam como estão. Pode ser
--   executada mais de uma vez.
--
--   Crediário: o sistema procura o meio "Crediário (a prazo)" pelo nome.
--   Com o nome quebrado ele criou outra linha, e o PDV passou a mostrar
--   duas opções de crediário (a quebrada vendia sem gerar parcelas).
--   Aqui as vendas e recebimentos da linha quebrada passam para a linha
--   correta, e a duplicata é removida.
-- ================================================================

SET NAMES utf8mb4;

-- Forma quebrada de um texto: bytes UTF-8 relidos como latin1. Ela pode ter
-- sido truncada no tamanho da coluna (ex.: sexos.descricao), por isso compara
-- pelo comprimento gravado, exigindo que o trecho inclua a parte corrompida.

UPDATE `clientes_segmentos` SET `descricao` = 'Farmácia' WHERE `id` = 5 AND BINARY `descricao` = BINARY LEFT(CONVERT(CONVERT(BINARY CONVERT('Farmácia' USING utf8mb4) USING latin1) USING utf8mb4), CHAR_LENGTH(`descricao`))
   AND BINARY `descricao` <> BINARY LEFT('Farmácia', CHAR_LENGTH(`descricao`));
UPDATE `clientes_segmentos` SET `descricao` = 'Informática' WHERE `id` = 7 AND BINARY `descricao` = BINARY LEFT(CONVERT(CONVERT(BINARY CONVERT('Informática' USING utf8mb4) USING latin1) USING utf8mb4), CHAR_LENGTH(`descricao`))
   AND BINARY `descricao` <> BINARY LEFT('Informática', CHAR_LENGTH(`descricao`));
UPDATE `clientes_segmentos` SET `descricao` = 'Serviços Gerais' WHERE `id` = 8 AND BINARY `descricao` = BINARY LEFT(CONVERT(CONVERT(BINARY CONVERT('Serviços Gerais' USING utf8mb4) USING latin1) USING utf8mb4), CHAR_LENGTH(`descricao`))
   AND BINARY `descricao` <> BINARY LEFT('Serviços Gerais', CHAR_LENGTH(`descricao`));
UPDATE `clientes_segmentos` SET `descricao` = 'Açougue' WHERE `id` = 11 AND BINARY `descricao` = BINARY LEFT(CONVERT(CONVERT(BINARY CONVERT('Açougue' USING utf8mb4) USING latin1) USING utf8mb4), CHAR_LENGTH(`descricao`))
   AND BINARY `descricao` <> BINARY LEFT('Açougue', CHAR_LENGTH(`descricao`));
UPDATE `clientes_tipos` SET `descricao` = 'Pessoa Física' WHERE `id` = 1 AND BINARY `descricao` = BINARY LEFT(CONVERT(CONVERT(BINARY CONVERT('Pessoa Física' USING utf8mb4) USING latin1) USING utf8mb4), CHAR_LENGTH(`descricao`))
   AND BINARY `descricao` <> BINARY LEFT('Pessoa Física', CHAR_LENGTH(`descricao`));
UPDATE `clientes_tipos` SET `descricao` = 'Pessoa Jurídica' WHERE `id` = 2 AND BINARY `descricao` = BINARY LEFT(CONVERT(CONVERT(BINARY CONVERT('Pessoa Jurídica' USING utf8mb4) USING latin1) USING utf8mb4), CHAR_LENGTH(`descricao`))
   AND BINARY `descricao` <> BINARY LEFT('Pessoa Jurídica', CHAR_LENGTH(`descricao`));
UPDATE `sexos` SET `descricao` = 'Prefiro não informar' WHERE `id` = 3 AND BINARY `descricao` = BINARY LEFT(CONVERT(CONVERT(BINARY CONVERT('Prefiro não informar' USING utf8mb4) USING latin1) USING utf8mb4), CHAR_LENGTH(`descricao`))
   AND BINARY `descricao` <> BINARY LEFT('Prefiro não informar', CHAR_LENGTH(`descricao`));
UPDATE `meios_pagamentos` SET `legenda` = 'Cartão de Crédito' WHERE `id` = 2 AND BINARY `legenda` = BINARY LEFT(CONVERT(CONVERT(BINARY CONVERT('Cartão de Crédito' USING utf8mb4) USING latin1) USING utf8mb4), CHAR_LENGTH(`legenda`))
   AND BINARY `legenda` <> BINARY LEFT('Cartão de Crédito', CHAR_LENGTH(`legenda`));
UPDATE `meios_pagamentos` SET `legenda` = 'Cartão de Débito' WHERE `id` = 3 AND BINARY `legenda` = BINARY LEFT(CONVERT(CONVERT(BINARY CONVERT('Cartão de Débito' USING utf8mb4) USING latin1) USING utf8mb4), CHAR_LENGTH(`legenda`))
   AND BINARY `legenda` <> BINARY LEFT('Cartão de Débito', CHAR_LENGTH(`legenda`));
UPDATE `tipos_pdv` SET `descricao` = 'PDV Padrão' WHERE `id` = 1 AND BINARY `descricao` = BINARY LEFT(CONVERT(CONVERT(BINARY CONVERT('PDV Padrão' USING utf8mb4) USING latin1) USING utf8mb4), CHAR_LENGTH(`descricao`))
   AND BINARY `descricao` <> BINARY LEFT('PDV Padrão', CHAR_LENGTH(`descricao`));

-- Crediário (a prazo)
SET @crediario_quebrado = (SELECT MIN(`id`) FROM `meios_pagamentos` WHERE BINARY `legenda` = BINARY LEFT(CONVERT(CONVERT(BINARY CONVERT('Crediário (a prazo)' USING utf8mb4) USING latin1) USING utf8mb4), CHAR_LENGTH(`legenda`))
   AND BINARY `legenda` <> BINARY LEFT('Crediário (a prazo)', CHAR_LENGTH(`legenda`)));
SET @crediario_correto  = (SELECT MIN(`id`) FROM `meios_pagamentos` WHERE BINARY `legenda` = BINARY 'Crediário (a prazo)');

UPDATE `vendas` SET `id_meio_pagamento` = @crediario_correto
 WHERE @crediario_correto IS NOT NULL AND `id_meio_pagamento` = @crediario_quebrado;

-- crediario_recebimentos só existe a partir da migração 004: em bancos mais antigos
-- o comando é montado apenas se a tabela existir (citar a tabela daria erro).
SET @tem_recebimentos = (SELECT COUNT(*) FROM information_schema.TABLES
 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'crediario_recebimentos');
SET @sql_recebimentos = IF(@tem_recebimentos > 0 AND @crediario_correto IS NOT NULL AND @crediario_quebrado IS NOT NULL,
 CONCAT('UPDATE `crediario_recebimentos` SET `id_meio_pagamento` = ', @crediario_correto,
        ' WHERE `id_meio_pagamento` = ', @crediario_quebrado),
 'DO 0');
PREPARE stmt_recebimentos FROM @sql_recebimentos;
EXECUTE stmt_recebimentos;
DEALLOCATE PREPARE stmt_recebimentos;

DELETE FROM `meios_pagamentos`
 WHERE @crediario_correto IS NOT NULL AND `id` = @crediario_quebrado;

-- Sem linha correta ainda: basta corrigir o nome.
UPDATE `meios_pagamentos` SET `legenda` = 'Crediário (a prazo)'
 WHERE @crediario_correto IS NULL AND `id` = @crediario_quebrado;
