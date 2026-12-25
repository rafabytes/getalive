<?php
/**
 * Newsletter de Natal de 2026: Speedy, versão vertical, instalador novo e todos os templates do catálogo.
 *
 * Envio único, à mão, na tela E-mails (modelo "Newsletter de Natal"), em lotes pelo cron, para a mesma lista dos
 * avisos de template novo (inc/communication.php): sem a equipe e sem quem saiu. Quem já recebeu não recebe de novo.
 *
 * O texto sai do que está publicado: a grade mostra os templates com ZIP, a conta de verticais vem das cenas
 * gravadas e GA_NATAL_SOON entra como "em breve" (sem link: o template está em rascunho). O botão de mandar só aparece com o Speedy no ar.
 */

defined( 'ABSPATH' ) || exit;

const GA_NATAL_SEEN = 'ga_news_natal_2026';

/** O que ainda vai sair: slug => nome. Some da lista "em breve" quando o template for publicado com o ZIP. */
const GA_NATAL_SOON = [ 'live-vendas' => 'Live de Vendas' ];

/** O catálogo separado para o e-mail: speedy (post ou null), prontos, verticais (listas de posts) e breve (nomes). */
function ga_natal_catalog(): array {
	$c = [ 'speedy' => null, 'prontos' => [], 'verticais' => [], 'breve' => GA_NATAL_SOON ];
	foreach ( ga_query_templates() as $p ) {
		if ( ! get_post_meta( $p->ID, '_ga_file', true ) ) {
			continue;
		}
		unset( $c['breve'][ $p->post_name ] );
		$c['prontos'][] = $p;
		if ( array_filter( (array) get_post_meta( $p->ID, '_ga_scenes_v', true ) ) ) {
			$c['verticais'][] = $p;
		}
		if ( 'speedy' === $p->post_name ) {
			$c['speedy'] = $p;
		}
	}
	return $c;
}

/** O que falta no site para a newsletter dizer a verdade ('' = pode mandar). */
function ga_natal_missing(): string {
	$c = ga_natal_catalog();
	if ( ! $c['speedy'] ) {
		return 'Publique o Speedy (com o ZIP) antes de mandar.';
	}
	return count( $c['verticais'] ) < 3 ? 'Publique os templates com as cenas verticais antes de mandar.' : '';
}

/** Imagem com link, na largura do espaço. */
function ga_natal_img( string $src, string $url, string $alt, int $w, int $radius = 14 ): string {
	return $src ? '<a href="' . esc_url( $url ) . '" style="display:block;text-decoration:none"><img src="' . esc_url( $src ) . '" width="' . $w . '" alt="' . esc_attr( $alt ) . '" style="display:block;width:100%;max-width:' . $w . 'px;height:auto;border:0;border-radius:' . $radius . 'px;background:#08080a"></a>' : '';
}

/** A primeira cena vertical de um template. */
function ga_natal_vertical( WP_Post $p ): string {
	$scenes = array_values( array_filter( (array) get_post_meta( $p->ID, '_ga_scenes_v', true ) ) );
	$id     = (int) ( $scenes[0]['image'] ?? 0 );
	return $id ? (string) wp_get_attachment_image_url( $id, 'ga-v' ) : '';
}

/** Células em colunas iguais ($cols por linha). */
function ga_natal_grid( array $cells, int $cols ): string {
	$h = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="table-layout:fixed;margin:0 0 8px">';
	foreach ( array_chunk( $cells, $cols ) as $row ) {
		$h .= '<tr>';
		foreach ( array_pad( $row, $cols, '&nbsp;' ) as $i => $cell ) {
			$h .= '<td valign="top" width="' . floor( 100 / $cols ) . '%" style="padding:0 ' . ( $i < $cols - 1 ? 6 : 0 ) . 'px 16px ' . ( $i ? 6 : 0 ) . 'px">' . $cell . '</td>';
		}
		$h .= '</tr>';
	}
	return $h . '</table>';
}

/** O e-mail. $d: nome, usuario (id, para o link de sair da lista), locale. */
function ga_email_m_natal( array $d ): array {
	$site  = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	$code  = ga_email_lang_code( $d['locale'] );
	$c     = ga_natal_catalog();
	$url   = fn( WP_Post $p ) => ga_email_user_url( get_permalink( $p ), $d['locale'] );
	$thumb = fn( WP_Post $p, string $size ) => (string) get_the_post_thumbnail_url( $p, $size );
	$all   = ga_email_user_url( ga_page_url( 'templates' ), $d['locale'] );
	$n     = count( $c['prontos'] );
	$corpo = '';

	if ( $c['speedy'] ) {
		$i18n   = ga_template_i18n( $c['speedy'], $code );
		$tag    = $i18n['tagline'] ?? (string) get_post_meta( $c['speedy']->ID, '_ga_tagline', true );
		$corpo .= '<div style="margin:0 0 20px">' . ga_natal_img( $thumb( $c['speedy'], 'ga-card' ), $url( $c['speedy'] ), 'Speedy', 516 ) . '</div>'
			. ga_email_p( esc_html__( 'O tema Speedy chegou para atender os pedidos de Natal da comunidade.', 'getalive' ), 'font-size:16px' )
			. ga_email_p( esc_html( $tag ) )
			. ga_email_p( esc_html__( 'Você escolhe a dupla de cores, os alertas descem como placa de rodovia e o chat da Twitch e da Kick aparece no rádio do carro.', 'getalive' ) )
			. ga_email_button( $url( $c['speedy'] ), __( 'Baixar o Speedy', 'getalive' ) );
	}

	if ( $c['verticais'] ) {
		$por    = array_column( $c['verticais'], null, 'post_name' );
		$tres   = array_slice( array_values( array_filter( array_map( fn( $s ) => $por[ $s ] ?? null, [ 'jingle-bell', 'vice', 'cafe' ] ) ) + $c['verticais'] ), 0, 3 );
		$corpo .= ga_email_h2( __( 'Agora também para a live em pé', 'getalive' ) )
			. ga_email_p( sprintf(
				/* translators: %d: quantos templates têm a versão vertical */
				esc_html__( '%d templates já têm versão vertical (1080×1920) para TikTok, Shorts e Reels. São sete cenas, com captura de jogo deitado ou em pé.', 'getalive' ),
				count( $c['verticais'] )
			) )
			. ga_natal_grid( array_map( fn( $p ) => ga_natal_img( ga_natal_vertical( $p ), $url( $p ), get_the_title( $p ), 164, 12 ), $tres ), 3 )
			. ga_email_h2( __( 'Instalar ficou mais fácil', 'getalive' ) )
			. ga_email_p( esc_html__( 'O instalador agora abre numa janela: escolha a pasta, preencha seu nome e suas redes e clique em Instalar. Se o Windows mostrar um aviso, use o INSTALAR.bat, que faz tudo pelo terminal. Já usa um dos templates? Baixe de novo para receber as cenas novas.', 'getalive' ) );
	}

	$cells = array_map( fn( $p ) => ga_natal_img( $thumb( $p, 'ga-thumb' ), $url( $p ), get_the_title( $p ), 252, 10 )
		. '<a href="' . esc_url( $url( $p ) ) . '" style="display:block;padding-top:6px;text-decoration:none;' . ga_email_font( 14, 'ink', 'font-weight:600;line-height:1.35' ) . '">' . esc_html( get_the_title( $p ) ) . '</a>', $c['prontos'] );
	$corpo .= ga_email_h2( sprintf(
		/* translators: %d: quantos templates há para baixar */
		__( 'Os %d templates para baixar', 'getalive' ),
		$n
	) ) . '<div style="height:6px;line-height:6px;font-size:0">&nbsp;</div>' . ga_natal_grid( $cells, 2 );
	if ( $c['breve'] ) {
		$corpo .= ga_email_p( sprintf(
			/* translators: %s: nomes dos templates que ainda vão sair */
			esc_html__( 'Em breve: %s.', 'getalive' ),
			esc_html( implode( ', ', $c['breve'] ) )
		) );
	}
	$corpo .= ga_email_buttons( [
		[ $all, __( 'Ver todos os templates', 'getalive' ) ],
		[ ga_email_user_url( ga_page_url( 'request' ), $d['locale'] ), __( 'Pedir um template', 'getalive' ), 'outline' ],
	] );
	$corpo .= ga_email_note(
		/* translators: %s: nome do site */
		sprintf( esc_html__( 'Você recebeu esta novidade porque tem uma conta no %s.', 'getalive' ), esc_html( $site ) )
		. ' ' . ga_email_link( ga_news_unsubscribe_url( (int) $d['usuario'] ), __( 'Não quero mais receber esses avisos', 'getalive' ) ) . '.'
	);

	return [
		'assunto'  => __( 'Feliz Natal! Tem template novo e cenas para a live em pé', 'getalive' ),
		'etiqueta' => __( 'Ho ho ho! Seu presente de Natal chegou!', 'getalive' ),
		'titulo'   => __( 'Liguem seus motores!', 'getalive' ),
		/* translators: %d: quantos templates há para baixar */
		'previa'   => sprintf( __( 'Conheça o Speedy, a versão vertical e os %d templates grátis para o OBS.', 'getalive' ), $n ),
		'corpo'    => $corpo,
		'rodape'   => __( 'Aviso de novidade no site.', 'getalive' ),
	];
}

/* ---------------------------------------------------------------------------
 * Envio (único, em lotes)
 * ------------------------------------------------------------------------- */

/** Quem recebe: a lista de avisos, menos quem já recebeu. */
function ga_natal_recipients(): array {
	return array_values( array_filter( ga_news_recipients(), fn( $id ) => ! get_user_meta( $id, GA_NATAL_SEEN, true ) ) );
}

/** Estado do envio: null (nunca saiu) ou [quando, total, enviados, falhas, fila, fim]. */
function ga_natal_state(): ?array {
	$s = get_option( GA_NATAL_SEEN );
	return is_array( $s ) ? $s : null;
}

add_action( 'ga_natal_batch', function () {
	$s = ga_natal_state();
	if ( ! $s || ! $s['fila'] ) {
		return;
	}
	foreach ( array_splice( $s['fila'], 0, GA_NEWS_BATCH ) as $uid ) {
		$user = get_userdata( (int) $uid );
		// Pode ter saído da lista enquanto a fila andava.
		if ( ! $user || '1' === get_user_meta( $user->ID, 'ga_news_optout', true ) || get_user_meta( $user->ID, GA_NATAL_SEEN, true ) ) {
			continue;
		}
		$headers = [
			'List-Unsubscribe: <' . ga_news_unsubscribe_url( $user->ID ) . '>',
			'List-Unsubscribe-Post: List-Unsubscribe=One-Click',
		];
		$ok = ga_email_to_user( $user, fn( $locale ) => ga_email_m_natal( [ 'nome' => $user->first_name ?: $user->display_name, 'usuario' => $user->ID, 'locale' => $locale ] ), $headers );
		if ( $ok ) {
			update_user_meta( $user->ID, GA_NATAL_SEEN, current_time( 'mysql' ) );
		}
		++$s[ $ok ? 'enviados' : 'falhas' ];
	}
	$s['fim'] = $s['fila'] ? '' : current_time( 'mysql' );
	update_option( GA_NATAL_SEEN, $s, false );
	if ( $s['fila'] ) {
		wp_schedule_single_event( time() + MINUTE_IN_SECONDS, 'ga_natal_batch' );
	}
} );

add_action( 'admin_post_ga_natal_send', function () {
	check_admin_referer( 'ga_natal_send' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Sem permissão.' );
	}
	$volta = function ( string $msg, bool $erro = false ) {
		wp_safe_redirect( ga_com_url( array_filter( [ 'modelo' => 'natal', 'ga' => rawurlencode( $msg ), 'ga_erro' => $erro ? 1 : 0 ] ) ) );
		exit;
	};
	$s = ga_natal_state();
	if ( $s && '' === $s['fim'] ) {
		$volta( 'O envio já está andando.' );
	}
	if ( ga_natal_missing() ) {
		$volta( ga_natal_missing(), true );
	}
	$ids = ga_natal_recipients();
	if ( ! $ids ) {
		$volta( 'Ninguém para avisar: todo mundo já recebeu ou saiu da lista.' );
	}
	update_option( GA_NATAL_SEEN, [ 'quando' => current_time( 'mysql' ), 'total' => count( $ids ), 'enviados' => 0, 'falhas' => 0, 'fila' => $ids, 'fim' => '' ], false );
	if ( ! wp_next_scheduled( 'ga_natal_batch' ) ) {
		wp_schedule_single_event( time(), 'ga_natal_batch' );
	}
	$volta( 'Newsletter de Natal começou: ' . count( $ids ) . ' e-mails, em lotes de ' . GA_NEWS_BATCH . ' por minuto.' );
} );

/** Caixa de envio na tela E-mails, com o modelo aberto. */
function ga_natal_box(): void {
	$s     = ga_natal_state();
	$count = count( ga_natal_recipients() );
	$falta = ga_natal_missing();
	$anda  = $s && '' === $s['fim'];
	echo '<section class="ga-com-envio"><div class="ga-com-envio-txt">';
	if ( $s ) {
		echo ga_admin_badge( $anda ? 'info' : 'ok', $anda ? 'Mandando…' : 'Mandado' ) . '<p>' . esc_html( sprintf( '%d de %d e-mails aceitos. Começou %s.', $s['enviados'], $s['total'], mysql2date( 'd/m/Y \à\s H:i', $s['quando'] ) ) ) . ( $s['falhas'] ? ' <b>' . (int) $s['falhas'] . ' falharam</b>.' : '' ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput
	}
	if ( $falta ) {
		echo ga_admin_badge( 'atencao', 'Ainda não' ) . '<p>' . esc_html( $falta ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput
	} elseif ( ! $anda ) {
		echo '<p>Vai para <b>' . (int) $count . ' ' . ( 1 === $count ? 'pessoa' : 'pessoas' ) . '</b>: quem tem conta, não saiu da lista de avisos e ainda não recebeu esta newsletter.</p>';
	}
	echo '</div>';
	if ( ! $falta && ! $anda && $count ) {
		$url = wp_nonce_url( admin_url( 'admin-post.php?action=ga_natal_send' ), 'ga_natal_send' );
		echo '<a class="button button-primary" href="' . esc_url( $url ) . '" onclick="return confirm(' . esc_attr( wp_json_encode( 'Mandar a newsletter de Natal para ' . $count . ' ' . ( 1 === $count ? 'pessoa' : 'pessoas' ) . '?' ) ) . ')">Mandar para ' . (int) $count . '</a>';
	}
	echo '</section>';
}
