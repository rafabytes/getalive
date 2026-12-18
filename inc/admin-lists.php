<?php
/**
 * Listas do painel organizadas para o dia a dia:
 *
 *   - Solicitações: status em selo colorido, filtro por status (com contagem) e quem pediu com foto;
 *   - Usuários: mais novos primeiro, downloads, como entrou (Google, Twitch ou e-mail), idioma, cadastro e último acesso;
 *   - Templates: favoritos e downloads ordenáveis.
 *
 * As colunas básicas dos templates (miniatura, downloads, arquivo) ficam em inc/admin-meta.php.
 */

defined( 'ABSPATH' ) || exit;

/** Tom do selo de cada status de solicitação. */
const GA_REQUEST_TONES = [
	'received'   => 'atencao',
	'reviewing'  => 'info',
	'production' => 'roxo',
	'published'  => 'ok',
	'declined'   => 'mudo',
];

/** Data e "há quanto tempo", um embaixo do outro. $time em UTC (timestamp). */
function ga_list_when( int $time ): string {
	if ( ! $time ) {
		return '<span class="ga-quando">—</span>';
	}
	return '<span class="ga-quando">' . esc_html( wp_date( 'd/m/Y', $time ) ) . '<small>' . esc_html( ga_dash_ago( $time ) ) . '</small></span>';
}

/** Pessoa: foto, nome e e-mail (o nome leva ao perfil; o e-mail, à atividade quando existe). */
function ga_list_person( WP_User $user ): string {
	$act = function_exists( 'ga_user_activity_url' ) ? (string) ga_user_activity_url( $user->ID ) : '';
	return '<span class="ga-pessoa-col">' . ga_avatar_html( 'size-8', $user )
		. '<span><b><a href="' . esc_url( get_edit_user_link( $user->ID ) ) . '">' . esc_html( $user->display_name ) . '</a></b>'
		. '<a href="' . esc_url( $act ?: 'mailto:' . $user->user_email ) . '"' . ( $act ? ' title="Ver atividade"' : '' ) . '>' . esc_html( $user->user_email ) . '</a></span></span>';
}

/* ---------------------------------------------------------------------------
 * Solicitações
 * ------------------------------------------------------------------------- */

add_filter( 'manage_ga_request_posts_columns', function ( $cols ) {
	return [
		'cb'        => $cols['cb'] ?? '<input type="checkbox">',
		'title'     => 'Ideia',
		'ga_author' => 'Quem pediu',
		'ga_status' => 'Status',
		'date'      => 'Data',
	];
} );

add_action( 'manage_ga_request_posts_custom_column', function ( $col, $post_id ) {
	if ( 'ga_author' === $col ) {
		$user = get_userdata( (int) get_post_field( 'post_author', $post_id ) );
		echo $user ? ga_list_person( $user ) : '—'; // phpcs:ignore WordPress.Security.EscapeOutput -- montado com esc_*
	} elseif ( 'ga_status' === $col ) {
		$status = get_post_meta( $post_id, '_ga_status', true ) ?: 'received';
		echo ga_admin_badge( GA_REQUEST_TONES[ $status ] ?? 'mudo', ga_request_statuses()[ $status ] ?? $status ); // phpcs:ignore WordPress.Security.EscapeOutput
		$sent = get_post_meta( $post_id, '_ga_status_emails', true );
		if ( is_array( $sent ) && $sent ) {
			$last = end( $sent );
			echo '<br><small class="ga-quando" title="' . esc_attr( 'Último e-mail para quem pediu: ' . mysql2date( 'd/m/Y H:i', $last['quando'] ) ) . '">' . ( $last['ok'] ? 'avisado por e-mail' : 'e-mail falhou' ) . '</small>';
		}
	}
}, 10, 2 );

// Filtros por status no topo da lista (Todas | Recebida 3 | Em análise 1 | ...).
add_filter( 'views_edit-ga_request', function ( $views ) {
	global $wpdb;
	$counts = [];
	foreach ( $wpdb->get_results( "SELECT COALESCE(m.meta_value,'received') s, COUNT(*) n FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_ga_status' WHERE p.post_type = 'ga_request' AND p.post_status = 'publish' GROUP BY s" ) as $row ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$counts[ $row->s ] = (int) $row->n;
	}
	$current = sanitize_key( $_GET['ga_status'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification
	$base    = admin_url( 'edit.php?post_type=ga_request' );
	$out     = [ 'all' => '<a href="' . esc_url( $base ) . '"' . ( $current ? '' : ' class="current" aria-current="page"' ) . '>Todas <span class="count">(' . array_sum( $counts ) . ')</span></a>' ];
	foreach ( ga_request_statuses() as $key => $label ) {
		$n       = (int) ( $counts[ $key ] ?? 0 );
		$classes = trim( ( $current === $key ? 'current' : '' ) . ( 'received' === $key && $n ? ' ga-tem' : '' ) );
		$out[ 'ga-st-' . $key ] = '<a href="' . esc_url( add_query_arg( 'ga_status', $key, $base ) ) . '"' . ( $classes ? ' class="' . $classes . '"' : '' ) . ( $current === $key ? ' aria-current="page"' : '' ) . '><i class="ga-cor-' . esc_attr( $key ) . '" aria-hidden="true"></i>' . esc_html( $label ) . ' <span class="count">(' . $n . ')</span></a>';
	}
	if ( isset( $views['trash'] ) ) {
		$out['trash'] = $views['trash'];
	}
	return $out;
} );

add_action( 'pre_get_posts', function ( WP_Query $q ) {
	if ( ! is_admin() || ! $q->is_main_query() || 'ga_request' !== $q->get( 'post_type' ) ) {
		return;
	}
	$status = sanitize_key( $_GET['ga_status'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification
	if ( ! isset( ga_request_statuses()[ $status ] ) ) {
		return;
	}
	$q->set( 'meta_query', 'received' === $status
		? [ 'relation' => 'OR', [ 'key' => '_ga_status', 'value' => 'received' ], [ 'key' => '_ga_status', 'compare' => 'NOT EXISTS' ] ]
		: [ [ 'key' => '_ga_status', 'value' => $status ] ] );
} );

/* ---------------------------------------------------------------------------
 * Usuários
 * ------------------------------------------------------------------------- */

/** Último acesso de cada usuário (pelo registro de atividade). */
function ga_list_last_logins(): array {
	static $map = null;
	if ( null === $map ) {
		global $wpdb;
		$map = [];
		if ( function_exists( 'ga_activity_table' ) ) {
			$t = ga_activity_table();
			foreach ( (array) $wpdb->get_results( "SELECT user_id, MAX(created_at) q FROM {$t} WHERE action IN ('login','register') GROUP BY user_id" ) as $r ) { // phpcs:ignore WordPress.DB
				$map[ (int) $r->user_id ] = strtotime( $r->q . ' UTC' );
			}
		}
	}
	return $map;
}

add_filter( 'manage_users_columns', function ( $cols ) {
	unset( $cols['posts'] );
	$new = [];
	foreach ( $cols as $k => $v ) {
		$new[ $k ] = $v;
		if ( 'email' === $k ) {
			$new['ga_downloads']  = 'Downloads';
			$new['ga_via']        = 'Entrou com';
			$new['ga_lang']       = 'Idioma';
			$new['ga_registered'] = 'Cadastro';
			$new['ga_last']       = 'Último acesso';
		}
	}
	return $new;
} );

add_filter( 'manage_users_sortable_columns', fn( $cols ) => $cols + [ 'ga_registered' => 'registered' ] );

add_filter( 'manage_users_custom_column', function ( $out, $col, $user_id ) {
	switch ( $col ) {
		case 'ga_downloads':
			$n = count( (array) get_user_meta( $user_id, 'ga_downloads', true ) ?: [] );
			$a = function_exists( 'ga_user_activity_url' ) ? (string) ga_user_activity_url( $user_id ) : '';
			return $n ? ( $a ? '<a class="ga-num-col" href="' . esc_url( $a ) . '" title="Ver atividade">' . $n . '</a>' : '<span class="ga-num-col">' . $n . '</span>' ) : '<span class="ga-quando">—</span>';
		case 'ga_via':
			$via = ga_user_via( (int) $user_id );
			$tag = 'form' === $via ? '<span class="ga-tag">E-mail</span>' : '<span class="ga-tag ga-tag-' . $via . '">' . ga_via_label( $via ) . '</span>';
			// Twitch conectada (no cadastro ou depois, em Minha conta): o username com link para o canal.
			$tw = ga_twitch_login( (int) $user_id );
			return $tw ? $tag . '<br><a class="ga-twitch-user" href="' . esc_url( 'https://www.twitch.tv/' . rawurlencode( $tw ) ) . '" target="_blank" rel="noopener">' . ga_icon( 'twitch', '' ) . '@' . esc_html( $tw ) . '</a>' : $tag;
		case 'ga_lang':
			$loc = (string) get_user_meta( $user_id, 'locale', true );
			foreach ( GA_LANGS as $code => $l ) {
				if ( $l['locale'] === $loc ) {
					return '<span title="' . esc_attr( $l['name'] ) . '">' . esc_html( strtoupper( $code ) ) . '</span>';
				}
			}
			return '<span title="Português">PT</span>';
		case 'ga_registered':
			$u = get_userdata( $user_id );
			return ga_list_when( $u ? (int) strtotime( $u->user_registered . ' UTC' ) : 0 );
		case 'ga_last':
			return ga_list_when( ga_list_last_logins()[ $user_id ] ?? 0 );
	}
	return $out;
}, 10, 3 );

// Mais novos primeiro, quando ninguém escolheu outra ordem.
add_action( 'pre_get_users', function ( WP_User_Query $q ) {
	global $pagenow;
	if ( is_admin() && 'users.php' === $pagenow && empty( $_GET['orderby'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		$q->set( 'orderby', 'registered' );
		$q->set( 'order', 'DESC' );
	}
} );

/* ---------------------------------------------------------------------------
 * Templates
 * ------------------------------------------------------------------------- */

/** Quantas pessoas (fora a equipe) favoritaram cada template. */
function ga_list_fav_counts(): array {
	static $favs = null;
	if ( null === $favs ) {
		global $wpdb;
		$favs = [];
		$not  = function_exists( 'ga_stats_not_team' ) ? ga_stats_not_team( 'user_id' ) : '';
		foreach ( (array) $wpdb->get_col( "SELECT meta_value FROM {$wpdb->usermeta} WHERE meta_key = 'ga_favorites'" . $not ) as $raw ) { // phpcs:ignore WordPress.DB
			foreach ( (array) maybe_unserialize( $raw ) as $id ) {
				$favs[ (int) $id ] = ( $favs[ (int) $id ] ?? 0 ) + 1;
			}
		}
	}
	return $favs;
}

add_filter( 'manage_ga_template_posts_columns', function ( $cols ) {
	$new = [];
	foreach ( $cols as $k => $v ) {
		$new[ $k ] = $v;
		if ( 'ga_downloads' === $k ) {
			$new['ga_favs'] = 'Favoritos';
		}
	}
	return $new;
}, 20 );

add_action( 'manage_ga_template_posts_custom_column', function ( $col, $post_id ) {
	if ( 'ga_favs' === $col ) {
		$n = ga_list_fav_counts()[ $post_id ] ?? 0;
		echo $n ? '<span class="ga-num-col">' . esc_html( number_format_i18n( $n ) ) . '</span>' : '<span class="ga-quando">—</span>';
	}
}, 10, 2 );

add_filter( 'manage_edit-ga_template_sortable_columns', fn( $cols ) => $cols + [ 'ga_downloads' => 'ga_downloads' ] );

add_action( 'pre_get_posts', function ( WP_Query $q ) {
	if ( is_admin() && $q->is_main_query() && 'ga_template' === $q->get( 'post_type' ) && 'ga_downloads' === $q->get( 'orderby' ) ) {
		$q->set( 'meta_key', '_ga_downloads' );
		$q->set( 'orderby', 'meta_value_num' );
	}
} );

/* ---------------------------------------------------------------------------
 * Coluna "Detalhes de SEO" do Rank Math: escondida por padrão nas listas
 * (deixa cada linha enorme). Quem quiser liga de volta em "Opções de tela".
 * ------------------------------------------------------------------------- */

const GA_LIST_SCREENS_SEO = [ 'edit-ga_template', 'edit-page', 'edit-post', 'edit-ga_request' ];

add_filter( 'default_hidden_columns', function ( $hidden, $screen ) {
	if ( $screen && in_array( $screen->id, GA_LIST_SCREENS_SEO, true ) ) {
		$hidden[] = 'rank_math_seo_details';
	}
	return $hidden;
}, 10, 2 );

// Quem já tinha salvo as colunas antes: esconde uma vez só e marca, para não brigar com a escolha depois.
add_action( 'admin_init', function () {
	$user_id = get_current_user_id();
	if ( ! $user_id || get_user_meta( $user_id, 'ga_cols_v1', true ) ) {
		return;
	}
	foreach ( GA_LIST_SCREENS_SEO as $screen ) {
		$key    = "manage{$screen}columnshidden";
		$hidden = get_user_meta( $user_id, $key, true );
		if ( is_array( $hidden ) && ! in_array( 'rank_math_seo_details', $hidden, true ) ) {
			$hidden[] = 'rank_math_seo_details';
			update_user_meta( $user_id, $key, $hidden );
		}
	}
	update_user_meta( $user_id, 'ga_cols_v1', 1 );
} );
