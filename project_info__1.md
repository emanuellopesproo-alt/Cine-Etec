# CineEtec — Codebase Overview

## Summary
CineEtec é um sistema PHP monolítico (vanilla, sem framework) para gerenciar sessões de cinema em uma escola (ETEC). Ele permite que alunos comprem ingressos com seleção de assentos via mapa visual, pagamento por Pix (copia-e-cola com QR Code dinâmico), e que administradores gerenciem sessões, confirmem pagamentos manualmente ou via webhook Pix, bloqueiem assentos e enviem notificações por WhatsApp (API da Meta ou links manuais).

---

## Architecture

### Architectural Pattern
**Monólito procedural com renderização server-side (SSR)** — cada arquivo `.php` é uma página standalone que inclui `config.php` (bootstrap) e `header.php`/`footer.php` (template). Não há MVC formal, roteamento por URL amigável ou framework HTTP.

### Tecnologia
- **PHP 8.2+** (declared strict_types), sem dependências externas (zero Composer). Uso intensivo de funções auxiliares globais.
- **MySQL / MariaDB** via PDO com exceções.
- **Vanilla JavaScript** (ES2020+) no front-end, sem bundlers ou frameworks.
- **CSS puro** (variáveis CSS, grid/flexbox, responsivo).

### Subsystems
1. **Bootstrap e configuração** — `config.php`: conexão com banco (dual local/hospedado), criação automática do schema e migrações ad-hoc (colunas adicionadas via `ALTER TABLE` se ausentes).
2. **Autenticação/autorização** — sessões PHP com cookie seguro, CSRF token por formulário, rate limiting de login (5 tentativas por email/IP em 15 min), primeiro usuário cadastrado vira admin com código de setup.
3. **Catálogo público** — `index.php` lista sessões ativas com vagas calculadas em tempo real.
4. **Checkout com seleção de assentos** — `comprar.php`: mapa de auditório dividido em blocos (A, B, C) com fileiras e bancos, Pix QR Code dinâmico gerado tanto no PHP (servidor) quanto no JS (cliente-side, para atualização em tempo real conforme seleção de assentos muda).
5. **Consulta de pedido por código** — `pedido.php`: lookup por código de acesso alfanumérico.
6. **Área admin modular** — `admin/index.php` com sidebar e sub-páginas carregadas via include (`sessoes.php`, `pagamentos.php`, `pedidos.php`, `mapa-assentos.php`, `whatsapp.php`). `admin.php` na raiz é uma versão standalone legada que duplica parcialmente a funcionalidade.
7. **Webhook Pix** — `pix-webhook.php`: endpoint para confirmação automática de pagamento (aceita JSON ou POST form).
8. **WhatsApp API** — integração com Graph API da Meta para envio programático; fallback para links `wa.me`.

### Entry Points
- Público: `index.php` (catálogo), `comprar.php?sessao=ID` (checkout), `pedido.php?codigo=...` (consulta), `login.php`, `cadastro.php`
- Admin: `admin/index.php?acao=...` ou `admin.php` (legado)
- Webhook: `pix-webhook.php` (requisição POST externa)
- Logout: `logout.php` (destrói sessão e redireciona)

---

## Directory Structure
```
c:\xampp\htdocs\
├── config.php               — Bootstrap: DB, sessão, CSRF, helpers globais, schema migration
├── index.php                — Catálogo público de sessões
├── comprar.php              — Checkout: seleção de assentos + Pix
├── pedido.php               — Consulta de pedido por código de acesso
├── login.php                — Login (com rate limiting)
├── cadastro.php             — Cadastro do primeiro admin (com setup code)
├── logout.php               — Destruição de sessão
├── meus-ingressos.php       — Histórico de pedidos do usuário logado
├── pix-webhook.php          — Endpoint de confirmação automática Pix
├── admin.php                — Painel admin standalone (legado, funcionalidade duplicada)
├── header.php               — Template HTML <head> + topbar + flash messages
├── footer.php               — Fechamento de </main> + footer + </body></html>
├── style.css                — CSS completo (~1000 linhas, variáveis, responsivo)
├── app.js                   — JavaScript vanilla: seleção de assentos, Pix dinâmico, admin AJAX
├── cine.sql                 — Dump completo do banco (schema + dados de exemplo)
├── cine (1).sql             — Dump secundário
├── if0_41772938_cine.sql    — Dump do InfinityFree (hospedagem)
└── admin/
    ├── index.php            — Roteador admin com sidebar (6 abas)
    ├── sessoes.php          — CRUD de sessões/filmes
    ├── pagamentos.php       — Verificação de pagamentos pendentes + alteração de status
    ├── pedidos.php          — Listagem de pedidos com filtros
    ├── mapa-assentos.php    — Mapa visual interativo com bloqueio/desbloqueio
    └── whatsapp.php         — Envio de mensagens WhatsApp (API + links)
```

---

## Key Abstractions

### `config.php` — Bootstrap Global
- **File**: `config.php` (linha 1)
- **Responsibility**: Tudo que precisa existir antes de qualquer página: conexão PDO, schema auto-criado, migrações de colunas, funções helpers globais, segurança de sessão.
- **Key behavior**: Tenta conectar primeiro no banco local (com `auto_create=true` para criar o database automaticamente), depois no hospedado. Se ambos falharem, renderiza uma página de erro amigável.
- **Schema migration**: `ensure_app_schema()` cria tabelas se não existirem e adiciona colunas via `ALTER TABLE` individualmente (verifica existência com `INFORMATION_SCHEMA`). Isso é uma migração "self-healing" — qualquer coluna faltante é adicionada em runtime.
- **Used by**: Todo arquivo `.php` do projeto.

### `db()` — Conexão Singleton com Fail-Fast
- **File**: `config.php` (linha ~60)
- **Responsibility**: Retorna a instância PDO global ou morre com HTML de erro amigável se o banco estiver offline.
- **Non-obvious**: A mensagem de erro inclui o último erro de conexão (label + mensagem) para debug.

### Assentos (Sala Física)
- **File**: `config.php` (constantes `SEAT_BLOCK_ROWS`, `SEAT_COLUMNS_PER_ROW`)
- **Config**: Bloco A: 16 fileiras, B: 16, C: 17 (total 49 fileiras × 5 bancos = 245 assentos)
- **Funções relevantes**: `assentos_sala()`, `assentos_por_bloco()`, `assento_info()`, `assento_label()`, `assento_descricao()`
- **Mapeamento**: Cada assento tem número sequencial (001–245), bloco (A/B/C), fileira e posição do banco.
- **Capacidade por sessão**: `capacidade_sessao()` limita ao mínimo entre o cadastrado e `total_assentos_sala()`.

### Pix — Geração de Payload e QR Code
- **File**: `config.php` (funções `pix_payload()`, `pix_crc16()`, `pix_qr_url()`)
- **Responsibility**: Gerar o payload EMV-QRCPS do Pix (BR Code) seguindo o padrão do Banco Central.
- **Non-obvious**: O payload é **duplicado em JavaScript** (`app.js`, função `pixPayload()`) para que o QR Code e o código copia-e-cola sejam atualizados em tempo real no cliente conforme o usuário seleciona/deseleciona assentos, sem round-trip ao servidor. O PHP gera o payload inicial e o JS o recalcula via `refresh()`.
- **TXID**: Usa o `codigo_acesso` do pedido como identificador único da transação Pix.

### Sessão e Autenticação
- **File**: `config.php` (funções `current_user()`, `require_login()`, `require_admin()`)
- **Session config**: Nome `cineetec_session`, cookie seguro em HTTPS, strict mode, HTTP-only, SameSite Lax.
- **Rate limiting**: `login_blocked()` bloqueia após 5 tentativas incorretas do mesmo email+IP em 15 minutos. A tabela `login_tentativas` é limpa de registros antigos (>1 dia) a cada tentativa.

### Admin Router
- **File**: `admin/index.php`
- **Pattern**: Roteador baseado em query string `?acao=`. Cada aba carrega um sub-arquivo via `include`. Dados compartilhados (sessões, pedidos) são carregados no index e passados implicitamente via escopo global.
- **Non-obvious**: Existe um `admin.php` na raiz que é uma versão standalone anterior com a mesma funcionalidade. O `admin/index.php` é a versão refatorada com sidebar e sub-páginas modulares.

---

## Data Flow

### Fluxo Principal: Compra de Ingresso
1. Usuário acessa `index.php` → query lista sessões ativas com vagas calculadas (`capacidade - SUM(quantidade WHERE status='pago')`).
2. Clica "Escolher assento" → `comprar.php?sessao=ID` carrega a sessão com `FOR UPDATE` implícito (só no POST).
3. Cliente vê mapa de auditório (`assentos_por_bloco()`) com assentos indisponíveis marcados (`assentos_indisponiveis()` cruza `pedido_assentos` pagos + `assentos_bloqueados`).
4. Usuário seleciona assentos → JavaScript recalcula total e QR Code Pix localmente.
5. Usuário preenche nome, telefone, curso, ano, referência Pix e confirma que pagou.
6. **POST para `comprar.php`**:
   - Verifica CSRF
   - Valida campos (nome ≥3 chars, telefone válido, curso/ano do enum, ≥1 assento)
   - **Transação começa**: lock otimista na sessão (`SELECT ... FOR UPDATE`)
   - Re-verifica vagas e conflitos de assentos (pagos + bloqueados)
   - Insere em `pedidos_ingresso` (status `pendente`) + `pedido_assentos`
   - **Commit**
   - Redireciona para `pedido.php?codigo=...`
7. Usuário vê status "Aguardando confirmação" com código de acesso.

### Fluxo Admin: Confirmação de Pagamento
1. Admin acessa `admin/index.php?acao=pagamentos` → vê lista de pendentes.
2. Clica "Confirmar pagamento" → POST com `acao=alterar_status&status=pago`:
   - **Transação começa**: lock no pedido (`SELECT ... FOR UPDATE`) + lock na sessão
   - Verifica vagas (soma de pagos existentes + quantidade do pedido ≤ capacidade)
   - Verifica conflitos de assentos (assentos já pagos em outros pedidos)
   - Verifica assentos bloqueados
   - **Atualiza status para `pago`**
   - **Commit**
3. Opcional: envia WhatsApp via API ou link manual.

### Fluxo Automático: Webhook Pix
1. Serviço externo (ex: efipay, mercadopago) faz POST para `pix-webhook.php`.
2. Valida token (`X-CineEtec-Token` ou `POST token`).
3. Extrai TXID e status do payload JSON (flexível: `txid`, `pix_txid`, `codigo_acesso`, `reference`).
4. Considera pago se status ∈ `[pago, paid, confirmed, ...]` OU se `endToEndId` não vazio.
5. Localiza pedido por `pix_txid` ou `codigo_acesso`.
6. Mesmas verificações transacionais do admin (vagas, conflitos, bloqueios).
7. Atualiza status, atualiza `pix_codigo` com `endToEndId`.
8. Responde JSON 200.

---

## Non-Obvious Behaviors & Design Decisions

### Dupla implementação admin (admin.php vs admin/index.php)
Existem **dois arquivos** que implementam o painel admin: `admin.php` (raiz) e `admin/index.php` (subdiretório). Ambos contêm CRUD de sessões, listagem de pedidos e verificação de pagamentos. O `admin/index.php` é mais recente e modular (com sidebar e sub-includes), enquanto `admin.php` é standalone. **Isso é um risco**: alterações precisam ser feitas em ambos ou um deles fica desatualizado. O `admin.php` legado não tem mapa de assentos nem WhatsApp.

### Migrações "self-healing" em runtime
O schema do banco é criado/atualizado **toda vez que uma página carrega** (`ensure_app_schema()`). Não há migration tool. Colunas são adicionadas com `ALTER TABLE ADD` se `INFORMATION_SCHEMA` indicar ausência. Isso significa:
- ✅ Deploy simples (sobe o código, recarrega a página)
- ❌ Performance: consultas ao `INFORMATION_SCHEMA` a cada request (mitigado por `static $ensured`)
- ❌ Rollback impossível
- ❌ Schema só cresce (nunca remove colunas obsoletas)

### Dupla implementação do Pix (PHP + JS)
O payload Pix EMV-QRCPS é implementado **duas vezes** — em PHP (`pix_payload()`, `pix_crc16()`) e em JavaScript (`app.js`). A razão: o PHP gera o payload inicial, mas o JS precisa recalcular o valor total conforme o usuário seleciona/deseleciona assentos dinamicamente. Qualquer mudança no algoritmo de geração (ex: adicionar campos do BR Code) precisa ser feita em **dois lugares**.

### Bloqueio de assentos como entidade separada
Assentos bloqueados (`assentos_bloqueados`) são uma tabela separada dos pedidos, com `INSERT IGNORE` para evitar duplicatas. Eles são tratados como indisponíveis em todas as consultas de ocupação, mas **não consomem vagas do cálculo de capacidade** diretamente — a função `vagas_disponiveis()` subtrai bloqueados do total.

### Capacidade por sessão flexível
Cada sessão tem `capacidade` própria (padrão 245, herdado de `total_assentos_sala()`). Assentos acima da capacidade da sessão são tratados como indisponíveis no mapa. Isso permite sessões com menos lugares que o total físico da sala.

### Transações com SELECT ... FOR UPDATE
Todas as operações de alteração de status de pedido usam **bloqueio pessimista** (`SELECT ... FOR UPDATE`) no registro do pedido e na sessão correspondente, dentro de transações explícitas. Isso previne race conditions na confirmação simultânea de pagamentos que disputam os mesmos assentos.

### CSRF em todos os formulários POST
Todo formulário que altera estado inclui `csrf_field()` (token aleatório em sessão). A verificação (`verify_csrf()`) compara com `hash_equals` (timing-attack safe).

### Rate limiting de login customizado
Implementado manualmente com tabela `login_tentativas` (sem dependência de Redis/Memcached). Limpeza de registros antigos ocorre inline durante novas tentativas (não há cron job).

### WhatsApp com fallback
O sistema tenta enviar via Graph API da Meta. Se falhar ou se a API não estiver configurada, gera um link `https://wa.me/...` para envio manual. Os logs de envio são persistidos em `whatsapp_logs`.

### Admin AJAX (SPA-like dentro do admin)
O JavaScript em `app.js` (`initAdminAjax`) intercepta submissões de formulários no admin e faz fetch AJAX, substituindo apenas o conteúdo do `<main class="admin-content">` sem reload completo da página. A barra lateral permanece intacta. Isso é feito via `replaceMainContent()` que faz parse do HTML retornado e troca o innerHTML.

### Assentos como array de checkboxes
No checkout, cada assento é um `<input type="checkbox" name="assentos[]">` dentro de um `<label>`. O PHP recebe como array. No admin (mapa-assentos), assentos são selecionados via clique em divs com estado gerenciado por JavaScript (`Set`), e enviados como string comma-separated que é splitada no submit.

### Primeiro usuário é admin com setup code
Quando a tabela `usuarios` está vazia, `cadastro.php` exige um código de setup (`ADMIN_SETUP_CODE` = `cineetec-316b82e4` definido em constante). Após o primeiro cadastro, a página redireciona para login. Usuários subsequentes seriam criados via... **não há interface para criar novos usuários** — apenas o primeiro admin é criável. Isso sugere que o sistema é single-admin por design, ou que novos admins são inseridos diretamente no banco.

---

## Module Reference

| File | Purpose |
|------|---------|
| `config.php` | Bootstrap global: DB connection, schema migration, session config, all helper functions (~1000 linhas) |
| `index.php` | Catálogo público de sessões ativas com cards de filmes |
| `comprar.php` | Checkout completo: mapa de assentos, formulário de comprador, Pix QR Code, transação de pedido |
| `pedido.php` | Consulta de status de pedido por código de acesso |
| `login.php` | Autenticação com rate limiting (5 tentativas/15min) |
| `cadastro.php` | Criação do primeiro admin (requer setup code) |
| `logout.php` | Destruição de sessão e redirect |
| `meus-ingressos.php` | Histórico de pedidos do usuário logado |
| `pix-webhook.php` | Endpoint para confirmação automática de pagamento Pix (POST) |
| `header.php` | HTML head, topbar com nav, flash messages |
| `footer.php` | Fechamento de main, footer, scripts |
| `style.css` | CSS completo: layout, cards, formulários, mapa de assentos, admin sidebar, responsivo |
| `app.js` | JS vanilla: Pix dinâmico, seleção de assentos no checkout, admin AJAX, mapa de assentos admin, copy-to-clipboard, confirm dialogs |
| `admin.php` | Painel admin standalone (legado: sessões + pedidos + verificação Pix) |
| `admin/index.php` | Roteador admin com sidebar e 6 abas modulares |
| `admin/sessoes.php` | CRUD de sessões/filmes com formulário de edição inline |
| `admin/pagamentos.php` | Verificação de pagamentos pendentes, confirmação/cancelamento com transações |
| `admin/pedidos.php` | Listagem de todos os pedidos com filtros (status, sessão, busca textual) |
| `admin/mapa-assentos.php` | Mapa visual de ocupação por sessão, bloqueio/desbloqueio de assentos, tooltips com dados do comprador |
| `admin/whatsapp.php` | Envio de mensagens via API Meta ou links wa.me, logs de envio |
| `cine.sql` | Dump MySQL com schema completo e dados de exemplo |

---

## Suggested Reading Order
1. **`config.php`** — Entenda o bootstrap, conexão DB, helpers globais e como o schema é gerenciado. É o coração do sistema.
2. **`index.php`** — Veja como as sessões são listadas e como vagas são calculadas.
3. **`comprar.php`** — O fluxo de compra completo: mapa de assentos, Pix, validação, transação.
4. **`admin/index.php` + `admin/pagamentos.php`** — Como o admin confirma pagamentos, o uso de `SELECT ... FOR UPDATE` e as verificações de conflito.
5. **`pix-webhook.php`** — Confirmação automática, flexibilidade de payload, mesmas verificações transacionais.
6. **`app.js`** — Entenda a dupla implementação do Pix, o admin AJAX e a interação do mapa de assentos.
