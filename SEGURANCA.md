# Notas de Segurança

Este documento registra as correções de segurança aplicadas e as decisões de
tradeoff conscientemente aceitas. Mantenha-o atualizado a cada leva de hardening.

## Correções aplicadas

### Crítico / Alto (PR #15)
- Isolamento multi-empresa em `PerfilAcessoRule` e nos controllers de usuário,
  cliente e endereço (bloqueio de IDOR entre empresas).
- Eliminação de SQL injection em repositórios e models de relatório/fluxo de caixa
  (uso de prepared statements e casts inteiros).
- Upload seguro: detecção de MIME via `finfo`, whitelist de extensões no servidor,
  nome de arquivo aleatório.
- Throttle de força bruta no login (`login_tentativas`), bloqueio de usuário inativo
  e `Session::regenerate()` em login/reset.
- Escape de saída (`e()`) nas views para mitigar XSS.
- Bloqueio de acesso HTTP ao diretório `/vendor`.
- Cookie de sessão com `SameSite=Strict`, `Secure` condicional e `use_strict_mode`.

### Médio / Baixo (esta leva)
- Cabeçalhos de segurança no `index.php`: `X-Content-Type-Options: nosniff`,
  `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy`, `Permissions-Policy`,
  `Content-Security-Policy: frame-ancestors 'self'` e HSTS (apenas em HTTPS).
- Remoção de `X-Powered-By` (runtime) e `expose_php = Off` (php.ini).
- `ServerTokens Prod` / `ServerSignature Off` no Apache (requer rebuild da imagem
  para o header `Server` deixar de expor a versão).
- Códigos HTTP corretos: `404` para rota inexistente e `405` para método inválido.
- Token de redefinição de senha agora usa `random_bytes(32)` e expira em 60 min,
  com validação da janela feita no MySQL (`NOW() - INTERVAL`) para evitar desvio de
  fuso; o token é apagado quando inválido/expirado.
- Cookie "remember-me": token aleatório (`random_bytes`), armazenado no banco apenas
  como hash (`base64(sha256(raw))`); cookie com `HttpOnly`, `SameSite=Lax` e `Secure`
  condicional; auto-login bloqueado para usuário desativado e `Session::regenerate()`
  na reconexão.
- Remoção de cópias mortas e não referenciadas: `App/UploadService/UploadFiles.php`
  e `App/LoginRemeber/LoginRemeber.php` (apenas as variantes em `App\Services\...`
  são usadas).

## Tradeoffs aceitos

### Enumeração de e-mail em `login/caixasPorEmail`
O endpoint que lista os caixas disponíveis a partir do e-mail do vendedor permite,
em tese, inferir se um e-mail existe no sistema. **Decisão: aceito como tradeoff.**

- É intrínseco ao fluxo de login do vendedor (ele precisa escolher o caixa pelo
  e-mail antes de autenticar), então não há como ocultar a existência do e-mail sem
  quebrar a experiência pretendida do PDV.
- O impacto é baixo: não expõe senha, não autentica e o acesso já está mitigado pelo
  throttle de força bruta aplicado no login.
- Mitigação possível no futuro, se o risco mudar: rate-limit por IP no endpoint de
  listagem e mensagem genérica quando o e-mail não tiver caixas.
