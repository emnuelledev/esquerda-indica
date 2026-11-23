# Central Política

Guia técnico e funcional da Central Política: notícias de fontes verificáveis com curadoria, consulta de projetos de lei e acompanhamento de votações da Câmara dos Deputados e do Senado Federal.

Para o funcionamento geral do app, veja o guia de [arquitetura](arquitetura.md). O módulo segue os mesmos padrões da [Comunidade](comunidade.md).

## Sumário

1. [O que o módulo faz](#1-o-que-o-módulo-faz)
2. [Fontes e integrações](#2-fontes-e-integrações)
3. [Coleta de notícias](#3-coleta-de-notícias)
4. [Verificação assistida e índice](#4-verificação-assistida-e-índice)
5. [Curadoria editorial](#5-curadoria-editorial)
6. [Projetos de lei e votações](#6-projetos-de-lei-e-votações)
7. [Banco de dados](#7-banco-de-dados)
8. [Configuração e execução](#8-configuração-e-execução)
9. [Segurança e privacidade](#9-segurança-e-privacidade)
10. [Testes e critérios de aceitação](#10-testes-e-critérios-de-aceitação)
11. [Limitações, custos e próximos passos](#11-limitações-custos-e-próximos-passos)

## 1. O que o módulo faz

| Área | Endereço | Quem acessa |
|---|---|---|
| Apresentação | `/politica` | Público (ou só membros, conforme `central_publica`) |
| Notícias publicadas | `/politica/noticias` | Público |
| Projetos de lei | `/politica/projetos`, `/politica/projeto?casa=&id=` | Público |
| Votações | `/politica/votacoes`, `/politica/votacao?casa=&id=` | Público |
| Curadoria | `/midia` (fila, revisão, fontes, categorias, histórico) | Administração e quem tem a permissão `editor_midia` |

Na barra inferior, a aba **Comunidade** abre um menu com **Comunidade** e **Central Política**, para não passar de cinco abas.

Fora desta versão, de propósito: publicação automática, notícias geradas, cópia integral de reportagens, recomendações personalizadas, avisos de tramitação e cobertura legislativa completa em tempo real.

## 2. Fontes e integrações

Conferidas em 23/11/2026, todas gratuitas e sem chave, salvo onde indicado.

| Fonte | Endereço | Situação | Observações |
|---|---|---|---|
| Agência Brasil: Política | `agenciabrasil.ebc.com.br/rss/politica/feed.xml` | Ativa | RSS 2.0. O feed não declara licença. |
| Agência Brasil: Últimas | `agenciabrasil.ebc.com.br/rss/ultimasnoticias/feed.xml` | Ativa | Mesma observação |
| Agência Câmara | `www.camara.leg.br/noticias/rss/ultimas-noticias` | Ativa | Declara "Copyright Câmara dos Deputados" |
| Agência Senado | `www12.senado.leg.br/noticias/rss` | Ativa | Data em ISO 8601, não RFC 822 |
| GDELT | `api.gdeltproject.org/api/v2/doc/doc` | Pausada | Respondeu 429 no teste. Limite de 1 consulta a cada 5 segundos. Links de veículos variados. |
| Google Fact Check Tools | `factchecktools.googleapis.com/v1alpha1/claims:search` | Desligada | Precisa de chave gratuita (veja a seção 8). Só encontra checagens que já existem. |
| Câmara: dados abertos | `dadosabertos.camara.leg.br/api/v2/` | Em uso | `proposicoes`, `tramitacoes`, `autores`, `votacoes`, `votos` |
| Senado: dados abertos | `legis.senado.leg.br/dadosabertos/` | Em uso | `processo` (busca por `termo`), `processo/{id}`, `votacao` |

**Direitos autorais.** Guardamos só título, data, link e um trecho de até 300 caracteres em texto puro, sempre com o nome do veículo e o link para o original. Nada é republicado na íntegra. Antes de ampliar o uso, confirme a licença de cada veículo (ver seção 11).

## 3. Coleta de notícias

Arquivo: `app/lib/central_coleta.php`. Comando: `php bin/central.php coletar` (agendado a cada 15 minutos pelo `publicar.sh`).

1. Roda só as fontes **ativas** cujo prazo chegou (`proxima_coleta_em`). Cada fonte tem a própria frequência (15 a 1440 minutos).
2. Baixa o feed com o cliente HTTP seguro (seção 9) e lê RSS 2.0, Atom ou a lista do GDELT.
3. Para cada item:
   - descarta se o link não for do domínio da fonte;
   - normaliza a URL (minúsculas, sem porta padrão, sem fragmento, sem `utm_*`, `fbclid`, `gclid`...);
   - pula se a URL já existe;
   - se o mesmo título (sem acento e pontuação) já veio de outra fonte em até 3 dias, guarda como **repetida**, arquivada e ligada à original;
   - classifica pela categoria cujas palavras-chave mais aparecem (título vale 2, trecho vale 1). Em caso de empate, ou se nada aparece, vale a categoria padrão da fonte.
4. Registra a coleta em `cp_sincronizacoes`. Em caso de falha, a espera até a próxima tentativa dobra a cada vez, até 24 horas. Depois de 10 falhas seguidas, a fonte é pausada e a decisão fica no histórico. **A falha de uma fonte não impede as outras.**
5. Logo depois, faz a triagem do que chegou (seção 4).

Fonte nova cadastrada pelo painel começa **pausada**. A curadoria testa com "Coletar agora" e ativa.

## 4. Verificação assistida e índice

Arquivo: `app/lib/central.php` (`central_triar`, `central_calcular_indice`).

**Triagem automática** (nunca aprova nada):
1. Extrai afirmações verificáveis **por regras**: frases com número, valor, percentual, referência legislativa ou verbo de ato oficial ("aprova", "veta", "destina"...). Não há IA nesta versão.
2. Procura nas bases da Câmara e do Senado as proposições citadas (`PL 3.492/2023`, `(PLP) 299/26`, `Projeto de Lei 12/25`, `PEC 18 de 2025`...) e registra cada uma como evidência oficial **relacionada**.
3. Com a chave configurada, procura checagens já publicadas na Google Fact Check Tools API e registra cada uma como evidência de checagem **relacionada**, com o checador e a classificação que ele deu.
4. Calcula o índice e manda a notícia para **Aguardando revisão**.
5. Toda consulta que falha vira uma **limitação** registrada. A triagem não para.

**Índice de Suficiência de Evidências (versão `v1-2026-11`).** É interno e experimental. Mede se há evidências documentadas, e **não** a probabilidade de a notícia ser verdadeira. Nunca aparece em público, e os pesos são uma escolha editorial documentada, não um modelo validado.

| Critério | Pontos | Como pontua |
|---|---|---|
| Rastreabilidade | 15 | Link no domínio do veículo (5), data de publicação (5), título e veículo identificados (5) |
| Evidência primária | 30 | Fonte oficial que **confirma** (30) ou só relacionada (10) |
| Correspondência | 25 | Parte das afirmações com pelo menos uma evidência que confirma |
| Atualidade | 10 | Notícia e evidências de até 30 dias (10), mais antigas (5) |
| Checagem independente | 20 | Checagem que **confirma** (20) ou só relacionada (10) |

Estar na lista de fontes cadastradas **não vale ponto**. Só uma pessoa da curadoria marca uma evidência como "confirma" ou "contradiz". Por isso, sem curadoria, a pontuação automática fica em no máximo 45.

| Situação | Regra |
|---|---|
| Contradição registrada | Revisão obrigatória, qualquer que seja a pontuação |
| Evidências insuficientes (sem afirmações ou sem evidência avaliada) | Fica pendente, sem presumir que seja falsa |
| Abaixo de 80 | Revisão editorial obrigatória |
| A partir de 80 | Elegível para avaliação de publicação, **sem aprovação automática** |

Aprovar uma notícia que não está "elegível" exige justificativa de pelo menos 20 caracteres, que fica no histórico. Mudar um peso exige uma **versão nova** do índice (constante `CP_INDICE`) e a atualização dos testes. A versão usada fica gravada em cada notícia.

**IA no futuro.** As afirmações já registram a origem (`heuristica`, `editor` ou `ia`). Um componente de IA pode entrar em `central_extrair_afirmacoes()` sem mudar o resto. Ele precisará mostrar as evidências e as limitações, e nunca poderá inventar citações, URLs ou resultados.

## 5. Curadoria editorial

**Permissão.** A administração concede ou retira `editor_midia` na página do usuário. A permissão fica na tabela `usuario_permissoes`, sem mudar o papel da conta: a pessoa continua aparecendo como profissional nas buscas. O editor acessa só `/midia`, nunca `/admin`. Todas as verificações acontecem no servidor (`pode_editar_midia()`), nas páginas e de novo em cada função de ação.

**Estados e transições** (`CP_TRANSICOES`):

```mermaid
stateDiagram-v2
    coletada --> triagem: sistema
    triagem --> aguardando_revisao: sistema
    aguardando_revisao --> aprovada
    aguardando_revisao --> rejeitada: justificativa
    aguardando_revisao --> triagem: nova análise
    aguardando_revisao --> atualizar
    aprovada --> publicada
    aprovada --> aguardando_revisao
    publicada --> atualizar: justificativa
    atualizar --> triagem
    atualizar --> aguardando_revisao
    rejeitada --> aguardando_revisao
    arquivada --> aguardando_revisao
```

Qualquer estado pode ir para **arquivada**, com motivo. As transições do sistema não podem ser feitas pelo painel, e as do painel não podem ser feitas pelo sistema.

**Na revisão**, a curadoria:
- abre a notícia original e lê o índice com o motivo de cada critério e as limitações da triagem;
- acrescenta ou remove afirmações;
- registra evidências: o link é conferido (só `http` e `https`) e nunca acessado pelo servidor;
- avalia evidências (confirma, contradiz, inconclusiva ou relacionada) e as liga a uma afirmação;
- corrige título, trecho ou categoria, guardando o antes e o depois;
- aprova, publica, rejeita, arquiva, pede nova análise ou marca que a notícia precisa de atualização.

**Histórico** (`cp_decisoes`): ação, situação anterior e nova, justificativa, alterações e data. Guarda só o número da conta, e o nome é buscado na hora de mostrar, apenas para a curadoria.

## 6. Projetos de lei e votações

Arquivo: `app/lib/central_legis.php`.

- **Busca de projetos:** consulta as APIs na hora, por tipo, número, ano e assunto (`keywords` na Câmara, `termo` no Senado), com cache de 1 hora. A mesma proposta pode ter números diferentes em cada Casa.
- **Página do projeto:** identificação, ementa, autoria, situação **informada pela API**, detalhes próprios de cada Casa, tramitação (mais recente primeiro), votações e link oficial. Cache de 6 horas.
- **Votações:** as do Plenário dos últimos 30 dias são sincronizadas uma vez por dia (`php bin/central.php sincronizar-votacoes`). Na Câmara, o filtro é o órgão 180, o Plenário, porque as comissões registram centenas de votações por semana. As votações de comissões aparecem na página de cada projeto. Há filtros de Casa, período, resultado e proposição.
- **Página da votação:** resultado (Câmara: `aprovacao` 1 ou 0; Senado: `resultadoVotacao` A ou R), placar quando a API informa, votos nominais quando existem (com contagem feita a partir da lista oficial, identificada como tal) e link oficial.

Regras que valem em todas as telas:
- **Nada é inventado.** Campo ausente aparece como "não informado" e entra no quadro "Limitações dos dados".
- **O resultado de uma votação nunca é tratado como situação final do projeto.** A tela avisa isso.
- **Cache como reserva.** Se a API cair, a última resposta guardada é mostrada e marcada como desatualizada. Toda tela informa a Casa e a data dos dados.

## 7. Banco de dados

Migração `database/migracoes/0004_central_politica.sql`. Só acrescenta tabelas e chaves de configuração. Para desfazer em desenvolvimento, use `database/reverter/0004_central_politica.sql`.

| Tabela | Equivale a | Papel |
|---|---|---|
| `usuario_permissoes` | permissões | Permissões além do papel da conta (hoje: `editor_midia`) |
| `cp_categorias` | categorias | Nome, palavras-chave, ordem e ativação (editáveis pelo painel) |
| `cp_fontes` | `news_sources` | Endereço, domínio, tipo, frequência, situação, falhas e condições de uso |
| `cp_noticias` | `news_articles` | Metadados, URL e título normalizados (para repetidas), situação e índice |
| `cp_afirmacoes` | `news_claims` | Afirmações verificáveis, com a origem |
| `cp_evidencias` | `news_evidence` | Tipo, link, relação, origem e data da consulta |
| `cp_decisoes` | `news_reviews` e `editorial_audit_logs` | Histórico editorial (uma tabela para os dois) |
| `cp_api_cache` | | Respostas das APIs oficiais, com validade |
| `cp_votacoes` | `legislative_votes` | Votações sincronizadas, únicas por Casa e código oficial |
| `cp_sincronizacoes` | `sync_jobs` | Cada coleta e sincronização, com o resultado |

Projetos de lei não têm tabela própria: são consultados na hora e ficam no cache (`legislative_proposals` não foi necessária). Índices: fila por situação e data, notícias públicas por data, título normalizado para repetidas, votações por data e por Casa.

## 8. Configuração e execução

Configurações no painel (tabela `configuracoes`), com padrão em `CONFIG_PADRAO`:

| Chave | Padrão | Efeito |
|---|---|---|
| `central_ativa` | `1` | Com `0`, as páginas somem e o comando não coleta |
| `central_publica` | `1` | Com `0`, visitantes vão para o login |
| `central_retencao_dias` | `365` | Prazo para apagar notícias rejeitadas ou arquivadas. O histórico editorial fica o dobro. |

**Chave do Google Fact Check (opcional), em `app/config.php`** (nunca no repositório):

```php
'central' => ['factcheck_chave' => 'SUA_CHAVE'],
```

Como criar:
1. Entre em [console.cloud.google.com](https://console.cloud.google.com) com uma conta Google e crie um projeto.
2. Em **APIs e serviços > Biblioteca**, procure **Fact Check Tools API** e clique em **Ativar**.
3. Em **APIs e serviços > Credenciais**, clique em **Criar credenciais > Chave de API**.
4. Restrinja a chave à **Fact Check Tools API**.

Comandos:

```bash
php bin/migrar.php                                 # cria as tabelas
php bin/central.php coletar                        # coleta as fontes no prazo e faz a triagem
php bin/central.php coletar --fonte=3 --forcar     # coleta uma fonte agora, mesmo pausada
php bin/central.php triar                          # refaz a triagem do que estiver pendente
php bin/central.php sincronizar-votacoes --dias=30 # atualiza as votações das duas Casas
php bin/central.php demo                           # notícias FICTÍCIAS na fila (só com debug ligado)
```

O `publicar.sh` instala `php-curl` e `php-xml`, se faltarem, e agenda a coleta (a cada 15 minutos, como `www-data`) e as votações (todo dia às 4h10).

**Homologação local:** rode `php bin/migrar.php`, depois `php bin/central.php coletar` e `php bin/central.php sincronizar-votacoes`. Dê a permissão de editor a uma conta pelo painel e revise a fila em `/midia`.

## 9. Segurança e privacidade

- **SSRF**, em `central_validar_url()` e `central_http_get()`:
  - só `http` e `https`, nas portas 80 e 443, sem usuário e senha na URL;
  - só os domínios permitidos para cada fonte ou API;
  - todos os IPs do domínio precisam ser públicos (bloqueia redes privadas, loopback, link-local, CGNAT, IPv6 interno e IPv4 mapeado em IPv6);
  - a conexão é feita no IP conferido, o que evita a troca do DNS entre a conferência e a conexão;
  - redirecionamentos são conferidos de novo (no máximo 3);
  - limite de 3 MB e de 30 segundos.
- **Conteúdo externo é sempre dado, nunca instrução:**
  - o XML é lido sem carregar entidades externas (proteção contra XXE);
  - o texto passa a texto puro, sem tags nem scripts, e é escapado na tela;
  - links externos saem com `rel="noopener noreferrer nofollow"`.
- **Permissões** conferidas no servidor em cada página e em cada ação. Todo formulário tem proteção CSRF.
- **Limites de uso:** 60 consultas públicas às APIs a cada 10 minutos por conexão, e "Coletar agora" no máximo 6 vezes por hora por fonte.
- **Chaves** só no `app/config.php`, fora do repositório. O CI procura segredos no histórico (gitleaks).
- **Dados pessoais:** o histórico editorial guarda só o número da conta. Notícias e votações são dados públicos de veículos e órgãos oficiais.
- **Retenção:** a limpeza diária apaga notícias rejeitadas ou arquivadas depois de `central_retencao_dias`, registros de coleta com mais de 90 dias, cache vencido e histórico editorial com mais do dobro do prazo.

## 10. Testes e critérios de aceitação

`php bin/testes.php central` roda 30 testes. As respostas externas são **fictícias** (fixtures no próprio arquivo de teste), e nenhum teste depende das APIs reais. O servidor de teste também nunca acessa a internet. A suíte completa tem 130 testes e roda no GitHub com MySQL 8.0 e MariaDB 10.6.

| Critério | Teste |
|---|---|
| Coleta RSS e leitura | `leitura de RSS, Atom e GDELT só com texto puro` |
| Feeds indisponíveis | `falha de uma fonte não para as outras...`, `feed inválido e entidades externas...` |
| Normalização e repetidas | `normalização de URL...`, `coleta guarda metadados...`, `mesma notícia em outra fonte...` |
| Classificação | `classificação por palavras-chave e categoria padrão da fonte` |
| Ausência de evidências | `triagem consulta as bases oficiais...` (situação "evidências insuficientes") |
| Contradições | `índice, pesos somam 100 e regras de 80 pontos...` |
| Regra de 80 pontos | Mesmo teste, e `estar na lista de fontes não vale ponto` |
| Transições de estado | `transições de estado conferidas e regras de cada decisão` |
| Permissões do editor | `só administração e editor de mídia...`, `central http: curadoria só para editor...` |
| Aprovação e rejeição | Os dois anteriores, com CSRF |
| Rastreamento das decisões | `decisões, evidências e correções ficam no histórico` |
| Consulta de projetos | `projeto da Câmara normalizado...`, `processo e votação do Senado...`, `central http: busca de projetos...` |
| Consulta de votações | `sincronização de votações é idempotente...`, `central http: votações com filtros...` |
| Falhas e respostas incompletas | `resposta incompleta da API...`, `cache da API é usado quando a fonte cai`, `API fora do ar vira limitação...` |
| Segurança das integrações | `SSRF...`, `redirecionamento para fora...`, `resposta grande demais...`, XSS em `central http: só notícias publicadas...` |

Também foi conferido que os testes falham quando um controle é retirado. Em uma cópia descartável, foram retirados o filtro de domínio, o bloqueio de IP interno, a justificativa obrigatória na aprovação e o filtro "só publicadas", e os testes correspondentes falharam.

## 11. Limitações, custos e próximos passos

**Limitações conhecidas**
- A extração de afirmações por regras é simples: perde afirmações sem número nem verbo de ato oficial e pega frases pouco relevantes.
- A classificação por palavras-chave erra quando o nome de um órgão contém o tema (por exemplo, "Ministério do Meio Ambiente" numa notícia sobre orçamento). A curadoria corrige a categoria.
- Os feeds trazem pouco texto, então a maior parte das notícias não cita número de projeto e não ganha evidência automática.
- O Senado nem sempre informa o placar, e votações simbólicas podem não aparecer na API.
- O GDELT limita o uso. Ele está pausado por padrão.
- A Google Fact Check Tools API só encontra checagens já publicadas, com cobertura pequena para notícias brasileiras recentes.

**Pendências jurídicas e editoriais**
- Confirmar com quem cuida da parte jurídica que mostrar título, data e um trecho curto com link é permitido para cada veículo. A Câmara declara copyright, e a Agência Brasil e o Senado não declaram licença no feed.
- Definir os critérios editoriais de publicação: o que entra, o que é rejeitado e quem pode ser editor.
- Revisar o prazo de retenção (`central_retencao_dias`).

**Custos:** nenhum nesta versão. Todas as fontes e APIs são gratuitas. Uma IA para extrair afirmações teria custo por uso, e precisaria de decisão antes.

**Próximos passos sugeridos:** IA opcional para extrair afirmações (com evidências e limitações), mais fontes oficiais (Diário Oficial, TSE), busca `FULLTEXT` nas notícias, configurações e pesos do índice editáveis pelo painel (com versão) e votações de comissões filtráveis.
