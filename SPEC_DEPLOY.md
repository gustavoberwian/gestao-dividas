# Deploy na VPS (coleta de dados da pesquisa)

> Brief para o Claude Code CLI **rodando na VPS** (Ubuntu 24.04), como usuário comum com `sudo`
> (nunca root). Antes de cada comando que altera o sistema, diga o que vai fazer.
> O servidor só terá **dados fictícios**. Não registre senhas, chaves ou tokens em nenhum arquivo
> versionado nem em saída de comando.

## Dados que o autor informa (peça antes de começar)

- Domínio ou subdomínio já apontando (registro A) para o IP da VPS: `DOMINIO`
- Repositório: `https://github.com/gustavoberwian/gestao-dividas` (público, branch `main`)
- Senha do banco de produção: o autor digita no `.env`; **você não a escreve em lugar nenhum**.

## 1. Sistema e segurança

1. `apt update && apt upgrade`; fuso `America/Sao_Paulo` (`timedatectl`).
2. Firewall `ufw`: liberar apenas 22 (ssh), 80 e 443.
3. SSH só por chave (confirme que a chave do autor funciona **antes** de desativar a senha).
4. `unattended-upgrades` ativado. (`fail2ban` é opcional.)
5. Swap de 2 GB se a VPS tiver até 2 GB de RAM.

## 2. Pilha

- PHP 8.3 com `php-fpm` e extensões: `pgsql`, `mbstring`, `xml`, `curl`, `zip`, `bcmath`, `intl`, `gd`.
- PostgreSQL 16 (ou o disponível no Ubuntu 24.04), ouvindo só em `localhost`.
- Nginx, Composer e Git.
- Node + Yarn **somente se** a RAM permitir o `yarn build`; caso contrário, o autor envia a pasta
  `public/build` já compilada (do WSL) por `rsync`/`scp`.

## 3. Banco

- Criar o usuário `gestao` e o banco `gestao_dividas_coleta` (dono: `gestao`). O autor define a senha.
- **Não criar** o banco `_test` na produção e **não rodar `php artisan test` aqui**
  (o `TestCase` aborta fora de bancos `_test`, mas a regra é: testes só no WSL).

## 4. Aplicação

1. Clonar em `/var/www/gestao-dividas`; proprietário `deploy:www-data`.
2. `composer install --no-dev --optimize-autoloader`.
3. `.env` de produção, criado a partir do `.env.example`:
   - `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://DOMINIO`
   - `APP_LOCALE=pt_BR`, `APP_TIMEZONE=America/Sao_Paulo`
   - `DB_CONNECTION=pgsql`, `DB_DATABASE=gestao_dividas_coleta`, `DB_USERNAME=gestao`, senha digitada pelo autor
   - `MAIL_MAILER=log` (a pesquisa não envia e-mail; a recuperação de senha não faz parte das tarefas)
   - `SESSION_SECURE_COOKIE=true`
   - `php artisan key:generate`
4. `.env` com permissão `640`; confirmar que não está no Git.
5. `php artisan migrate --force`
6. `php artisan db:seed --class=ContasColetaSeeder --force` (10 contas fictícias).
   **Não rodar o `DemoSeeder` nem o `DatabaseSeeder`.**
7. `php artisan storage:link`; permissões de `storage` e `bootstrap/cache` para o `www-data`.
8. `php artisan config:cache && php artisan route:cache && php artisan view:cache`
   (repetir depois de qualquer mudança no `.env`).
9. Se a RAM não permitir o build, receber `public/build` do autor.

## 5. Nginx e HTTPS

- Server block para `DOMINIO`, raiz `/var/www/gestao-dividas/public`, `index index.php`,
  `try_files $uri $uri/ /index.php?$query_string`, `fastcgi_pass` para o socket do php-fpm,
  negar acesso a arquivos ocultos (exceto `.well-known`), `client_max_body_size 5m`.
- Certificado Let's Encrypt (`certbot --nginx`), com redirecionamento 80 → 443.
- Cabeçalhos: `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy`.

## 6. Verificação (mostrar a saída de cada item)

1. `curl -I https://DOMINIO/login` → 200 e HTTPS válido.
2. `curl -I https://DOMINIO/.env` → 404 ou 403 (nunca o conteúdo).
3. Provocar um erro (`/rota-que-nao-existe`) → página de erro amigável, **sem** stack trace.
4. Login com `teste01@exemplo.com` e fluxo T1 a T6 pelo navegador: saldo devedor **9.150,00**,
   juros do mês **150,00**, Renda Livre Real **3.000,00**. Depois **limpar os dados da conta teste01**
   (ou recriar o banco com migrate:fresh + seeder) para os participantes começarem do zero.
5. `systemctl status nginx php8.3-fpm postgresql` → todos ativos e habilitados no boot.

## 7. Operação durante a coleta

- Backup diário: `pg_dump` em `/var/backups/gestao/` (cron às 03:00), mantendo 7 dias.
- Dias de coleta: acompanhar `storage/logs/laravel.log` e `/var/log/nginx/error.log`.
- Depois da coleta (05/12): exportar as respostas, fazer um último dump e **desligar** o site
  ou a VPS. Dados fictícios, mas as contas de teste não devem ficar abertas.

## 8. Registrar para o artigo (seção de implantação)

Produzir `docs/implantacao.md` com: provedor e configuração (vCPU, RAM, SO), versões instaladas
(`php -v`, `psql --version`, `nginx -v`), passos executados, tempo gasto e problemas encontrados
com a causa. **Sem senhas, chaves, IPs privados ou o conteúdo do `.env`.**
