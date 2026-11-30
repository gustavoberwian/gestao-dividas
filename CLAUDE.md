# CLAUDE.md

Contexto do projeto para o Claude Code. Responder sempre em português do Brasil.

## O que é
Sistema web de controle de dívidas e cartões de crédito — **Trabalho de Conclusão de Curso** (TCC).
O repositório é **público**: nunca colocar senha, chave, IP ou dado pessoal no código ou nos docs.

- Saldo devedor mês a mês: `SD = SD_anterior × (1 + i) − P`, arredondando a 2 casas a cada mês.
  `P` = soma das parcelas **pagas** com `data_vencimento` no mês. Parcela pendente não altera o saldo.
- **Renda Livre Real** (dashboard) = `renda_mensal − faturas em aberto − parcelas pendentes de dívidas no mês`.
  Não entram: parcelas ligadas a fatura (evita dupla contagem), faturas pagas, parcelas pagas,
  parcelas de outro mês.

## Stack
PHP 8.2+ (dev usa 8.3), Laravel 12, Jetstream 5 (Livewire, sem Teams) + Fortify/Sanctum,
PostgreSQL 16, template **Vuexy (Bootstrap 5)** com Vite e Yarn. **Não há Tailwind** (foi removido;
as telas do Jetstream foram adaptadas ao layout do Vuexy). PHPUnit para testes.

## Estrutura principal
- `app/Services/AmortizacaoService.php` — `calcularSaldoDevedor()` e `recalcularAPartirDe()`
  (recálculo em cascata ao criar/editar/excluir taxa ou parcela). Grava
  `HistoricoJuros.saldo_devedor_calculado` e o cache `Divida.saldo_devedor_atual`.
- Models: `User` (`renda_mensal`), `Divida`, `Parcela`, `HistoricoJuros`, `CartaoCredito`, `Fatura`.
- Controllers em `app/Http/Controllers` (Dashboard, Divida, Parcela, HistoricoJuros, CartaoCredito,
  Fatura, Perfil). Rotas em `routes/web.php`, com `scopeBindings` nas rotas aninhadas.
- `app/Policies/*` — isolamento entre usuários (um usuário nunca vê dados de outro).
- `app/Support/NumeroBr.php` — converte valores digitados na tela.
- Views em `resources/views/content/...`; componentes em `resources/views/components`
  (`campo`, `modal-form`, `acao`, `situacao`, `error-page`). Telas de erro em `resources/views/errors`.

## Convenções
- Valores monetários e taxas são `decimal`/`numeric` no banco; **nunca usar float** no cálculo.
- Formulários recebem os valores **como digitados na tela**: dinheiro `"R$ 1.000,00"`, taxa em
  percentual `"1,5"` (gravada como fração `0.0150`). Cada modal envia um campo oculto `_form`.
- E-mail é salvo em minúsculas (login não diferencia maiúsculas).
- Exclusões usam confirmação (sweetalert2); FKs com `cascadeOnDelete`.
- Requisitos referenciados como RF001–RF011 / RNF; cenários de teste C1–C6 (ver `SPEC_TESTES.md`).
- **Não alterar regras de negócio sem pedido explícito.** Não commitar sem o usuário pedir.

## Testes
- `php artisan test` — usa o banco **separado** `gestao_dividas_test` (config em `.env.testing`,
  não versionado). Nunca rodar testes contra o banco de desenvolvimento.
- `RefreshDatabase`, datas fixas com `Carbon::setTestNow`, dinheiro com `assertEqualsWithDelta(..., 0.01)`.
- Estado em 2026-11-22: 232 passam, 7 pulados (recursos do Jetstream desativados).

## Bancos
- `gestao_dividas` — desenvolvimento.
- `gestao_dividas_test` — testes automatizados.
- `gestao_dividas_coleta` — coleta de dados com participantes (APP_ENV=production, APP_DEBUG=false).
- **Antes de qualquer `migrate`, fazer backup:**
  `pg_dump -h 127.0.0.1 -U <usuario> -Fc -f ~/backups/<banco>_$(date +%Y%m%d_%H%M).dump <banco>`

## Coleta de dados da pesquisa
- `database/seeders/ContasColetaSeeder.php` cria `teste01@exemplo.com` … `teste10@exemplo.com`,
  sem renda, dívidas ou cartões. Senha vem de `COLETA_SENHA` no `.env` (`config/coleta.php`),
  mínimo 8 caracteres; sem ela o seeder aborta. Só roda no banco `gestao_dividas_coleta`
  (ou em testes) e é idempotente (não apaga conta existente). **Rodar só quando o usuário mandar:**
  `php artisan db:seed --class=ContasColetaSeeder --force`
- Roteiro de tarefas T1–T6: T1 renda → T2 dívida → T3 parcela, marcar paga, taxa "1,5" →
  T4 saldo/relatório → T5 cartão e fatura → T6 Renda Livre Real. Testes:
  `tests/Feature/RoteiroColetaT1T6Test.php` e `tests/Feature/FluxoCompletoC1Test.php`.
- `tests/Feature/TelasErroProducaoTest.php` garante que, em produção sem debug, as telas de erro
  não vazam mensagem, classe, SQL, caminho ou stack trace.

## Pendências conhecidas
- **Roteiro T6:** com renda 5.000, dívida 10.000, parcela de 1.000 paga, taxa 1,5% e fatura 1.200,
  os resultados são saldo **9.150,00**, juros **150,00** e Renda Livre Real **3.800,00** (não 3.000,00).
  3.000,00 só sai se houver mais R$ 800,00 de parcela de dívida **pendente** no mês. O pesquisador
  precisa decidir: acrescentar esse passo ao roteiro ou mudar o valor esperado para 3.800,00.
- `DemoSeeder` ainda tem a senha escrita no código (e no README/`DemoSeederTest`); avaliar mover
  para variável de ambiente como no `ContasColetaSeeder`.

## Documentos
`SPEC.md`, `SPEC_AJUSTES.md`, `SPEC_AJUSTES_2.md`, `SPEC_TESTES.md` (pedidos e cenários),
`RELATORIO_VERIFICACAO.md`, `docs/relatorio_tcc.md`, `docs/resultado_cenarios.md`.
