<?php
/**
 * Números do Início (inc/dashboard.php). Vêm todos do próprio WordPress:
 *
 *   - downloads, logins, favoritos e páginas vistas: a tabela de atividade (inc/activity.php);
 *   - cadastros: a tabela de usuários; downloads desde o início: o contador _ga_downloads de cada template;
 *   - solicitações: o tipo ga_request e o status em _ga_status.
 *
 * A equipe (quem entra no painel) fica de fora: os testes dela não contam como uso do site.
 * O pacote fica 5 minutos em cache por período; "Atualizar agora" refaz.
 * Demonstração com números inventados (e os templates de verdade): wp-admin/?ga-demo=1.
 */

defined( 'ABSPATH' ) || exit;

const GA_STATS_PERIODS = [ 7, 28, 90 ];

/** Ações que contam como "usou o site" (usuários ativos). */
const GA_STATS_ACTIVE = [ 'login', 'download', 'view', 'favorite_add', 'favorite_remove', 'request' ];

/** Tipo de cada ação no filtro de "Ações recentes". */
const GA_STATS_FEED_TYPES = [
	'download'               => 'downloads',
	'favorite_add'           => 'favoritos',
	'favorite_remove'        => 'favoritos',
	'request'                => 'pedidos',
	'request_status'         => 'pedidos',
	'register'               => 'contas',
	'login'                  => 'contas',
	'login_failed'           => 'contas',
	'logout'                 => 'contas',
	'password_reset_request' => 'contas',
	'password_reset'         => 'contas',
	'profile_update'         => 'contas',
];

/** IDs de quem é da equipe (administrador, editor, autor, colaborador, gerente de loja). */
function ga_stats_team(): array {
	static $ids = null;
	if ( null === $ids ) {
		$ids = array_map( 'intval', get_users( [ 'role__in' => [ 'administrator', 'editor', 'author', 'contributor', 'shop_manager' ], 'fields' => 'ID' ] ) );
	}
	return $ids;
}

/** " AND <coluna> NOT IN (equipe)" ou nada. */
function ga_stats_not_team( string $col ): string {
	$ids = ga_stats_team();
	return $ids ? " AND {$col} NOT IN (" . implode( ',', $ids ) . ')' : '';
}

/**
 * O pacote de números de um período (7, 28 ou 90 dias, contando hoje).
 *
 * @param bool $fresh Ignora o cache.
 * @param bool $demo  Números inventados.
 */
function ga_stats( int $days, bool $fresh = false, bool $demo = false ): array {
	$days = in_array( $days, GA_STATS_PERIODS, true ) ? $days : 28;
	if ( $demo ) {
		return ga_stats_demo( $days );
	}
	$key = 'ga_stats_' . $days;
	if ( ! $fresh ) {
		$cached = get_transient( $key );
		if ( is_array( $cached ) ) {
			return $cached;
		}
	}
	$pack = ga_stats_build( $days );
	set_transient( $key, $pack, 5 * MINUTE_IN_SECONDS );
	return $pack;
}

/** Limites do período em UTC (como ficam no banco) e o deslocamento do fuso, para agrupar por dia local. */
function ga_stats_range( int $days ): array {
	$tz    = wp_timezone();
	$today = new DateTimeImmutable( 'today', $tz );
	$start = $today->modify( '-' . ( $days - 1 ) . ' days' );
	$prev  = $start->modify( "-{$days} days" );
	$utc   = fn( DateTimeImmutable $d ) => $d->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
	return [
		'start'  => $utc( $start ),
		'prev'   => $utc( $prev ),
		'first'  => $start,
		'today'  => $today,
		'offset' => $tz->getOffset( new DateTime( 'now', $tz ) ),
	];
}

function ga_stats_build( int $days ): array {
	global $wpdb;
	$act = ga_activity_table();
	$r   = ga_stats_range( $days );
	$nt  = ga_stats_not_team( 'user_id' );
	$ntu = ga_stats_not_team( 'ID' );

	// ---------------------------------------------------------------- indicadores (agora e o período anterior)
	$count_action = function ( string $action, string $from, ?string $to = null ) use ( $wpdb, $act, $nt ): int {
		$sql = "SELECT COUNT(*) FROM {$act} WHERE action = %s AND created_at >= %s" . ( $to ? ' AND created_at < %s' : '' ) . $nt;
		return (int) $wpdb->get_var( $to ? $wpdb->prepare( $sql, $action, $from, $to ) : $wpdb->prepare( $sql, $action, $from ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	};
	$count_signups = function ( string $from, ?string $to = null ) use ( $wpdb, $ntu ): int {
		$sql = "SELECT COUNT(*) FROM {$wpdb->users} WHERE user_registered >= %s" . ( $to ? ' AND user_registered < %s' : '' ) . $ntu;
		return (int) $wpdb->get_var( $to ? $wpdb->prepare( $sql, $from, $to ) : $wpdb->prepare( $sql, $from ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	};
	$in_active    = "'" . implode( "','", GA_STATS_ACTIVE ) . "'";
	$count_active = function ( string $from, ?string $to = null ) use ( $wpdb, $act, $nt, $in_active ): int {
		$sql = "SELECT COUNT(DISTINCT user_id) FROM {$act} WHERE action IN ({$in_active}) AND created_at >= %s" . ( $to ? ' AND created_at < %s' : '' ) . $nt;
		return (int) $wpdb->get_var( $to ? $wpdb->prepare( $sql, $from, $to ) : $wpdb->prepare( $sql, $from ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	};
	$count_requests = function ( string $from, ?string $to = null ) use ( $wpdb ): int {
		$sql = "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'ga_request' AND post_status = 'publish' AND post_date_gmt >= %s" . ( $to ? ' AND post_date_gmt < %s' : '' );
		return (int) $wpdb->get_var( $to ? $wpdb->prepare( $sql, $from, $to ) : $wpdb->prepare( $sql, $from ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	};

	$kpi = [
		'downloads' => [ $count_action( 'download', $r['start'] ), $count_action( 'download', $r['prev'], $r['start'] ) ],
		'signups'   => [ $count_signups( $r['start'] ), $count_signups( $r['prev'], $r['start'] ) ],
		'active'    => [ $count_active( $r['start'] ), $count_active( $r['prev'], $r['start'] ) ],
		'requests'  => [ $count_requests( $r['start'] ), $count_requests( $r['prev'], $r['start'] ) ],
		'favorites' => [ $count_action( 'favorite_add', $r['start'] ), $count_action( 'favorite_add', $r['prev'], $r['start'] ) ],
	];

	// ---------------------------------------------------------------- por dia
	$per_day = function ( string $sql ) use ( $wpdb ): array {
		return array_map( 'intval', wp_list_pluck( (array) $wpdb->get_results( $sql ), 'n', 'd' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	};
	$d_down = $per_day( $wpdb->prepare( "SELECT DATE(DATE_ADD(created_at, INTERVAL %d SECOND)) d, COUNT(*) n FROM {$act} WHERE action = 'download' AND created_at >= %s{$nt} GROUP BY d", $r['offset'], $r['start'] ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$d_sign = $per_day( $wpdb->prepare( "SELECT DATE(DATE_ADD(user_registered, INTERVAL %d SECOND)) d, COUNT(*) n FROM {$wpdb->users} WHERE user_registered >= %s{$ntu} GROUP BY d", $r['offset'], $r['start'] ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$series = [];
	for ( $d = $r['first']; $d <= $r['today']; $d = $d->modify( '+1 day' ) ) {
		$k        = $d->format( 'Y-m-d' );
		$series[] = [ 'date' => $k, 'downloads' => $d_down[ $k ] ?? 0, 'signups' => $d_sign[ $k ] ?? 0 ];
	}

	// ---------------------------------------------------------------- favoritos (de todos os usuários, sem a equipe)
	$favs = [];
	foreach ( (array) $wpdb->get_col( "SELECT meta_value FROM {$wpdb->usermeta} WHERE meta_key = 'ga_favorites'" . ga_stats_not_team( 'user_id' ) ) as $raw ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		foreach ( (array) maybe_unserialize( $raw ) as $id ) {
			$favs[ (int) $id ] = ( $favs[ (int) $id ] ?? 0 ) + 1;
		}
	}
	unset( $favs[0] );

	// ---------------------------------------------------------------- templates mais baixados
	$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT object_id id, COUNT(*) n, COUNT(DISTINCT user_id) u FROM {$act} WHERE action = 'download' AND created_at >= %s{$nt} GROUP BY object_id ORDER BY n DESC", $r['start'] ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$top_templates = [];
	foreach ( array_slice( $rows, 0, 8 ) as $row ) {
		$top_templates[] = ga_stats_template_row( (int) $row->id, (int) $row->n, (int) $row->u, $favs );
	}
	$all_time = get_posts( [
		'post_type'      => 'ga_template',
		'post_status'    => 'publish',
		'posts_per_page' => 8,
		'meta_key'       => '_ga_downloads', // phpcs:ignore WordPress.DB.SlowDBQuery
		'orderby'        => 'meta_value_num',
		'order'          => 'DESC',
		'fields'         => 'ids',
	] );
	$top_all = [];
	foreach ( $all_time as $id ) {
		$n = (int) get_post_meta( $id, '_ga_downloads', true );
		if ( $n ) {
			$top_all[] = ga_stats_template_row( (int) $id, $n, 0, $favs );
		}
	}

	// estilos: downloads do período somados por estilo
	$styles = [];
	foreach ( $rows as $row ) {
		foreach ( (array) get_the_terms( (int) $row->id, 'ga_style' ) as $term ) {
			if ( $term instanceof WP_Term ) {
				$styles[ $term->term_id ] ??= [ 'rotulo' => $term->name, 'valor' => 0, 'url' => admin_url( 'edit.php?post_type=ga_template&ga_style=' . $term->slug ) ];
				$styles[ $term->term_id ]['valor'] += (int) $row->n;
			}
		}
	}
	usort( $styles, fn( $a, $b ) => $b['valor'] <=> $a['valor'] );

	// ---------------------------------------------------------------- quem mais baixou
	$top_users = [];
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT user_id, COUNT(*) n, COUNT(DISTINCT object_id) t, MAX(created_at) last FROM {$act} WHERE action = 'download' AND created_at >= %s{$nt} GROUP BY user_id ORDER BY n DESC, last DESC LIMIT 8", $r['start'] ) ) as $row ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$user = get_userdata( (int) $row->user_id );
		if ( ! $user ) {
			continue;
		}
		$last_id     = (int) $wpdb->get_var( $wpdb->prepare( "SELECT object_id FROM {$act} WHERE user_id = %d AND action = 'download' ORDER BY created_at DESC, id DESC LIMIT 1", $user->ID ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$top_users[] = ga_stats_person( $user ) + [
			'valor'     => (int) $row->n,
			'templates' => (int) $row->t,
			'total'     => count( ga_user_downloads( $user->ID ) ),
			'ultimo'    => $last_id ? get_the_title( $last_id ) : '',
			'quando'    => strtotime( $row->last . ' UTC' ),
		];
	}

	// ---------------------------------------------------------------- novos usuários
	$new_users = [];
	foreach ( get_users( [ 'orderby' => 'registered', 'order' => 'DESC', 'number' => 8, 'exclude' => ga_stats_team() ] ) as $user ) {
		$new_users[] = ga_stats_person( $user ) + [
			'quando'    => strtotime( $user->user_registered . ' UTC' ),
			'downloads' => count( ga_user_downloads( $user->ID ) ),
			'favoritos' => count( ga_user_favorites( $user->ID ) ),
		];
	}

	// ---------------------------------------------------------------- ações recentes (sem páginas vistas)
	$feed = [];
	foreach ( (array) $wpdb->get_results( "SELECT * FROM {$act} WHERE action <> 'view'{$nt} ORDER BY created_at DESC, id DESC LIMIT 30" ) as $row ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row->detail = $row->detail ? (array) json_decode( $row->detail, true ) : [];
		$row->time   = strtotime( $row->created_at . ' UTC' );
		[ $icon, $html, $tone ] = ga_activity_describe( $row );
		$user   = get_userdata( (int) $row->user_id );
		$feed[] = [
			'tipo'   => GA_STATS_FEED_TYPES[ $row->action ] ?? 'contas',
			'acao'   => $row->action,
			'icone'  => $icon,
			'html'   => $html,
			'tom'    => $tone,
			'quem'   => $user ? $user->display_name : 'Conta excluída',
			'url'    => $user ? ga_user_activity_url( $user->ID ) : '',
			'quando' => $row->time,
		];
	}

	return [
		'dias'          => $days,
		'atualizado'    => time(),
		'demo'          => false,
		'kpi'           => $kpi,
		'serie'         => $series,
		'templates'     => $top_templates,
		'templates_all' => $top_all,
		'estilos'       => array_slice( $styles, 0, 6 ),
		'usuarios'      => $top_users,
		'novos'         => $new_users,
		'feed'          => $feed,
		'pedidos'       => ga_stats_requests(),
		'catalogo'      => ga_stats_catalog( $favs ),
		'publico'       => ga_stats_audience(),
	];
}

/** Uma linha do ranking de templates. $u = usuários diferentes (0 = não se sabe). */
function ga_stats_template_row( int $id, int $n, int $u, array $favs ): array {
	$thumb = get_the_post_thumbnail_url( $id, 'ga-thumb' );
	return [
		'id'      => $id,
		'titulo'  => get_the_title( $id ) ?: 'Template removido',
		'capa'    => $thumb ?: '',
		'valor'   => $n,
		'pessoas' => $u,
		'total'   => (int) get_post_meta( $id, '_ga_downloads', true ),
		'favs'    => (int) ( $favs[ $id ] ?? 0 ),
		'editar'  => (string) get_edit_post_link( $id, 'url' ),
		'quem'    => current_user_can( 'list_users' ) ? ga_downloaders_admin_url( $id ) : '',
	];
}

/** Dados de uma pessoa para os quadros: nome, e-mail, avatar, como entrou, idioma e link da atividade. */
function ga_stats_person( WP_User $user ): array {
	$via    = ga_user_via( $user->ID );
	$locale = (string) get_user_meta( $user->ID, 'locale', true );
	return [
		'id'     => $user->ID,
		'nome'   => $user->display_name ?: $user->user_login,
		'email'  => $user->user_email,
		'avatar' => ga_avatar_html( '', $user ),
		'google' => 'google' === $via,
		'twitch' => 'twitch' === $via,
		'idioma' => ga_stats_lang( $locale ),
		'url'    => current_user_can( 'list_users' ) ? ga_user_activity_url( $user->ID ) : '',
	];
}

/** pt, en ou es a partir do locale do usuário (vazio = o do site, português). */
function ga_stats_lang( string $locale ): string {
	foreach ( GA_LANGS as $code => $lang ) {
		if ( $lang['locale'] === $locale ) {
			return $code;
		}
	}
	return GA_LANG_DEFAULT;
}

/** Solicitações por status e as que esperam resposta (as mais antigas primeiro). */
function ga_stats_requests(): array {
	global $wpdb;
	$by     = array_fill_keys( array_keys( ga_request_statuses() ), 0 );
	$total  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'ga_request' AND post_status = 'publish'" );
	$tagged = 0;
	foreach ( (array) $wpdb->get_results( "SELECT pm.meta_value s, COUNT(*) n FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = '_ga_status' WHERE p.post_type = 'ga_request' AND p.post_status = 'publish' GROUP BY pm.meta_value" ) as $row ) {
		if ( isset( $by[ $row->s ] ) ) {
			$by[ $row->s ] += (int) $row->n;
			$tagged        += (int) $row->n;
		}
	}
	$by['received'] += max( 0, $total - $tagged ); // sem status = recebida

	$waiting = [];
	foreach ( get_posts( [
		'post_type'      => 'ga_request',
		'posts_per_page' => 6,
		'orderby'        => 'date',
		'order'          => 'ASC',
		'meta_query'     => [ // phpcs:ignore WordPress.DB.SlowDBQuery
			'relation' => 'OR',
			[ 'key' => '_ga_status', 'value' => 'received' ],
			[ 'key' => '_ga_status', 'compare' => 'NOT EXISTS' ],
		],
	] ) as $p ) {
		$user      = get_userdata( (int) $p->post_author );
		$waiting[] = [
			'titulo' => $p->post_title,
			'url'    => (string) get_edit_post_link( $p->ID, 'url' ),
			'quem'   => $user ? $user->display_name : 'Conta excluída',
			'quando' => strtotime( $p->post_date_gmt . ' UTC' ),
		];
	}
	return [ 'status' => $by, 'total' => $total, 'esperando' => $waiting ];
}

/** Catálogo: publicados, rascunhos, sem arquivo, pagos e os mais favoritados. */
function ga_stats_catalog( array $favs ): array {
	$count   = wp_count_posts( 'ga_template' );
	$no_file = [];
	$premium = 0;
	$never   = 0;
	foreach ( get_posts( [ 'post_type' => 'ga_template', 'post_status' => 'publish', 'posts_per_page' => -1, 'fields' => 'ids' ] ) as $id ) {
		$file = (string) get_post_meta( $id, '_ga_file', true );
		if ( ! $file || ! file_exists( ga_private_dir() . '/' . $file ) ) {
			$no_file[] = [ 'titulo' => get_the_title( $id ), 'url' => (string) get_edit_post_link( $id, 'url' ) ];
		}
		$premium += get_post_meta( $id, '_ga_premium', true ) ? 1 : 0;
		$never   += (int) get_post_meta( $id, '_ga_downloads', true ) ? 0 : 1;
	}
	arsort( $favs );
	$top_favs = [];
	foreach ( array_slice( $favs, 0, 5, true ) as $id => $n ) {
		if ( 'ga_template' === get_post_type( $id ) ) {
			$top_favs[] = [ 'rotulo' => get_the_title( $id ), 'valor' => $n, 'url' => (string) get_edit_post_link( $id, 'url' ) ];
		}
	}
	return [
		'publicados'   => (int) ( $count->publish ?? 0 ),
		'rascunhos'    => (int) ( $count->draft ?? 0 ) + (int) ( $count->pending ?? 0 ) + (int) ( $count->future ?? 0 ),
		'sem_arquivo'  => $no_file,
		'pagos'        => $premium,
		'sem_download' => $never,
		'favoritos'    => array_sum( $favs ),
		'mais_favs'    => $top_favs,
	];
}

/** Público: total, quem já baixou, Google x Twitch x e-mail e idioma da conta. */
function ga_stats_audience(): array {
	global $wpdb;
	$ntu   = ga_stats_not_team( 'ID' );
	$nt    = ga_stats_not_team( 'user_id' );
	$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->users} WHERE 1=1{$ntu}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

	$downloaded = 0;
	$templates  = 0;
	foreach ( (array) $wpdb->get_col( "SELECT meta_value FROM {$wpdb->usermeta} WHERE meta_key = 'ga_downloads'{$nt}" ) as $raw ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$n = count( array_filter( (array) maybe_unserialize( $raw ) ) );
		if ( $n ) {
			++$downloaded;
			$templates += $n;
		}
	}
	$google    = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT user_id) FROM {$wpdb->usermeta} WHERE ( meta_key = 'ga_google_sub' OR ( meta_key = 'ga_privacy_consent' AND meta_value LIKE %s ) ){$nt}", '%' . $wpdb->esc_like( '"google"' ) . '%' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	// Twitch: quem entra pela Twitch e não já foi contado no Google.
	$twitch    = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT user_id) FROM {$wpdb->usermeta} WHERE ( meta_key = 'ga_twitch_sub' OR ( meta_key = 'ga_privacy_consent' AND meta_value LIKE %s ) ) AND user_id NOT IN ( SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = 'ga_google_sub' OR ( meta_key = 'ga_privacy_consent' AND meta_value LIKE %s ) ){$nt}", '%' . $wpdb->esc_like( '"twitch"' ) . '%', '%' . $wpdb->esc_like( '"google"' ) . '%' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$favorited = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT user_id) FROM {$wpdb->usermeta} WHERE meta_key = 'ga_favorites' AND meta_value NOT IN ('', 'a:0:{}'){$nt}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$requested = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT post_author) FROM {$wpdb->posts} WHERE post_type = 'ga_request' AND post_status = 'publish' AND post_author > 0" . ga_stats_not_team( 'post_author' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

	$langs = array_fill_keys( array_keys( GA_LANGS ), 0 );
	foreach ( (array) $wpdb->get_results( "SELECT meta_value l, COUNT(*) n FROM {$wpdb->usermeta} WHERE meta_key = 'locale' AND meta_value <> ''{$nt} GROUP BY meta_value" ) as $row ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$langs[ ga_stats_lang( $row->l ) ] += (int) $row->n;
	}
	$langs[ GA_LANG_DEFAULT ] = max( 0, $total - array_sum( $langs ) + $langs[ GA_LANG_DEFAULT ] );

	return [
		'total'      => $total,
		'baixaram'   => $downloaded,
		'media'      => $downloaded ? $templates / $downloaded : 0,
		'google'     => min( $google, $total ),
		'twitch'     => min( $twitch, max( 0, $total - $google ) ),
		'favoritam'  => $favorited,
		'pediram'    => $requested,
		'idiomas'    => $langs,
	];
}

/* ---------------------------------------------------------------------------
 * Demonstração (wp-admin/?ga-demo=1): números inventados com os templates de verdade
 * ------------------------------------------------------------------------- */

function ga_stats_demo( int $days ): array {
	mt_srand( 20261 + $days ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rand_seeding_mt_srand -- mesmos números a cada visita
	$rnd   = fn( int $a, int $b ) => mt_rand( $a, $b ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rand_mt_rand
	$scale = $days / 28;
	$r     = ga_stats_range( $days );
	$now   = time();

	$ids = get_posts( [ 'post_type' => 'ga_template', 'post_status' => 'publish', 'posts_per_page' => 12, 'fields' => 'ids', 'orderby' => 'menu_order date', 'order' => 'ASC' ] );
	$tpl = array_map( fn( $id ) => [ 'id' => (int) $id, 'titulo' => get_the_title( $id ), 'capa' => (string) get_the_post_thumbnail_url( $id, 'ga-thumb' ) ], $ids );
	if ( ! $tpl ) {
		foreach ( [ 'Vaporwave', 'Rococo', 'Ratimbum', 'Vice', 'Terminal', 'Metro' ] as $i => $name ) {
			$tpl[] = [ 'id' => 0, 'titulo' => $name, 'capa' => '' ];
		}
	}

	$people = [];
	foreach ( [ [ 'Marina Costa', 'pt', 1 ], [ 'Lucas Andrade', 'pt', 2 ], [ 'Bia Ramos', 'pt', 1 ], [ 'Theo Martins', 'en', 1 ], [ 'Júlia Pires', 'pt', 0 ], [ 'Diego Ferraz', 'es', 1 ], [ 'Lara Souza', 'pt', 1 ], [ 'Caio Nunes', 'pt', 2 ], [ 'Sofía Reyes', 'es', 1 ], [ 'Pedro Alves', 'pt', 1 ], [ 'Nina Rocha', 'en', 0 ], [ 'Rafa Lima', 'pt', 1 ] ] as [ $name, $lang, $via ] ) { // $via: 1 Google, 2 Twitch, 0 e-mail
		$parts    = explode( ' ', $name );
		$people[] = [
			'id'     => 0,
			'nome'   => $name,
			'email'  => strtolower( remove_accents( $parts[0] . '.' . end( $parts ) ) ) . '@example.com',
			'avatar' => '<span class="ga-avatar" aria-hidden="true"><span>' . esc_html( mb_substr( $parts[0], 0, 1 ) . mb_substr( end( $parts ), 0, 1 ) ) . '</span></span>',
			'google' => 1 === $via,
			'twitch' => 2 === $via,
			'idioma' => $lang,
			'url'    => '',
		];
	}

	$down_now = (int) round( 310 * $scale + $rnd( -20, 20 ) );
	$kpi      = [
		'downloads' => [ $down_now, (int) round( $down_now * $rnd( 70, 95 ) / 100 ) ],
		'signups'   => [ $s = (int) round( 96 * $scale + $rnd( -6, 6 ) ), (int) round( $s * $rnd( 80, 110 ) / 100 ) ],
		'active'    => [ $a = (int) round( 240 * min( 2.2, $scale ) + $rnd( -10, 10 ) ), (int) round( $a * $rnd( 85, 105 ) / 100 ) ],
		'requests'  => [ $q = max( 1, (int) round( 9 * $scale ) ), max( 1, $q + $rnd( -3, 2 ) ) ],
		'favorites' => [ $f = (int) round( 140 * $scale ), (int) round( $f * 0.9 ) ],
	];

	$series = [];
	$i      = 0;
	for ( $d = $r['first']; $d <= $r['today']; $d = $d->modify( '+1 day' ), $i++ ) {
		$weekend  = in_array( (int) $d->format( 'N' ), [ 5, 6, 7 ], true ) ? 1.35 : 1;
		$series[] = [
			'date'      => $d->format( 'Y-m-d' ),
			'downloads' => (int) round( ( $down_now / $days ) * $weekend * $rnd( 60, 140 ) / 100 ),
			'signups'   => (int) round( ( $kpi['signups'][0] / $days ) * $weekend * $rnd( 40, 160 ) / 100 ),
		];
	}

	$templates = [];
	$left      = $down_now;
	foreach ( array_slice( $tpl, 0, 8 ) as $k => $t ) {
		$n           = max( 3, (int) round( $left * ( 0.32 - $k * 0.02 ) ) );
		$left       -= $n;
		$templates[] = $t + [ 'valor' => $n, 'pessoas' => (int) round( $n * 0.86 ), 'total' => $n * $rnd( 4, 9 ), 'favs' => (int) round( $n * 0.4 ), 'editar' => $t['id'] ? (string) get_edit_post_link( $t['id'], 'url' ) : '', 'quem' => '' ];
	}

	$users = [];
	foreach ( array_slice( $people, 0, 7 ) as $k => $p ) {
		$t       = $tpl[ $k % count( $tpl ) ];
		$users[] = $p + [ 'valor' => max( 2, 14 - $k * 2 + $rnd( 0, 1 ) ), 'templates' => max( 2, 9 - $k ), 'total' => 11 - $k, 'ultimo' => $t['titulo'], 'quando' => $now - $rnd( 1, 72 ) * HOUR_IN_SECONDS ];
	}

	$new = [];
	foreach ( array_slice( array_reverse( $people ), 0, 8 ) as $k => $p ) {
		$new[] = $p + [ 'quando' => $now - ( $k * 7 + $rnd( 1, 6 ) ) * HOUR_IN_SECONDS, 'downloads' => max( 0, 3 - intdiv( $k, 2 ) + $rnd( -1, 1 ) ), 'favoritos' => $rnd( 0, 4 ) ];
	}

	$feed  = [];
	$verbs = [
		[ 'download', 'download', 'downloads', 'Baixou o template <strong>%s</strong>' ],
		[ 'favorite_add', 'heart', 'favoritos', 'Favoritou o template <strong>%s</strong>' ],
		[ 'register', 'sparkle', 'contas', 'Criou a conta com o Google' ],
		[ 'download', 'download', 'downloads', 'Baixou o template <strong>%s</strong>' ],
		[ 'login', 'lock', 'contas', 'Entrou no site com e-mail e senha' ],
		[ 'request', 'wand', 'pedidos', 'Pediu um template: <strong>Overlay de terror com névoa</strong>' ],
		[ 'download', 'download', 'downloads', 'Baixou o template <strong>%s</strong>' ],
		[ 'login_failed', 'shield', 'contas', 'Errou a senha ao tentar entrar' ],
		[ 'request_status', 'message', 'pedidos', 'O pedido <strong>Cozy lo-fi com chuva</strong> mudou para <strong>Em produção</strong>' ],
	];
	for ( $k = 0, $t = $now - 4 * MINUTE_IN_SECONDS; $k < 24; $k++, $t -= $rnd( 6, 80 ) * MINUTE_IN_SECONDS ) {
		[ $acao, $icon, $tipo, $txt ] = $verbs[ $k % count( $verbs ) ];
		$feed[] = [
			'tipo'   => $tipo,
			'acao'   => $acao,
			'icone'  => $icon,
			'html'   => sprintf( $txt, esc_html( $tpl[ $k % count( $tpl ) ]['titulo'] ) ),
			'tom'    => 'login_failed' === $acao ? 'alert' : '',
			'quem'   => $people[ ( $k * 5 ) % count( $people ) ]['nome'],
			'url'    => '',
			'quando' => $t,
		];
	}

	$styles = [];
	foreach ( [ 'Neon / synthwave', 'Retrô / pixel art', 'Aconchegante / lo-fi', 'Gamer / esports', 'Anime / kawaii', 'Minimalista' ] as $k => $label ) {
		$styles[] = [ 'rotulo' => $label, 'valor' => (int) round( $down_now * ( 0.34 - $k * 0.05 ) ), 'url' => '' ];
	}

	$total = 2480 + $rnd( 0, 60 );
	return [
		'dias'          => $days,
		'atualizado'    => $now,
		'demo'          => true,
		'kpi'           => $kpi,
		'serie'         => $series,
		'templates'     => $templates,
		'templates_all' => $templates,
		'estilos'       => $styles,
		'usuarios'      => $users,
		'novos'         => $new,
		'feed'          => $feed,
		'pedidos'       => [
			'status'    => [ 'received' => 7, 'reviewing' => 4, 'production' => 3, 'published' => 11, 'declined' => 5 ],
			'total'     => 30,
			'esperando' => [
				[ 'titulo' => 'Overlay de terror com névoa', 'url' => '', 'quem' => 'Lucas Andrade', 'quando' => $now - 6 * DAY_IN_SECONDS ],
				[ 'titulo' => 'Tema de Fórmula 1 para corridas', 'url' => '', 'quem' => 'Theo Martins', 'quando' => $now - 3 * DAY_IN_SECONDS ],
				[ 'titulo' => 'Podcast minimalista em duas câmeras', 'url' => '', 'quem' => 'Júlia Pires', 'quando' => $now - 2 * DAY_IN_SECONDS ],
				[ 'titulo' => 'Kawaii pastel com gatinhos', 'url' => '', 'quem' => 'Sofía Reyes', 'quando' => $now - 20 * HOUR_IN_SECONDS ],
			],
		],
		'catalogo'      => [
			'publicados'   => count( $tpl ),
			'rascunhos'    => 2,
			'sem_arquivo'  => [],
			'pagos'        => 0,
			'sem_download' => 0,
			'favoritos'    => 1840,
			'mais_favs'    => array_map( fn( $t, $k ) => [ 'rotulo' => $t['titulo'], 'valor' => 420 - $k * 63, 'url' => '' ], array_slice( $tpl, 0, 5 ), array_keys( array_slice( $tpl, 0, 5 ) ) ),
		],
		'publico'       => [
			'total'     => $total,
			'baixaram'  => (int) round( $total * 0.71 ),
			'media'     => 2.6,
			'google'    => (int) round( $total * 0.58 ),
			'twitch'    => (int) round( $total * 0.14 ),
			'favoritam' => (int) round( $total * 0.44 ),
			'pediram'   => 27,
			'idiomas'   => [ 'pt' => (int) round( $total * 0.74 ), 'en' => (int) round( $total * 0.17 ), 'es' => (int) round( $total * 0.09 ) ],
		],
	];
}
