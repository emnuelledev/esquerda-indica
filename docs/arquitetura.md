# Arquitetura

Este guia explica como o Esquerda Indica funciona por dentro. A ideia é que alguém que saiba o básico de PHP consiga ler o código, entender por onde cada informação passa e fazer mudanças sem quebrar nada.

## Sumário

1. [Visão geral](#1-visão-geral)
2. [O caminho de uma requisição](#2-o-caminho-de-uma-requisição)
3. [Páginas e telas](#3-páginas-e-telas)
4. [Formulários: validar, guardar e redirecionar](#4-formulários-validar-guardar-e-redirecionar)
5. [Login, sessão e permissões](#5-login-sessão-e-permissões)
6. [Banco de dados](#6-banco-de-dados)
7. [Regras de negócio](#7-regras-de-negócio)
8. [Histórico e auditoria](#8-histórico-e-auditoria)
9. [App no celular (PWA)](#9-app-no-celular-pwa)
10. [Receitas](#10-receitas)
11. [Referência rápida de funções](#11-referência-rápida-de-funções)

## 1. Visão geral

O app é PHP puro, sem framework. Em vez de esconder o funcionamento atrás de classes e convenções, cada parte é um arquivo pequeno que faz uma coisa:

| Pasta | Papel | Analogia |
|---|---|---|
| `public/index.php` | Recebe todas as requisições e escolhe a página | A recepção |
| `app/bootstrap.php` | Carrega configuração, bibliotecas e sessão | Acender as luzes antes de abrir |
| `app/pages/` | Uma página por rota: valida, consulta e grava | O atendimento |
| `app/views/` | HTML de cada tela, mais o `layout.php` comum | A vitrine |
| `app/lib/` | Funções usadas por várias páginas | A caixa de ferramentas |
| `database/` | Estrutura do banco, dados iniciais e migrações | A planta da casa |
| `bin/` | Comandos de terminal: instalar, migrar, publicar | O manual de obra |

Só a pasta `public/` fica exposta na web. O resto (código, configuração, fotos de contas excluídas) não pode ser aberto pelo navegador.

## 2. O caminho de uma requisição

Exemplo: uma pessoa logada abre `/buscar?cidade=3136702`.

```mermaid
sequenceDiagram
    autonumber
    participant N as Navegador
    participant I as public/index.php
    participant B as app/bootstrap.php
    participant P as app/pages/buscar.php
    participant DB as MySQL
    participant V as app/views

    N->>I: GET /buscar?cidade=3136702
    I->>B: require (config, lib, sessão)
    I->>I: procura "/buscar" na tabela de rotas
    I->>P: require pages/buscar.php
    P->>P: exigir_login()
    P->>DB: consultas com parâmetros
    DB-->>P: linhas
    P->>V: render('buscar', [...])
    V-->>N: HTML da tela dentro do layout
```

O que acontece em cada passo:

1. **Servidor web.** O Nginx (ou o Apache) entrega arquivos que existem em `public/`, como CSS e imagens. Todo o resto vai para `public/index.php`.
2. **Bootstrap.** `app/bootstrap.php` lê `app/config.php`, define o fuso horário, carrega as bibliotecas de `app/lib/`, abre a sessão com cookie seguro e envia cabeçalhos de proteção (`X-Frame-Options`, `nosniff`, `Referrer-Policy`).
3. **Rota.** `public/index.php` tem um array `$rotas`. Rotas fixas são comparadas direto (`'/buscar' => 'buscar'`). Rotas com número usam expressão regular (`'#^/p/(\d+)$#' => 'perfil'`), e o número vira a variável `$param`.
4. **Proteções comuns.** Antes de chamar a página, todo `POST` passa por `csrf_verificar()`, e os dados de um formulário que voltou com erro são recarregados com `carregar_form_sessao()`.
5. **Página.** O arquivo de `app/pages/` faz o trabalho e termina chamando `render()`, `redirect()` ou `json_out()`. As três encerram a requisição.
6. **Erro inesperado.** Qualquer exceção é registrada no log do PHP. Com `'debug' => true` aparece na tela. Sem debug, a pessoa vê uma página amigável de erro.

## 3. Páginas e telas

A página decide **o que** mostrar. A tela decide **como** mostrar. Essa separação deixa as telas sem consultas ao banco e as páginas sem HTML.

```php
// app/pages/conta_solicitar.php (resumido)
$eu = exigir_login();

$pedidos = all('SELECT * FROM solicitacoes WHERE usuario_id = ? ORDER BY id DESC LIMIT 20', [$eu['id']]);

render('conta_solicitar', [
    'titulo'  => 'Solicitar alteração',   // título no topo e na aba do navegador
    'voltar'  => url('conta'),            // mostra a seta de voltar
    'aba'     => 'conta',                 // destaca a aba certa no menu de baixo
    'pedidos' => $pedidos,
]);
```

`render()` transforma cada chave do array em variável, gera o HTML de `app/views/conta_solicitar.php` e coloca o resultado dentro de `app/views/layout.php`. O layout cuida do topo, do menu de abas, das mensagens (`flash`) e do `<head>`.

Pedaços que se repetem em várias telas, como o cartão de um profissional, ficam em views próprias e são incluídos com `partial('item_profissional', [...])`.

Duas regras valem para toda tela:

- **Todo texto que vem do banco ou do usuário passa por `e()`**, que escapa o HTML. É o que impede que alguém injete código na página.
- **Links e arquivos usam `url()` e `asset()`**, para o app funcionar tanto na raiz do domínio quanto numa subpasta (`base_path` na configuração).

## 4. Formulários: validar, guardar e redirecionar

Todo formulário segue o padrão **Post, Redirect, Get**: o `POST` nunca devolve HTML direto. Ele grava e redireciona, ou guarda os erros e redireciona de volta. Assim, recarregar a página nunca envia o formulário duas vezes.

```mermaid
flowchart TD
    A[POST /conta/solicitar] --> B{csrf_verificar}
    B -->|token inválido| X[volta com aviso<br>de sessão expirada]
    B -->|ok| C{dados válidos?}
    C -->|não| D["guardar_form($_POST, $erros)"]
    D --> E[redirect para o formulário]
    E --> F["GET: a tela mostra old() e erro()"]
    C -->|sim| G[grava no banco + historico]
    G --> H["flash('sucesso', ...)"]
    H --> I[redirect para a próxima tela]
```

No código:

```php
if (is_post()) {
    $motivo = trim((string)($_POST['motivo'] ?? ''));
    if (mb_strlen($motivo) < 15) {
        guardar_form($_POST, ['motivo' => 'Explique em pelo menos 15 caracteres.']);
        redirect('conta/solicitar');
    }
    q('INSERT INTO solicitacoes (usuario_id, motivo) VALUES (?, ?)', [$eu['id'], $motivo]);
    historico((int)$eu['id'], label_usuario($eu), 'solicitacao', 'Pediu liberação para alterar o perfil');
    flash('sucesso', 'Pedido enviado. A administração vai analisar.');
    redirect('conta');
}
```

E na tela:

```php
<form method="post" action="<?= e(url('conta/solicitar')) ?>">
  <?= csrf_field() ?>
  <div class="campo<?= tem_erro('motivo') ?>">
    <textarea name="motivo"><?= e(old('motivo')) ?></textarea>
    <?= erro('motivo') ?>
  </div>
</form>
```

| Função | O que faz |
|---|---|
| `csrf_field()` | Campo escondido com o token da sessão. Obrigatório em todo `<form method="post">`. |
| `guardar_form($dados, $erros)` | Guarda o que foi digitado (menos senhas) e os erros na sessão, para a próxima tela. |
| `old('campo')` | Devolve o que a pessoa tinha digitado. |
| `erro('campo')` / `tem_erro('campo')` | Mostra a mensagem de erro e marca o campo em vermelho. |
| `flash('sucesso' \| 'erro', 'texto')` | Aviso que aparece uma única vez na próxima tela. |

Requisições feitas pelo JavaScript mandam o token no cabeçalho `X-CSRF-Token`, que `csrf_verificar()` também aceita.

## 5. Login, sessão e permissões

- A sessão guarda só o id da pessoa (`$_SESSION['uid']`). A cada requisição, `usuario_atual()` busca a conta no banco. Se ela foi bloqueada ou excluída, a sessão cai na hora.
- `exigir_login()` no início de uma página manda para `/entrar` quem não está logado e lembra para onde a pessoa queria ir.
- `exigir_admin()` responde **404** para quem não é administrador, em vez de 403, para não revelar que a página existe.
- No login e na troca de senha o id da sessão é trocado (`session_regenerate_id`), o que evita roubo de sessão.
- `login_bloqueado()` limita a 6 erros em 15 minutos, por IP e por e-mail (tabela `tentativas_login`).
- O cookie é `HttpOnly`, `SameSite=Lax` e `Secure` quando o site está em HTTPS, e dura 30 dias. Sem uso por `sessao_inatividade_dias` (padrão 14), a sessão acaba antes.
- A sessão guarda a `sessao_versao` da conta. `encerrar_sessoes($uid)` aumenta esse número e desconecta os outros aparelhos: é chamada ao trocar ou recuperar a senha, quando a administração define uma senha e no botão "Sair dos outros aparelhos".
- Com `cadastro_confirmar_email` ligado, a conta nasce com status `pendente`, não entra e não aparece nas buscas até confirmar o e-mail (`/confirmar-email?t=...`). A tela depois do cadastro é a mesma para e-mail novo e para e-mail já cadastrado, para não revelar quem faz parte da rede.
- `limite_consumir($acao, $chave, $max, $minutos)` limita requisições por ação (cadastro, novo link, recuperação de senha, envios na Comunidade). A chave (IP, e-mail ou conta) fica só como hash na tabela `limites_taxa`.
- `bin/limpeza.php` roda todo dia (agendado pelo `publicar.sh`) e aplica o prazo de retenção descrito em `app/lib/retencao.php`.

## 6. Banco de dados

### Acesso

Toda consulta passa por quatro funções de `app/lib/db.php`, sempre com `?` no lugar dos valores:

```php
$u      = one('SELECT * FROM usuarios WHERE id = ?', [$id]);          // uma linha ou null
$lista  = all('SELECT * FROM vagas WHERE status = ?', ['ativa']);     // várias linhas
$total  = val('SELECT COUNT(*) FROM usuarios');                       // um valor só
q('UPDATE usuarios SET status = ? WHERE id = ?', ['bloqueado', $id]); // executa
```

Quando várias gravações precisam acontecer juntas, use `transacao(function () { ... })`. Se algo falhar no meio, nada é gravado.

### Modelo

As tabelas principais e como se ligam:

```mermaid
erDiagram
    estados ||--o{ cidades : "tem"
    servicos |o--o{ usuarios : "tipo de serviço"
    cidades ||--o{ usuarios : "cidade principal"
    usuarios ||--o{ usuario_cidades : "também atende"
    cidades ||--o{ usuario_cidades : ""
    usuarios ||--o{ solicitacoes : "pede liberação"
    usuarios ||--o{ vagas : "anuncia"
    cidades ||--o{ vagas : "local"
    planos ||--o{ assinaturas : ""
    usuarios ||--o{ assinaturas : "assina"
    assinaturas |o--o{ pagamentos : ""
    usuarios |o--o{ historico : "sobre quem"

    usuarios {
        int id PK
        varchar email
        enum papel "usuario ou admin"
        enum status "ativo ou bloqueado"
        varchar responsavel
        varchar empresa
        char cnpj
        smallint servico_id FK
        int cidade_id FK
        enum atendimento "cidade, cidades, estado, brasil"
    }
    vagas {
        int id PK
        int usuario_id FK
        varchar titulo
        enum status "ativa, pausada, encerrada, removida"
        datetime expira_em
    }
    historico {
        bigint id PK
        int usuario_id
        enum autor_tipo "usuario, admin, sistema"
        varchar acao
        longtext dados "JSON com antes e depois"
    }
```

Tabelas de apoio que não aparecem no diagrama: `senha_tokens` (recuperação de senha, guardada só como hash), `tentativas_login`, `configuracoes` (chave e valor do painel) e `migracoes` (controle das mudanças já aplicadas).

### Migrações

O banco muda junto com o código, e cada mudança fica num arquivo numerado em `database/migracoes/`:

```
database/migracoes/
  0001_vagas_empresas_planos.sql
  0002_...                       ← a próxima mudança
```

`php bin/migrar.php` aplica, em ordem, só os arquivos que ainda não rodaram naquele banco, e anota cada um na tabela `migracoes`. Pode ser rodado quantas vezes for preciso. O `publicar.sh` chama esse comando sozinho em toda atualização, e o `instalar.php` aplica todas numa instalação nova.

> Nunca altere uma migração que já foi publicada. Se algo precisa mudar, crie uma nova. É assim que todas as instalações chegam ao mesmo banco.

## 7. Regras de negócio

Tudo o que decide "pode ou não pode" mora em `app/lib/regras.php`. Assim, a tela, a página e o painel sempre concordam:

| Função | Responde |
|---|---|
| `situacao_edicao($u)` | A pessoa pode editar o perfil agora? Se não, quando pode? |
| `cnpj_valido($cnpj)` | O CNPJ confere, incluindo o novo formato com letras? |
| `direito_vagas($u)` | Quantas vagas a empresa pode ter ativas, e por quê? |
| `situacao_vaga($v)` | A vaga está no ar, pausada, vencida ou removida? |
| `cfg('chave')` | Qual o valor atual de uma configuração do painel? |

As configurações têm um valor padrão em `CONFIG_PADRAO` e podem ser trocadas pela administração, que grava na tabela `configuracoes`. Se a tabela ainda não existe (antes da migração), o app usa os padrões e continua funcionando.

### Comunidade

As regras da Comunidade (iniciativas, organizações e eventos) ficam num arquivo próprio, `app/lib/comunidade.php`, pelo tamanho. Páginas e telas nunca decidem sozinhas se algo pode ser publicado: elas chamam estas funções.

| Função | Responde ou faz |
|---|---|
| `comunidade_pode_criar/editar/ver($u, ...)` | Quem pode cadastrar, editar e ver cada item |
| `comunidade_vinculo_organizacao($u, $org)` | A pessoa pode indicar essa organização? (`ok`, `confirmar` ou `nao`) |
| `comunidade_politica($tipo, $u)` | Aprovação prévia ou publicação automática (configurável por tipo) |
| `comunidade_salvar($u, $tipo, $id, $dados, $enviar)` | Cria ou altera, como rascunho ou enviado para análise |
| `comunidade_aprovar / rejeitar / arquivar / restaurar` | Ações de moderação, sempre com `historico()` |
| `comunidade_decidir_representacao($mod, $org, $uid, $decisao)` | Confirma, recusa ou revoga um representante |
| `comunidade_revisoes_moderacao()` e `comunidade_pendencias()` | Fila, decisões e contagem para o painel (com os dados de quem enviou, só para a moderação) |
| `comunidade_sql_visivel($alias)` | Condição SQL de conteúdo visível ao público |

Eventos guardam `inicio_em` e `fim_em` no fuso da plataforma, para comparar com `NOW()`, e o fuso do local em `fuso`. `evento_para_plataforma()` converte o que a pessoa digitou e `evento_no_fuso()` faz o caminho inverso para exibir. Evento encerrado não é um status: é calculado por `evento_encerrado()` e `evento_sql_encerrado()` (sem término, vale até o fim do dia de início).

As páginas ficam em `app/pages/comunidade/` e as telas em `app/views/comunidade/`. Como o roteador só entrega um número na URL, cada tipo tem uma página de entrada de duas linhas (por exemplo `item_iniciativa.php`) que define `$tipo` e inclui a página comum (`item.php`, `lista.php`, `form.php`). Toda página pública começa com `comunidade_acesso()`, que respeita as configurações `comunidade_ativa` e `comunidade_publica`.

A regra central: a linha de `organizacoes`, `iniciativas` ou `eventos` é a versão que o público vê, e só muda na aprovação. Cada envio vira uma linha em `comunidade_revisoes`, que guarda também a decisão e a justificativa. Quem cadastrou (`cadastrado_por`) e os representantes (`organizacao_membros`) nunca aparecem em telas públicas.

### Central Política

A Central Política tem três arquivos: `app/lib/central_coleta.php` (cliente HTTP seguro e leitura dos feeds), `app/lib/central_legis.php` (APIs da Câmara e do Senado, com cache) e `app/lib/central.php` (permissões, estados editoriais, triagem e índice). As páginas ficam em `app/pages/politica/` (público) e `app/pages/midia/` (curadoria), e toda chamada externa passa por `central_http_get()`, que só aceita domínios permitidos e IPs públicos. A permissão de editor de mídia fica em `usuario_permissoes`, sem mudar o papel da conta: `pode_editar_midia($u)` responde se a pessoa entra na curadoria. Detalhes, fluxo e critérios em [central-politica.md](central-politica.md).

### Avisos

O sino do topo vem de `app/lib/avisos.php`. Avisos pessoais são gravados por `avisar($uid, $tipo, $texto, $link)` na hora da decisão (os tipos ficam em `AVISOS_TIPOS`, e o link é um caminho sem a base, passado para `url()` na tela). Notícias novas da Central e filas da equipe não são gravadas por pessoa: `avisos_resumo($u)` conta na hora o que chegou depois da última visita (`avisos_vistos`), olhando no máximo 7 dias para trás. Abrir `/avisos` chama `avisos_marcar_vistos()`. `avisar()` nunca interrompe a ação que o chamou: sem a migração, o aviso só não é gravado.

Canais opcionais (`AVISOS_CANAIS`) podem ser desligados pela pessoa em `/avisos/preferencias` e ficam em `avisos_preferencias`, com uma linha só para o que foi mudado. Um tipo de aviso com a chave `canal` em `AVISOS_TIPOS` não é gravado quando o canal está desligado (`avisos_quer()`). Os lembretes de evento e de mutirão são criados por `lembretes_gerar()`, chamada quando o sino é montado: a marca `lembrado_em` é gravada antes do aviso, numa atualização condicionada, para não avisar duas vezes.

### Engajamento e voluntariado

`app/lib/engajamento.php` reúne salvos (`favoritos`, um tipo e um id por linha, sem chave estrangeira para o item: o que sai do ar só some da lista), recomendações (`recomendacoes`, sempre com moderação antes de aparecer), visitas aos perfis (`perfil_visitas`, um total por dia, sem guardar quem visitou), o arquivo de calendário (`ics_montar()`, em UTC, com linhas dobradas em 75 bytes) e o link de compartilhar no WhatsApp. Os botões ficam nas partes `views/salvar.php` e `views/compartilhar.php`.

`app/lib/voluntariado.php` cuida das chamadas: só quem pode editar uma iniciativa ou organização publicada abre uma (`chamada_pode_gerir()`), toda chamada nova ou alterada volta para `pendente`, e a visibilidade (`CHAMADA_VISIVEL` no SQL, `chamada_visivel()` no PHP, com a mesma regra) depende do status, da data e de o item dono estar publicado. A inscrição trava a linha da chamada (`FOR UPDATE`) para as vagas não passarem do limite.

### Testes

`php bin/testes.php` roda os arquivos `tests/*_test.php` num banco separado, configurado em `db_teste` no `app/config.php`. O nome desse banco precisa terminar em `_teste`, porque ele é apagado e recriado a cada execução. Os testes usam só `teste()`, `confere()`, `igual()` e `lanca()`, definidos no próprio `bin/testes.php`. Para testar pelo navegador, `http()`, `logar()` e `csrf()` sobem o app num servidor embutido do PHP (`tests/servidor.php`) ligado ao mesmo banco de teste.

## 8. Histórico e auditoria

Toda ação importante chama `historico()`:

```php
// app/pages/conta_editar.php
historico((int)$p['id'], label_usuario($p), 'edicao', $resumo, ['mudancas' => $mudancas], 'usuario');
```

A função registra quem fez (pessoa, administrador ou sistema), sobre quem, o que foi feito (`acao`), um resumo, os dados em JSON e o IP. Na edição de perfil, `$mudancas` traz cada campo com o valor antigo e o novo, e é daqui que o painel mostra o "antes e depois".

`usuario_label` guarda o nome da pessoa no momento da ação. Por isso o histórico continua legível mesmo depois que uma conta é excluída.

## 9. App no celular (PWA)

- `public/manifest.webmanifest` define nome, cores e ícones do app instalado.
- `public/sw.js` é o service worker, com duas estratégias:
  - **Páginas:** sempre da rede. Dados pessoais nunca ficam guardados no aparelho. Sem internet, aparece a tela `/offline`.
  - **Arquivos visuais** (`/assets/`): primeiro do cache, atualizando em segundo plano. O app abre rápido mesmo com internet lenta.
- Ao mudar CSS, JS ou ícones de forma que precise chegar a quem já instalou, aumente a constante `VERSAO` em `sw.js` (por exemplo de `ei-v3` para `ei-v4`). O cache antigo é apagado na próxima abertura.

## 10. Receitas

### Criar uma página nova

Exemplo: uma página `/ajuda` aberta a todos.

1. Registre a rota em `public/index.php`:
   ```php
   '/ajuda' => 'ajuda',
   ```
2. Crie `app/pages/ajuda.php`:
   ```php
   <?php
   render('ajuda', ['titulo' => 'Ajuda', 'voltar' => url('/')]);
   ```
3. Crie `app/views/ajuda.php` com o HTML, usando as classes que já existem em `public/assets/css/app.css` (`secao`, `secao-titulo`, `aviso`...).
4. Se a página for só para membros, comece com `$eu = exigir_login();`. Se for da administração, use `exigir_admin()` e coloque os arquivos em `pages/admin/` e `views/admin/`.

### Mudar o banco

Exemplo: guardar o site de cada profissional.

1. Crie `database/migracoes/0002_site_do_profissional.sql`:
   ```sql
   -- Endereço do site do profissional, opcional
   ALTER TABLE usuarios ADD COLUMN site VARCHAR(200) NULL AFTER instagram;
   ```
2. Rode `php bin/migrar.php` no seu computador.
3. Ajuste a validação em `validar_perfil()` (`app/lib/perfil.php`), o formulário em `app/views/form_perfil.php` e a exibição em `app/views/perfil.php`.
4. Se o campo deve aparecer no "antes e depois" do histórico, inclua em `perfil_snapshot()`.
5. Registre a mudança no `CHANGELOG.md`.

### Criar uma configuração no painel

1. Adicione a chave e o valor padrão em `CONFIG_PADRAO` (`app/lib/regras.php`).
2. Leia com `cfg('sua_chave')` onde a regra for usada.
3. Inclua o campo em `app/pages/admin/configuracoes.php` e `app/views/admin/configuracoes.php`.

### Enviar um e-mail

```php
$html = email_modelo('Seu pedido foi aprovado', 'Você já pode editar o seu perfil.', 'Abrir o app', url_absoluta('conta'));
enviar_email($u['email'], 'Pedido aprovado', $html);
```

Com o bloco `mail` preenchido em `app/config.php`, o envio é por SMTP. Sem ele, o app usa a função `mail()` do servidor.

## 11. Referência rápida de funções

| Arquivo | Funções principais |
|---|---|
| `lib/db.php` | `db`, `q`, `one`, `all`, `val`, `transacao` |
| `lib/helpers.php` | `e`, `url`, `asset`, `redirect`, `voltar`, `is_post`, `input`, `csrf_*`, `flash`, `guardar_form`, `old`, `erro`, `render`, `partial`, `json_out`, `nao_encontrado`, `icon`, `historico`, formatação de telefone, datas e plurais |
| `lib/auth.php` | `usuario_atual`, `eh_admin`, `exigir_login`, `exigir_admin`, `fazer_login`, `fazer_logout`, limite de tentativas |
| `lib/perfil.php` | `carregar_perfil`, `validar_perfil`, `salvar_perfil`, `perfil_snapshot`, `diff_snapshot`, `excluir_usuario` |
| `lib/regras.php` | `cfg`, `situacao_edicao`, `cnpj_valido`, `validar_empresa`, `direito_vagas`, `validar_vaga`, `situacao_vaga` |
| `lib/comunidade.php` | `comunidade_pode_*`, `comunidade_politica`, `comunidade_salvar`, `comunidade_aprovar`, `comunidade_rejeitar`, `comunidade_arquivar`, `comunidade_restaurar`, `evento_encerrado` |
| `lib/foto.php` | `processar_foto` (recorta, reduz e converte para WebP), `apagar_foto` |
| `lib/mail.php` | `enviar_email`, `email_modelo` |
| `lib/migracoes.php` | `aplicar_migracoes`, `comandos_sql` |
