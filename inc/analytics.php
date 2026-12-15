<?php
/**
 * Acessos do site para o Início do painel: Google Analytics 4 e Search Console, pelo Site Kit (só onde ele está
 * conectado, ou seja, na produção). No modelo do Mapa da Moda (inc/metricas.php de lá).
 *
 * As consultas rodam no servidor como o usuário que conectou cada módulo no Site Kit, então qualquer pessoa da
 * equipe vê os números sem entrar no Google. Ficam em cache: 1 hora (7 dias) ou 3 horas (28 e 90 dias).
 * O Analytics consolida com atraso, então o período vai até ontem.
 *
 * Demonstração com números inventados: wp-admin/?ga-demo=1 (igual ao resto do Início).
 */

defined( 'ABSPATH' ) || exit;

const GA_ANA_CACHE = 'ga_ana_';

/** 'ok' | 'ausente' (Site Kit não instalado) | 'sem_analytics' (Site Kit sem o Analytics conectado). */
function ga_ana_status(): string {
	if ( ! defined( 'GOOGLESITEKIT_VERSION' ) ) {
		return 'ausente';
	}
	$ga = (array) get_option( 'googlesitekit_analytics-4_settings', [] );
	return in_array( 'analytics-4', (array) get_option( 'googlesitekit_active_modules', [] ), true ) && ! empty( $ga['propertyID'] ) ? 'ok' : 'sem_analytics';
}

/** Tudo o que os quadros de acessos mostram, em cache. $days: 7, 28 ou 90. */
function ga_ana( int $days, bool $fresh = false, bool $demo = false ): array {
	$days = in_array( $days, GA_STATS_PERIODS, true ) ? $days : 28;
	if ( $demo ) {
		return [ 'dias' => $days, 'demo' => true, 'atualizado' => time(), 'situacao' => 'ok' ] + ga_ana_demo( $days );
	}
	$key = GA_ANA_CACHE . $days;
	if ( ! $fresh ) {
		$cached = get_transient( $key );
		if ( is_array( $cached ) ) {
			return $cached;
		}
	}
	$pack = [ 'dias' => $days, 'demo' => false, 'atualizado' => time(), 'situacao' => ga_ana_status() ];
	$pack['analytics'] = 'ok' === $pack['situacao'] ? ga_ana_analytics( $days ) : null;
	$pack['busca']     = 'ausente' !== $pack['situacao'] && in_array( 'search-console', (array) get_option( 'googlesitekit_active_modules', [] ), true ) ? ga_ana_search( $days ) : null;
	$error             = ! empty( $pack['analytics']['erro'] ) || ! empty( $pack['busca']['erro'] );
	set_transient( $key, $pack, $error ? 10 * MINUTE_IN_SECONDS : ( 7 === $days ? HOUR_IN_SECONDS : 3 * HOUR_IN_SECONDS ) );
	return $pack;
}

/* ---------------------------------------------------------------------------
 * Site Kit
 * ------------------------------------------------------------------------- */

/** Consulta um dado do Site Kit como o dono do módulo. Devolve array ou WP_Error. */
function ga_ana_query( string $module, string $datapoint, array $params ) {
	$cfg   = (array) get_option( 'googlesitekit_' . $module . '_settings', [] );
	$owner = (int) ( $cfg['ownerID'] ?? 0 );
	$me    = get_current_user_id();
	if ( $owner && $owner !== $me ) {
		wp_set_current_user( $owner );
	}
	try {
		$req = new WP_REST_Request( 'GET', '/google-site-kit/v1/modules/' . $module . '/data/' . $datapoint );
		$req->set_query_params( $params );
		$res = rest_do_request( $req );
	} finally {
		if ( $owner && $owner !== $me ) {
			wp_set_current_user( $me );
		}
	}
	if ( $res->is_error() ) {
		$e = $res->as_error();
		return new WP_Error( $e->get_error_code(), $e->get_error_message() );
	}
	$data = $res->get_data();
	return is_array( $data ) ? $data : json_decode( wp_json_encode( $data ), true );
}

/** Linhas de um relatório do GA4 como arrays simples (chaves = nomes das dimensões e métricas). */
function ga_ana_rows( $report ): array {
	$dims = array_map( fn( $h ) => $h['name'] ?? '', (array) ( $report['dimensionHeaders'] ?? [] ) );
	$mets = array_map( fn( $h ) => $h['name'] ?? '', (array) ( $report['metricHeaders'] ?? [] ) );
	$out  = [];
	foreach ( (array) ( $report['rows'] ?? [] ) as $row ) {
		$item = [];
		foreach ( $dims as $k => $n ) {
			$item[ $n ] = (string) ( $row['dimensionValues'][ $k ]['value'] ?? '' );
		}
		foreach ( $mets as $k => $n ) {
			$item[ $n ] = (float) ( $row['metricValues'][ $k ]['value'] ?? 0 );
		}
		$out[] = $item;
	}
	return $out;
}

/** Período atual e o anterior, até ontem. */
function ga_ana_dates( int $days ): array {
	$end = strtotime( 'yesterday', current_time( 'timestamp' ) ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp
	return [
		'startDate'        => gmdate( 'Y-m-d', $end - ( $days - 1 ) * DAY_IN_SECONDS ),
		'endDate'          => gmdate( 'Y-m-d', $end ),
		'compareStartDate' => gmdate( 'Y-m-d', $end - ( 2 * $days - 1 ) * DAY_IN_SECONDS ),
		'compareEndDate'   => gmdate( 'Y-m-d', $end - $days * DAY_IN_SECONDS ),
	];
}

function ga_ana_analytics( int $days ): array {
	$d   = ga_ana_dates( $days );
	$res = ga_ana_query( 'analytics-4', 'report', $d + [
		'metrics'              => [ [ 'name' => 'totalUsers' ], [ 'name' => 'screenPageViews' ], [ 'name' => 'sessions' ], [ 'name' => 'newUsers' ] ],
		'dateRangeName'        => 'atual',
		'compareDateRangeName' => 'anterior',
	] );
	if ( is_wp_error( $res ) ) {
		return [ 'erro' => ga_ana_error( $res ) ];
	}
	$tot = [ 'atual' => [], 'anterior' => [] ];
	foreach ( ga_ana_rows( $res ) as $l ) {
		$tot[ 'anterior' === ( $l['dateRange'] ?? '' ) ? 'anterior' : 'atual' ] = $l;
	}

	$range  = [ 'startDate' => $d['startDate'], 'endDate' => $d['endDate'] ];
	$report = function ( array $extra ) use ( $range ) {
		$r = ga_ana_query( 'analytics-4', 'report', $range + $extra );
		return is_wp_error( $r ) ? null : ga_ana_rows( $r );
	};
	$desc = fn( $m ) => [ [ 'metric' => [ 'metricName' => $m ], 'desc' => true ] ];

	$daily     = $report( [ 'dimensions' => [ [ 'name' => 'date' ] ], 'metrics' => [ [ 'name' => 'totalUsers' ] ], 'orderby' => [ [ 'dimension' => [ 'dimensionName' => 'date' ] ] ] ] ) ?? [];
	$countries = $report( [ 'dimensions' => [ [ 'name' => 'countryId' ], [ 'name' => 'country' ] ], 'metrics' => [ [ 'name' => 'totalUsers' ] ], 'orderby' => $desc( 'totalUsers' ), 'limit' => 8 ] )
		?? $report( [ 'dimensions' => [ [ 'name' => 'country' ] ], 'metrics' => [ [ 'name' => 'totalUsers' ] ], 'orderby' => $desc( 'totalUsers' ), 'limit' => 8 ] ) ?? [];
	$devices   = $report( [ 'dimensions' => [ [ 'name' => 'deviceCategory' ] ], 'metrics' => [ [ 'name' => 'totalUsers' ] ], 'orderby' => $desc( 'totalUsers' ) ] ) ?? [];
	$channels  = $report( [ 'dimensions' => [ [ 'name' => 'sessionDefaultChannelGroup' ] ], 'metrics' => [ [ 'name' => 'sessions' ] ], 'orderby' => $desc( 'sessions' ), 'limit' => 6 ] ) ?? [];
	$pages     = $report( [ 'dimensions' => [ [ 'name' => 'pagePath' ] ], 'metrics' => [ [ 'name' => 'screenPageViews' ] ], 'orderby' => $desc( 'screenPageViews' ), 'limit' => 14 ] ) ?? [];

	$num = fn( $t, $k ) => (int) ( $t[ $k ] ?? 0 );
	$kpi = fn( $k ) => [ $num( $tot['atual'], $k ), $num( $tot['anterior'], $k ) ];
	return [
		'visitantes'    => $kpi( 'totalUsers' ),
		'novos'         => $kpi( 'newUsers' ),
		'visualizacoes' => $kpi( 'screenPageViews' ),
		'sessoes'       => $kpi( 'sessions' ),
		'diario'        => array_map( fn( $l ) => [ 'data' => (string) $l['date'], 'valor' => (int) $l['totalUsers'] ], $daily ),
		'paises'        => array_values( array_filter( array_map( fn( $c ) => [ 'rotulo' => ga_ana_country( (string) ( $c['countryId'] ?? '' ), (string) ( $c['country'] ?? '' ) ), 'valor' => (int) $c['totalUsers'] ], $countries ), fn( $c ) => '' !== $c['rotulo'] ) ),
		'dispositivos'  => array_map( fn( $x ) => [ 'rotulo' => ga_ana_device( (string) $x['deviceCategory'] ), 'valor' => (int) $x['totalUsers'] ], $devices ),
		'origens'       => array_map( fn( $o ) => [ 'rotulo' => ga_ana_channel( (string) $o['sessionDefaultChannelGroup'] ), 'valor' => (int) $o['sessions'] ], $channels ),
		'paginas'       => ga_ana_pages( $pages ),
	];
}

function ga_ana_search( int $days ): array {
	$d     = ga_ana_dates( $days );
	$daily = ga_ana_query( 'search-console', 'searchanalytics', [ 'startDate' => $d['compareStartDate'], 'endDate' => $d['endDate'], 'dimensions' => 'date' ] );
	if ( is_wp_error( $daily ) ) {
		return [ 'erro' => ga_ana_error( $daily ) ];
	}
	$queries = ga_ana_query( 'search-console', 'searchanalytics', [ 'startDate' => $d['startDate'], 'endDate' => $d['endDate'], 'dimensions' => 'query', 'limit' => 8 ] );
	$s       = [];
	foreach ( [ 'atual', 'anterior' ] as $f ) {
		$s[ $f ] = [ 'cliques' => 0, 'impressoes' => 0, 'posicao' => 0.0 ];
	}
	foreach ( (array) $daily as $l ) {
		$f    = (string) ( $l['keys'][0] ?? '' ) >= $d['startDate'] ? 'atual' : 'anterior';
		$imp  = (int) ( $l['impressions'] ?? 0 );
		$s[ $f ]['cliques']    += (int) ( $l['clicks'] ?? 0 );
		$s[ $f ]['impressoes'] += $imp;
		$s[ $f ]['posicao']    += (float) ( $l['position'] ?? 0 ) * $imp; // média ponderada pelas impressões
	}
	foreach ( [ 'atual', 'anterior' ] as $f ) {
		$s[ $f ]['posicao'] = $s[ $f ]['impressoes'] ? $s[ $f ]['posicao'] / $s[ $f ]['impressoes'] : 0.0;
	}
	$s['consultas'] = is_wp_error( $queries ) ? [] : array_map( fn( $c ) => [ 'rotulo' => (string) ( $c['keys'][0] ?? '' ), 'valor' => (int) ( $c['clicks'] ?? 0 ), 'impressoes' => (int) ( $c['impressions'] ?? 0 ), 'posicao' => (float) ( $c['position'] ?? 0 ) ], (array) $queries );
	return $s;
}

/* ---------------------------------------------------------------------------
 * Textos
 * ------------------------------------------------------------------------- */

/** Nome do país em português (com a extensão intl do PHP); sem ela, o nome que o Analytics manda. */
function ga_ana_country( string $id, string $name ): string {
	if ( '' === $name || '(not set)' === $name ) {
		return '' === $id || '(not set)' === $id ? '' : $id;
	}
	if ( 2 === strlen( $id ) && class_exists( 'Locale' ) ) {
		$pt = Locale::getDisplayRegion( 'und-' . strtoupper( $id ), 'pt_BR' );
		if ( $pt && strtoupper( $id ) !== $pt ) {
			return $pt;
		}
	}
	return $name;
}

function ga_ana_device( string $d ): string {
	$n = [ 'mobile' => 'Celular', 'desktop' => 'Computador', 'tablet' => 'Tablet', 'smart tv' => 'TV' ];
	return $n[ strtolower( $d ) ] ?? ucfirst( $d );
}

function ga_ana_channel( string $c ): string {
	$n = [
		'Organic Search'   => 'Busca no Google e outros',
		'Direct'           => 'Acesso direto',
		'Organic Social'   => 'Redes sociais',
		'Paid Social'      => 'Anúncios em redes sociais',
		'Paid Search'      => 'Anúncios no Google',
		'Referral'         => 'Outros sites',
		'Email'            => 'E-mail',
		'Display'          => 'Anúncios de display',
		'Organic Video'    => 'Vídeos (YouTube)',
		'Cross-network'    => 'Campanhas do Google',
		'Unassigned'       => 'Não identificado',
	];
	return $n[ $c ] ?? $c;
}

/**
 * Páginas mais vistas, juntando os idiomas (/en/… e /es/… contam para a mesma página) e com o nome do template
 * quando a página é de um. Até 8.
 */
function ga_ana_pages( array $rows ): array {
	$out  = [];
	$base = trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
	foreach ( $rows as $r ) {
		$path = trim( (string) ( $r['pagePath'] ?? '/' ), '/' );
		if ( '' !== $base && 0 === strpos( $path, $base . '/' ) ) {
			$path = substr( $path, strlen( $base ) + 1 );
		}
		$path = preg_replace( '#^(en|es)(/|$)#', '', $path );
		$key  = '/' . ( '' === $path ? '' : $path . '/' );
		if ( ! isset( $out[ $key ] ) ) {
			$out[ $key ] = [ 'rotulo' => ga_ana_page_label( $path ), 'url' => home_url( $key ), 'valor' => 0 ];
		}
		$out[ $key ]['valor'] += (int) ( $r['screenPageViews'] ?? 0 );
	}
	usort( $out, fn( $a, $b ) => $b['valor'] <=> $a['valor'] );
	return array_slice( $out, 0, 8 );
}

function ga_ana_page_label( string $path ): string {
	if ( '' === $path ) {
		return 'Página inicial';
	}
	$post = get_page_by_path( basename( $path ), OBJECT, [ 'ga_template', 'page' ] );
	if ( $post ) {
		return ( 'ga_template' === $post->post_type ? 'Template ' : '' ) . html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' );
	}
	return '/' . $path . '/';
}

function ga_ana_error( WP_Error $e ): string {
	$c = (string) $e->get_error_code();
	if ( in_array( $c, [ 'missing_required_scopes', 'unauthenticated', 'invalid_grant', 'access_token_not_received', 'rest_forbidden', '401', '403' ], true ) ) {
		return 'O Site Kit precisa ser reconectado à conta do Google para liberar os dados.';
	}
	if ( 'module_not_active' === $c ) {
		return 'O módulo não está ativo no Site Kit.';
	}
	return 'Não foi possível buscar os dados do Google agora (' . $c . ').';
}

/* ---------------------------------------------------------------------------
 * Demonstração
 * ------------------------------------------------------------------------- */

function ga_ana_demo( int $days ): array {
	$f     = $days / 28;
	$n     = fn( $x ) => (int) round( $x * $f );
	$daily = [];
	for ( $i = $days - 1; $i >= 0; $i-- ) {
		$t       = strtotime( "-$i days -1 day" );
		$daily[] = [ 'data' => gmdate( 'Ymd', $t ), 'valor' => (int) round( 46 + 18 * sin( $i / 2.6 ) + ( in_array( (int) gmdate( 'N', $t ), [ 6, 7 ], true ) ? 22 : 0 ) + ( $i * 7 % 9 ) ) ];
	}
	$tpl   = get_posts( [ 'post_type' => 'ga_template', 'post_status' => 'publish', 'numberposts' => 3, 'fields' => 'ids' ] );
	$pages = [ [ 'rotulo' => 'Página inicial', 'url' => home_url( '/' ), 'valor' => $n( 1480 ) ] ];
	foreach ( $tpl as $k => $id ) {
		$pages[] = [ 'rotulo' => 'Template ' . get_the_title( $id ), 'url' => get_permalink( $id ), 'valor' => $n( 620 - $k * 170 ) ];
	}
	$pages[] = [ 'rotulo' => 'Templates', 'url' => home_url( '/templates/' ), 'valor' => $n( 380 ) ];
	$pages[] = [ 'rotulo' => 'Como instalar no OBS', 'url' => home_url( '/como-instalar-no-obs/' ), 'valor' => $n( 210 ) ];
	$pages[] = [ 'rotulo' => 'Solicitar template', 'url' => home_url( '/solicitar/' ), 'valor' => $n( 120 ) ];
	return [
		'analytics' => [
			'visitantes'    => [ $n( 1720 ), $n( 1180 ) ],
			'novos'         => [ $n( 1390 ), $n( 1010 ) ],
			'visualizacoes' => [ $n( 5140 ), $n( 3870 ) ],
			'sessoes'       => [ $n( 2260 ), $n( 1590 ) ],
			'diario'        => $daily,
			'paises'        => [
				[ 'rotulo' => 'Brasil', 'valor' => $n( 740 ) ],
				[ 'rotulo' => 'Estados Unidos', 'valor' => $n( 310 ) ],
				[ 'rotulo' => 'México', 'valor' => $n( 190 ) ],
				[ 'rotulo' => 'Espanha', 'valor' => $n( 120 ) ],
				[ 'rotulo' => 'Argentina', 'valor' => $n( 95 ) ],
				[ 'rotulo' => 'Portugal', 'valor' => $n( 60 ) ],
			],
			'dispositivos'  => [ [ 'rotulo' => 'Computador', 'valor' => $n( 1130 ) ], [ 'rotulo' => 'Celular', 'valor' => $n( 540 ) ], [ 'rotulo' => 'Tablet', 'valor' => $n( 50 ) ] ],
			'origens'       => [
				[ 'rotulo' => 'Busca no Google e outros', 'valor' => $n( 980 ) ],
				[ 'rotulo' => 'Acesso direto', 'valor' => $n( 620 ) ],
				[ 'rotulo' => 'Redes sociais', 'valor' => $n( 410 ) ],
				[ 'rotulo' => 'Outros sites', 'valor' => $n( 160 ) ],
				[ 'rotulo' => 'Vídeos (YouTube)', 'valor' => $n( 90 ) ],
			],
			'paginas'       => $pages,
		],
		'busca'     => [
			'atual'     => [ 'cliques' => $n( 640 ), 'impressoes' => $n( 18300 ), 'posicao' => 9.2 ],
			'anterior'  => [ 'cliques' => $n( 410 ), 'impressoes' => $n( 12900 ), 'posicao' => 12.6 ],
			'consultas' => [
				[ 'rotulo' => 'obs overlay free', 'valor' => $n( 96 ), 'impressoes' => $n( 4100 ), 'posicao' => 8.1 ],
				[ 'rotulo' => 'overlay para live grátis', 'valor' => $n( 74 ), 'impressoes' => $n( 1900 ), 'posicao' => 5.4 ],
				[ 'rotulo' => 'vaporwave overlay', 'valor' => $n( 51 ), 'impressoes' => $n( 900 ), 'posicao' => 3.2 ],
				[ 'rotulo' => 'plantilla obs gratis', 'valor' => $n( 38 ), 'impressoes' => $n( 1200 ), 'posicao' => 7.7 ],
				[ 'rotulo' => 'tela de começando em breve', 'valor' => $n( 27 ), 'impressoes' => $n( 640 ), 'posicao' => 4.9 ],
				[ 'rotulo' => 'animated stream overlay', 'valor' => $n( 19 ), 'impressoes' => $n( 2300 ), 'posicao' => 14.3 ],
			],
		],
	];
}
