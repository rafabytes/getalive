<?php
/**
 * Leitura dos dados de um template (metadados, cenas, imagens) num formato só.
 */

defined( 'ABSPATH' ) || exit;

function ga_lines( $text ): array {
	return array_values( array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', (string) $text ) ) ) );
}

/**
 * As cenas da versão vertical são as mesmas em todos os templates: [arquivo em previews/vertical, título, descrição, par].
 * "par" é a posição da cena horizontal que aparece junto dela (o celular na frente do monitor).
 * Título e descrição passam por ga_t(), então a tradução fica no dicionário do tema.
 */
const GA_VERTICAL_SCENES = [
	[ '1-comecando', 'Começando', 'Antes da live: contagem regressiva e suas redes na tela em pé.', 0 ],
	[ '2-captura-horizontal', 'Captura horizontal', 'Jogo ou vídeo deitado: webcam e captura em 16:9, uma em cima da outra, e o chat embaixo.', 1 ],
	[ '3-captura-vertical', 'Captura vertical', 'Jogo em pé: webcam em 16:9 no alto, a captura no resto da tela e o chat por cima dela.', 3 ],
	[ '4-conversa-horizontal', 'Conversa horizontal', 'Bate-papo com a webcam em 16:9 no alto e o chat grande embaixo.', 2 ],
	[ '5-conversa-vertical', 'Conversa vertical', 'Bate-papo com a webcam mais alta e o chat embaixo.', 2 ],
	[ '6-ja-volto', 'Já volto', 'Pausas: cronômetro de ausência e o chat na tela.', 4 ],
	[ '7-encerrando', 'Encerrando', 'Fim da live: agradecimento e a agenda da próxima.', 5 ],
];

function ga_template( $post = null ): array {
	$post = get_post( $post );
	if ( ! $post ) {
		return [];
	}
	$id = $post->ID;

	$scenes = array_values( array_filter( (array) get_post_meta( $id, '_ga_scenes', true ), fn( $s ) => ! empty( $s['title'] ) ) );
	foreach ( $scenes as &$scene ) {
		$image          = (int) ( $scene['image'] ?? 0 );
		$scene['image'] = $image;
		$scene['src']   = $image ? wp_get_attachment_image_url( $image, 'ga-stage' ) : '';
		$scene['thumb'] = $image ? wp_get_attachment_image_url( $image, 'ga-card' ) : '';
		$scene['desc']  = $scene['desc'] ?? '';
	}
	unset( $scene );

	$file = (string) get_post_meta( $id, '_ga_file', true );

	// Textos traduzidos (languages/templates/<slug>.json); cenas casam pela posição.
	$i18n = ga_template_i18n( $post );
	foreach ( $i18n['scenes'] ?? [] as $n => $translated ) {
		if ( isset( $scenes[ $n ] ) ) {
			$scenes[ $n ]['title'] = $translated['title'] ?? $scenes[ $n ]['title'];
			$scenes[ $n ]['desc']  = $translated['desc'] ?? $scenes[ $n ]['desc'];
		}
	}

	// Versão vertical (vazio nos templates que não têm).
	$vertical = array_values( array_filter( (array) get_post_meta( $id, '_ga_scenes_v', true ), fn( $s ) => ! empty( $s['title'] ) && ! empty( $s['image'] ) ) );
	foreach ( $vertical as &$scene ) {
		$scene = [
			'title' => ga_t( $scene['title'] ),
			'desc'  => ga_t( $scene['desc'] ?? '' ),
			'image' => (int) $scene['image'],
			'src'   => wp_get_attachment_image_url( (int) $scene['image'], 'full' ),
			'pair'  => (int) ( $scene['pair'] ?? 0 ),
		];
	}
	unset( $scene );

	return [
		'id'           => $id,
		'title'        => get_the_title( $post ),
		'url'          => get_permalink( $post ),
		'tagline'      => $i18n['tagline'] ?? (string) get_post_meta( $id, '_ga_tagline', true ),
		'version'      => (string) get_post_meta( $id, '_ga_version', true ),
		'resolution'   => (string) get_post_meta( $id, '_ga_resolution', true ) ?: '1920×1080',
		'obs_version'  => (string) get_post_meta( $id, '_ga_obs_version', true ) ?: '30',
		'platforms'    => array_values( (array) get_post_meta( $id, '_ga_platforms', true ) ),
		'features'     => $i18n['features'] ?? ga_lines( get_post_meta( $id, '_ga_features', true ) ),
		'requirements' => $i18n['requirements'] ?? ga_lines( get_post_meta( $id, '_ga_requirements', true ) ),
		'install'      => $i18n['install'] ?? ga_lines( get_post_meta( $id, '_ga_install', true ) ),
		'scenes'       => $scenes,
		'vertical'     => $vertical,
		'accent'       => sanitize_hex_color( get_post_meta( $id, '_ga_accent', true ) ) ?: '#7c3aff',
		'featured'     => (bool) get_post_meta( $id, '_ga_featured', true ),
		'downloads'    => (int) get_post_meta( $id, '_ga_downloads', true ),
		'has_file'     => $file && file_exists( ga_private_dir() . '/' . $file ),
		'file_name'    => (string) get_post_meta( $id, '_ga_file_name', true ),
		'file_size'    => (int) get_post_meta( $id, '_ga_file_size', true ),
		'premium'      => (bool) get_post_meta( $id, '_ga_premium', true ),
		'product_id'   => (int) get_post_meta( $id, '_ga_product_id', true ),
		'styles'       => array_values( array_map(
			fn( $t ) => [ 'slug' => $t->slug, 'name' => $t->name ],
			get_the_terms( $id, 'ga_style' ) ?: []
		) ),
		'thumbnail'    => get_the_post_thumbnail_url( $post, 'ga-card' ) ?: ( $scenes[0]['thumb'] ?? '' ),
		'thumbnail_id' => get_post_thumbnail_id( $post ) ?: ( $scenes[0]['image'] ?? 0 ),
		'video'        => (string) wp_get_attachment_url( (int) get_post_meta( $id, '_ga_video', true ) ),
		'updated'      => get_the_modified_date( 'U', $post ),
	];
}

/**
 * Imagens para o hover dos cards: capa + cenas, sem repetição (IDs de anexo).
 */
function ga_template_images( array $t ): array {
	$ids = array_filter( array_merge( [ $t['thumbnail_id'] ], array_column( $t['scenes'], 'image' ) ) );
	return array_values( array_unique( $ids ) );
}

/**
 * Para cada imagem horizontal do card ou do palco, a posição da cena vertical que aparece junto (0 se não tiver par).
 *
 * @param int[] $images IDs de anexo, na ordem em que aparecem.
 * @return int[]
 */
function ga_template_pairs( array $t, array $images ): array {
	$scene_of = array_flip( array_reverse( array_column( $t['scenes'], 'image' ), true ) );
	return array_map( function ( $image ) use ( $t, $scene_of ) {
		$found = array_search( $scene_of[ $image ] ?? 0, array_column( $t['vertical'], 'pair' ), true );
		return $found ?: 0;
	}, array_values( $images ) );
}

/** Template feito só para a live em pé (ex.: live de vendas): tem cenas verticais e nenhuma horizontal. */
function ga_vertical_only( array $t ): bool {
	return $t['vertical'] && ! $t['scenes'];
}

/** Resolução para mostrar: com a versão vertical, as duas. */
function ga_template_resolution( array $t ): string {
	if ( ga_vertical_only( $t ) ) {
		return '1080×1920';
	}
	return $t['vertical'] ? $t['resolution'] . ' + 1080×1920' : $t['resolution'];
}

/**
 * Largura exibida de cada layout, para o atributo sizes do srcset.
 * O card também é usado no React (TemplateCard.jsx): mantenha os dois iguais.
 */
const GA_IMAGE_SIZES = [
	'hero'  => '(min-width: 1440px) 800px, (min-width: 1024px) 56vw, 100vw',
	'stage' => '(min-width: 1440px) 900px, (min-width: 1024px) 64vw, 100vw',
	'scene' => '(min-width: 1440px) 440px, (min-width: 1024px) 31vw, (min-width: 640px) 48vw, 100vw',
	'card'  => '(min-width: 1280px) 432px, (min-width: 768px) 50vw, 100vw',
	'auth'  => '(min-width: 1850px) 720px, (min-width: 1024px) 39vw, 1px',
	'row'   => '(min-width: 640px) 160px, 100vw',
	// Cenas verticais: celular na frente do monitor, celular na frente do card, palco em pé e grade de cenas.
	'phone'      => '(min-width: 1440px) 200px, 23vw',
	'tablet'     => '(min-width: 1440px) 260px, (min-width: 1024px) 18vw, 32vw',
	'phone-card' => '(min-width: 1280px) 110px, (min-width: 768px) 13vw, 25vw',
	'stage-v'    => '(min-width: 1024px) 320px, 60vw',
	'scene-v'    => '(min-width: 1440px) 320px, (min-width: 1024px) 23vw, 46vw',
];

/**
 * <img> de um anexo com srcset, montado pelo WordPress.
 * $size é a imagem de fallback (src); $layout escolhe o sizes em GA_IMAGE_SIZES.
 * data-no-lazy tira do lazy load do LiteSpeed, que troca o src por um placeholder e
 * só carrega pelo JS dele: o lazy fica com o loading nativo que o WordPress já põe.
 */
function ga_image( int $id, string $size, string $layout, array $attr = [] ): string {
	if ( ! $id ) {
		return '';
	}
	return wp_get_attachment_image( $id, $size, false, array_merge( [ 'alt' => '', 'sizes' => GA_IMAGE_SIZES[ $layout ], 'data-no-lazy' => '1' ], $attr ) );
}

/**
 * Vídeo em loop que entra logo depois da primeira imagem (card, palco, slider) e aparece no lugar dela
 * enquanto ela estiver à mostra. Só baixa e toca quando fica visível (src/js/modules/loops.js).
 */
function ga_loop_video( string $url ): string {
	if ( ! $url ) {
		return '';
	}
	return '<video class="ga-loop" data-loop-src="' . esc_url( $url ) . '" muted loop playsinline disablepictureinpicture preload="none" aria-hidden="true" tabindex="-1"></video>';
}

/**
 * Dados enxutos para os componentes React (listagem e favoritos).
 */
function ga_template_card_data( $post ): array {
	$t      = ga_template( $post );
	$images = ga_template_images( $t );
	return [
		'id'        => $t['id'],
		'title'     => $t['title'],
		'url'       => $t['url'],
		'tagline'   => $t['tagline'],
		'images'    => array_map( fn( $img ) => [
			'src'    => wp_get_attachment_image_url( $img, 'ga-card' ),
			'srcset' => wp_get_attachment_image_srcset( $img, 'ga-card' ) ?: '',
		], $images ),
		'vertical'  => array_map( fn( $s ) => [
			'src'    => wp_get_attachment_image_url( $s['image'], 'ga-v' ),
			'srcset' => wp_get_attachment_image_srcset( $s['image'], 'ga-v' ) ?: '',
		], $t['vertical'] ),
		'pairs'     => $t['vertical'] ? ga_template_pairs( $t, $images ) : [],
		'styles'    => $t['styles'],
		'scenes'    => count( $t['scenes'] ),
		'platforms' => $t['platforms'],
		'downloads' => $t['downloads'],
		'accent'    => $t['accent'],
		'video'     => $t['video'],
		'date'      => (int) get_post_time( 'U', true, $post ),
		'favorite'  => ga_is_favorite( $t['id'] ),
		'price'     => ga_premium_enabled() && $t['premium'] ? ga_premium_price_html( $t['id'] ) : '',
	];
}

/**
 * Templates premium só aparecem quando a venda estiver ligada (WooCommerce + opção).
 */
function ga_hidden_template_meta_query(): array {
	return [
		'relation' => 'OR',
		[ 'key' => '_ga_premium', 'compare' => 'NOT EXISTS' ],
		[ 'key' => '_ga_premium', 'value' => '1', 'compare' => '!=' ],
	];
}

add_action( 'pre_get_posts', function ( WP_Query $q ) {
	if ( is_admin() ) {
		return;
	}
	$types = (array) $q->get( 'post_type' );
	$is_tpl_query = in_array( 'ga_template', $types, true ) || $q->is_tax( 'ga_style' );

	if ( $is_tpl_query && ! ga_premium_enabled() ) {
		$meta   = (array) $q->get( 'meta_query' );
		$meta[] = ga_hidden_template_meta_query();
		$q->set( 'meta_query', $meta );
	}

	if ( $q->is_main_query() && ( $q->is_post_type_archive( 'ga_template' ) || $q->is_tax( 'ga_style' ) ) ) {
		// A listagem filtra no navegador; carrega o catálogo inteiro.
		$q->set( 'posts_per_page', 200 );
	}
} );

add_filter( 'rest_ga_template_query', function ( $args ) {
	if ( ! ga_premium_enabled() ) {
		$args['meta_query']   = (array) ( $args['meta_query'] ?? [] );
		$args['meta_query'][] = ga_hidden_template_meta_query();
	}
	return $args;
} );

/**
 * Página individual de um template premium com a venda desligada: 404.
 */
add_action( 'template_redirect', function () {
	if ( is_singular( 'ga_template' ) && ! ga_premium_enabled() && get_post_meta( get_queried_object_id(), '_ga_premium', true ) ) {
		if ( current_user_can( 'edit_post', get_queried_object_id() ) ) {
			return;
		}
		global $wp_query;
		$wp_query->set_404();
		status_header( 404 );
	}
} );

function ga_query_templates( array $args = [] ): array {
	return get_posts( array_merge( [
		'post_type'        => 'ga_template',
		'posts_per_page'   => -1,
		'post_status'      => 'publish',
		'orderby'          => GA_TEMPLATE_ORDER,
		'suppress_filters' => false,
	], $args ) );
}
