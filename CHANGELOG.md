# Histórico de mudanças

Tudo o que mudou no projeto, da primeira versão para a mais recente.
O formato segue a ideia do [Keep a Changelog](https://keepachangelog.com/pt-BR/1.1.0/) e as versões seguem o [versionamento semântico](https://semver.org/lang/pt-BR/).

## [0.1.0] 28/10/2026: primeira versão

Nasceu com o nome de trabalho **Profissionais Progressistas**, para substituir a troca de contatos que acontecia no grupo.

### Base
- Estrutura em PHP puro com um único ponto de entrada (`public/index.php`) e rotas simples.
- Banco com estados e os 5.570 municípios do IBGE, mais 186 tipos de serviço em 16 grupos.
- Instalador de linha de comando que cria as tabelas, importa os dados e cria o administrador.

### Cadastro e conta
- Cadastro com foto ou logo, nome do responsável, empresa ou nome completo, telefone, WhatsApp, Instagram, descrição, tipo de serviço, estado, cidade e área de atendimento.
- Opção "Outro" no tipo de serviço, com campo de texto livre.
- Aceite da política de privacidade registrado com data, e página de política de privacidade.
- Login por e-mail e senha, recuperação de senha por e-mail e troca de senha.
- Limite de 2 alterações de perfil por pessoa. Salvar sem mudanças não conta.
- Pedido de nova alteração com motivo, quando o limite acaba.
- Exclusão da própria conta com confirmação por senha.

### Busca e perfil
- Busca só para membros logados, com filtros por serviço, estado e cidade que mostram apenas opções com cadastro.
- Busca por texto em nome, serviço e descrição.
- Resultados consideram a área de atendimento, com quem atende a região numa seção separada.
- Perfil com botões de WhatsApp, ligar, Instagram, compartilhar e salvar contato na agenda (vCard).

### Tela inicial
- Contadores de profissionais ativos e cadastros no total, sem contar a administração.
- Carrossel com os cadastros mais recentes, serviços presentes na rede e profissionais da cidade de quem está logado.

### Administração
- Painel com números da rede.
- Gestão de usuários: editar dados, ajustar ou zerar alterações, bloquear com motivo, desbloquear, definir senha e excluir.
- Fila de pedidos de alteração com aprovação, recusa e resposta.
- Histórico com antes e depois de cada edição. Contas excluídas continuam guardadas no histórico, com a foto movida para uma pasta fora da web.
- Gestão dos tipos de serviço, incluindo transformar textos de "Outro" em tipo oficial.

### Visual
- Identidade própria em branco e vermelho, com textos em preto.
- Ícones desenhados para o projeto e componentes próprios no lugar dos padrões do navegador: seletores com busca, caixas de marcar, chaves, diálogos e avisos.
- PWA instalável, com tela de "sem conexão".

## [0.1.1] 28/10/2026: ajustes depois dos primeiros testes

### Corrigido
- Ao editar o perfil, as cidades extras da área de atendimento se perdiam e a edição era recusada.
- A tela inicial tinha rolagem lateral no celular por causa de um elemento decorativo.
- O carrossel de novos cadastros começava colado na borda da tela.
- Títulos em fonte estreita ficavam com as palavras grudadas.
- O ícone de "Sair" apontava para dentro em vez de para fora.
- O instalador mostrava avisos de terminal quando a senha era enviada por outro programa.

### Alterado
- A fonte Archivo passou a ser servida pelo próprio app, sem depender do Google Fonts.
- Campos de texto longos crescem conforme o conteúdo e não mostram mais a alça de redimensionar do navegador.
- Datas nos dados guardados de contas excluídas aparecem no formato brasileiro.

## [0.2.0] 28/10/2026: novo nome, Esquerda Indica

### Alterado
- O projeto passou a se chamar **Esquerda Indica**. O nome anterior era longo para domínio e para o ícone no celular.
- Nova marca "Ei", com o pingo do "i" destacado como quem aponta uma indicação.
- Ícones do app instalado, e-mails, textos de compartilhamento, mensagem do WhatsApp e política de privacidade atualizados com o novo nome.
- Nova frase na tela inicial: "Precisa de alguém? A rede indica."

### Corrigido
- A tela de entrar mostrava a logo duas vezes.

## [0.3.0] 28/10/2026: publicação

### Adicionado
- Script `bin/publicar.sh` para publicar e atualizar o app num servidor Ubuntu: instala o que faltar, cria banco e configuração, configura Nginx ou Apache sem mexer em outros sites e ativa o HTTPS com Let's Encrypt.
- O script funciona tanto a partir do repositório clonado quanto de um arquivo zip, e preserva banco, configuração e fotos nas atualizações.
- `bin/dados-exemplo.php` com perfis fictícios para desenvolvimento.
- Documentação: README, guia de instalação, histórico de mudanças, roadmap e capturas de tela.

## [0.4.0] 29/10/2026: vagas de emprego

### Adicionado
- **Dados da empresa:** CNPJ e razão social, opcionais no cadastro e numa área própria em Minha conta. O CNPJ é conferido pelos dígitos verificadores, aceita o novo formato com letras da Receita Federal e não pode se repetir entre contas. Aparece no perfil para dar mais confiança.
- **Vagas de emprego:** empresas com CNPJ e razão social anunciam vagas com cargo, tipo de contratação, modalidade, local, quantidade, salário (a combinar, valor ou faixa), descrição, requisitos, benefícios e forma de candidatura (WhatsApp, e-mail ou link).
- Cada empresa pode manter até 3 vagas ativas ao mesmo tempo. Vagas pausadas, encerradas ou vencidas não contam.
- As vagas ficam no ar por 30 dias e podem ser renovadas, pausadas, republicadas ou encerradas em Minhas vagas.
- Nova aba **Vagas** com busca por texto, estado, cidade, contratação e modalidade. Como na busca de profissionais, só aparecem opções que têm vaga. Vagas remotas aparecem em qualquer local filtrado.
- Página de cada vaga com botão de candidatura direto para a empresa e compartilhamento.
- Vagas mais recentes na tela inicial e vagas abertas no perfil da empresa.
- Cartão em Minha conta que mostra o que falta para liberar as vagas e quanto do limite está em uso.
- **Administração:**
  - Na ficha de cada usuário: acesso a vagas automático, sempre liberado ou bloqueado, limite próprio de vagas e plano.
  - Lista de vagas com filtros, pausa e remoção com motivo, que a empresa vê.
  - Tela de planos, com nome, preço, período e limite de vagas.
  - Tela de configurações: regra de edição do perfil, vagas ligadas ou desligadas no site, limite padrão e validade das vagas.
- **Base para planos pagos:** tabelas de planos, assinaturas e pagamentos. O limite de cada empresa segue esta ordem: ajuste da administração, plano ativo, padrão do site. Hoje existe só o plano Gratuito.
- **Migrações de banco:** `bin/migrar.php` aplica as mudanças pendentes. O `publicar.sh` roda as migrações sozinho nas atualizações.

### Alterado
- Nova regra padrão para editar o perfil: **uma alteração a cada 24 horas**, sem limite total. A regra anterior, com quantidade fixa e pedido à administração, continua disponível nas configurações.
- No modo de 24 horas, quem precisa mudar algo antes do prazo pode pedir liberação. Se aprovado, a edição é liberada na hora.
- Incluir ou corrigir os dados da empresa, trocar a senha e editar vagas não gastam alterações do perfil.
- Contas excluídas guardam também os dados da empresa e as vagas no histórico.
- Política de privacidade atualizada com CNPJ e vagas.

### Corrigido
- Ao escolher "Outro" no tipo de serviço, o campo de texto podia roubar o foco de quem já estava digitando em outro campo.

## [0.4.1] 29/10/2026: nova identidade visual

### Alterado
- Novo ícone "ei" em todo o app: topo das telas, ícone instalado no celular (Android e iPhone), favicon e cabeçalho dos e-mails.
- Logo completo "Esquerda Indica" no topo da tela de apresentação, que passa a abrir direto no logo.
- As telas de apresentação e inicial mostram só o número de profissionais ativos. O total de cadastros fica apenas no painel da administração.

### Removido
- Marca "Ei" desenhada em código, substituída pelo ícone oficial.

## [0.4.2] 29/10/2026: repositório público e documentação

### Adicionado
- Guia de [arquitetura](docs/arquitetura.md) com o caminho de uma requisição, o padrão dos formulários, o modelo do banco em diagrama, as migrações e receitas para as mudanças mais comuns.
- Guia de contribuição (`CONTRIBUTING.md`) com as convenções de código, textos, visual, commits e versões.
- Política de segurança (`SECURITY.md`) com o relato privado de vulnerabilidades.
- Modelos de issue (problema e sugestão) e de pull request.
- Verificação automática no GitHub: sintaxe do PHP nas versões 8.1, 8.3 e 8.4, `shellcheck` no script de publicação e busca por travessões nos textos.

### Alterado
- README reorganizado, com sumário, tabela de decisões de projeto, diagrama do funcionamento e índice da documentação.
- Domínio de exemplo da configuração trocado pelo oficial, `esquerdaindica.com`.

### Corrigido
- O `publicar.sh` pedia pacotes `php8.3-*`, que não existem no Ubuntu 26.04. Agora usa os pacotes genéricos da distribuição e funciona em qualquer versão a partir da 24.04.

## [Em desenvolvimento] 0.5.0: Comunidade

### Adicionado
- Estrutura do banco para a Comunidade (`0002_comunidade.sql`): iniciativas, organizações, eventos, categorias compartilhadas, representantes de organizações e revisões com o histórico de decisões. Nenhuma tabela existente foi alterada.
- Camada única de regras da Comunidade (`app/lib/comunidade.php`): permissões por papel e por responsável, política de publicação configurável por tipo (aprovação prévia como padrão), transições de status, aprovação, rejeição com justificativa, arquivamento e restauração.
- Conteúdo já publicado só muda depois de a nova versão ser aprovada. A versão anterior continua no ar enquanto a edição está em análise.
- Cadastrar uma organização não comprova representação: o vínculo fica pendente até a moderação confirmar.
- Aba **Comunidade** com apresentação, busca em iniciativas e organizações, e listas com filtros por área, estado e cidade (quem atua em todo o Brasil aparece em qualquer região).
- Páginas de iniciativa e de organização, com contatos públicos, organização responsável e iniciativas ligadas. O nome de quem cadastrou nunca aparece.
- Cadastro e edição de iniciativas e organizações, com rascunho, envio para análise e a mensagem de confirmação. Edição de conteúdo publicado vai para nova análise.
- **Minhas publicações** (em Minha conta): situação de cada publicação, motivo de rejeição, reenvio de rascunhos e arquivamento.
- Imagem de divulgação em 16:9, reprocessada no servidor. Até a aprovação ela fica fora da pasta pública e só quem edita ou modera vê a prévia.
- Com a Comunidade configurada como pública, visitantes sem conta veem o que já foi aprovado. A tela de apresentação ganhou um link para ela.
- **Eventos**: cadastro com data, horário e fuso (horário de Brasília, Amazonas, Acre e Noronha), modalidade presencial, online ou híbrida, local público e link externo de inscrição. Sem venda de ingressos nem inscrição interna.
- Lista de eventos com abas Próximos e Encerrados e filtros por período, modalidade, área e região (eventos online aparecem em qualquer região). Evento encerrado continua consultável como histórico, sem arquivamento automático.
- Eventos ligados a organizações e iniciativas, com os próximos eventos nas páginas delas.
- **Moderação da Comunidade** no painel (Admin > Moderação da Comunidade): fila de envios em análise com filtro por tipo, análise de cada envio com quem enviou e quando, antes e depois para alterações de conteúdo no ar, aprovação, rejeição com motivo obrigatório, histórico de decisões, conteúdos por situação com arquivamento (motivo obrigatório) e restauração.
- Pedidos de representação de organizações: confirmar, recusar ou revogar, com registro no histórico. Na aprovação, a moderação confirma ou retira o vínculo de quem indicou uma organização que ainda não representa.
- Indicador e selo na aba Admin com o que espera análise, e grupo Comunidade no histórico de atualizações.
- Histórico de análises (envios, decisões e motivos) na página da publicação, para quem a mantém.
- Dados de exemplo da Comunidade em `bin/dados-exemplo.php`, com eventos próximos e um encerrado.
- Guia do módulo em `docs/comunidade.md`, com o fluxo, as permissões, os cuidados de privacidade e cada critério de aceitação ligado ao teste que o confere.
- Testes automatizados sem dependências (`php bin/testes.php`), com banco de teste separado, incluindo testes pelo navegador (acesso, CSRF, XSS, envio, filtros e imagens) num servidor embutido. Rodam no GitHub com MySQL 8.0 e MariaDB 10.6.

### Alterado
- Ao excluir uma conta, o conteúdo da Comunidade que só aquela pessoa mantinha é arquivado.
- `cfg_salvar()` passa a atualizar as configurações já lidas na mesma requisição.
- O `publicar.sh` preserva as imagens da Comunidade em atualizações.
- Barra de abas com a nova aba Comunidade. O cache do app instalado passa para `ei-v4`.
- Etiquetas longas quebram linha nos cartões da Comunidade em telas estreitas.
- Cartões de pedidos no painel quebram linhas longas em vez de vazar da tela no celular.
- `processar_foto()` passa a usar as funções comuns `imagem_abrir()` e `imagem_gravar()`, sem mudar o resultado.

### Segurança (auditoria preliminar de 03/11/2026)
- **Confirmação de e-mail no cadastro.** Conta nova fica aguardando confirmação: não entra e não aparece nas buscas até clicar no link enviado (vale 48 horas). Dá para pedir um novo link. A administração pode confirmar à mão e desligar a exigência em Configurações, se o envio de e-mails do servidor não estiver funcionando. Contas que já existiam contam como confirmadas.
- **Cadastro sem revelar quem faz parte da rede.** Com a confirmação ligada, a resposta é a mesma para e-mail novo e para e-mail já cadastrado. Quem já tem conta recebe um aviso por e-mail.
- **TLS obrigatório no SMTP.** Se o STARTTLS não for estabelecido, o envio é cancelado antes do login. O certificado do servidor é conferido, e login sem criptografia só é aceito com servidor na própria máquina.
- **Sessões.** Pedem login de novo depois de 14 dias sem uso (configurável). Trocar ou recuperar a senha, ou a administração definir uma nova, desconecta os outros aparelhos. Novo botão "Sair dos outros aparelhos" em Minha conta e no painel.
- **Limites de requisição** para cadastro, pedido de novo link de confirmação, recuperação de senha e envios na Comunidade, guardados só como hash. Pedir link de senha deixou de contar como tentativa de login, o que podia bloquear a entrada da pessoa.
- **Retenção de dados.** Limpeza diária (`bin/limpeza.php`, agendada pelo `publicar.sh`): depois de 180 dias (configurável), contas excluídas têm a foto apagada e os dados pessoais retirados do histórico. Cadastros não confirmados em 7 dias são removidos, e links e registros vencidos são apagados. A política de privacidade mostra o prazo.
- **Análise de segurança no GitHub:** busca de senhas e chaves em todo o histórico (gitleaks) e de padrões inseguros em PHP (Semgrep). Guia para proteger a branch `main` no `CONTRIBUTING.md`.

## [Em desenvolvimento] 0.6.0: Central Política

### Adicionado
- Estrutura do banco para a Central Política (`0004_central_politica.sql`): fontes, categorias, notícias, afirmações, evidências, histórico editorial, cache das APIs oficiais, votações, registros de sincronização e permissões extras de conta. Nenhuma tabela existente foi alterada.
- **Coleta de notícias** de feeds da Agência Brasil, Agência Câmara e Agência Senado (GDELT cadastrado e pausado), com frequência por fonte, normalização de URL, notícias repetidas ligadas à original, classificação por palavras-chave e pausa automática de fonte com falhas seguidas. Só guarda título, data, link e trecho curto.
- **Verificação assistida**: afirmações verificáveis extraídas por regras, busca automática dos projetos citados nas bases da Câmara e do Senado, consulta opcional à Google Fact Check Tools API e Índice de Suficiência de Evidências interno (versão `v1-2026-11`, regra dos 80 pontos). Nada é publicado automaticamente, e o índice nunca aparece em público.
- **Curadoria** em `/midia`, para a administração e para quem recebe a permissão de editor de mídia: fila, revisão com evidências, decisões com justificativa, correções com antes e depois, fontes, categorias e histórico.
- **Projetos de lei e votações** em `/politica`: busca nas duas Casas, página do projeto com autoria, situação informada pela API e tramitação, e votações do Plenário sincronizadas todo dia, com votos nominais quando existem. Nada é inferido: campo ausente aparece como não informado.
- Comando `bin/central.php` (coletar, triar, sincronizar votações e demonstração).
- Guia do módulo em `docs/central-politica.md` e 30 testes com respostas fictícias, sem acesso à internet.

### Alterado
- Na barra de abas, a aba Comunidade abre um menu com Comunidade e Central Política. O cache do app instalado passa para `ei-v5`.
- O `publicar.sh` instala `php-curl` e `php-xml` e agenda a coleta e a sincronização de votações.
- A limpeza diária apaga notícias rejeitadas ou arquivadas depois do prazo de retenção, além de registros de coleta e cache antigos.

### Segurança
- Cliente HTTP próprio contra SSRF: só domínios permitidos, só IPs públicos, conexão fixada no IP conferido, redirecionamentos conferidos de novo e limites de tamanho e tempo.
- XML lido sem entidades externas, e conteúdo externo sempre tratado como texto puro.

## [Em desenvolvimento] 0.8.0: salvos, recomendações, agenda e voluntariado

### Adicionado
- **Salvos**: perfis, eventos, iniciativas, organizações e chamadas de voluntariado ganham o botão Salvar. A lista fica em Minha conta, Salvos, e esconde o que saiu do ar sem apagar.
- **Lembrete de evento**: um aviso no sino um dia antes dos eventos salvos e dos mutirões em que a pessoa se inscreveu. Cada lembrete sai uma vez só.
- **Pôr na agenda**: eventos e mutirões com data baixam um arquivo `.ics` que abre na agenda do celular, com alarme 2 horas antes. Não usa serviço externo.
- **Recomendações nos perfis**: membros escrevem de 20 a 600 caracteres, sem links, sobre o serviço de outro membro. Tudo passa pela moderação antes de aparecer, e editar manda de novo para a análise. A pessoa do perfil pode pedir para a equipe rever uma recomendação publicada. Quem escreveu pode apagar quando quiser.
- **O que aparece no sino**: a pessoa desliga notícias da Central, lembretes, recomendações recebidas, inscrições nas suas chamadas e, na equipe, as tarefas das filas. Avisos sobre o que a própria pessoa enviou não desligam.
- **Enviar no WhatsApp** em perfis ("Indico..."), eventos, iniciativas, organizações, vagas, chamadas e notícias da Central, com o texto e o link prontos.
- **Agenda do mês** na Comunidade: calendário com os eventos publicados, filtros por tema, estado e cidade, e a lista do dia logo abaixo.
- **Números da rede** para a administração: cadastros por semana, tempo médio da moderação, perfis mais vistos e fontes mais publicadas na Central, com tabela para leitores de tela.
- **Visitas ao perfil**: contadas por dia e por sessão, sem guardar quem visitou. A pessoa vê quantas visitas teve nos últimos 30 dias, e só ela.
- **Mutirões e voluntariado**: quem mantém uma iniciativa ou organização publicada pede voluntários, com data ou de forma contínua, vagas opcionais e prazo de inscrição. A equipe analisa antes de abrir. Inscrição com um clique, e quem organiza vê nome, perfil e WhatsApp de quem se inscreveu (a pessoa é avisada disso antes). Vagas cheias fecham sozinhas, e a chamada sai do ar quando a data passa.
- Filas de recomendações e de voluntariado no painel e no sino da equipe.
- Chaves no painel para ligar e desligar recomendações e voluntariado.
- Migração `0006_engajamento.sql`, só com tabelas novas, e `database/reverter/0006_engajamento.sql` para desenvolvimento.

### Alterado
- A limpeza diária apaga visitas com mais de 400 dias, inscrições de chamadas fechadas há mais de um ano e salvos de itens que não existem mais.
- O cache do app instalado passa para `ei-v7`.

## [Em desenvolvimento] 0.7.0: avisos e atalhos

### Adicionado
- **Sino de avisos** ao lado da foto do perfil, com o número do que é novo, e a página `/avisos`. Avisa quando uma publicação da Comunidade é aprovada, recusada, arquivada pela equipe ou volta ao ar, quando uma representação é decidida e quando um pedido de alteração do perfil é respondido. Também mostra as notícias novas da Central Política e, para a equipe, o que chegou na moderação, nos pedidos e na curadoria. Abrir a página marca tudo como visto.
- **Atalhos na tela inicial** para a Comunidade e a Central Política, logo abaixo da busca, com o número de notícias novas. Cada atalho só aparece com o módulo ligado.
- Migração `0005_avisos.sql`, só com tabelas novas. Os avisos saem junto com a conta.

### Alterado
- A limpeza diária apaga avisos lidos há mais de 90 dias e qualquer aviso com mais de um ano.
- O cache do app instalado passa para `ei-v6`.
