# Analytics Lite

Analytics web self-hosted, com foco em privacidade, para sites pequenos e conjuntos
de microsites. Roda com PHP e MySQL puros, sem exigir Node.js, Docker, Redis,
daemons em segundo plano, triggers, stored procedures ou serviços externos de
rastreamento.

O document root público é `public/`. Configuração, código da aplicação, arquivos
de banco, scripts CLI e armazenamento de runtime ficam fora da raiz pública.

## Funcionalidades

- Rastreador sem cookies, sem `localStorage` e sem identificador permanente no navegador.
- Visitantes e sessões aproximados, derivados no servidor com HMACs rotativos diários.
- Lista de permissões por `site_key` e hostnames autorizados, incluindo hosts com curinga.
- Dashboard global e por site com pageviews, visitantes, sessões, eventos, referrers,
  campanhas, dispositivos, navegadores, sistemas operacionais, idiomas e tamanhos de tela.
- Exportação CSV com proteção contra fórmulas maliciosas em planilhas.
- Ferramentas CLI para migrations, dados de exemplo, importação em lote de sites,
  agregação, limpeza e criação de usuário administrador.
- Rate limit baseado em arquivos e locks de cron compatíveis com hospedagem compartilhada.

## Requisitos

- PHP 8.2+ com `pdo_mysql`, `json`, `hash` e `mbstring`.
- MySQL 8 ou MariaDB/InnoDB compatível.
- Apache com `mod_rewrite`; `mod_headers` é recomendado.
- Acesso a cron para jobs de agregação e limpeza.
- Composer é opcional. A aplicação inclui um autoloader PSR-4 de fallback.

## Estrutura de Diretórios

```text
app/                 Código da aplicação e views PHP
bin/                 Ferramentas CLI
config/              Exemplos de configuração
database/            Migrations, schema e CSV de sites de exemplo
public/              Document root web
storage/             Cache, logs e locks de runtime
tests/run.php        Test runner sem dependências
```

## Início Rápido

1. Copie `config/config.example.php` para `config/config.php`.
2. Defina as credenciais do banco e `app.base_url` em `config/config.php`.
3. Gere um segredo privado para os hashes:

   ```sh
   php -r "echo bin2hex(random_bytes(32));"
   ```

4. Aponte o document root do servidor web para `public/`.
5. Execute as migrations:

   ```sh
   php bin/migrate.php
   ```

6. Crie um usuário administrador:

   ```sh
   php bin/create-user.php admin@example.com "Admin"
   ```

7. Opcionalmente, carregue dados de exemplo:

   ```sh
   php bin/seed.php
   php bin/aggregate.php
   ```

8. Configure os jobs de cron usando `config/crontab.example`.

Para uma checklist de deploy, veja `INSTALL-SHARED-HOSTING.md`.

## Snippet do Rastreador

Cadastre um site no dashboard e adicione o snippet à página rastreada:

```html
<script defer src="https://analytics.example.com/tracker.js" data-site="marketing-site"></script>
```

Eventos personalizados:

```js
AnalyticsLite.trackEvent('cta_click', { label: 'signup', value: 'hero' });
```

O rastreador envia apenas uma carga pequena e permitida por allow-list. Fragmentos de
URL são removidos, parâmetros de query são ignorados por padrão exceto campos UTM, e
referrers são normalizados para host mais caminho.

## Modelo de Privacidade

O rastreador padrão não cria cookies, não usa armazenamento do navegador e não atribui
um ID permanente ao visitante. O servidor deriva hashes diários aproximados de visitante
e sessão a partir de:

- um `hash_secret` privado;
- o id do site;
- a data atual;
- um prefixo de IP anonimizado;
- uma string de User-Agent normalizada.

O endereço IP bruto não é armazenado. Contagens de visitantes e sessões são estimativas
por design. Hits e eventos brutos são retidos por `raw_retention_days`; tabelas diárias
agregadas podem ser mantidas no longo prazo.

## CLI

```sh
php bin/migrate.php
php bin/migrate.php --fresh
php bin/create-user.php admin@example.com "Admin"
php bin/import-sites.php database/sample-sites.csv
php bin/import-sites.php --generate=1000 --host-tpl="{key}.example.com"
php bin/aggregate.php
php bin/cleanup.php
php tests/run.php
```

## Higiene Para Repositório Público

Não comite `config/config.php`, arquivos de configuração locais, `vendor/`, logs de
runtime, locks, cache, dumps de banco ou arquivos de deploy. O `.gitignore` incluído
está configurado para esse fluxo.

## Segurança

Revise `SECURITY.md` antes de usar em produção. O dashboard usa hashing de senhas,
limite de tentativas de login, tokens CSRF, cookies de sessão endurecidos, cabeçalhos
restritivos, prepared statements, escape de saída e logs privados em arquivo.
