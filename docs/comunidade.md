# Comunidade

Guia do módulo Comunidade: divulgação de iniciativas, organizações e eventos, com aprovação da equipe antes de qualquer publicação. Este documento explica como o módulo funciona, onde ficam as regras, como configurar e como cada critério de aceitação é verificado.

Para o funcionamento geral do app, veja o guia de [arquitetura](arquitetura.md).

## Sumário

1. [O que o módulo faz](#1-o-que-o-módulo-faz)
2. [Fluxo de publicação](#2-fluxo-de-publicação)
3. [Quem pode o quê](#3-quem-pode-o-quê)
4. [Banco de dados](#4-banco-de-dados)
5. [Configurações](#5-configurações)
6. [Privacidade e LGPD](#6-privacidade-e-lgpd)
7. [Testes e critérios de aceitação](#7-testes-e-critérios-de-aceitação)
8. [Limites desta versão e próximos passos](#8-limites-desta-versão-e-próximos-passos)

## 1. O que o módulo faz

| Para quem | O que encontra |
|---|---|
| Visitantes e membros | Aba **Comunidade** com busca, listas de iniciativas, organizações e eventos (próximos e encerrados), filtros por área, região, período e modalidade, e páginas com contatos e links externos. |
| Quem publica | Cadastro e edição com rascunho e envio para análise, e **Minhas publicações** (em Minha conta) com a situação, o motivo de rejeição, o reenvio e o arquivamento. |
| Moderação | **Admin > Moderação da Comunidade**: fila de análise, antes e depois de alterações, aprovação, rejeição com motivo, pedidos de representação, arquivamento, restauração e histórico de decisões. |

Fora desta versão, de propósito: fóruns, mensagens, grupos, seguidores, recomendações, venda de ingressos, inscrições ou pagamentos dentro da plataforma.

## 2. Fluxo de publicação

```mermaid
stateDiagram-v2
    [*] --> rascunho: guardar rascunho
    [*] --> pendente: enviar para análise
    rascunho --> pendente: enviar
    pendente --> publicado: moderação aprova
    pendente --> rejeitado: moderação rejeita (motivo obrigatório)
    rejeitado --> pendente: autor corrige e reenvia
    publicado --> arquivado: autor ou moderação (motivo obrigatório para a moderação)
    arquivado --> publicado: moderação restaura a última versão aprovada
    arquivado --> pendente: autor reenvia para análise
```

As transições permitidas ficam em `COMUNIDADE_TRANSICOES`, e quem pode fazer cada uma em `comunidade_pode_transicionar()`.

**Edição de conteúdo já publicado.** A linha da tabela principal (`organizacoes`, `iniciativas`, `eventos`) é sempre a versão aprovada. A alteração vira uma nova revisão em `comunidade_revisoes` e a página pública não muda. Se a moderação aprovar, os dados são copiados para a versão pública. Se rejeitar, a versão anterior continua no ar e o autor vê o motivo.

**Eventos encerrados** não são um status. Um evento está encerrado quando passa o término, ou o fim do dia de início quando não há término. Ele sai de "Próximos", aparece em "Encerrados" e a página continua no ar como registro. Não há arquivamento automático.

## 3. Quem pode o quê

Toda decisão passa por `app/lib/comunidade.php`. As páginas não decidem nada sozinhas e todas as verificações acontecem no servidor.

| Ação | Quem | Função |
|---|---|---|
| Ver conteúdo publicado | Qualquer pessoa (ou só membros, conforme `comunidade_publica`) | `comunidade_pode_ver()` |
| Ver conteúdo não publicado | Quem edita e a moderação. Os demais recebem 404. | `comunidade_pode_ver()` |
| Cadastrar | Membro logado com conta ativa | `comunidade_pode_criar()` |
| Editar e reenviar | Quem cadastrou e representantes ativos da organização ligada | `comunidade_pode_editar()` |
| Ligar a uma organização | Representante ativo ou moderação. Com representação em análise, a moderação decide na aprovação. | `comunidade_vinculo_organizacao()` |
| Ligar um evento a uma iniciativa | Quem pode editar a iniciativa | `comunidade_pode_vincular_iniciativa()` |
| Aprovar, rejeitar, restaurar, decidir representação | Moderação (hoje: administração com conta ativa) | `pode_moderar()` |

**Cadastro não comprova representação.** Quem cadastra uma organização fica como `cadastrado_por` e recebe um vínculo de responsável **pendente**. Só a moderação confirma. O campo `verificacao` (organização verificada) já existe no banco, para uma verificação oficial no futuro.

**Política de publicação configurável.** `comunidade_politica($tipo, $u)` decide entre aprovação prévia e publicação automática, por tipo. No MVP vale sempre a aprovação prévia. Publicação automática por papel ou para organizações verificadas pode entrar nessa função sem mexer nas páginas.

## 4. Banco de dados

Migração `database/migracoes/0002_comunidade.sql`. Ela só cria tabelas e acrescenta chaves em `configuracoes`. Nenhuma tabela existente é alterada, e a migração foi testada sobre um banco com dados da versão anterior.

| Tabela | Papel |
|---|---|
| `organizacoes`, `iniciativas`, `eventos` | Versão pública de cada item, com colunas e índices próprios para listas e filtros |
| `comunidade_categorias` | Áreas de atuação compartilhadas pelos três tipos |
| `organizacao_membros` | Representantes (pendente, ativo, recusado, revogado). Nunca aparece em tela pública. |
| `comunidade_revisoes` | Cada envio e cada decisão: dados propostos, situação, motivo, quem decidiu e quando. Exatamente uma das três chaves (`organizacao_id`, `iniciativa_id`, `evento_id`) é preenchida, garantido por `CHECK`. |

**Por que tabelas por tipo e revisões compartilhadas.** Os três tipos têm campos e filtros diferentes (datas, fuso e modalidade só em eventos, por exemplo), que precisam de colunas com tipo, chaves estrangeiras e índices. O fluxo de moderação é igual para os três, por isso fica numa tabela só.

**Desempenho.** Com 20 mil itens por tipo, as listas usam os índices `(status, publicado_em)` e `(status, inicio_em)` sem ordenação extra. A busca por texto usa `LIKE`, o que basta para o volume esperado. Um índice `FULLTEXT` é o próximo passo se a busca ficar lenta.

**Imagens.** São reprocessadas no servidor (16:9, até 1200 x 675, WebP), o que descarta metadados. Até a aprovação ficam em `storage/comunidade`, fora da pasta pública, e só quem edita ou modera vê a prévia (`/comunidade/imagem/{revisão}`). Na aprovação são copiadas para `public/uploads/comunidade`. O `publicar.sh` preserva as duas pastas.

## 5. Configurações

Valores padrão em `CONFIG_PADRAO` (`app/lib/regras.php`), gravados na tabela `configuracoes`. Ainda não há campos no painel para elas: para mudar, atualize a tabela.

| Chave | Padrão | Efeito |
|---|---|---|
| `comunidade_ativa` | `1` | Com `0`, as páginas da Comunidade somem (só a administração acessa). |
| `comunidade_publica` | `1` | Com `0`, visitantes sem conta vão para o login. |
| `comunidade_moderacao_iniciativa` | `previa` | `automatica` publica sem passar pela fila. |
| `comunidade_moderacao_organizacao` | `previa` | Idem, para organizações. |
| `comunidade_moderacao_evento` | `previa` | Idem, para eventos. |

As páginas continuam com `noindex`: a Comunidade não aparece em buscadores.

## 6. Privacidade e LGPD

A Comunidade reúne pessoas em torno de pautas políticas. Ligar alguém a uma organização ou iniciativa pode revelar opinião política, que a LGPD trata como dado sensível. Por isso:

- **Quem cadastrou não aparece em público.** As consultas públicas (`comunidade_select()`) não trazem `cadastrado_por`, e há teste conferindo que nome e e-mail do autor não aparecem nas páginas.
- **Representantes não aparecem em público.** `organizacao_membros` só é lido pela moderação e por quem é representante.
- **O que é público é o conteúdo institucional:** nome, descrição, área, região, imagem e contatos da organização, iniciativa ou evento. Os formulários pedem contatos institucionais e avisam para não usar telefone, e-mail ou endereço pessoal.
- **Eventos presenciais** pedem o nome do espaço ou um endereço público, com aviso para nunca informar o endereço de uma casa.
- **Dados administrativos** (quem enviou, quem decidiu, motivos de arquivamento) aparecem só no painel e no histórico.
- **Exclusão de conta:** o conteúdo que só aquela pessoa mantinha é arquivado, e envios em aberto são descartados. Conteúdo de organização com outro representante ativo continua no ar, sem a ligação com a conta excluída.

**Atenção.** Estas medidas reduzem riscos, mas não garantem conformidade com a LGPD por si só. Antes de abrir para o público, a equipe precisa decidir com orientação jurídica:

- base legal para tratar os vínculos com organizações;
- prazo de guarda das revisões, das imagens não aprovadas e dos registros de moderação;
- atualização da política de privacidade, que hoje diz que os contatos só aparecem para quem tem cadastro (contatos institucionais da Comunidade pública ficam visíveis para visitantes);
- texto de aceite específico para quem publica na Comunidade.

## 7. Testes e critérios de aceitação

`php bin/testes.php` roda 77 testes num banco separado (veja [arquitetura](arquitetura.md#testes)). Os testes de HTTP sobem o app num servidor embutido do PHP e usam formulários, sessão e cookies de verdade. No GitHub, os testes rodam com MySQL 8.0 e MariaDB 10.6.

| Critério | Coberto por |
|---|---|
| **Publicação** | |
| Usuário autenticado consegue enviar conteúdo | `http: envio pelo formulário fica pendente...`, `http: envio de evento pelo formulário...` |
| Usuário não autenticado não consegue publicar | `quem não está logado não pode publicar`, `http: visitante não acessa formulário nem publica` |
| Conteúdo enviado fica pendente | `envio fica pendente e não aparece para o público` |
| Conteúdo pendente não aparece publicamente | `http: conteúdo pendente não aparece para o público` |
| Conteúdo aprovado aparece nas listagens | `http: depois da aprovação aparece na lista e na página...` |
| Conteúdo rejeitado permanece privado | `rejeição exige justificativa e o conteúdo continua privado` |
| Reenvio após correção exige nova análise | `reenvio depois de rejeição exige nova análise`, `http: rejeição aparece para o autor...` |
| **Permissões** | |
| Usuário não edita publicações de terceiros | `membro não edita publicação de outra pessoa`, `http: membro não edita nem arquiva...` |
| Usuário comum não aprova conteúdos | `membro comum não aprova nem rejeita`, `http: painel de moderação só abre para a administração` |
| Administrador autorizado consegue moderar | `http: administração aprova pela fila...`, `http: rejeição pelo painel exige motivo...` |
| Alterações em conteúdo publicado não contornam a aprovação | `edição de conteúdo publicado não substitui a versão pública`, `http: edição de conteúdo publicado não muda a página pública...` |
| **Funcionalidades** | |
| Busca e filtros funcionam | `http: busca e filtros por área e região`, `http: filtros de eventos por modalidade, período e região` |
| Relacionamentos entre entidades são válidos | `ninguém declara vínculo com organização que não representa`, `vínculo pendente precisa ser confirmado...`, `http: evento mostra organização e iniciativa...` |
| Eventos encerrados são tratados corretamente | `eventos encerrados são identificados`, `http: próximos e encerrados ficam em abas separadas` |
| Links externos funcionam | `http: evento mostra organização e iniciativa...` (link com `rel="noopener nofollow ugc"`), validação só com `http` e `https` |
| Layout funciona em dispositivos móveis | Conferido no navegador a 375px e 320px (sem rolagem lateral em nenhuma tela do módulo). Não automatizado. |
| **Segurança** | |
| Entradas inválidas | `http: entradas inválidas são recusadas no servidor`, `http: formulário de evento recusa entradas inválidas`, `http: arquivo que não é imagem é recusado` |
| Tentativas de acesso indevido | `http: painel de moderação só abre...`, `http: imagem enviada fica privada até a aprovação`, `http: formulário não revela o nome de organização ou iniciativa de outra pessoa` |
| Proteção contra CSRF | `http: envio sem token CSRF é recusado`, `http: decisão sem token CSRF é recusada` |
| Proteção contra XSS | `http: texto com HTML é mostrado escapado (XSS)`, `http: textos do autor aparecem escapados no painel (XSS)` |
| Permissões validadas no backend | Todas as decisões em `app/lib/comunidade.php` conferem a permissão de novo, e os testes chamam essas funções diretamente com contas sem permissão. |

Também foi verificado que os testes realmente falham quando a regra quebra: em cópias descartáveis do código, retirar a checagem de moderação, a checagem de visibilidade, o escape de HTML, a regra de encerramento de eventos ou a conversão de fuso fez os testes correspondentes falharem.

## 8. Limites desta versão e próximos passos

- **Avisos por e-mail:** quem enviou só fica sabendo da decisão ao abrir Minhas publicações. Avisar por e-mail depende do SMTP configurado.
- **Papel de moderação:** hoje qualquer administrador modera. Um papel separado entra em `pode_moderar()`.
- **Configurações no painel:** as chaves da seção 5 ainda não têm tela.
- **Verificação oficial de organizações:** campo pronto no banco, sem tela.
- **Gestão de categorias:** a lista inicial vem da migração. Ainda não há tela para criar ou ocultar categorias.
- **Limpeza de imagens:** imagens trocadas ou rejeitadas continuam em `storage/comunidade` até existir uma política de retenção.
- **Busca:** `LIKE` atende o volume atual. `FULLTEXT` se ficar lenta.
