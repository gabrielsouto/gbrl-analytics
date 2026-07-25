# Checklist de segurança — Analytics Lite

Marque cada item ao instalar/revisar. A implementação de referência já cobre todos
estes pontos; a lista serve para auditoria e para não regredir em mudanças futuras.

## Autenticação e sessão
- [x] Senhas com `password_hash()` (bcrypt) e verificação com `password_verify()`.
- [x] Re-hash automático quando o custo/algoritmo muda (`password_needs_rehash`).
- [x] Proteção contra força bruta: lockout por prefixo de IP anonimizado
      (`analytics_login_attempts`, padrão 5 tentativas / 15 min).
- [x] Mitigação de enumeração de usuários (verificação "dummy" com tempo constante).
- [x] Sessão PHP endurecida: `use_strict_mode`, `use_only_cookies`.
- [x] Cookie de sessão `HttpOnly`, `Secure` (produção) e `SameSite=Strict`.
- [x] Regeneração do ID de sessão no login e periodicamente (a cada 20 min).
- [x] Logout destrói a sessão e o cookie.

## CSRF / cabeçalhos
- [x] Token CSRF sincronizado em **todas** as requisições POST (`hash_equals`).
- [x] `Content-Security-Policy` restrito: `default-src 'self'`, `script-src 'self'`,
      `object-src 'none'`, `frame-ancestors 'none'` (sem inline JS/CSS).
- [x] `X-Frame-Options: DENY` + `frame-ancestors 'none'` (anti-clickjacking).
- [x] `X-Content-Type-Options: nosniff`.
- [x] `Referrer-Policy: strict-origin-when-cross-origin`.
- [x] `Strict-Transport-Security` (ativar após confirmar HTTPS).

## Injeção e validação
- [x] **PDO + prepared statements** em 100% das queries (sem concatenação de valores).
- [x] Identificadores de tabela nunca vêm de entrada do usuário.
- [x] Validação e *cap* de tamanho de URL, título, referrer, UTMs, evento, idioma, tela.
- [x] Escape de saída no dashboard via `View::e()` (`htmlspecialchars`, `ENT_QUOTES`).
- [x] Proteção contra **CSV injection** (prefixo `'` em células iniciando com `= + - @`).
- [x] JSON do gráfico embutido com flags `JSON_HEX_*` (não quebra o HTML).

## Coleta (`collect.php`)
- [x] Apenas `POST`; corpo limitado **antes** de parsear (padrão 8 KB).
- [x] `Content-Type` restrito a `application/json`/`text/plain`.
- [x] Autorização combinada: `site_key` existe **e** está ativo **e** `hostname`
      autorizado; `Origin` (quando presente) também precisa ser autorizado.
- [x] Não confia apenas no header `Origin` (pode estar ausente/spoofado).
- [x] CORS reflete o `Origin` **somente** para hosts autorizados.
- [x] Rate limiting por prefixo de IP anonimizado (arquivo, sem Redis).
- [x] Detecção de bots conhecidos (armazenados, excluídos dos KPIs).
- [x] Respostas rápidas `204`; nunca vaza mensagens internas/credenciais.
- [x] Erros registrados em arquivo **fora** do diretório público.

## Privacidade / dados pessoais
- [x] Sem cookies, `localStorage`, fingerprint permanente ou ID entre dias.
- [x] IP **nunca** armazenado; só prefixo anonimizado alimenta hash/rate-limit.
- [x] IPv4 descarta o último octeto; IPv6 truncado para /48.
- [x] `visitor_day_hash`/`session_hash` via HMAC-SHA256 com chave secreta privada e data.
- [x] Logs sem IP completo, sem senhas, sem dados pessoais desnecessários.
- [x] Retenção de dados brutos de 30 dias (configurável); agregados anônimos permanecem.

## Arquivos e configuração
- [x] `config/config.php` **fora** do `document root` (`public/`).
- [x] Segredos via variáveis de ambiente ou arquivo privado (nunca no cliente).
- [x] `.htaccess` "deny all" em `config/`, `app/`, `database/`, `storage/`, `bin/`.
- [x] `public/.htaccess` com `Options -Indexes` e bloqueio de dotfiles.
- [x] `storage/` gravável; nada mais precisa de escrita.
- [x] `.gitignore` ignora `config/config.php`, `vendor/`, logs e locks.

## Operacional
- [x] Locks por arquivo evitam execuções concorrentes de cron.
- [x] `display_errors` desligado; `log_errors` ligado para arquivo privado.
- [x] Sem dependências externas obrigatórias (superfície de ataque mínima).

## Recomendações adicionais (opcional)
- [ ] Restringir o painel por IP no `.htaccess` do `public/` (se aplicável).
- [ ] 2FA no login (extensão futura).
- [ ] Rotacionar `hash_secret` apenas com plena ciência (reinicia a continuidade diária).
- [ ] Backups automatizados do banco com retenção externa.
