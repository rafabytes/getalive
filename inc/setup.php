<?php
/**
 * Suportes do tema, menus, tamanhos de imagem e ajustes gerais.
 */

defined( 'ABSPATH' ) || exit;

add_action( 'after_setup_theme', function () {

	add_theme_support( 'title-tag' );
	add_theme_support( 'post-thumbnails' );
	add_theme_support( 'html5', [ 'search-form', 'gallery', 'caption', 'style', 'script', 'navigation-widgets' ] );
	add_theme_support( 'responsive-embeds' );
	add_theme_support( 'editor-styles' );
	// Preparado para a loja (templates pagos) quando o WooCommerce for ativado.
	add_theme_support( 'woocommerce' );

	register_nav_menus( [
		'primary' => 'Menu principal',
		'footer'  => 'Menu do rodapé',
	] );

	// Degraus 16:9 do srcset: do card no celular até o palco em tela retina.
	add_image_size( 'ga-thumb', 640, 360, true );
	add_image_size( 'ga-card', 960, 540, true );
	add_image_size( 'ga-hd', 1280, 720, true );
	add_image_size( 'ga-stage', 1920, 1080, true );
	// Cenas verticais (9:16). O tamanho cheio (1080×1920) é o próprio arquivo original.
	add_image_size( 'ga-v-thumb', 270, 480, true );
	add_image_size( 'ga-v', 540, 960, true );
} );

/**
 * Cada imagem só ganha os degraus da sua orientação: cena vertical não precisa de recorte 16:9 e vice-versa.
 */
add_filter( 'intermediate_image_sizes_advanced', function ( $sizes, $meta ) {
	$tall = ! empty( $meta['width'] ) && $meta['height'] / $meta['width'] > 1.6;
	foreach ( $tall ? [ 'ga-thumb', 'ga-card', 'ga-hd', 'ga-stage' ] : [ 'ga-v-thumb', 'ga-v' ] as $name ) {
		unset( $sizes[ $name ] );
	}
	return $sizes;
}, 10, 2 );

/**
 * Assinantes não veem a barra de administração nem o painel.
 */
add_filter( 'show_admin_bar', function ( $show ) {
	return current_user_can( 'edit_posts' ) ? $show : false;
} );

add_action( 'admin_init', function () {
	if ( wp_doing_ajax() || current_user_can( 'edit_posts' ) || ! is_user_logged_in() ) {
		return;
	}
	wp_safe_redirect( ga_page_url( 'account' ) );
	exit;
} );

add_filter( 'body_class', function ( $classes ) {
	$classes[] = is_user_logged_in() ? 'is-logged-in' : 'is-logged-out';
	if ( ga_is_page( 'login' ) || ga_is_page( 'register' ) ) {
		$classes[] = 'is-auth';
	}
	return $classes;
} );

/**
 * Remove o lixo padrão do <head>.
 */
remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
remove_action( 'wp_print_styles', 'print_emoji_styles' );
remove_action( 'wp_head', 'wp_generator' );
remove_action( 'wp_head', 'wlwmanifest_link' );
remove_action( 'wp_head', 'rsd_link' );

add_filter( 'excerpt_length', fn() => 24 );
add_filter( 'excerpt_more', fn() => '…' );

/**
 * Meta tags de compartilhamento básicas, só sem plugin de SEO. Com o Rank Math (ou o Yoast) elas saíam
 * em dobro: duas descriptions, dois og:title, e nas páginas internas a do tema era um texto genérico.
 * O texto de cada página fica em inc/seo.php, que o Rank Math usa.
 */
add_action( 'wp_head', function () {
	echo '<meta name="theme-color" content="#08080a">' . "\n";
	if ( defined( 'RANK_MATH_VERSION' ) || defined( 'WPSEO_VERSION' ) ) {
		return;
	}
	$title = wp_get_document_title();
	$desc  = ga_seo()['description'] ?? '' ?: __( 'Overlays animados grátis para OBS Studio. Baixe, instale em dois cliques e entre ao vivo.', 'getalive' );
	$image = '';

	if ( is_singular() ) {
		$post = get_queried_object();
		if ( has_excerpt( $post ) || 'ga_template' === $post->post_type ) {
			$desc = wp_strip_all_tags( get_the_excerpt( $post ) ) ?: $desc;
		}
		$image = get_the_post_thumbnail_url( $post, 'ga-stage' ) ?: '';
	}

	printf( '<meta name="description" content="%s">' . "\n", esc_attr( $desc ) );
	printf( '<meta property="og:title" content="%s">' . "\n", esc_attr( $title ) );
	printf( '<meta property="og:description" content="%s">' . "\n", esc_attr( $desc ) );
	printf( '<meta property="og:type" content="%s">' . "\n", is_singular( 'ga_template' ) ? 'product' : 'website' );
	printf( '<meta property="og:url" content="%s">' . "\n", esc_url( ga_current_url() ) );
	printf( '<meta property="og:site_name" content="%s">' . "\n", esc_attr( get_bloginfo( 'name' ) ) );
	if ( $image ) {
		printf( '<meta property="og:image" content="%s">' . "\n", esc_url( $image ) );
		echo '<meta name="twitter:card" content="summary_large_image">' . "\n";
	}
}, 2 );

/**
 * Favicon em SVG gerado a partir da marca, quando o site não define um ícone.
 */
add_action( 'wp_head', function () {
	if ( has_site_icon() ) {
		return;
	}
	echo '<link rel="icon" href="' . esc_url( GA_URI . '/assets/favicon.svg' ) . '" type="image/svg+xml">' . "\n";
}, 3 );

/**
 * Links de menu: itens padrão quando nenhum menu foi atribuído.
 */
function ga_default_menu_items( string $location ): array {
	if ( 'footer' === $location ) {
		return [
			[ 'label' => __( 'Sobre', 'getalive' ), 'url' => ga_page_url( 'about' ) ],
			[ 'label' => __( 'Privacidade', 'getalive' ), 'url' => ga_page_url( 'privacy' ) ],
			[ 'label' => __( 'Solicitar template', 'getalive' ), 'url' => ga_page_url( 'request' ) ],
		];
	}
	return [
		[ 'label' => __( 'Templates', 'getalive' ), 'url' => ga_page_url( 'templates' ) ],
		[ 'label' => __( 'Como instalar', 'getalive' ), 'url' => ga_page_url( 'install' ) ],
		[ 'label' => __( 'Solicitar', 'getalive' ), 'url' => ga_page_url( 'request' ) ],
		[ 'label' => __( 'Sobre', 'getalive' ), 'url' => ga_page_url( 'about' ) ],
	];
}

/**
 * Itens de um local de menu como lista simples (label/url), para marcação própria.
 * Os rótulos vêm do banco em português e são traduzidos pelo dicionário; links
 * personalizados para o próprio site ganham o prefixo do idioma.
 */
function ga_menu_items( string $location ): array {
	$locations = get_nav_menu_locations();
	if ( empty( $locations[ $location ] ) ) {
		return ga_default_menu_items( $location );
	}
	$items = wp_get_nav_menu_items( $locations[ $location ] ) ?: [];
	return array_map(
		fn( $item ) => [ 'label' => ga_t( $item->title ), 'url' => 'custom' === $item->type ? ga_lang_localize_custom_url( $item->url ) : $item->url ],
		array_filter( $items, fn( $item ) => ! $item->menu_item_parent )
	);
}
