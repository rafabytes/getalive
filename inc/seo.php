<?php
/**
 * Título e descrição para buscadores, nos três idiomas, com os termos que as pessoas
 * usam para procurar overlays de OBS ("overlay grátis para OBS", "overlay Twitch",
 * "tela de começando"...). Vale para o Rank Math e para o <title> padrão do WordPress.
 */

defined( 'ABSPATH' ) || exit;

/**
 * SEO da página atual: [ 'title' => sem o nome do site, 'description' => ... ], ou vazio.
 */
function ga_seo(): array {
	if ( is_front_page() ) {
		return [
			'title'       => __( 'Overlays e templates grátis para OBS e Twitch', 'getalive' ),
			'description' => __( 'Baixe overlays animados grátis para OBS Studio: telas de começando, jogo, já volto e encerrando, com chat e alertas para Twitch, YouTube e Kick. Instala em dois cliques.', 'getalive' ),
		];
	}
	if ( is_post_type_archive( 'ga_template' ) ) {
		return [
			'title'       => __( 'Overlays grátis para OBS: todos os templates', 'getalive' ),
			'description' => __( 'Todos os overlays grátis para OBS Studio: pacotes animados com telas de começando, jogo, já volto e encerrando, chat e alertas para Twitch, YouTube e Kick.', 'getalive' ),
		];
	}
	if ( is_tax( 'ga_style' ) ) {
		$name = ga_t( single_term_title( '', false ) );
		return [
			/* translators: %s: estilo (ex.: Retrô) */
			'title'       => sprintf( __( 'Overlays %s para OBS', 'getalive' ), $name ),
			/* translators: %s: estilo (ex.: Retrô) */
			'description' => sprintf( __( 'Overlays grátis para OBS no estilo %s, com cenas animadas de começando, jogo, já volto e encerrando, chat e alertas para Twitch, YouTube e Kick.', 'getalive' ), $name ),
		];
	}
	if ( is_singular( 'ga_template' ) ) {
		/* translators: %s: nome do template */
		return [ 'title' => sprintf( __( '%s: overlay animado grátis para OBS e Twitch', 'getalive' ), get_the_title( get_queried_object() ) ) ];
	}
	if ( ga_is_page( 'install' ) ) {
		return [
			'title'       => __( 'Como colocar overlay no OBS: passo a passo com imagens', 'getalive' ),
			'description' => __( 'Como colocar um overlay no OBS Studio em dois cliques: extraia o ZIP, rode o instalador e escolha a coleção de cenas. Passo a passo com capturas reais do OBS.', 'getalive' ),
		];
	}
	if ( ga_is_page( 'request' ) ) {
		return [
			'title'       => __( 'Peça um overlay para OBS', 'getalive' ),
			'description' => __( 'Não achou o overlay que queria? Conte a vibe e as cenas que você usa. As ideias mais pedidas viram os próximos templates grátis para OBS.', 'getalive' ),
		];
	}
	if ( ga_is_page( 'about' ) ) {
		// A descrição vem do texto da página (Rank Math).
		return [ 'title' => __( 'Sobre o projeto: overlays animados para OBS', 'getalive' ) ];
	}
	// Telas de conta: fora do Google (ga_seo_noindex), mas com título e descrição para quem compartilha o link.
	if ( ga_is_page( 'login' ) ) {
		return [
			'title'       => __( 'Entrar na sua conta', 'getalive' ),
			'description' => __( 'Entre na sua conta para baixar overlays grátis para OBS, salvar favoritos e acompanhar os templates que você pediu.', 'getalive' ),
		];
	}
	if ( ga_is_page( 'register' ) ) {
		return [
			'title'       => __( 'Criar conta grátis', 'getalive' ),
			'description' => __( 'Crie sua conta grátis em menos de um minuto para baixar overlays animados para OBS, salvar favoritos e pedir templates.', 'getalive' ),
		];
	}
	if ( ga_is_page( 'account' ) || ( function_exists( 'is_account_page' ) && is_account_page() ) ) {
		return [
			'title'       => __( 'Minha conta: downloads e favoritos', 'getalive' ),
			'description' => __( 'Seus downloads, favoritos, pedidos de templates e dados da conta, num lugar só.', 'getalive' ),
		];
	}
	if ( function_exists( 'is_cart' ) && ( is_cart() || is_checkout() ) ) {
		return [
			'title'       => is_cart() ? __( 'Carrinho de compras', 'getalive' ) : __( 'Finalizar compra', 'getalive' ),
			'description' => __( 'Finalize a compra do seu template para OBS. O download fica liberado na sua conta assim que o pagamento é aprovado.', 'getalive' ),
		];
	}
	return [];
}

/** Telas de conta e de compra não entram no Google: não têm conteúdo para quem busca. */
function ga_seo_noindex(): bool {
	if ( ga_is_page( 'login' ) || ga_is_page( 'register' ) || ga_is_page( 'account' ) ) {
		return true;
	}
	return function_exists( 'is_cart' ) && ( is_cart() || is_checkout() || is_account_page() );
}

add_filter( 'rank_math/frontend/robots', function ( $robots ) {
	if ( ga_seo_noindex() ) {
		$robots['index'] = 'noindex';
		unset( $robots['max-snippet'], $robots['max-video-preview'], $robots['max-image-preview'] );
	}
	return $robots;
}, 20 );

// Sem o Rank Math, o noindex do próprio WordPress.
add_filter( 'wp_robots', function ( $robots ) {
	if ( ! defined( 'RANK_MATH_VERSION' ) && ga_seo_noindex() ) {
		$robots['noindex'] = true;
		$robots['follow']  = true;
	}
	return $robots;
} );

/**
 * A loja do WooCommerce fica vazia de propósito (cada template premium tem um produto oculto,
 * vendido na página do template). /loja/ leva ao catálogo de templates e sai do sitemap.
 */
add_action( 'template_redirect', function () {
	if ( function_exists( 'is_shop' ) && is_shop() && ! is_search() ) {
		wp_safe_redirect( ga_page_url( 'templates' ), 301 );
		exit;
	}
} );

// O sitemap do Rank Math não passa pelo filtro de robots acima: tira dele as mesmas páginas e a loja.
add_filter( 'rank_math/sitemap/entry', function ( $url, $type, $post ) {
	if ( 'post' !== $type || empty( $post->ID ) ) {
		return $url;
	}
	$ids = [ ga_page_id( 'login' ), ga_page_id( 'register' ), ga_page_id( 'account' ) ];
	if ( function_exists( 'wc_get_page_id' ) ) {
		foreach ( [ 'shop', 'cart', 'checkout', 'myaccount' ] as $page ) {
			$ids[] = (int) wc_get_page_id( $page );
		}
	}
	return in_array( (int) $post->ID, array_filter( $ids ), true ) ? false : $url;
}, 10, 3 );

/** Título completo: na home o nome do site vem antes, nas outras páginas depois. */
function ga_seo_title( string $fallback ): string {
	$seo = ga_seo();
	if ( empty( $seo['title'] ) ) {
		return $fallback;
	}
	$name = get_bloginfo( 'name' );
	return is_front_page() ? "{$name} - {$seo['title']}" : "{$seo['title']} - {$name}";
}

add_filter( 'rank_math/frontend/title', 'ga_seo_title', 20 );
add_filter( 'rank_math/frontend/description', fn( $description ) => ga_seo()['description'] ?? $description, 20 );

// Sem o Rank Math, o <title> do WordPress.
add_filter( 'pre_get_document_title', function ( $title ) {
	return defined( 'RANK_MATH_VERSION' ) ? $title : ga_seo_title( $title );
}, 20 );
