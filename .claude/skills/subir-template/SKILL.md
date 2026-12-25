---
name: subir-template
description: Sobe um template de live (OBS) novo ou atualizado para o site getAlive, da pasta em A:/projetos/getalive/obs-templates até a produção. Use quando pedirem "sobe o template X", "publica o X", "atualiza o X no site" ou "coloca o X no ar".
---

# Subir um template para o getAlive

Quem pede só diz o nome do template. Faça tudo, do começo ao fim, e no fim mostre os links.

PHP: `A:/sites/xampp/php/php.exe` (rode a partir da pasta do tema). Templates de origem: `A:/projetos/getalive/obs-templates/<pasta>`.

## 1. Achar a pasta e o manifesto

- Procure em `tools/templates/*.json` um manifesto cujo `source` aponte para a pasta pedida. Achou: é uma **atualização** (o slug é o do manifesto). Não achou: é um **template novo**; escolha um slug curto, em minúsculas, sem acento (ex.: `lofi`).
- A pasta tem `README.md`, `overlays/config.js`, `obs/`, `previews/*.jpg` e `dist/<Nome>-<data>.zip`.

## 2. Conferir o ZIP e as imagens

- O importador usa o ZIP mais recente de `dist/`. Se não houver ZIP, ou se algum arquivo de `overlays/`, `obs/`, `assets/`, `panels/` ou o `README.md` for mais novo que ele, gere de novo:
  `powershell -ExecutionPolicy Bypass -File A:/projetos/getalive/obs-templates/<pasta>/tools/empacotar.ps1`
  Se ele abortar (token no `config.js`), pare e avise: não publique com dado pessoal.
- As prévias ficam em `previews/` (1-comecando, 2-jogo, 3-conversa, 4-react, 5-ja-volto, 6-encerrando e extras). Se faltarem, gere com `bash _kit/fotos.sh <pasta> so-previas` dentro de `A:/projetos/getalive/obs-templates` (precisa do Chrome).

## 3. Escrever o manifesto (só template novo, ou se o conteúdo mudou)

`tools/templates/<slug>.json`, no formato de `tools/templates/gamer.json`. Leia o `README.md` e o `overlays/config.js` do template para escrever:

- `title`, `slug`, `source`, `version`, `resolution` (1920×1080), `obs_version` (30), `accent` (a cor principal do tema), `featured`, `zip` (`dist/*.zip`), `thumbnail` (`previews/1-comecando.jpg`);
- `tagline` (uma frase), `excerpt` (2 ou 3 frases, pensando em busca), `content` (HTML: `<p class="lead">…</p>` e mais 2 ou 3 parágrafos com as cenas em `<strong>`);
- `features` (10 a 12 itens), `requirements`, `install` (os passos do README, curtos);
- `scenes`: uma por imagem de `previews/`, na ordem, com `title`, `image` e `desc`;
- `styles`: use estilos que já existem (veja os outros manifestos); só crie um novo se nenhum servir;
- `platforms`: `twitch`, `youtube`, `kick`, `tiktok`.

Texto em português do Brasil, simples e direto, como nos outros manifestos. Não use travessão (—).

## 4. Traduções

`languages/templates/<slug>.json` com `en` e `es`, no formato de `languages/templates/gamer.json`: `tagline`, `excerpt`, `content`, `features`, `requirements`, `install` e `scenes` (`title` e `desc`, na mesma ordem do manifesto). Em espanhol, template é "plantilla". No `excerpt` em inglês, siga o padrão dos outros ("Free animated OBS overlay pack…"). Confira que o JSON é válido.

As traduções vão para a produção junto com o template (metadado `_ga_i18n`); não precisa esperar deploy.

## 5. Publicar

```bash
A:/sites/xampp/php/php.exe tools/publish-template.php <slug> --dry   # importa no local e mostra o que muda na produção
A:/sites/xampp/php/php.exe tools/publish-template.php <slug> --yes   # importa na produção
```

- Rascunho em vez de publicado: acrescente `--draft`.
- Se faltar `tools/.remote.json`, rode só com `--local` e explique ao usuário como criar (o formato está no começo de `tools/publish-template.php`: URL da produção, usuário administrador e uma senha de aplicativo criada em Usuários › Perfil na produção).
- Se der 404 na produção, o tema de lá ainda não tem a rota `getalive/v1/transfer`: o usuário precisa fazer o deploy do tema uma vez.
- Se a revisão avisar que a cópia da produção foi editada depois, pergunte antes de sobrescrever.

## 6. Conferir e contar

- Abra `http://getalive.local/templates/<slug>/` (e `/en/` e `/es/`) e confira capa, cenas e textos.
- Responda com o link da produção e do painel que o publicador mostrou. Se ele disser que o aviso por e-mail foi agendado, conte quando sai e que despublicar antes cancela.
- Não faça commit sem pedirem. Diga quais arquivos ficaram novos ou mudaram no tema (manifesto e traduções).
