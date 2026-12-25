<?php
/**
 * E-mails do getAlive: os modelos, a tela E-mails (prévia, testes e envios automáticos) e o aviso de
 * template novo para os usuários.
 *
 * Cada modelo é uma função ga_email_m_*( $d ) que devolve as chaves de ga_email_html() (inc/email.php) mais o
 * assunto. O envio de verdade e o teste usam a mesma função: o teste só troca os dados por um exemplo
 * (ga_email_examples) e põe "[Teste]" no assunto.
 *
 * Para a equipe os e-mails saem em português. Para o usuário, no idioma da conta (pt, en ou es): os textos
 * passam por __( ..., 'getalive' ) e são traduzidos em languages/<locale>.l10n.php.
 *
 * Envios automáticos (E-mails › Envios automáticos, option ga_email['auto']):
 *   request       aviso de solicitação nova para a equipe          (ligado)
 *   new_user      aviso de cadastro novo para a equipe             (ligado)
 *   welcome       boas-vindas para quem se cadastra                (desligado)
 *   status        status do pedido para quem pediu                 (desligado; dá para marcar em cada pedido)
 *   new_template  template novo para os usuários                   (desligado; dá para mandar à mão no template)
 *
 * Envio único, à mão na tela E-mails: "Conecte sua Twitch", para quem tem conta e ainda não conectou.
 */

defined( 'ABSPATH' ) || exit;

/** Envios automáticos e o que vem ligado de fábrica. */
const GA_EMAIL_AUTO = [
	'request'      => 1,
	'new_user'     => 1,
	'welcome'      => 0,
	'status'       => 0,
	'new_template' => 0,
];

/** Quantos e-mails de template novo saem por vez (a cada minuto). */
const GA_NEWS_BATCH = 20;

/** Minutos entre publicar um template e o aviso automático começar (dá tempo de desfazer). */
const GA_NEWS_DELAY = 15;

/** Este envio automático está ligado? */
function ga_email_auto( string $key ): bool {
	$auto = get_option( 'ga_email', [] )['auto'] ?? [];
	return (bool) ( $auto[ $key ] ?? GA_EMAIL_AUTO[ $key ] ?? 0 );
}

/** Endereço da tela E-mails (com outros argumentos, se vier). */
function ga_com_url( array $args = [] ): string {
	return add_query_arg( $args, admin_url( 'admin.php?page=ga-emails' ) );
}

/** Para onde vão os avisos da equipe. */
function ga_email_team_to(): string {
	return (string) ga_option( 'request_email', ga_contact_email() ) ?: (string) get_option( 'admin_email' );
}

/** Texto cinza dentro de um valor da tabela de dados. */
function ga_email_muted( string $text ): string {
	return '<span style="color:' . GA_EMAIL_COLOR['muted'] . ';font-size:13px">' . esc_html( $text ) . '</span>';
}

/** Endereço do site sem o prefixo de idioma da página atual (para depois pôr o do usuário). */
function ga_email_site_url( string $path = '' ): string {
	return untrailingslashit( set_url_scheme( get_option( 'home' ) ) ) . '/' . ltrim( $path, '/' );
}

/** Um endereço do site (página do tema ou link de template) no idioma do usuário. */
function ga_email_user_url( string $url, string $locale ): string {
	// links já montados com o idioma da página atual voltam ao português antes de trocar
	$root = ga_email_site_url();
	if ( str_starts_with( $url, $root ) ) {
		$rest = substr( $url, strlen( $root ) );
		foreach ( array_keys( GA_LANGS ) as $code ) {
			if ( GA_LANG_DEFAULT !== $code && str_starts_with( $rest, $code . '/' ) ) {
				$url = $root . ga_lang_map_path( substr( $rest, strlen( $code ) + 1 ), $code, GA_LANG_DEFAULT );
				break;
			}
		}
	}
	return ga_email_url( $url, $locale );
}

/**
 * Manda um modelo para um usuário, no idioma da conta dele. $model recebe o locale e devolve as chaves do e-mail.
 */
function ga_email_to_user( WP_User $user, callable $model, array $headers = [] ): bool {
	$locale = ga_email_user_locale( $user );
	return (bool) ga_email_in_locale( $locale, fn() => ga_email_send( $user->user_email, $model( $locale ), $headers ) );
}

/* ---------------------------------------------------------------------------
 * Modelos para a equipe (português)
 * ------------------------------------------------------------------------- */

/**
 * Solicitação nova. $d: id, titulo, descricao, nome, email, estilos, cenas, plataformas (listas), referencias (lista),
 * quando, idioma, painel, atividade.
 */
function ga_email_m_request( array $d ): array {
	$list  = fn( $items ) => $items ? esc_html( implode( ', ', $items ) ) : ga_email_muted( 'não escolheu' );
	$refs  = array_map( fn( $r ) => ga_email_link( $r ), array_filter( (array) $d['referencias'] ) );
	$corpo = ga_email_p( esc_html( $d['nome'] ) . ' pediu um template novo pelo site.' )
		. ga_email_box( '<b style="display:block;margin:0 0 6px;font-size:17px">' . esc_html( $d['titulo'] ) . '</b>' . nl2br( esc_html( $d['descricao'] ), false ), 'line-height:1.55' )
		. ga_email_data( [
			'Quem pediu'  => esc_html( $d['nome'] ) . '<br>' . ga_email_link( 'mailto:' . $d['email'], $d['email'] ),
			'Estilo'      => $list( $d['estilos'] ),
			'Cenas'       => $list( $d['cenas'] ),
			'Plataformas' => $list( $d['plataformas'] ),
			'Referências' => $refs ? implode( '<br>', $refs ) : ga_email_muted( 'nenhuma' ),
			'Idioma'      => esc_html( $d['idioma'] ),
			'Enviado'     => esc_html( $d['quando'] ),
		] )
		. ga_email_buttons( [
			[ $d['painel'], 'Ver no painel' ],
			[ 'mailto:' . $d['email'] . '?subject=' . rawurlencode( 'Sobre o seu pedido: ' . $d['titulo'] ), 'Responder', 'outline' ],
		] )
		. ga_email_note( 'Responder a este e-mail vai direto para ' . esc_html( $d['nome'] ) . '. Mude o status no painel para a pessoa acompanhar em Minha conta.' . ( $d['atividade'] ? ' ' . ga_email_link( $d['atividade'], 'Ver o que essa pessoa fez no site' ) . '.' : '' ) );

	return [
		'assunto'   => 'Pedido de template: ' . $d['titulo'],
		'etiqueta'  => 'Solicitação nova',
		'titulo'    => $d['titulo'],
		'previa'    => $d['nome'] . ' pediu um template: ' . wp_trim_words( $d['descricao'], 14 ),
		'corpo'     => $corpo,
		'rodape'    => 'Aviso automático de solicitação de template.',
		'responder' => $d['nome'] . ' <' . $d['email'] . '>',
	];
}

/** Cadastro novo. $d: nome, email, via (google|twitch|form), idioma, quando, total, perfil, atividade. */
function ga_email_m_new_user( array $d ): array {
	$via   = ga_via_label( $d['via'] ) ?: 'e-mail e senha';
	$corpo = ga_email_p( '<b>' . esc_html( $d['nome'] ) . '</b> criou uma conta no site.' )
		. ga_email_data( [
			'Nome'     => esc_html( $d['nome'] ),
			'E-mail'   => ga_email_link( 'mailto:' . $d['email'], $d['email'] ),
			'Entrou'   => esc_html( 'com ' . $via ),
			'Idioma'   => esc_html( $d['idioma'] ),
			'Cadastro' => esc_html( $d['quando'] ),
		] )
		. ga_email_p( 'Agora são <b>' . esc_html( number_format_i18n( (int) $d['total'] ) ) . '</b> contas de usuários.', 'margin-top:16px' )
		. ga_email_buttons( [ [ $d['perfil'], 'Ver no painel' ], [ $d['atividade'], 'Atividade', 'outline' ] ] )
		. ga_email_note( 'Desligue este aviso em E-mails › Envios automáticos.' );

	return [
		'assunto'  => 'Cadastro novo: ' . $d['nome'],
		'etiqueta' => 'Cadastro novo',
		'titulo'   => $d['nome'] . ' entrou no ' . wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
		'previa'   => $d['nome'] . ' (' . $d['email'] . ') criou uma conta com ' . $via . '.',
		'corpo'    => $corpo,
		'rodape'   => 'Aviso automático de cadastro.',
	];
}

/** Teste de envio. $d: para. */
function ga_email_m_test( array $d ): array {
	$conta = ga_smtp() ? 'pela conta ' . GA_SMTP_USER . ' (' . GA_SMTP_HOST . ', porta ' . ga_smtp_port() . ')' : 'pelo servidor, sem conta autenticada';
	$corpo = ga_email_p( 'Se você está lendo isto, o site conseguiu mandar e-mail. Confira se chegou na caixa de entrada (e não no spam).' )
		. ga_email_data( [
			'Para'      => esc_html( $d['para'] ),
			'Saiu'      => esc_html( $conta ),
			'Remetente' => esc_html( ga_email_from_name() ),
			'Quando'    => esc_html( wp_date( 'd/m/Y, H:i' ) ),
		] )
		. ga_email_button( ga_com_url(), 'Abrir a tela E-mails' );

	return [
		'assunto'  => 'Teste de envio do ' . wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
		'etiqueta' => 'Teste',
		'titulo'   => 'O e-mail está funcionando',
		'previa'   => 'Teste mandado pela tela E-mails do painel.',
		'corpo'    => $corpo,
		'rodape'   => 'Teste mandado pela tela E-mails do painel.',
	];
}

/* ---------------------------------------------------------------------------
 * Modelos para o usuário (no idioma dele; chame dentro de ga_email_in_locale)
 * ------------------------------------------------------------------------- */

/** Boas-vindas. $d: nome, locale. */
function ga_email_m_welcome( array $d ): array {
	$site  = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	$url   = fn( $page ) => ga_email_user_url( ga_page_url( $page ), $d['locale'] );
	$corpo = ga_email_p( esc_html__( 'Agora você pode baixar os templates de graça, salvar seus favoritos e pedir um layout novo para a sua live.', 'getalive' ) )
		. ga_email_h2( __( 'Como começar', 'getalive' ) )
		. ga_email_steps( [
			esc_html__( 'Escolha um template na galeria.', 'getalive' ),
			esc_html__( 'Baixe o ZIP e rode o instalador: ele já deixa tudo com o seu nome e as suas redes.', 'getalive' ),
			esc_html__( 'Abra o OBS Studio e escolha a coleção de cenas.', 'getalive' ),
		] )
		. ga_email_buttons( [
			[ $url( 'templates' ), __( 'Ver os templates', 'getalive' ) ],
			[ $url( 'install' ), __( 'Como instalar no OBS', 'getalive' ), 'outline' ],
		] )
		. ga_email_note( sprintf(
			/* translators: %s: link "pedir um template" */
			esc_html__( 'Não achou o que queria? Você pode %s e acompanhar o pedido em Minha conta.', 'getalive' ),
			ga_email_link( $url( 'request' ), __( 'pedir um template', 'getalive' ) )
		) );

	return [
		/* translators: %s: nome do site */
		'assunto'  => sprintf( __( 'Boas-vindas ao %s', 'getalive' ), $site ),
		'etiqueta' => __( 'Conta criada', 'getalive' ),
		/* translators: %s: primeiro nome */
		'titulo'   => sprintf( __( 'Oi, %s! Sua conta está pronta.', 'getalive' ), $d['nome'] ),
		'previa'   => __( 'Baixe templates de graça, salve favoritos e peça um layout novo para a sua live.', 'getalive' ),
		'corpo'    => $corpo,
		/* translators: %s: nome do site */
		'rodape'   => sprintf( __( 'Você recebeu este e-mail porque criou uma conta no %s.', 'getalive' ), $site ),
	];
}

/** Textos de cada status do pedido (título e parágrafo). */
function ga_email_status_texts(): array {
	return [
		'received'   => [ __( 'Recebemos o seu pedido', 'getalive' ), __( 'Sua ideia chegou aqui. A gente avisa quando ela andar.', 'getalive' ) ],
		'reviewing'  => [ __( 'Seu pedido está em análise', 'getalive' ), __( 'A gente está olhando a sua ideia com carinho para ver como ela vira um template.', 'getalive' ) ],
		'production' => [ __( 'Seu template está em produção', 'getalive' ), __( 'Boa notícia: o seu pedido entrou na produção. Quando ficar pronto, a gente avisa por aqui.', 'getalive' ) ],
		'published'  => [ __( 'Seu template chegou!', 'getalive' ), __( 'O template que você pediu está no ar. É só baixar, instalar no OBS e abrir a live.', 'getalive' ) ],
		'declined'   => [ __( 'Sobre o seu pedido', 'getalive' ), __( 'Dessa vez a gente não vai conseguir fazer esse template. Obrigado por mandar a ideia: ela ajuda a escolher os próximos.', 'getalive' ) ],
	];
}

/** Mudou o status do pedido. $d: nome, titulo, status, nota, template (id ou 0), locale. */
function ga_email_m_status( array $d ): array {
	$texts  = ga_email_status_texts();
	$status = isset( $texts[ $d['status'] ] ) ? $d['status'] : 'reviewing';
	$label  = ga_request_statuses()[ $status ];
	$tones  = [ 'received' => [ '#fff4dc', '#8a5300' ], 'reviewing' => [ '#e3eeff', '#1d4ed8' ], 'production' => [ '#efe8ff', '#4f12c4' ], 'published' => [ '#e4f8ea', '#15803d' ], 'declined' => [ '#efeff3', '#4a4a55' ] ];
	$conta  = ga_email_user_url( ga_account_tab_url( 'solicitacoes' ), $d['locale'] );

	$corpo = ga_email_p( sprintf(
		/* translators: %s: primeiro nome */
		esc_html__( 'Oi, %s!', 'getalive' ),
		esc_html( $d['nome'] )
	) . ' ' . esc_html( $texts[ $status ][1] ) );
	$corpo .= ga_email_box(
		'<span style="display:block;margin:0 0 4px;' . ga_email_font( 13, 'muted' ) . '">' . esc_html__( 'Seu pedido', 'getalive' ) . '</span>'
		. '<b style="display:block;margin:0 0 10px;font-size:17px;line-height:1.35">' . esc_html( $d['titulo'] ) . '</b>'
		. ga_email_chip( $label, $tones[ $status ][0], $tones[ $status ][1] )
	);
	if ( '' !== trim( (string) $d['nota'] ) ) {
		$corpo .= ga_email_h2( __( 'Recado da equipe', 'getalive' ) ) . ga_email_p( nl2br( esc_html( $d['nota'] ), false ) );
	}
	$buttons = [];
	if ( 'published' === $status && $d['template'] && get_post( $d['template'] ) ) {
		$buttons[] = [ ga_email_user_url( get_permalink( $d['template'] ), $d['locale'] ), __( 'Ver o template', 'getalive' ) ];
	}
	$buttons[] = [ $conta, __( 'Acompanhar meus pedidos', 'getalive' ), $buttons ? 'outline' : 'signal' ];
	$corpo    .= ga_email_buttons( $buttons );

	return [
		/* translators: 1: título do pedido, 2: status */
		'assunto'  => sprintf( __( 'Seu pedido "%1$s": %2$s', 'getalive' ), $d['titulo'], $label ),
		'etiqueta' => __( 'Seu pedido de template', 'getalive' ),
		'titulo'   => $texts[ $status ][0],
		'previa'   => $texts[ $status ][1],
		'corpo'    => $corpo,
		'rodape'   => __( 'Você recebeu este e-mail porque pediu um template no site.', 'getalive' ),
	];
}

/** Template novo. $d: template (id), usuario (id, para o link de sair da lista), locale. */
function ga_email_m_new_template( array $d ): array {
	$post   = get_post( $d['template'] );
	$site   = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	$code   = ga_email_lang_code( $d['locale'] );
	$i18n   = $post ? ga_template_i18n( $post, $code ) : [];
	$title  = $post ? get_the_title( $post ) : '';
	$tag    = $i18n['tagline'] ?? (string) get_post_meta( $post->ID ?? 0, '_ga_tagline', true );
	$url    = $post ? ga_email_user_url( get_permalink( $post ), $d['locale'] ) : ga_email_site_url();
	$all    = ga_email_user_url( ga_page_url( 'templates' ), $d['locale'] );
	$img    = $post ? ( get_the_post_thumbnail_url( $post, 'large' ) ?: get_the_post_thumbnail_url( $post, 'ga-card' ) ) : '';
	$styles = $post ? array_map( fn( $t ) => __( $t->name, 'getalive' ), get_the_terms( $post, 'ga_style' ) ?: [] ) : []; // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText -- nomes dos estilos, traduzidos no dicionário
	$scenes = $post ? count( array_filter( (array) get_post_meta( $post->ID, '_ga_scenes', true ), fn( $s ) => ! empty( $s['title'] ) ) ) : 0;
	$plats  = $post ? array_map( 'ga_platform_label', (array) get_post_meta( $post->ID, '_ga_platforms', true ) ) : [];

	$corpo = '';
	if ( $img ) {
		$corpo .= '<div style="margin:0 0 20px"><a href="' . esc_url( $url ) . '" style="display:block;text-decoration:none"><img src="' . esc_url( $img ) . '" width="516" alt="' . esc_attr( $title ) . '" style="display:block;width:100%;max-width:516px;height:auto;border:0;border-radius:14px;background:#08080a"></a></div>';
	}
	if ( $tag ) {
		$corpo .= ga_email_p( esc_html( $tag ), 'font-size:16px' );
	}
	$corpo .= ga_email_data( array_filter( [
		__( 'Estilo', 'getalive' )      => esc_html( implode( ', ', $styles ) ),
		__( 'Cenas', 'getalive' )       => $scenes ? esc_html( (string) $scenes ) : '',
		__( 'Plataformas', 'getalive' ) => esc_html( implode( ', ', $plats ) ),
		__( 'Preço', 'getalive' )       => get_post_meta( $post->ID ?? 0, '_ga_premium', true ) ? '' : esc_html__( 'Grátis', 'getalive' ),
	] ) );
	$corpo .= ga_email_buttons( [ [ $url, __( 'Ver o template', 'getalive' ) ], [ $all, __( 'Todos os templates', 'getalive' ), 'outline' ] ] );
	$corpo .= ga_email_note(
		/* translators: %s: nome do site */
		sprintf( esc_html__( 'Você recebe os avisos de templates novos porque tem uma conta no %s.', 'getalive' ), esc_html( $site ) )
		. ' ' . ga_email_link( ga_news_unsubscribe_url( (int) $d['usuario'] ), __( 'Não quero mais receber esses avisos', 'getalive' ) ) . '.'
	);

	return [
		/* translators: %s: nome do template */
		'assunto'  => sprintf( __( 'Template novo: %s', 'getalive' ), $title ),
		/* translators: %s: nome do site */
		'etiqueta' => sprintf( __( 'Novo no %s', 'getalive' ), $site ),
		'titulo'   => $title,
		'previa'   => $tag,
		'corpo'    => $corpo,
		'rodape'   => __( 'Aviso de template novo.', 'getalive' ),
	];
}

/** Novidade: conectar a Twitch. $d: nome, usuario (id, para o link de sair da lista), locale. */
function ga_email_m_twitch( array $d ): array {
	$site  = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	$conta = ga_email_user_url( ga_account_tab_url( 'perfil' ), $d['locale'] ) . '#twitch';
	$corpo = ga_email_p( sprintf(
		/* translators: %s: nome do site */
		esc_html__( 'Agora dá para entrar no %s com a sua conta da Twitch: um clique, sem senha.', 'getalive' ),
		esc_html( $site )
	) )
		. ga_email_p( esc_html__( 'Conecte a Twitch à conta que você já tem e continue com seus favoritos, downloads e pedidos. Leva poucos segundos:', 'getalive' ) )
		. ga_email_steps( [
			esc_html__( 'Abra Minha conta › Perfil.', 'getalive' ),
			esc_html__( 'Clique em "Conectar a Twitch" e autorize.', 'getalive' ),
			esc_html__( 'Pronto: da próxima vez, é só "Continuar com a Twitch" no login.', 'getalive' ),
		] )
		. ga_email_buttons( [ [ $conta, __( 'Conectar a Twitch', 'getalive' ) ] ] )
		. ga_email_note(
			/* translators: %s: nome do site */
			sprintf( esc_html__( 'Você recebeu esta novidade porque tem uma conta no %s.', 'getalive' ), esc_html( $site ) )
			. ' ' . ga_email_link( ga_news_unsubscribe_url( (int) $d['usuario'] ), __( 'Não quero mais receber esses avisos', 'getalive' ) ) . '.'
		);

	return [
		/* translators: %s: nome do site */
		'assunto'  => sprintf( __( 'Novidade: entre no %s com a Twitch', 'getalive' ), $site ),
		'etiqueta' => __( 'Novidade', 'getalive' ),
		/* translators: %s: primeiro nome */
		'titulo'   => sprintf( __( 'Oi, %s! Conecte sua Twitch.', 'getalive' ), $d['nome'] ),
		'previa'   => __( 'Agora dá para entrar com a Twitch, num clique e sem senha.', 'getalive' ),
		'corpo'    => $corpo,
		'rodape'   => __( 'Aviso de novidade no site.', 'getalive' ),
	];
}

/** "Esqueci a senha". $d: login, url. */
function ga_email_m_password( array $d ): array {
	$site  = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	$corpo = ga_email_p( sprintf(
		/* translators: %s: e-mail ou usuário da conta */
		esc_html__( 'Alguém (provavelmente você) pediu para trocar a senha da conta %s.', 'getalive' ),
		'<b>' . esc_html( $d['login'] ) . '</b>'
	) )
		. ga_email_p( esc_html__( 'Clique no botão para criar uma senha nova:', 'getalive' ) )
		. ga_email_button( $d['url'], __( 'Criar senha nova', 'getalive' ) )
		. ga_email_note( esc_html__( 'Se não foi você, é só ignorar este e-mail: sua senha continua a mesma. O link vale por 24 horas.', 'getalive' ) );

	return [
		/* translators: %s: nome do site */
		'assunto'  => sprintf( __( 'Crie uma senha nova no %s', 'getalive' ), $site ),
		'etiqueta' => __( 'Senha', 'getalive' ),
		'titulo'   => __( 'Vamos criar uma senha nova', 'getalive' ),
		'previa'   => __( 'O link para criar uma senha nova vale por 24 horas.', 'getalive' ),
		'corpo'    => $corpo,
		'rodape'   => __( 'Você recebeu este e-mail porque alguém pediu para trocar a senha no site.', 'getalive' ),
	];
}

/** Conta criada no painel (Usuários › Adicionar). $d: nome, login, url. */
function ga_email_m_account( array $d ): array {
	$site  = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	$corpo = ga_email_p( sprintf(
		/* translators: %s: nome do site */
		esc_html__( 'Criamos uma conta para você no %s.', 'getalive' ),
		esc_html( $site )
	) . ' ' . esc_html__( 'Para entrar, crie a sua senha:', 'getalive' ) )
		. ga_email_data( [ __( 'Seu usuário', 'getalive' ) => '<b>' . esc_html( $d['login'] ) . '</b>' ] )
		. ga_email_button( $d['url'], __( 'Criar minha senha', 'getalive' ) )
		. ga_email_note( esc_html__( 'O link vale por 24 horas. Se ele vencer, use "Esqueci a senha" na tela de entrar.', 'getalive' ) );

	return [
		/* translators: %s: nome do site */
		'assunto'  => sprintf( __( 'Sua conta no %s', 'getalive' ), $site ),
		'etiqueta' => __( 'Conta criada', 'getalive' ),
		/* translators: %s: primeiro nome */
		'titulo'   => sprintf( __( 'Oi, %s! Sua conta está pronta.', 'getalive' ), $d['nome'] ),
		'previa'   => __( 'Crie a sua senha para entrar.', 'getalive' ),
		'corpo'    => $corpo,
		'rodape'   => __( 'Você recebeu este e-mail porque criaram uma conta para você no site.', 'getalive' ),
	];
}

/* ---------------------------------------------------------------------------
 * Envios de verdade
 * ------------------------------------------------------------------------- */

/** Os dados de uma solicitação para o modelo. */
function ga_email_request_data( int $id ): ?array {
	$post = get_post( $id );
	$user = $post ? get_userdata( (int) $post->post_author ) : null;
	if ( ! $post || ! $user ) {
		return null;
	}
	return [
		'id'          => $id,
		'titulo'      => $post->post_title,
		'descricao'   => wp_strip_all_tags( $post->post_content ),
		'nome'        => $user->display_name,
		'email'       => $user->user_email,
		'estilos'     => array_values( (array) get_post_meta( $id, '_ga_vibes', true ) ),
		'cenas'       => array_values( (array) get_post_meta( $id, '_ga_scenes', true ) ),
		'plataformas' => array_values( (array) get_post_meta( $id, '_ga_platforms', true ) ),
		'referencias' => array_values( (array) get_post_meta( $id, '_ga_references', true ) ),
		'quando'      => get_the_date( 'd/m/Y, H:i', $post ),
		'idioma'      => GA_LANGS[ ga_email_lang_code( ga_email_user_locale( $user ) ) ]['name'],
		'painel'      => admin_url( "post.php?post={$id}&action=edit" ),
		'atividade'   => function_exists( 'ga_user_activity_url' ) ? (string) ga_user_activity_url( $user->ID ) : '',
	];
}

/** Aviso de solicitação nova para a equipe (inc/requests.php). */
function ga_email_send_request( int $id ): bool {
	$d = ga_email_request_data( $id );
	if ( ! $d || ! ga_email_auto( 'request' ) ) {
		return false;
	}
	return ga_email_in_locale( 'pt_BR', fn() => ga_email_send( ga_email_team_to(), ga_email_m_request( $d ) ) );
}

/** Status do pedido para quem pediu. */
function ga_email_send_status( int $id, string $status, string $note = '' ): bool {
	$post = get_post( $id );
	$user = $post ? get_userdata( (int) $post->post_author ) : null;
	if ( ! $user || 'received' === $status ) {
		return false;
	}
	return ga_email_to_user( $user, fn( $locale ) => ga_email_m_status( [
		'nome'     => $user->first_name ?: $user->display_name,
		'titulo'   => $post->post_title,
		'status'   => $status,
		'nota'     => $note,
		'template' => (int) get_post_meta( $id, '_ga_template_id', true ),
		'locale'   => $locale,
	] ) );
}

// Boas-vindas logo depois do cadastro (e-mail, Google ou Twitch).
add_action( 'ga_user_registered', function ( $user_id ) {
	$user = get_userdata( (int) $user_id );
	if ( ! $user || ! ga_email_auto( 'welcome' ) ) {
		return;
	}
	ga_email_to_user( $user, fn( $locale ) => ga_email_m_welcome( [ 'nome' => $user->first_name ?: $user->display_name, 'locale' => $locale ] ) );
}, 20 );

// Aviso de cadastro novo para a equipe: liga/desliga e ganha o layout.
add_filter( 'wp_send_new_user_notification_to_admin', fn( $send ) => $send && ga_email_auto( 'new_user' ) );

add_filter( 'wp_new_user_notification_email_admin', function ( $e, $user ) {
	$consent = get_user_meta( $user->ID, 'ga_privacy_consent', true );
	$a       = ga_email_in_locale( 'pt_BR', fn() => ga_email_m_new_user( [
		'nome'      => $user->display_name,
		'email'     => $user->user_email,
		'via'       => ga_user_via( $user->ID ),
		'idioma'    => GA_LANGS[ ga_email_lang_code( ga_email_user_locale( $user ) ) ]['name'],
		'quando'    => wp_date( 'd/m/Y, H:i', strtotime( $user->user_registered . ' UTC' ) ),
		'total'     => count_users()['avail_roles']['subscriber'] ?? 0,
		'perfil'    => admin_url( 'user-edit.php?user_id=' . $user->ID ),
		'atividade' => function_exists( 'ga_user_activity_url' ) ? (string) ga_user_activity_url( $user->ID ) : '',
	] ) );
	// O WordPress manda para o admin_email; aqui vai para o e-mail dos avisos da equipe.
	return array_merge( ga_email_wp_filter( $e, $a, 'pt_BR' ), [ 'to' => ga_email_team_to() ] );
}, 10, 2 );

/** Endereço de redefinição de senha dentro do texto que o WordPress montou. */
function ga_email_reset_url( string $text ): string {
	return preg_match( '#https?://\S*action=rp\S*#', $text, $m ) ? rtrim( $m[0], '>' ) : '';
}

/** Troca o e-mail que o WordPress ia mandar ($e: to, subject, message, headers) pelo modelo, já em HTML. */
function ga_email_wp_filter( array $e, array $a, string $locale ): array {
	$headers   = array_filter( is_array( $e['headers'] ?? '' ) ? $e['headers'] : explode( "\n", str_replace( "\r\n", "\n", (string) ( $e['headers'] ?? '' ) ) ) );
	$headers[] = 'Content-Type: text/html; charset=UTF-8';
	return array_merge( $e, [
		'subject' => str_replace( '%', '%%', $a['assunto'] ), // o WordPress passa alguns assuntos pelo sprintf
		'message' => ga_email_in_locale( $locale, fn() => ga_email_html( $a ) ),
		'headers' => $headers,
	] );
}

// "Esqueci a senha", no idioma da conta.
add_filter( 'retrieve_password_notification_email', function ( $e, $key, $login, $user ) {
	$url = ga_email_reset_url( (string) $e['message'] ) ?: network_site_url( 'wp-login.php?action=rp&key=' . $key . '&login=' . rawurlencode( $login ), 'login' );
	$loc = $user instanceof WP_User && ! ga_is_team( $user ) ? ga_email_user_locale( $user ) : 'pt_BR';
	$a   = ga_email_in_locale( $loc, fn() => ga_email_m_password( [ 'login' => $user instanceof WP_User ? $user->user_email : $login, 'url' => $url ] ) );
	return ga_email_wp_filter( $e, $a, $loc );
}, 10, 4 );

// Conta criada no painel com "Enviar e-mail ao novo usuário".
add_filter( 'wp_new_user_notification_email', function ( $e, $user ) {
	$url = ga_email_reset_url( (string) $e['message'] );
	if ( ! $url ) {
		return $e;
	}
	$loc = ga_is_team( $user ) ? 'pt_BR' : ga_email_user_locale( $user );
	$a   = ga_email_in_locale( $loc, fn() => ga_email_m_account( [ 'nome' => $user->first_name ?: $user->display_name, 'login' => $user->user_login, 'url' => $url ] ) );
	return ga_email_wp_filter( $e, $a, $loc );
}, 10, 2 );

/* ---------------------------------------------------------------------------
 * Aviso de template novo
 * ------------------------------------------------------------------------- */

/** Quem recebe: contas de usuário (sem a equipe) que não saíram da lista. */
function ga_news_recipients(): array {
	return array_map( 'intval', get_users( [
		'role__not_in' => [ 'administrator', 'editor', 'author', 'contributor', 'shop_manager' ],
		'fields'       => 'ID',
		'meta_query'   => [ // phpcs:ignore WordPress.DB.SlowDBQuery
			'relation' => 'OR',
			[ 'key' => 'ga_news_optout', 'compare' => 'NOT EXISTS' ],
			[ 'key' => 'ga_news_optout', 'value' => '1', 'compare' => '!=' ],
		],
	] ) );
}

/** Assinatura do link de sair da lista. */
function ga_news_token( int $user_id ): string {
	return substr( hash_hmac( 'sha256', 'ga-news|' . $user_id, wp_salt( 'auth' ) ), 0, 24 );
}

function ga_news_unsubscribe_url( int $user_id ): string {
	return add_query_arg( [ 'ga_news_off' => $user_id, 'k' => ga_news_token( $user_id ) ], ga_email_site_url() );
}

// Sair da lista pelo link do e-mail (sem precisar entrar). Aceita o clique (GET) e o "cancelar inscrição" do Gmail (POST).
add_action( 'init', function () {
	if ( ! isset( $_GET['ga_news_off'], $_GET['k'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		return;
	}
	$id = absint( $_GET['ga_news_off'] ); // phpcs:ignore WordPress.Security.NonceVerification
	$ok = $id && get_userdata( $id ) && hash_equals( ga_news_token( $id ), sanitize_text_field( wp_unslash( $_GET['k'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification
	if ( $ok ) {
		update_user_meta( $id, 'ga_news_optout', '1' );
	}
	if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
		status_header( $ok ? 200 : 400 );
		exit;
	}
	$back = ga_email_user_url( ga_account_tab_url( 'perfil' ), $ok ? ga_email_user_locale( get_userdata( $id ) ) : 'pt_BR' );
	wp_die(
		$ok
			? '<h1>' . esc_html__( 'Pronto, você saiu da lista.', 'getalive' ) . '</h1><p>' . esc_html__( 'Você não vai mais receber os avisos de templates novos e novidades do site. Os e-mails da sua conta (senha, pedidos) continuam chegando.', 'getalive' ) . '</p><p><a href="' . esc_url( $back ) . '">' . esc_html__( 'Mudou de ideia? Ligue de novo em Minha conta.', 'getalive' ) . '</a></p>'
			: '<h1>' . esc_html__( 'Link inválido', 'getalive' ) . '</h1><p>' . esc_html__( 'Desligue os avisos em Minha conta › Perfil.', 'getalive' ) . '</p>',
		esc_html__( 'Templates novos e novidades', 'getalive' ),
		[ 'response' => $ok ? 200 : 400 ]
	);
}, 1 );

/** Estado do aviso de um template: null (nunca saiu) ou [quando, total, enviados, falhas, fila, fim]. */
function ga_news_state( int $post_id ): ?array {
	$s = get_post_meta( $post_id, '_ga_news', true );
	return is_array( $s ) ? $s : null;
}

/**
 * Começa o aviso de template novo (em lotes, pelo cron). Devolve quantas pessoas vão receber.
 * Sem $force, não repete um aviso que já saiu.
 */
function ga_news_start( int $post_id, bool $force = false ): int {
	$post = get_post( $post_id );
	if ( ! $post || 'ga_template' !== $post->post_type || 'publish' !== $post->post_status || ( ! $force && ga_news_state( $post_id ) ) ) {
		return 0;
	}
	$ids = ga_news_recipients();
	update_post_meta( $post_id, '_ga_news', [
		'quando'   => current_time( 'mysql' ),
		'total'    => count( $ids ),
		'enviados' => 0,
		'falhas'   => 0,
		'fila'     => $ids,
		'fim'      => $ids ? '' : current_time( 'mysql' ),
	] );
	if ( $ids ) {
		$pending = array_unique( array_merge( (array) get_option( 'ga_news_pending', [] ), [ $post_id ] ) );
		update_option( 'ga_news_pending', array_values( $pending ), false );
		if ( ! wp_next_scheduled( 'ga_news_batch' ) ) {
			wp_schedule_single_event( time(), 'ga_news_batch' );
		}
	}
	return count( $ids );
}

// Um lote por vez; agenda o próximo enquanto houver fila.
add_action( 'ga_news_batch', function () {
	$pending = array_values( array_filter( (array) get_option( 'ga_news_pending', [] ) ) );
	if ( ! $pending ) {
		return;
	}
	$post_id = (int) $pending[0];
	$s       = ga_news_state( $post_id );
	if ( ! $s || ! $s['fila'] || 'publish' !== get_post_status( $post_id ) ) {
		if ( $s && $s['fila'] ) {
			$s['fila'] = []; // despublicado no meio: para
			$s['fim']  = current_time( 'mysql' );
			update_post_meta( $post_id, '_ga_news', $s );
		}
		update_option( 'ga_news_pending', array_slice( $pending, 1 ), false );
	} else {
		$lote = array_splice( $s['fila'], 0, GA_NEWS_BATCH );
		foreach ( $lote as $uid ) {
			$user = get_userdata( (int) $uid );
			if ( ! $user || '1' === get_user_meta( $user->ID, 'ga_news_optout', true ) ) {
				continue;
			}
			$headers = [
				'List-Unsubscribe: <' . ga_news_unsubscribe_url( $user->ID ) . '>',
				'List-Unsubscribe-Post: List-Unsubscribe=One-Click',
			];
			$ok = ga_email_to_user( $user, fn( $locale ) => ga_email_m_new_template( [ 'template' => $post_id, 'usuario' => $user->ID, 'locale' => $locale ] ), $headers );
			++$s[ $ok ? 'enviados' : 'falhas' ];
		}
		if ( ! $s['fila'] ) {
			$s['fim'] = current_time( 'mysql' );
			update_option( 'ga_news_pending', array_slice( $pending, 1 ), false );
		}
		update_post_meta( $post_id, '_ga_news', $s );
	}
	if ( get_option( 'ga_news_pending' ) && ! wp_next_scheduled( 'ga_news_batch' ) ) {
		wp_schedule_single_event( time() + MINUTE_IN_SECONDS, 'ga_news_batch' );
	}
} );

// Publicou um template pela primeira vez: com o envio automático ligado, o aviso sai alguns minutos depois.
add_action( 'transition_post_status', function ( $new, $old, $post ) {
	if ( 'ga_template' !== $post->post_type || 'publish' !== $new || 'publish' === $old || ga_news_state( $post->ID ) || ! ga_email_auto( 'new_template' ) ) {
		return;
	}
	if ( ! wp_next_scheduled( 'ga_news_auto', [ $post->ID ] ) ) {
		wp_schedule_single_event( time() + GA_NEWS_DELAY * MINUTE_IN_SECONDS, 'ga_news_auto', [ $post->ID ] );
	}
}, 10, 3 );
add_action( 'ga_news_auto', fn( $post_id ) => ga_news_start( (int) $post_id ) );

// Caixa "Aviso por e-mail" no template.
add_action( 'add_meta_boxes_ga_template', function () {
	if ( current_user_can( 'manage_options' ) ) {
		add_meta_box( 'ga_news', 'Aviso por e-mail', 'ga_news_metabox', 'ga_template', 'side', 'low' );
	}
} );

function ga_news_metabox( WP_Post $post ): void {
	$s     = ga_news_state( $post->ID );
	$next  = wp_next_scheduled( 'ga_news_auto', [ $post->ID ] );
	$count = count( ga_news_recipients() );
	$prev  = ga_com_url( [ 'modelo' => 'new_template', 'tpl' => $post->ID ] );
	echo '<div class="ga-news-box">';
	if ( $s ) {
		$feito = '' !== $s['fim'];
		echo '<p>' . ga_admin_badge( $feito ? 'ok' : 'info', $feito ? 'Aviso mandado' : 'Mandando…' ) . '</p>';
		echo '<p>' . esc_html( sprintf( '%d de %d e-mails aceitos', $s['enviados'], $s['total'] ) ) . ( $s['falhas'] ? ', <b>' . (int) $s['falhas'] . ' falharam</b>' : '' ) . '. Começou ' . esc_html( mysql2date( 'd/m/Y \à\s H:i', $s['quando'] ) ) . '.</p>';
	} elseif ( $next ) {
		echo '<p>' . ga_admin_badge( 'atencao', 'Agendado' ) . '</p><p>O aviso começa ' . esc_html( wp_date( 'd/m \à\s H:i', $next ) ) . ' para ' . (int) $count . ' pessoas. Despublique antes disso para cancelar.</p>';
	} elseif ( 'publish' !== $post->post_status ) {
		echo '<p class="description">Depois de publicar, dá para avisar por e-mail quem tem conta no site.' . ( ga_email_auto( 'new_template' ) ? ' Com o envio automático ligado, o aviso sai ' . (int) GA_NEWS_DELAY . ' minutos depois de publicar.' : '' ) . '</p>';
	} else {
		echo '<p class="description">Ninguém foi avisado deste template ainda.</p>';
	}
	if ( 'publish' === $post->post_status && ( ! $s || '' !== $s['fim'] ) ) {
		$url = wp_nonce_url( admin_url( 'admin-post.php?action=ga_news_send&post=' . $post->ID ), 'ga_news_send_' . $post->ID );
		$txt = ( $s ? 'Mandar de novo para ' : 'Avisar agora ' ) . $count . ' ' . ( 1 === $count ? 'pessoa' : 'pessoas' );
		echo '<p><a class="button' . ( $s ? '' : ' button-primary' ) . '" href="' . esc_url( $url ) . '" onclick="return confirm(' . esc_attr( wp_json_encode( 'Mandar o e-mail de template novo para ' . $count . ' pessoas?' ) ) . ')">' . esc_html( $txt ) . '</a></p>';
	}
	echo '<p><a href="' . esc_url( $prev ) . '">Ver como fica o e-mail</a></p></div>';
}

add_action( 'admin_post_ga_news_send', function () {
	$id = absint( $_GET['post'] ?? 0 );
	check_admin_referer( 'ga_news_send_' . $id );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Sem permissão.' );
	}
	wp_clear_scheduled_hook( 'ga_news_auto', [ $id ] );
	$n = ga_news_start( $id, true );
	wp_safe_redirect( add_query_arg( 'ga_news', $n, get_edit_post_link( $id, 'url' ) ) );
	exit;
} );

add_action( 'admin_notices', function () {
	if ( isset( $_GET['ga_news'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		$n = absint( $_GET['ga_news'] ); // phpcs:ignore WordPress.Security.NonceVerification
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $n ? "Aviso de template novo começou: {$n} e-mails, em lotes de " . GA_NEWS_BATCH . ' por minuto.' : 'Ninguém para avisar: nenhuma conta de usuário na lista.' ) . '</p></div>';
	}
} );

/* ---------------------------------------------------------------------------
 * Novidade "Conecte sua Twitch" (envio único, em lotes)
 * ------------------------------------------------------------------------- */

/** Quem recebe: a lista de avisos (sem a equipe e sem quem saiu), menos quem já conectou ou já recebeu. */
function ga_twitch_news_recipients(): array {
	return array_values( array_filter( ga_news_recipients(), fn( $id ) => ! get_user_meta( $id, 'ga_twitch_sub', true ) && ! get_user_meta( $id, 'ga_twitch_news', true ) ) );
}

/** Estado do envio: null (nunca saiu) ou [quando, total, enviados, falhas, fila, fim]. */
function ga_twitch_news_state(): ?array {
	$s = get_option( 'ga_twitch_news' );
	return is_array( $s ) ? $s : null;
}

function ga_twitch_news_start(): int {
	$ids = ga_twitch_news_recipients();
	update_option( 'ga_twitch_news', [
		'quando'   => current_time( 'mysql' ),
		'total'    => count( $ids ),
		'enviados' => 0,
		'falhas'   => 0,
		'fila'     => $ids,
		'fim'      => $ids ? '' : current_time( 'mysql' ),
	], false );
	if ( $ids && ! wp_next_scheduled( 'ga_twitch_news_batch' ) ) {
		wp_schedule_single_event( time(), 'ga_twitch_news_batch' );
	}
	return count( $ids );
}

add_action( 'ga_twitch_news_batch', function () {
	$s = ga_twitch_news_state();
	if ( ! $s || ! $s['fila'] ) {
		return;
	}
	foreach ( array_splice( $s['fila'], 0, GA_NEWS_BATCH ) as $uid ) {
		$user = get_userdata( (int) $uid );
		// Pode ter conectado ou saído da lista enquanto a fila andava.
		if ( ! $user || '1' === get_user_meta( $user->ID, 'ga_news_optout', true ) || get_user_meta( $user->ID, 'ga_twitch_sub', true ) ) {
			continue;
		}
		$headers = [
			'List-Unsubscribe: <' . ga_news_unsubscribe_url( $user->ID ) . '>',
			'List-Unsubscribe-Post: List-Unsubscribe=One-Click',
		];
		$ok = ga_email_to_user( $user, fn( $locale ) => ga_email_m_twitch( [ 'nome' => $user->first_name ?: $user->display_name, 'usuario' => $user->ID, 'locale' => $locale ] ), $headers );
		if ( $ok ) {
			update_user_meta( $user->ID, 'ga_twitch_news', current_time( 'mysql' ) );
		}
		++$s[ $ok ? 'enviados' : 'falhas' ];
	}
	if ( ! $s['fila'] ) {
		$s['fim'] = current_time( 'mysql' );
	}
	update_option( 'ga_twitch_news', $s, false );
	if ( $s['fila'] ) {
		wp_schedule_single_event( time() + MINUTE_IN_SECONDS, 'ga_twitch_news_batch' );
	}
} );

add_action( 'admin_post_ga_twitch_news_send', function () {
	check_admin_referer( 'ga_twitch_news_send' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Sem permissão.' );
	}
	$s = ga_twitch_news_state();
	if ( $s && '' === $s['fim'] ) {
		wp_safe_redirect( ga_com_url( [ 'modelo' => 'twitch', 'ga' => 'O envio já está andando.' ] ) );
		exit;
	}
	$n = ga_twitch_news_start();
	wp_safe_redirect( ga_com_url( [ 'modelo' => 'twitch', 'ga' => $n ? "Novidade da Twitch começou: {$n} e-mails, em lotes de " . GA_NEWS_BATCH . ' por minuto.' : 'Ninguém para avisar: todo mundo já conectou, já recebeu ou saiu da lista.' ] ) );
	exit;
} );

/** Caixa de envio na tela E-mails, quando o modelo "Conecte sua Twitch" está aberto. */
function ga_twitch_news_box(): void {
	$s     = ga_twitch_news_state();
	$count = count( ga_twitch_news_recipients() );
	$con   = count( get_users( [ 'meta_key' => 'ga_twitch_sub', 'fields' => 'ID' ] ) );
	echo '<section class="ga-com-envio"><div class="ga-com-envio-txt">';
	if ( ! ga_twitch_enabled() ) {
		echo ga_admin_badge( 'atencao', 'Twitch desligada' ) . '<p>Preencha o Client ID e o Client Secret em <a href="' . esc_url( admin_url( 'admin.php?page=getalive' ) ) . '">getAlive</a> antes de mandar: o botão do e-mail leva para "Conectar a Twitch".</p>'; // phpcs:ignore WordPress.Security.EscapeOutput
	} elseif ( $s && '' === $s['fim'] ) {
		echo ga_admin_badge( 'info', 'Mandando…' ) . '<p>' . esc_html( sprintf( '%d de %d e-mails aceitos', $s['enviados'], $s['total'] ) ) . ( $s['falhas'] ? ', <b>' . (int) $s['falhas'] . ' falharam</b>' : '' ) . '. Começou ' . esc_html( mysql2date( 'd/m/Y \à\s H:i', $s['quando'] ) ) . '.</p>'; // phpcs:ignore WordPress.Security.EscapeOutput
	} else {
		if ( $s ) {
			echo ga_admin_badge( 'ok', 'Mandado' ) . '<p>' . esc_html( sprintf( '%d de %d e-mails aceitos em %s', $s['enviados'], $s['total'], mysql2date( 'd/m/Y', $s['quando'] ) ) ) . ( $s['falhas'] ? ', <b>' . (int) $s['falhas'] . ' falharam</b>' : '' ) . '.</p>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '<p>Vai para <b>' . (int) $count . ' ' . ( 1 === $count ? 'pessoa' : 'pessoas' ) . '</b>: quem tem conta, ainda não conectou a Twitch, não recebeu este e-mail e não saiu da lista de avisos. ' . (int) $con . ' ' . ( 1 === $con ? 'conta já tem' : 'contas já têm' ) . ' a Twitch conectada.</p>';
	}
	echo '</div>';
	if ( ga_twitch_enabled() && $count && ( ! $s || '' !== $s['fim'] ) ) {
		$url = wp_nonce_url( admin_url( 'admin-post.php?action=ga_twitch_news_send' ), 'ga_twitch_news_send' );
		echo '<a class="button button-primary" href="' . esc_url( $url ) . '" onclick="return confirm(' . esc_attr( wp_json_encode( 'Mandar o e-mail "Conecte sua Twitch" para ' . $count . ' pessoas?' ) ) . ')">Mandar para ' . (int) $count . '</a>';
	}
	echo '</section>';
}

/* ---------------------------------------------------------------------------
 * Exemplos (prévia e testes)
 * ------------------------------------------------------------------------- */

/** Um template de verdade para os exemplos: o último publicado. */
function ga_email_example_template( int $id = 0 ): int {
	if ( $id && 'ga_template' === get_post_type( $id ) ) {
		return $id;
	}
	$ids = get_posts( [ 'post_type' => 'ga_template', 'post_status' => 'publish', 'numberposts' => 1, 'fields' => 'ids', 'orderby' => 'date', 'order' => 'DESC' ] );
	return (int) ( $ids[0] ?? 0 );
}

/**
 * Lista dos modelos: chave => [nome, para (equipe|usuario), quando sai, envio automático (ou ''), exemplo].
 * O exemplo recebe o endereço do teste e o locale e devolve as chaves do e-mail.
 */
function ga_email_models(): array {
	$req = [
		'id'          => 0,
		'titulo'      => 'Estúdio de rádio dos anos 80',
		'descricao'   => "Queria um layout de rádio antiga: mesa de som, fita cassete girando na cena de espera e um letreiro \"no ar\" que acende quando começa.\nCores quentes, laranja e marrom.",
		'nome'        => 'Marina Lopes',
		'email'       => 'marina@example.com',
		'estilos'     => [ 'Retrô / pixel art', 'Aconchegante / lo-fi' ],
		'cenas'       => [ 'Começando', 'Conversa', 'Já volto', 'Encerrando' ],
		'plataformas' => [ 'Twitch', 'YouTube' ],
		'referencias' => [ 'https://www.pinterest.com/pin/radio-anos-80/' ],
		'quando'      => wp_date( 'd/m/Y, H:i' ),
		'idioma'      => 'Português',
		'painel'      => admin_url( 'edit.php?post_type=ga_request' ),
		'atividade'   => '',
	];
	$st  = sanitize_key( $_GET['st'] ?? 'production' ); // phpcs:ignore WordPress.Security.NonceVerification
	$tpl = absint( $_GET['tpl'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification

	return [
		'request'      => [ 'Solicitação nova', 'equipe', 'Alguém pede um template em Solicitar. Responder vai direto para a pessoa.', 'request', fn() => ga_email_m_request( $req ) ],
		'new_user'     => [ 'Cadastro novo', 'equipe', 'Alguém cria uma conta no site (com e-mail, Google ou Twitch).', 'new_user', fn() => ga_email_m_new_user( [ 'nome' => 'Marina Lopes', 'email' => 'marina@example.com', 'via' => 'google', 'idioma' => 'Português', 'quando' => wp_date( 'd/m/Y, H:i' ), 'total' => max( 1, (int) ( count_users()['avail_roles']['subscriber'] ?? 0 ) ), 'perfil' => admin_url( 'users.php' ), 'atividade' => '' ] ) ],
		'test'         => [ 'Teste de envio', 'equipe', 'Você testa a conexão aqui nesta tela.', '', fn( $para ) => ga_email_m_test( [ 'para' => $para ?: ga_email_team_to() ] ) ],
		'welcome'      => [ 'Boas-vindas', 'usuario', 'Logo depois do cadastro, com e-mail, Google ou Twitch.', 'welcome', fn( $para, $loc ) => ga_email_m_welcome( [ 'nome' => 'Marina', 'locale' => $loc ] ) ],
		'status'       => [ 'Status do pedido', 'usuario', 'Você muda o status de uma solicitação com "Avisar por e-mail" marcado.', 'status', fn( $para, $loc ) => ga_email_m_status( [ 'nome' => 'Marina', 'titulo' => $req['titulo'], 'status' => isset( ga_email_status_texts()[ $st ] ) ? $st : 'production', 'nota' => 'published' === $st ? '' : 'Já começamos os rascunhos da mesa de som. A fita cassete vai girar na cena Já volto!', 'template' => ga_email_example_template( $tpl ), 'locale' => $loc ] ) ],
		'new_template' => [ 'Template novo', 'usuario', 'Você publica um template e manda o aviso (ou ele sai sozinho ' . GA_NEWS_DELAY . ' minutos depois, com o envio automático ligado).', 'new_template', fn( $para, $loc ) => ga_email_m_new_template( [ 'template' => ga_email_example_template( $tpl ), 'usuario' => get_current_user_id(), 'locale' => $loc ] ) ],
		'twitch'       => [ 'Conecte sua Twitch', 'usuario', 'Novidade, mandada uma vez, à mão, aqui nesta tela, para quem ainda não conectou.', '', fn( $para, $loc ) => ga_email_m_twitch( [ 'nome' => 'Marina', 'usuario' => get_current_user_id(), 'locale' => $loc ] ) ],
		'natal'        => [ 'Newsletter de Natal', 'usuario', 'Speedy, versão vertical e todos os templates. Mandada uma vez, à mão, aqui nesta tela.', '', fn( $para, $loc ) => ga_email_m_natal( [ 'nome' => 'Marina', 'usuario' => get_current_user_id(), 'locale' => $loc ] ) ],
		'password'     => [ 'Senha nova', 'usuario', 'Alguém usa "Esqueci a senha" no site.', '', fn( $para, $loc ) => ga_email_m_password( [ 'login' => 'marina@example.com', 'url' => wp_lostpassword_url() ] ) ],
		'account'      => [ 'Conta criada no painel', 'usuario', 'Você cria alguém em Usuários › Adicionar, com "Enviar e-mail ao novo usuário".', '', fn( $para, $loc ) => ga_email_m_account( [ 'nome' => 'Marina', 'login' => 'marina', 'url' => wp_login_url() ] ) ],
	];
}

const GA_EMAIL_TO = [
	'equipe'  => 'Para a equipe',
	'usuario' => 'Para o usuário',
];

/** O exemplo de um modelo pronto: [chaves do e-mail, HTML], no idioma pedido (só modelos de usuário mudam). */
function ga_email_example( string $key, string $para = '', string $locale = 'pt_BR' ): ?array {
	$m = ga_email_models()[ $key ] ?? null;
	if ( ! $m ) {
		return null;
	}
	$locale = 'usuario' === $m[1] ? $locale : 'pt_BR';
	return ga_email_in_locale( $locale, function () use ( $m, $para, $locale ) {
		$a = call_user_func( $m[4], $para, $locale );
		return [ $a, ga_email_html( $a ) ];
	} );
}

/* ---------------------------------------------------------------------------
 * Tela E-mails
 * ------------------------------------------------------------------------- */

add_action( 'admin_menu', function () {
	add_menu_page( 'E-mails', 'E-mails' . ( ga_email_failure() ? ' <span class="awaiting-mod" title="O último e-mail falhou">!</span>' : '' ), 'manage_options', 'ga-emails', 'ga_com_page', 'dashicons-ga-mail', 27 );
} );

function ga_com_page(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	// phpcs:disable WordPress.Security.NonceVerification
	$models = ga_email_models();
	$atual  = sanitize_key( $_GET['modelo'] ?? '' );
	$atual  = isset( $models[ $atual ] ) ? $atual : array_key_first( $models );
	$lang   = sanitize_key( $_GET['lang'] ?? '' );
	$lang   = isset( GA_LANGS[ $lang ] ) ? $lang : GA_LANG_DEFAULT;
	$extra  = array_filter( [ 'st' => sanitize_key( $_GET['st'] ?? '' ), 'tpl' => absint( $_GET['tpl'] ?? 0 ) ] );
	// phpcs:enable
	$uid      = get_current_user_id();
	$teste    = (string) get_user_meta( $uid, 'ga_email_test_to', true );
	$teste    = is_email( $teste ) ? $teste : wp_get_current_user()->user_email;
	$test_lng = (string) get_user_meta( $uid, 'ga_email_test_lang', true ) ?: GA_LANG_DEFAULT;
	$feitos   = get_user_meta( $uid, 'ga_email_tests', true );
	$feitos   = is_array( $feitos ) ? $feitos : [];
	$falha    = ga_email_failure();
	$ok       = get_option( 'ga_email_ok' );
	$diag     = get_option( 'ga_email_diag' );
	$usuario  = 'usuario' === $models[ $atual ][1];
	[ $ex ]   = ga_email_example( $atual, $teste, GA_LANGS[ $usuario ? $lang : GA_LANG_DEFAULT ]['locale'] );
	$ver      = wp_nonce_url( admin_url( 'admin-post.php?' . http_build_query( [ 'action' => 'ga_email_view', 'modelo' => $atual, 'lang' => $lang ] + $extra ) ), 'ga_email_view' );
	$de       = ga_smtp() ? GA_SMTP_USER : apply_filters( 'wp_mail_from', 'wordpress@' . preg_replace( '/^www\./', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
	$cfg      = get_option( 'ga_email', [] );
	$pend     = (array) get_option( 'ga_news_pending', [] );
	?>
	<div class="wrap ga-com">
		<h1 class="wp-heading-inline">E-mails</h1>
		<hr class="wp-header-end">
		<p class="ga-intro">Todos os e-mails que o site manda, com a cara do getAlive. Veja cada um, mande testes para você e escolha o que sai sozinho. Para o usuário, o e-mail sai no idioma da conta dele.</p>
		<?php if ( isset( $_GET['ga'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification ?>
			<div class="notice notice-<?php echo isset( $_GET['ga_erro'] ) ? 'error' : 'success'; // phpcs:ignore WordPress.Security.NonceVerification ?> is-dismissible"><p><?php echo esc_html( sanitize_text_field( wp_unslash( $_GET['ga'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification ?></p></div>
		<?php endif; ?>

		<section class="ga-com-envio">
			<div class="ga-com-envio-txt">
				<?php if ( ga_smtp() ) : ?>
					<?php echo ga_admin_badge( 'ok', 'Envio autenticado' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
					<p>Os e-mails saem pela conta <b><?php echo esc_html( GA_SMTP_USER ); ?></b> (<?php echo esc_html( GA_SMTP_HOST . ', porta ' . ga_smtp_port() ); ?>)<?php echo trim( (string) GA_SMTP_PASS ) !== (string) GA_SMTP_PASS ? '. <b>A senha no wp-config.php tem espaço no começo ou no fim.</b>' : '.'; ?></p>
				<?php else : ?>
					<?php echo ga_admin_badge( 'atencao', 'Sem conta autenticada' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
					<p>Os e-mails saem pelo servidor, sem conta: costumam não chegar ou cair no spam. Crie uma conta de e-mail no domínio e ponha <code>GA_SMTP_HOST</code>, <code>GA_SMTP_USER</code> e <code>GA_SMTP_PASS</code> no wp-config.php (veja o README do tema).</p>
				<?php endif; ?>
				<p>Remetente: <b><?php echo esc_html( ga_email_from_name() ); ?></b> &lt;<?php echo esc_html( $de ); ?>&gt;. Avisos da equipe chegam em <b><?php echo esc_html( ga_email_team_to() ); ?></b> (<a href="<?php echo esc_url( admin_url( 'admin.php?page=getalive' ) ); ?>">mudar em getAlive</a>).<?php if ( $ok ) : ?> Último envio aceito: <?php echo esc_html( mysql2date( 'd/m/Y, H:i', $ok ) ); ?>.<?php endif; ?></p>
				<?php if ( $pend ) : ?>
					<p><?php echo ga_admin_badge( 'info', 'Aviso de template novo saindo' ); // phpcs:ignore WordPress.Security.EscapeOutput ?> <?php echo esc_html( implode( ', ', array_map( fn( $id ) => get_the_title( $id ) . ' (' . ( ga_news_state( (int) $id )['enviados'] ?? 0 ) . '/' . ( ga_news_state( (int) $id )['total'] ?? 0 ) . ')', $pend ) ) ); ?></p>
				<?php endif; ?>
				<?php if ( $falha ) : ?>
					<div class="notice notice-error inline"><p><b>O último e-mail falhou</b> (<?php echo esc_html( mysql2date( 'd/m/Y H:i', $falha['quando'] ) . ( $falha['para'] ? ', para ' . $falha['para'] : '' ) ); ?>): <code><?php echo esc_html( $falha['erro'] ); ?></code></p></div>
				<?php endif; ?>
				<?php if ( is_array( $diag ) && ! empty( $diag['linhas'] ) ) : ?>
					<details class="ga-com-diag"<?php echo $falha ? ' open' : ''; ?>><summary>Respostas do servidor no último teste (<?php echo esc_html( mysql2date( 'd/m/Y H:i', $diag['quando'] ) ); ?>)</summary>
					<pre><?php echo esc_html( implode( "\n", $diag['linhas'] ) ); ?></pre></details>
				<?php endif; ?>
			</div>
			<button type="submit" form="ga-testes" name="modelo" value="test" class="button">Testar a conexão</button>
		</section>

		<?php
		if ( 'twitch' === $atual ) {
			ga_twitch_news_box();
		} elseif ( 'natal' === $atual ) {
			ga_natal_box();
		}
		?>

		<div class="ga-com-grade">
			<section class="ga-com-modelos">
				<form id="ga-testes" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="ga_email_test"><input type="hidden" name="volta" value="<?php echo esc_attr( $atual ); ?>">
					<?php wp_nonce_field( 'ga_email_test' ); ?>
					<div class="ga-com-para">
						<label for="ga-teste-para">Mandar os testes para</label>
						<span>
							<input type="email" id="ga-teste-para" name="para" value="<?php echo esc_attr( $teste ); ?>" required>
							<select name="idioma" aria-label="Idioma dos e-mails para o usuário">
								<?php foreach ( GA_LANGS as $code => $l ) : ?>
									<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $test_lng, $code ); ?>><?php echo esc_html( $l['name'] ); ?></option>
								<?php endforeach; ?>
							</select>
							<button type="submit" name="modelo" value="todos" class="button button-primary">Mandar todos (<?php echo count( $models ); ?>)</button>
						</span>
						<small>Os testes usam dados de exemplo e chegam com "[Teste]" no assunto. O idioma vale para os e-mails do usuário; os da equipe saem em português.</small>
					</div>
					<?php foreach ( GA_EMAIL_TO as $grupo => $titulo ) : ?>
						<p class="ga-com-grupo"><?php echo esc_html( $titulo ); ?></p>
						<ul class="ga-com-lista">
						<?php foreach ( $models as $k => $m ) : ?>
							<?php
							if ( $m[1] !== $grupo ) {
								continue;
							}
							$f   = $feitos[ $k ] ?? null;
							$off = $m[3] && ! ga_email_auto( $m[3] );
							?>
							<li class="ga-modelo<?php echo $k === $atual ? ' ga-modelo-atual' : ''; ?><?php echo $off ? ' ga-modelo-off' : ''; ?>">
								<a class="ga-modelo-ver" href="<?php echo esc_url( ga_com_url( [ 'modelo' => $k, 'lang' => $lang ] ) ); ?>"<?php echo $k === $atual ? ' aria-current="true"' : ''; ?>>
									<b><?php echo esc_html( $m[0] ); ?><?php echo $off ? ' ' . ga_admin_badge( 'mudo', 'desligado' ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput ?></b>
									<span class="ga-modelo-quando"><?php echo esc_html( $m[2] ); ?></span>
								</a>
								<div class="ga-modelo-acoes">
									<?php if ( is_array( $f ) ) : ?>
										<?php echo $f['ok'] ? ga_admin_badge( 'ok', 'Aceito ' . ga_dash_ago( strtotime( $f['quando'] ) - (int) ( get_option( 'gmt_offset' ) * HOUR_IN_SECONDS ) ), 'Para ' . $f['para'] ) : ga_admin_badge( 'erro', 'Falhou', $f['erro'] ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
									<?php endif; ?>
									<button type="submit" name="modelo" value="<?php echo esc_attr( $k ); ?>" class="button button-small">Mandar teste</button>
								</div>
							</li>
						<?php endforeach; ?>
						</ul>
					<?php endforeach; ?>
				</form>

				<form class="ga-com-auto" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="ga_email_settings"><input type="hidden" name="volta" value="<?php echo esc_attr( $atual ); ?>">
					<?php wp_nonce_field( 'ga_email_settings' ); ?>
					<h3>Envios automáticos</h3>
					<p>O que sai sozinho. Os testes acima funcionam mesmo com o envio desligado.</p>
					<div class="ga-com-auto-lista">
						<?php
						$auto_txt = [
							'request'      => [ 'Solicitação nova', 'Avisa a equipe quando alguém pede um template.' ],
							'new_user'     => [ 'Cadastro novo', 'Avisa a equipe a cada conta criada.' ],
							'welcome'      => [ 'Boas-vindas', 'Para quem acabou de criar a conta.' ],
							'status'       => [ 'Status do pedido', 'Deixa "Avisar por e-mail" marcado ao mudar o status de uma solicitação.' ],
							'new_template' => [ 'Template novo', 'Avisa os usuários ' . GA_NEWS_DELAY . ' minutos depois de publicar um template pela primeira vez (quem saiu da lista não recebe).' ],
						];
						foreach ( $auto_txt as $k => $t ) :
							?>
							<label class="ga-chave"><input type="checkbox" name="auto[<?php echo esc_attr( $k ); ?>]" value="1" <?php checked( ga_email_auto( $k ) ); ?>><span><?php echo esc_html( $t[0] ); ?><small><?php echo esc_html( $t[1] ); ?></small></span></label>
						<?php endforeach; ?>
					</div>
					<p class="ga-cfg-campo">
						<label for="ga-from-name">Nome do remetente</label>
						<input type="text" id="ga-from-name" name="from_name" value="<?php echo esc_attr( $cfg['from_name'] ?? '' ); ?>" placeholder="<?php echo esc_attr( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ); ?>">
						<span class="description">Aparece como "De" na caixa de entrada. Em branco, usa o nome do site.</span>
					</p>
					<button type="submit" class="button button-primary">Salvar</button>
				</form>
			</section>

			<section class="ga-com-previa" aria-label="Prévia">
				<div class="ga-com-previa-cab">
					<p><span>Assunto</span><b><?php echo esc_html( $ex['assunto'] ); ?></b></p>
					<p><span>De</span><?php echo esc_html( ga_email_from_name() ); ?> &lt;<?php echo esc_html( $de ); ?>&gt;</p>
					<p><span>Para</span><?php echo esc_html( 'equipe' === $models[ $atual ][1] ? ga_email_team_to() : 'quem fez a ação (exemplo: marina@example.com)' ); ?></p>
					<?php if ( ! empty( $ex['responder'] ) ) : ?><p><span>Responder</span><?php echo esc_html( $ex['responder'] ); ?></p><?php endif; ?>
					<p><span>Prévia</span><?php echo esc_html( $ex['previa'] ); ?></p>
					<div class="ga-com-idiomas">
						<?php if ( $usuario ) : ?>
							<nav aria-label="Idioma da prévia">
								<?php foreach ( GA_LANGS as $code => $l ) : ?>
									<?php if ( $code === $lang ) : ?>
										<span aria-current="true" title="<?php echo esc_attr( $l['name'] ); ?>"><?php echo esc_html( strtoupper( $code ) ); ?></span>
									<?php else : ?>
										<a href="<?php echo esc_url( ga_com_url( [ 'modelo' => $atual, 'lang' => $code ] + $extra ) ); ?>" title="<?php echo esc_attr( $l['name'] ); ?>"><?php echo esc_html( strtoupper( $code ) ); ?></a>
									<?php endif; ?>
								<?php endforeach; ?>
							</nav>
						<?php endif; ?>
						<a class="ga-com-aba" href="<?php echo esc_url( $ver ); ?>" target="_blank" rel="noopener">Abrir em outra aba <span class="dashicons dashicons-external" aria-hidden="true"></span></a>
					</div>
					<?php if ( 'status' === $atual ) : ?>
						<p><span>Status</span><span class="ga-com-variantes">
							<?php foreach ( ga_request_statuses() as $s => $label ) : ?>
								<?php if ( 'received' === $s ) { continue; } ?>
								<a href="<?php echo esc_url( ga_com_url( [ 'modelo' => 'status', 'lang' => $lang, 'st' => $s ] ) ); ?>"<?php echo ( $extra['st'] ?? 'production' ) === $s ? ' aria-current="true"' : ''; ?>><?php echo esc_html( $label ); ?></a>
							<?php endforeach; ?>
						</span></p>
					<?php endif; ?>
				</div>
				<iframe class="ga-com-iframe" src="<?php echo esc_url( $ver ); ?>" title="<?php echo esc_attr( 'Prévia do e-mail ' . $models[ $atual ][0] ); ?>" loading="lazy"></iframe>
			</section>
		</div>
	</div>
	<?php
}

// A prévia (dentro da tela ou em outra aba).
add_action( 'admin_post_ga_email_view', function () {
	check_admin_referer( 'ga_email_view' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Sem permissão.' );
	}
	$lang = sanitize_key( $_GET['lang'] ?? '' );
	$ex   = ga_email_example( sanitize_key( $_GET['modelo'] ?? '' ), wp_get_current_user()->user_email, GA_LANGS[ $lang ]['locale'] ?? 'pt_BR' );
	if ( ! $ex ) {
		wp_die( 'Modelo não encontrado.' );
	}
	header( 'Content-Type: text/html; charset=UTF-8' );
	echo $ex[1]; // phpcs:ignore WordPress.Security.EscapeOutput -- montado com esc_* nos modelos
	exit;
} );

// Mandar um teste ou todos.
add_action( 'admin_post_ga_email_test', function () {
	check_admin_referer( 'ga_email_test' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Sem permissão.' );
	}
	$models = ga_email_models();
	$pedido = sanitize_key( $_POST['modelo'] ?? '' );
	$volta  = sanitize_key( $_POST['volta'] ?? '' );
	$para   = sanitize_email( wp_unslash( $_POST['para'] ?? '' ) );
	$lang   = sanitize_key( $_POST['idioma'] ?? '' );
	$lang   = isset( GA_LANGS[ $lang ] ) ? $lang : GA_LANG_DEFAULT;
	$ir     = function ( string $msg, bool $erro = false ) use ( $volta ) {
		wp_safe_redirect( ga_com_url( array_filter( [ 'modelo' => $volta, 'ga' => rawurlencode( $msg ), 'ga_erro' => $erro ? 1 : 0 ] ) ) );
		exit;
	};
	if ( ! is_email( $para ) ) {
		$ir( 'Escreva um e-mail válido para receber os testes.', true );
	}
	$uid = get_current_user_id();
	update_user_meta( $uid, 'ga_email_test_to', $para );
	update_user_meta( $uid, 'ga_email_test_lang', $lang );
	$keys = 'todos' === $pedido ? array_keys( $models ) : ( isset( $models[ $pedido ] ) ? [ $pedido ] : [] );
	if ( ! $keys ) {
		$ir( 'Modelo não encontrado.', true );
	}
	set_time_limit( 120 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions -- vários envios por SMTP

	// Guarda só o que o servidor respondeu: as linhas do site (CLIENT -> SERVER) levam usuário e senha.
	$linhas = [];
	$dbg    = function ( $m ) use ( &$linhas ) {
		$m->SMTPDebug   = 3; // phpcs:ignore WordPress.NamingConventions.ValidVariableName
		$m->Debugoutput = function ( $s ) use ( &$linhas ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName
			$s = trim( (string) $s );
			if ( '' !== $s && ! str_starts_with( $s, 'CLIENT -> SERVER' ) ) {
				$linhas[] = $s;
			}
		};
	};
	add_action( 'phpmailer_init', $dbg, 99 );
	$feitos = get_user_meta( $uid, 'ga_email_tests', true );
	$feitos = is_array( $feitos ) ? $feitos : [];
	$certos = 0;
	$diag   = [];
	foreach ( $keys as $k ) {
		$linhas = [];
		delete_option( 'ga_email_failure' );
		$locale = 'usuario' === $models[ $k ][1] ? GA_LANGS[ $lang ]['locale'] : 'pt_BR';
		$ok     = (bool) ga_email_in_locale( $locale, function () use ( $models, $k, $para, $locale ) {
			$a = call_user_func( $models[ $k ][4], $para, $locale );
			if ( 'test' !== $k ) {
				$a['assunto'] = '[Teste] ' . $a['assunto'];
			}
			return ga_email_send( $para, $a );
		} );
		$f            = get_option( 'ga_email_failure' );
		$feitos[ $k ] = [
			'quando' => current_time( 'mysql' ),
			'ok'     => $ok,
			'para'   => $para,
			'erro'   => ! $ok && is_array( $f ) ? $f['erro'] : '',
		];
		$certos      += $ok ? 1 : 0;
		if ( ! $ok || ! $diag ) {
			$diag = $linhas; // a primeira falha, ou o primeiro envio se tudo deu certo
		}
		if ( ! $ok && 'todos' === $pedido ) {
			break; // se um falhou, os outros vão falhar igual: para e mostra o erro
		}
	}
	remove_action( 'phpmailer_init', $dbg, 99 );
	update_user_meta( $uid, 'ga_email_tests', $feitos );
	update_option( 'ga_email_diag', [ 'quando' => current_time( 'mysql' ), 'linhas' => array_slice( $diag, 0, 80 ) ], false );

	$n = count( $keys );
	if ( $certos === $n ) {
		$ir( ( 1 === $n ? 'Teste mandado para ' : $n . ' testes mandados para ' ) . $para . '. Confira a caixa de entrada e o spam.' );
	}
	$ir( 1 === $n ? 'O teste falhou: veja o erro abaixo.' : 'Saíram ' . $certos . ' de ' . $n . ' testes e o envio parou no primeiro erro: veja abaixo.', true );
} );

// Envios automáticos e nome do remetente.
add_action( 'admin_post_ga_email_settings', function () {
	check_admin_referer( 'ga_email_settings' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Sem permissão.' );
	}
	$auto = [];
	foreach ( array_keys( GA_EMAIL_AUTO ) as $k ) {
		$auto[ $k ] = empty( $_POST['auto'][ $k ] ) ? 0 : 1;
	}
	update_option( 'ga_email', [
		'from_name' => sanitize_text_field( wp_unslash( $_POST['from_name'] ?? '' ) ),
		'auto'      => $auto,
	] );
	wp_safe_redirect( ga_com_url( [ 'modelo' => sanitize_key( $_POST['volta'] ?? '' ), 'ga' => rawurlencode( 'Envios automáticos salvos.' ) ] ) );
	exit;
} );
