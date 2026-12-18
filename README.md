# getAlive: tema WordPress

Catálogo de layouts de live para o OBS Studio. Stack: **WordPress + Parcel + TailwindCSS + JS + React + Swup**.

## Desenvolvimento

```bash
npm install
npm run dev     # parcel watch
npm run build   # build de produção em dist/ (limpa dist e cache antes)
```

`dist/` é versionado para o tema funcionar sem build no servidor.

| Pasta | O que tem |
|---|---|
| `inc/` | PHP do tema: tipos de post, REST, auth, Google, Twitch, downloads, LGPD, premium, painel e e-mails |
| `page-templates/` | Entrar/Criar conta, Minha conta, Solicitar, Sobre, Texto legal |
| `src/js/main.js` | Swup + módulos por página (`src/js/modules/`) |
| `src/js/react/` | Ilhas React: `TemplateExplorer`, `AuthApp`, `RequestForm` (`<div data-react="Nome">`) |
| `src/css/` | Tailwind (`main.css`) e estilo do `wp-login.php` (`login.css`) |
| `tools/` | Importador e publicador de templates, exportar/importar pacotes |
| `assets/admin-*.css`, `admin-dashboard.js` | Visual do painel (wp-admin), barra de cima e quadros do Início |

Na ativação, o tema cria as páginas (`/entrar`, `/criar-conta`, `/conta`, `/solicitar`, `/sobre`, `/politica-de-privacidade`), os menus, liga o cadastro de usuários e troca os permalinks para `/%postname%/`.

## Idiomas (português, inglês e espanhol)

Português é o padrão, sem prefixo; inglês fica em `/en/` e espanhol em `/es/`, com slugs traduzidos nas páginas do tema (`/en/about/`, `/es/acerca-de/`). O seletor de idioma fica no cabeçalho, no menu mobile, no rodapé e na tela de login. Tudo fica em `inc/i18n.php`, sem plugin.

| O que | Onde traduzir |
|---|---|
| Textos do código (PHP e JS) | Escritos em português com `__()`; traduções em `languages/en_US.l10n.php` e `languages/es_ES.l10n.php`. Texto novo no JS também entra em `ga_js_strings()` |
| Menus, estilos, títulos de página, textos da home | Vêm do banco em português e passam pelo mesmo dicionário. A home também tem "Página inicial (English/Español)" no Personalizar |
| Templates | `languages/templates/<slug>.json` (tagline, resumo, texto, recursos, requisitos, instalação e cenas, por idioma). O importador grava no template (`_ga_i18n`) e o pacote leva para a produção |
| Sobre e Política de Privacidade | `inc/content/about.<en/es>.html` e `privacy.<en/es>.html` |
| Título e descrição para buscadores | `inc/seo.php` |

Para saber o que falta traduzir (inclusive textos novos do banco e templates sem JSON):

```bash
php tools/i18n-check.php
```

## Painel (wp-admin)

O painel tem a cara do site: fontes do getAlive, escuro por padrão (botão de sol/lua na barra de cima para o claro, guardado no navegador), menu enxuto em grupos (Catálogo, Comunidade, Site, Sistema) e o resto do WordPress na página **Mais**. Código em `inc/admin.php`, `assets/admin-ui.css` e `assets/admin-bar.css`.

**Início** (`inc/dashboard.php`, números em `inc/stats.php`): quadros que carregam sozinhos, com período de 7, 28 ou 90 dias:

| Quadro | O que mostra |
|---|---|
| Visão geral | Downloads, cadastros, pessoas ativas, pedidos e favoritos, com a variação e o gráfico do período |
| Templates mais baixados | Ranking com miniatura, downloads, pessoas e favoritos |
| Quem mais baixou | As pessoas com mais downloads no período |
| Novos usuários | Últimos cadastros, como entraram (Google, Twitch ou e-mail) e idioma |
| Ações recentes | Downloads, favoritos, pedidos e contas, com filtro por tipo |
| Solicitações | Funil por status e os pedidos esperando resposta |
| Catálogo | Publicados, rascunhos, sem arquivo, sem download, mais favoritados |
| Público | Contas, quanto baixam, Google x Twitch x e-mail, idiomas |
| Saúde do site | E-mail, Google, Twitch, atualizações e o que precisa de atenção |

A equipe (administradores, editores, autores) fica fora dos números. Com poucos dados (site local), abra `wp-admin/?ga-demo=1` para ver os quadros com números de exemplo.

As listas também foram organizadas (`inc/admin-lists.php`): **Solicitações** com status em selo e filtro por status, **Usuários** com os mais novos primeiro, downloads, Google, Twitch ou e-mail, idioma e último acesso, e **Templates** com favoritos e ordenação por downloads.

## E-mails

Todo e-mail do site sai com o layout do getAlive (`inc/email.php`) e a tela **E-mails** do painel (`inc/communication.php`) mostra a prévia de cada um (os do usuário em pt, en e es), manda testes para o endereço que você escolher e liga ou desliga os envios automáticos:

| E-mail | Para | Padrão |
|---|---|---|
| Solicitação nova | equipe (Responder vai para a pessoa) | ligado |
| Cadastro novo | equipe | ligado |
| Boas-vindas | quem se cadastrou | desligado |
| Status do pedido | quem pediu (caixa "Avisar por e-mail" no pedido, com recado opcional) | desligado |
| Template novo | todos os usuários que não saíram da lista | desligado |
| Senha nova, conta criada no painel | o usuário | sempre (WordPress) |

O e-mail para o usuário sai no idioma da conta dele. **Template novo**: com o envio automático ligado, sai 15 minutos depois de publicar um template pela primeira vez (despublicar antes cancela); também dá para mandar à mão na caixa "Aviso por e-mail" do template. Sai em lotes de 20 por minuto, com link de sair da lista (e o cabeçalho de cancelar inscrição do Gmail); o usuário também liga e desliga em Minha conta › Perfil.

Para os e-mails chegarem (e não caírem no spam), crie uma conta de e-mail no domínio e ponha no `wp-config.php` do servidor:

```php
define( 'GA_SMTP_HOST', 'mail.seudominio.com.br' );
define( 'GA_SMTP_USER', 'nao-responda@seudominio.com.br' );
define( 'GA_SMTP_PASS', 'senha da conta' );
define( 'GA_SMTP_PORT', 465 ); // opcional: 465 (SSL) ou 587 (TLS)
```

Depois use **Testar a conexão** na tela E-mails: ela mostra as respostas do servidor se der erro.

## Configuração (painel → getAlive)

- **Google Client ID**: crie um ID do cliente OAuth do tipo "Aplicativo da Web" no Google Cloud Console e adicione a URL do site em "Origens JavaScript autorizadas". Sem ele, o botão do Google fica escondido.
- **Twitch Client ID e Client Secret**: crie um aplicativo em [dev.twitch.tv/console](https://dev.twitch.tv/console) (categoria "Website Integration", cliente "Confidential") e cadastre em "OAuth Redirect URLs" o endereço que a tela de configurações mostra (`https://<site>/wp-json/getalive/v1/auth/twitch/callback`). A Twitch só aceita HTTPS (ou `http://localhost`), então o login completo só funciona na produção. Sem os dois, o botão da Twitch fica escondido.
- **E-mails** de contato (aparece na Política de Privacidade) e dos avisos da equipe (solicitação e cadastro novos).
- **Scripts de estatística/marketing**: só rodam depois do aceite no banner de cookies.
- **Redes sociais** do rodapé.

## Templates

Cada template é um post `ga_template` com cenas, recursos, requisitos e o ZIP. O ZIP fica em `wp-content/uploads/getalive-private/` (bloqueado por `.htaccess`) e só é entregue a usuários logados por `?ga_download=ID` com nonce.

Para importar ou atualizar a partir da pasta do template:

```bash
php tools/import-template.php tools/templates/vapo.json
```

O manifesto aponta para a pasta de origem, as imagens das cenas e o ZIP (`dist/*.zip`, usa o mais recente). Rodar de novo atualiza o mesmo post e só reenvia o que mudou. As traduções de `languages/templates/<slug>.json` vão junto.

### Subir de uma vez (local e produção)

```bash
php tools/publish-template.php gamer --dry   # importa no local e mostra o que muda na produção
php tools/publish-template.php gamer --yes   # importa na produção (--draft: como rascunho; --local: só no local)
```

O publicador importa o manifesto no site local, monta o pacote e manda para a produção pela API (`getalive/v1/transfer`, só administradores), em pedaços de até 4 MB. Precisa de `tools/.remote.json`, fora do Git:

```json
{ "url": "https://getalive.appmaster.com.br", "user": "seu-usuario-admin", "password": "xxxx xxxx xxxx xxxx xxxx xxxx" }
```

A senha é uma **senha de aplicativo** (na produção: Usuários › Perfil › Senhas de aplicativo), que dá para revogar a qualquer hora sem mexer na senha da conta. Com o Claude Code, basta pedir "sobe o template X": a receita está em `.claude/skills/subir-template/SKILL.md`.

### Levar templates para a produção (sem migrar o banco)

Em **Templates → Exportar / Importar** (só administradores):

1. **No site local**, marque os templates e clique em **Baixar pacote**. O `.zip` leva textos, detalhes, estilos, cenas, imagens e o ZIP de download.
2. **Na produção**, envie o pacote em **Revisar pacote**. A tela mostra o que cada template vai virar (novo ou atualização, imagens novas, ZIP novo) e avisa se a cópia da produção foi editada depois da exportação. Desmarque o que não quiser e clique em **Importar selecionados**.

Só os templates marcados são criados ou atualizados, casando pelo slug. Nada mais muda: usuários, páginas, menus, configurações e os outros templates ficam como estão. Num template que já existe são mantidos a ordem, a data de publicação, o autor, o contador de downloads e o produto do WooCommerce. Imagens com o mesmo conteúdo são reaproveitadas, sem duplicar na biblioteca.

Pacote maior que o limite de envio do servidor: suba por FTP ou pelo Gerenciador de Arquivos para `wp-content/uploads/getalive-private/import/` (pasta protegida) e escolha-o na lista.

Pela linha de comando (no servidor, com `WP_PATH` apontando para o WordPress, como no `.cpanel.yml`):

```bash
php tools/export-templates.php cafe ratimbum            # ou --since=2026-11-01, ou --all; --out=pasta
php tools/import-package.php getalive-cafe-*.zip        # mostra o que vai acontecer, sem mudar nada
php tools/import-package.php getalive-cafe-*.zip --yes  # importa (pode limitar a slugs: ... cafe --yes)
```

O código fica em `inc/transfer.php`.

## Templates pagos (preparado, desligado)

Marcar "Template pago" + preço no painel deixa o template **oculto** no site até que:

1. o WooCommerce esteja ativo, e
2. "Venda de templates" esteja ligada em getAlive (menu do painel).

Com os dois, salvar o template cria/atualiza um produto virtual oculto no catálogo, a página do template vira a vitrine ("Comprar por R$ X" → checkout) e o download é liberado para quem comprou (`wc_customer_bought_product`).
