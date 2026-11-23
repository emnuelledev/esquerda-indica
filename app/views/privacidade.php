<article class="texto-longo">
  <p>Esta política explica quais dados o app <strong>Esquerda Indica</strong> guarda, para que servem e quais são seus direitos, conforme a Lei Geral de Proteção de Dados (Lei 13.709/2018).</p>

  <h2>Quais dados guardamos</h2>
  <ul>
    <li>Nome do responsável e nome da empresa ou nome completo.</li>
    <li>Telefone, WhatsApp e Instagram, quando informados.</li>
    <li>Tipo de serviço, descrição profissional, estado, cidade e área de atendimento.</li>
    <li>Foto ou logo, quando enviada.</li>
    <li>CNPJ e razão social, quando você cadastra uma empresa, e as vagas de emprego que anunciar.</li>
    <li>E-mail e senha de acesso. A senha é guardada de forma criptografada e ninguém consegue lê-la.</li>
    <li>Registros de uso necessários à segurança, como data de acesso, alterações feitas no perfil e endereço IP.</li>
  </ul>

  <h2>Para que usamos</h2>
  <p>Os dados servem para montar seu perfil profissional e permitir que outros membros cadastrados encontrem e entrem em contato com você. Não vendemos nem repassamos seus dados a terceiros e não usamos para publicidade.</p>

  <h2>Vagas de emprego</h2>
  <p>As vagas são anunciadas por empresas com CNPJ. A candidatura acontece direto com a empresa, pelo WhatsApp, e-mail ou link que ela indicar. O app não recebe nem guarda currículos.</p>

  <h2>Quem pode ver</h2>
  <p>Seu perfil e seus contatos só aparecem para pessoas com cadastro ativo no app. A administração do grupo tem acesso aos dados para moderar a rede, bloquear perfis irregulares e atender pedidos de alteração.</p>

  <h2>Base legal</h2>
  <p>Usamos seus dados com base no seu consentimento, dado no momento do cadastro. Você pode retirá-lo quando quiser excluindo sua conta.</p>

  <h2>Seus direitos</h2>
  <ul>
    <li>Ver e corrigir seus dados pela área Minha conta.</li>
    <li>Excluir seu cadastro a qualquer momento, em Minha conta, opção Excluir meu cadastro.</li>
    <li>Pedir informações sobre o uso dos seus dados pelo e-mail abaixo.</li>
  </ul>

  <h2>Exclusão e guarda de registros</h2>
  <p>Ao excluir o cadastro, seu perfil sai do app imediatamente e deixa de aparecer nas buscas. Um registro do cadastro e das alterações fica guardado somente para a administração, para fins de segurança, prevenção de fraudes e cumprimento de obrigações legais. Esse registro não é exibido a outros membros.</p>
  <p>Esse registro fica guardado por <?= (int)cfg('retencao_excluidos_dias') ?> dias. Depois desse prazo, a foto é apagada e os dados pessoais (nome, contatos, perfil e endereço de acesso) são retirados do registro. Fica apenas a informação de que uma conta foi excluída e quando.</p>
  <p>Cadastros que não confirmam o e-mail em 7 dias são apagados por completo.</p>

  <h2>Contato</h2>
  <p>Dúvidas ou pedidos sobre seus dados: <a class="link" href="mailto:<?= e(config('email_contato')) ?>"><?= e(config('email_contato')) ?></a>.</p>
</article>
