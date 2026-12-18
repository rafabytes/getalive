<?php
/**
 * Início do painel (wp-admin/index.php): quadros com o que acontece no getAlive, no modelo do Início do
 * Mapa da Moda. Os quadros chegam por AJAX depois que a página abre; os números vêm de inc/stats.php.
 *
 *   Visão geral          downloads, cadastros, usuários ativos e solicitações, com o gráfico por dia
 *   Acessos              visitantes, visualizações e sessões do site, por dia (Google Analytics, inc/analytics.php)
 *   Templates            os mais baixados no período (e desde o início)
 *   De onde vêm          países, dispositivos e origem das visitas (Google Analytics)
 *   Páginas mais vistas  as páginas e templates mais abertos, somando os idiomas (Google Analytics)
 *   No Google            cliques, impressões, posição e as buscas que trouxeram gente (Search Console)
 *   Quem mais baixou     os usuários que mais baixaram no período
 *   Novos usuários       os últimos cadastros: como entraram, idioma e se já baixaram algo
 *   Ações recentes       o que os usuários fizeram (downloads, contas, solicitações, favoritos)
 *   Solicitações         por status e as que esperam resposta
 *   Catálogo             publicados, rascunhos, sem arquivo e os mais favoritados
 *   Público              quem já baixou, Google x e-mail, idioma da conta e os estilos que mais baixam
 *   Saúde do site        e-mail, Google, cadastro, pasta protegida, buscadores, atualizações
 *
 * Demonstração com números inventados: wp-admin/?ga-demo=1.
 * Arrumação: GA_DASH_BOXES.
 */

defined( 'ABSPATH' ) || exit;

const GA_DASH_ACTION = 'ga_dashboard';
const GA_DASH_PERIOD = 'ga_dash_period';

/**
 * Quadros: id => [título, coluna]. Todos ficam numa grade só de 3 colunas (admin-ui.css), nesta ordem:
 *   Visão geral | Acessos | Templates mais baixados
 *   De onde vêm | Páginas mais vistas | No Google
 *   Ações recentes | Quem mais baixou | Novos usuários
 *   Solicitações | Catálogo | Público
 *   Saúde do site (a linha toda)
 * Os quadros de uma linha têm a mesma altura. Em telas menores ficam 2 por linha e, no celular, 1.
 */
const GA_DASH_BOXES = [
	'visao'     => [ 'Visão geral', 'normal' ],
	'acessos'   => [ 'Acessos ao site', 'normal' ],
	'templates' => [ 'Templates mais baixados', 'normal' ],
	'origem'    => [ 'De onde vêm', 'normal' ],
	'paginas'   => [ 'Páginas mais vistas', 'normal' ],
	'google'    => [ 'No Google', 'normal' ],
	'acoes'     => [ 'Ações recentes', 'normal' ],
	'usuarios'  => [ 'Quem mais baixou', 'normal' ],
	'novos'     => [ 'Novos usuários', 'normal' ],
	'pedidos'   => [ 'Solicitações', 'normal' ],
	'catalogo'  => [ 'Catálogo', 'normal' ],
	'publico'   => [ 'Público', 'normal' ],
	'saude'     => [ 'Saúde do site', 'normal' ],
];

/** Quadros com dados do Google: chegam num pedido separado (a consulta ao Google pode demorar uns segundos). */
const GA_DASH_GOOGLE = [ 'acessos', 'origem', 'paginas', 'google' ];

/** Versão da arrumação padrão: quem tem uma ordem salva de antes volta ao padrão uma vez. */
const GA_DASH_LAYOUT = 3;

// Por último, depois do WordPress e dos plugins: só os quadros do getAlive.
add_action( 'wp_dashboard_setup', function () {
	global $wp_meta_boxes;
	foreach ( (array) ( $wp_meta_boxes['dashboard'] ?? [] ) as $ctx => $prios ) {
		foreach ( (array) $prios as $prio => $boxes ) {
			foreach ( array_keys( (array) $boxes ) as $id ) {
				unset( $wp_meta_boxes['dashboard'][ $ctx ][ $prio ][ $id ] );
			}
		}
	}
	if ( ! current_user_can( 'edit_posts' ) ) {
		return;
	}
	foreach ( GA_DASH_BOXES as $id => [ $title, $column ] ) {
		wp_add_dashboard_widget(
			'ga_' . $id,
			$title,
			function () use ( $id ) {
				echo '<div class="ga-q" data-ga-box="' . esc_attr( $id ) . '" data-ga-grupo="' . ( in_array( $id, GA_DASH_GOOGLE, true ) ? 'google' : 'wp' ) . '" aria-busy="true"><p class="ga-q-carregando">Carregando…</p></div>';
			},
			null,
			null,
			$column,
			'high'
		);
	}
}, PHP_INT_MAX );

add_action( 'load-index.php', function () {
	remove_action( 'welcome_panel', 'wp_welcome_panel' );
	// o título da tela acompanha o menu: "Início", não "Painel"
	add_filter( 'gettext', fn( $translation, $text, $domain ) => ( 'Dashboard' === $text && 'default' === $domain ) ? 'Início' : $translation, 10, 3 );
	$u = get_current_user_id();
	if ( $u && (int) get_user_meta( $u, 'ga_dash_layout', true ) < GA_DASH_LAYOUT ) {
		delete_user_meta( $u, 'meta-box-order_dashboard' );
		update_user_meta( $u, 'ga_dash_layout', GA_DASH_LAYOUT );
	}
} );

/** O modo demonstração está pedido (e quem pede é administrador)? */
function ga_dash_demo(): bool {
	return isset( $_GET['ga-demo'] ) && current_user_can( 'manage_options' ); // phpcs:ignore WordPress.Security.NonceVerification
}

add_action( 'admin_enqueue_scripts', function ( $hook ) {
	if ( 'index.php' !== $hook ) {
		return;
	}
	wp_enqueue_script( 'ga-dashboard', GA_URI . '/assets/admin-dashboard.js', [], ga_admin_ver( 'assets/admin-dashboard.js' ), true );
	wp_localize_script( 'ga-dashboard', 'gaDash', [
		'ajax'  => admin_url( 'admin-ajax.php' ),
		'acao'  => GA_DASH_ACTION,
		'nonce' => wp_create_nonce( GA_DASH_ACTION ),
		// '1' ou '': o wp_localize_script manda tudo como texto, e "0" seria verdadeiro no JS
		'demo'  => ga_dash_demo() ? '1' : '',
		'erro'  => 'Não foi possível carregar este quadro. Recarregue a página.',
	] );
} );

// Saudação e atalhos no topo do Início (no lugar do título "Início").
add_action( 'admin_notices', function () {
	$screen = get_current_screen();
	if ( ! $screen || 'dashboard' !== $screen->id || ! current_user_can( 'edit_posts' ) ) {
		return;
	}
	$hour     = (int) wp_date( 'G' );
	$greeting = $hour < 5 ? 'Boa noite' : ( $hour < 12 ? 'Bom dia' : ( $hour < 18 ? 'Boa tarde' : 'Boa noite' ) );
	$waiting  = ga_dash_requests_waiting();
	?>
	<div class="ga-dash-saudacao">
		<div>
			<p class="ga-eyebrow"><?php echo esc_html( wp_date( 'l, j \d\e F' ) ); ?></p>
			<h1 class="ga-display"><?php echo esc_html( $greeting . ', ' . ga_user_first_name() ); ?></h1>
			<p>
				<?php if ( $waiting ) : ?>
					<span class="ga-live-dot" aria-hidden="true"></span>
					<?php echo esc_html( ga_plural( $waiting, 'solicitação esperando resposta', 'solicitações esperando resposta' ) ); ?>.
				<?php else : ?>
					Aqui está o que aconteceu no <?php echo esc_html( get_bloginfo( 'name' ) ); ?>.
				<?php endif; ?>
				<?php if ( ga_dash_demo() ) : ?><a href="<?php echo esc_url( admin_url() ); ?>">Sair da demonstração</a><?php endif; ?>
			</p>
		</div>
		<div class="ga-dash-atalhos">
			<?php if ( current_user_can( 'edit_posts' ) ) : ?>
				<a class="button button-primary" href="<?php echo esc_url( admin_url( 'post-new.php?post_type=ga_template' ) ); ?>"><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span>Novo template</a>
				<a class="button" href="<?php echo esc_url( admin_url( 'edit.php?post_type=ga_request' ) ); ?>">Solicitações<?php echo $waiting ? ' (' . esc_html( number_format_i18n( $waiting ) ) . ')' : ''; ?></a>
			<?php endif; ?>
			<?php if ( current_user_can( 'manage_options' ) ) : ?>
				<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=ga-emails' ) ); ?>">E-mails</a>
			<?php endif; ?>
			<a class="button" href="<?php echo esc_url( home_url( '/' ) ); ?>" target="_blank" rel="noopener">Ver o site</a>
		</div>
	</div>
	<style>.index-php .wrap>h1{display:none}</style>
	<?php
}, 1 );

/** Quantas solicitações esperam resposta (status "Recebida" ou sem status). */
function ga_dash_requests_waiting(): int {
	global $wpdb;
	return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = '_ga_status' WHERE p.post_type = 'ga_request' AND p.post_status = 'publish' AND ( pm.meta_value IS NULL OR pm.meta_value = 'received' )" );
}

add_action( 'wp_ajax_' . GA_DASH_ACTION, function () {
	check_ajax_referer( GA_DASH_ACTION, 'nonce' );
	if ( ! current_user_can( 'edit_posts' ) ) {
		wp_send_json_error( null, 403 );
	}
	$admin  = current_user_can( 'manage_options' );
	$period = absint( $_POST['periodo'] ?? 0 );
	if ( in_array( $period, GA_STATS_PERIODS, true ) ) {
		update_user_meta( get_current_user_id(), GA_DASH_PERIOD, $period );
	} else {
		$period = (int) get_user_meta( get_current_user_id(), GA_DASH_PERIOD, true );
	}
	$google = 'google' === ( $_POST['grupo'] ?? '' );
	$fresh  = ! empty( $_POST['renovar'] );
	$demo   = $admin && ! empty( $_POST['demo'] );
	$p      = $google ? ga_ana( $period, $fresh, $demo ) : ga_stats( $period, $fresh, $demo );
	$html   = [];
	foreach ( array_keys( GA_DASH_BOXES ) as $id ) {
		if ( in_array( $id, GA_DASH_GOOGLE, true ) === $google ) {
			$html[ $id ] = call_user_func( 'ga_dash_' . $id, $p );
		}
	}
	wp_send_json_success( [ 'periodo' => $p['dias'], 'html' => $html ] );
} );

/* ---------------------------------------------------------------------------
 * Peças
 * ------------------------------------------------------------------------- */

function ga_dash_num( $n, int $decimals = 0 ): string {
	return number_format_i18n( (float) $n, $decimals );
}

/** "há 3 horas" */
function ga_dash_ago( int $time ): string {
	return $time > time() - MINUTE_IN_SECONDS ? 'agora' : 'há ' . human_time_diff( $time );
}

/** Variação em relação ao período anterior: seta, sinal e texto (nunca só a cor). */
function ga_dash_change( $now, $before, bool $lower_is_better = false ): string {
	if ( $before <= 0 ) {
		return $now > 0 ? '<span class="ga-var ga-var-boa">novo</span>' : '';
	}
	$pct = ( $now - $before ) / $before * 100;
	if ( abs( $pct ) < 1 ) {
		return '<span class="ga-var">estável</span>';
	}
	$up = $pct > 0;
	return '<span class="ga-var ga-var-' . ( $up !== $lower_is_better ? 'boa' : 'ruim' ) . '"><span aria-hidden="true">' . ( $up ? '↑' : '↓' ) . '</span> ' . ( $up ? '+' : '−' ) . esc_html( ga_dash_num( abs( $pct ) ) ) . '%<span class="screen-reader-text"> em relação ao período anterior</span></span>';
}

/** Indicador: rótulo, número grande e uma nota (variação ou texto já escapado). $url deixa o número clicável. */
function ga_dash_ind( string $label, string $value, string $note = '', string $url = '', string $class = '' ): string {
	$v = esc_html( $value );
	if ( $url ) {
		$v = '<a href="' . esc_url( $url ) . '">' . $v . '</a>';
	}
	return '<div class="ga-ind ' . esc_attr( $class ) . '"><p class="ga-ind-rot">' . esc_html( $label ) . '</p><p class="ga-ind-val">' . $v . '</p>' . ( '' !== $note ? '<p class="ga-ind-nota">' . $note . '</p>' : '' ) . '</div>';
}

function ga_dash_inds( array $items, int $cols = 2 ): string {
	return '<div class="ga-inds ga-inds-' . $cols . '">' . implode( '', $items ) . '</div>';
}

/** Lista com barras. Cada item: rotulo, valor, url (opcional). $extra( $item ) = texto ao lado do número. */
function ga_dash_bars( array $items, string $unit, ?callable $extra = null ): string {
	if ( ! $items ) {
		return ga_dash_empty();
	}
	$max = max( 1, max( array_map( fn( $i ) => (int) $i['valor'], $items ) ) );
	$h   = '<ol class="ga-barras">';
	foreach ( $items as $i ) {
		$label = esc_html( (string) $i['rotulo'] );
		if ( ! empty( $i['url'] ) ) {
			$label = '<a href="' . esc_url( $i['url'] ) . '">' . $label . '</a>';
		}
		$h .= '<li><span class="ga-barras-rot">' . $label . '</span>'
			. '<span class="ga-barras-val">' . esc_html( ga_dash_num( $i['valor'] ) ) . '<span class="screen-reader-text"> ' . esc_html( $unit ) . '</span>'
			. ( $extra ? ' <span class="ga-barras-extra">' . esc_html( $extra( $i ) ) . '</span>' : '' ) . '</span>'
			. '<span class="ga-barras-trilho" aria-hidden="true"><span style="width:' . esc_attr( (string) max( 2, round( (int) $i['valor'] / $max * 100, 1 ) ) ) . '%"></span></span></li>';
	}
	return $h . '</ol>';
}

function ga_dash_empty( string $text = 'Nada neste período ainda.' ): string {
	return '<p class="ga-q-vazio">' . esc_html( $text ) . '</p>';
}

function ga_dash_source( string $text ): string {
	return '<p class="ga-q-fonte">' . esc_html( $text ) . '</p>';
}

function ga_dash_sub( string $text ): string {
	return '<h3 class="ga-q-sub">' . esc_html( $text ) . '</h3>';
}

/** Rodapé do quadro: fonte à esquerda, link à direita. */
function ga_dash_foot( string $source, string $link_text = '', string $url = '' ): string {
	return '<div class="ga-q-rodape">' . ga_dash_source( $source ) . ( $url ? '<a class="ga-q-mais" href="' . esc_url( $url ) . '">' . esc_html( $link_text ) . ' →</a>' : '' ) . '</div>';
}

/** Etiquetas de uma pessoa: Google ou Twitch, idioma (fora o português). */
function ga_dash_person_tags( array $p, array $more = [] ): string {
	$tags = $more;
	if ( ! empty( $p['google'] ) ) {
		array_unshift( $tags, '<span class="ga-tag ga-tag-google">' . ga_icon( 'google', '' ) . 'Google</span>' );
	} elseif ( ! empty( $p['twitch'] ) ) {
		array_unshift( $tags, '<span class="ga-tag ga-tag-twitch">' . ga_icon( 'twitch', '' ) . 'Twitch</span>' );
	}
	if ( ! empty( $p['idioma'] ) && GA_LANG_DEFAULT !== $p['idioma'] ) {
		$tags[] = '<span class="ga-tag" title="Idioma da conta">' . esc_html( strtoupper( $p['idioma'] ) ) . '</span>';
	}
	return $tags ? '<span class="ga-pessoa-tags">' . implode( '', $tags ) . '</span>' : '';
}

/** Nome da pessoa, com link para a atividade quando dá. */
function ga_dash_person_name( array $p ): string {
	$name = esc_html( $p['nome'] );
	return $p['url'] ? '<a href="' . esc_url( $p['url'] ) . '" title="Ver a atividade">' . $name . '</a>' : $name;
}

/**
 * Gráfico por dia: uma ou duas linhas em SVG, com a data e os números ao passar o mouse.
 * $lines: [chave, legenda, singular, plural] para cada linha (a primeira ganha a área preenchida).
 * $series: [ ['date' => 'Y-m-d', chave => número, ...], ... ]. $last: rótulo do último dia.
 */
function ga_dash_chart( array $series, array $lines = [ [ 'downloads', 'Downloads', 'download', 'downloads' ], [ 'signups', 'Cadastros', 'cadastro', 'cadastros' ] ], string $last = 'hoje' ): string {
	if ( count( $series ) < 2 ) {
		return '';
	}
	$w    = 640;
	$h    = 120;
	$m    = 6;
	$vals = [];
	foreach ( $lines as $i => $l ) {
		$vals[ $i ] = array_map( fn( $s ) => (int) ( $s[ $l[0] ] ?? 0 ), $series );
	}
	$max  = max( 1, ...array_map( 'max', $vals ) );
	$step = ( $w - 2 * $m ) / ( count( $series ) - 1 );
	$y    = fn( $v ) => round( $h - $m - $v / $max * ( $h - 2 * $m - 4 ), 1 );
	$pts  = [];
	foreach ( $vals as $i => $v ) {
		foreach ( $v as $k => $n ) {
			$pts[ $i ][] = [ round( $m + $k * $step, 1 ), $y( $n ) ];
		}
	}
	$line    = fn( $p ) => implode( ' ', array_map( fn( $q ) => $q[0] . ',' . $q[1], $p ) );
	$day     = fn( $s ) => wp_date( 'd/m', strtotime( $s['date'] . ' 12:00' ) );
	$targets = '';
	foreach ( $series as $k => $s ) {
		$txt      = implode( ', ', array_map( fn( $i, $l ) => ga_plural( $vals[ $i ][ $k ], $l[2], $l[3] ), array_keys( $lines ), $lines ) );
		$targets .= '<g class="ga-linha-alvo"><rect x="' . ( $pts[0][ $k ][0] - $step / 2 ) . '" y="0" width="' . round( $step, 1 ) . '" height="' . $h . '"><title>' . esc_html( $day( $s ) . ': ' . $txt ) . '</title></rect>'
			. '<line x1="' . $pts[0][ $k ][0] . '" x2="' . $pts[0][ $k ][0] . '" y1="' . $m . '" y2="' . ( $h - $m ) . '"/><circle cx="' . $pts[0][ $k ][0] . '" cy="' . $pts[0][ $k ][1] . '" r="4"/></g>';
	}
	$summary = implode( ' ', array_map( fn( $i, $l ) => sprintf( '%s por dia nos últimos %d dias: de %s a %s.', $l[1], count( $series ), ga_dash_num( min( $vals[ $i ] ) ), ga_dash_num( max( $vals[ $i ] ) ) ), array_keys( $lines ), $lines ) );
	$legend  = '';
	$paths   = '';
	foreach ( $lines as $i => $l ) {
		$legend .= '<span><i' . ( $i ? ' class="ga-l2"' : '' ) . ' aria-hidden="true"></i>' . esc_html( $l[1] ) . '</span>';
		$paths   = '<polyline class="ga-linha-traco' . ( $i ? '-2' : '' ) . '" points="' . $line( $pts[ $i ] ) . '"/>' . $paths;
	}
	return '<figure class="ga-linha"><figcaption class="ga-q-sub"><span>Por dia</span><span class="ga-legenda">' . $legend . '</span></figcaption>'
		. '<svg viewBox="0 0 ' . $w . ' ' . $h . '" preserveAspectRatio="none" role="img" aria-label="' . esc_attr( $summary ) . '">'
		. '<line class="ga-linha-base" x1="0" x2="' . $w . '" y1="' . ( $h - $m ) . '" y2="' . ( $h - $m ) . '"/>'
		. '<polygon class="ga-linha-area" points="' . $m . ',' . ( $h - $m ) . ' ' . $line( $pts[0] ) . ' ' . ( $w - $m ) . ',' . ( $h - $m ) . '"/>'
		. $paths . $targets . '</svg>'
		. '<div class="ga-linha-eixo" aria-hidden="true"><span>' . esc_html( $day( $series[0] ) ) . '</span><span>' . esc_html( $day( $series[ intdiv( count( $series ), 2 ) ] ) ) . '</span><span>' . esc_html( $last ) . '</span></div></figure>';
}

/** Barra dividida em partes, com a legenda em %: [ [rótulo, número, cor], ... ]. */
function ga_dash_split( array $parts ): string {
	$total = max( 1, array_sum( array_column( $parts, 1 ) ) );
	$bar   = '<div class="ga-divide" role="img" aria-label="' . esc_attr( implode( ', ', array_map( fn( $x ) => $x[0] . ': ' . ga_dash_num( $x[1] ), $parts ) ) ) . '">';
	$leg   = '<ul class="ga-divide-leg">';
	foreach ( $parts as [ $label, $n, $color ] ) {
		$bar .= $n ? '<span style="width:' . esc_attr( (string) round( $n / $total * 100, 2 ) ) . '%;background:' . esc_attr( $color ) . '"></span>' : '';
		$leg .= '<li><i style="background:' . esc_attr( $color ) . '" aria-hidden="true"></i>' . esc_html( $label ) . ' <b>' . esc_html( ga_dash_num( $n / $total * 100 ) ) . '%</b></li>';
	}
	return $bar . '</div>' . $leg . '</ul>';
}

/** Ranking de templates com a miniatura 16:9. */
function ga_dash_rank( array $items, bool $period = true ): string {
	$max = max( 1, max( array_map( fn( $i ) => (int) $i['valor'], $items ) ) );
	$h   = '<ol class="ga-rank">';
	foreach ( $items as $t ) {
		$title = esc_html( $t['titulo'] );
		$title = $t['editar'] ? '<a href="' . esc_url( $t['editar'] ) . '">' . $title . '</a>' : $title;
		$bits  = [];
		if ( $period && $t['pessoas'] ) {
			$bits[] = ga_plural( $t['pessoas'], 'pessoa', 'pessoas' );
		}
		if ( $t['favs'] ) {
			$bits[] = '♥ ' . ga_dash_num( $t['favs'] );
		}
		if ( $period ) {
			$bits[] = ga_dash_num( $t['total'] ) . ' desde o início';
		}
		$num = '<b>' . esc_html( ga_dash_num( $t['valor'] ) ) . '</b><span>' . ( 1 === (int) $t['valor'] ? 'download' : 'downloads' ) . '</span>';
		$h  .= '<li><span class="ga-rank-capa">' . ( $t['capa'] ? '<img src="' . esc_url( $t['capa'] ) . '" alt="" loading="lazy">' : '' ) . '</span>'
			. '<span class="ga-rank-txt"><b>' . $title . '</b><span>' . esc_html( implode( ' · ', $bits ) ) . '</span>'
			. '<span class="ga-rank-trilho" aria-hidden="true"><i style="width:' . esc_attr( (string) max( 3, round( $t['valor'] / $max * 100, 1 ) ) ) . '%"></i></span></span>'
			. '<span class="ga-rank-num">' . ( $t['quem'] ? '<a href="' . esc_url( $t['quem'] ) . '" title="Ver quem baixou">' . $num . '</a>' : $num ) . '</span></li>';
	}
	return $h . '</ol>';
}

/* ---------------------------------------------------------------------------
 * Quadros
 * ------------------------------------------------------------------------- */

function ga_dash_period_note( array $p ): string {
	return 'nos últimos ' . (int) $p['dias'] . ' dias';
}

function ga_dash_visao( array $p ): string {
	$h = '<div class="ga-periodo" role="group" aria-label="Período">';
	foreach ( GA_STATS_PERIODS as $d ) {
		$h .= '<button type="button" data-ga-period="' . $d . '" aria-pressed="' . ( $d === (int) $p['dias'] ? 'true' : 'false' ) . '">' . $d . ' dias</button>';
	}
	$h .= '</div>';
	if ( ! empty( $p['demo'] ) ) {
		$h .= '<p class="ga-demo"><b>Demonstração</b> Números inventados, para ver como o painel fica.</p>';
	}
	$k  = $p['kpi'];
	$h .= ga_dash_inds( [
		ga_dash_ind( 'Downloads', ga_dash_num( $k['downloads'][0] ), ga_dash_change( ...$k['downloads'] ) ),
		ga_dash_ind( 'Novos usuários', ga_dash_num( $k['signups'][0] ), ga_dash_change( ...$k['signups'] ), admin_url( 'users.php?orderby=registered&order=desc' ) ),
		ga_dash_ind( 'Usuários ativos', ga_dash_num( $k['active'][0] ), ga_dash_change( ...$k['active'] ) ),
		ga_dash_ind( 'Solicitações', ga_dash_num( $k['requests'][0] ), ga_dash_change( ...$k['requests'] ), admin_url( 'edit.php?post_type=ga_request' ) ),
	] );
	$h .= ga_dash_chart( $p['serie'] );
	$h .= '<div class="ga-q-rodape">' . ga_dash_source( 'Do WordPress, sem contar a equipe · comparado com os ' . (int) $p['dias'] . ' dias anteriores · atualizado às ' . wp_date( get_option( 'time_format' ), (int) $p['atualizado'] ) )
		. '<button type="button" class="button-link" data-ga-refresh>Atualizar agora</button></div>';
	return $h;
}

function ga_dash_templates( array $p ): string {
	if ( $p['templates'] ) {
		$h = ga_dash_rank( array_slice( $p['templates'], 0, 5 ) );
	} elseif ( $p['templates_all'] ) {
		$h = ga_dash_empty( 'Nenhum download ' . ga_dash_period_note( $p ) . '. Desde o início:' ) . ga_dash_rank( array_slice( $p['templates_all'], 0, 5 ), false );
	} else {
		return ga_dash_empty( 'Nenhum template foi baixado ainda.' );
	}
	return $h . ga_dash_foot( 'Downloads ' . ga_dash_period_note( $p ) . ', sem contar a equipe · o número leva a quem baixou', 'Todos os templates', admin_url( 'edit.php?post_type=ga_template' ) );
}

function ga_dash_usuarios( array $p ): string {
	if ( ! $p['usuarios'] ) {
		return ga_dash_empty( 'Ninguém baixou templates ' . ga_dash_period_note( $p ) . '.' );
	}
	$h = '<ol class="ga-pessoas">';
	foreach ( $p['usuarios'] as $u ) {
		$sub = $u['ultimo'] ? 'último: ' . $u['ultimo'] . ' · ' . ga_dash_ago( (int) $u['quando'] ) : ga_dash_ago( (int) $u['quando'] );
		$h  .= '<li>' . $u['avatar']
			. '<span class="ga-pessoa-txt"><b>' . ga_dash_person_name( $u ) . '</b><span title="' . esc_attr( $u['email'] ) . '">' . esc_html( $sub ) . '</span>'
			. ga_dash_person_tags( $u, $u['templates'] > 1 ? [ '<span class="ga-tag">' . esc_html( ga_plural( $u['templates'], 'template diferente', 'templates diferentes' ) ) . '</span>' ] : [] ) . '</span>'
			. '<span class="ga-pessoa-fim"><b>' . esc_html( ga_dash_num( $u['valor'] ) ) . '</b><small>' . ( 1 === (int) $u['valor'] ? 'download' : 'downloads' ) . '</small></span></li>';
	}
	return $h . '</ol>' . ga_dash_foot( 'Downloads ' . ga_dash_period_note( $p ) . ' · o nome abre a atividade da pessoa' );
}

function ga_dash_novos( array $p ): string {
	if ( ! $p['novos'] ) {
		return ga_dash_empty( 'Ninguém se cadastrou ainda.' );
	}
	$h = '<ol class="ga-pessoas">';
	foreach ( $p['novos'] as $u ) {
		$more = [];
		if ( $u['downloads'] ) {
			$more[] = '<span class="ga-tag ga-tag-lime">' . ga_icon( 'download', '' ) . esc_html( ga_plural( $u['downloads'], 'template', 'templates' ) ) . '</span>';
		}
		if ( $u['favoritos'] ) {
			$more[] = '<span class="ga-tag">♥ ' . esc_html( ga_dash_num( $u['favoritos'] ) ) . '</span>';
		}
		if ( ! $u['google'] && empty( $u['twitch'] ) ) {
			$more[] = '<span class="ga-tag">E-mail</span>';
		}
		$h .= '<li>' . $u['avatar']
			. '<span class="ga-pessoa-txt"><b>' . ga_dash_person_name( $u ) . '</b><span>' . esc_html( $u['email'] ) . '</span>' . ga_dash_person_tags( $u, $more ) . '</span>'
			. '<span class="ga-pessoa-fim"><small>' . esc_html( ga_dash_ago( (int) $u['quando'] ) ) . '</small></span></li>';
	}
	return $h . '</ol>' . ga_dash_foot( 'Os últimos cadastros, sem contar a equipe', 'Todos os usuários', admin_url( 'users.php?orderby=registered&order=desc' ) );
}

function ga_dash_acoes( array $p ): string {
	if ( ! $p['feed'] ) {
		return ga_dash_empty( 'Nenhuma ação registrada ainda.' );
	}
	$types = [ 'tudo' => 'Tudo', 'downloads' => 'Downloads', 'contas' => 'Contas', 'pedidos' => 'Solicitações', 'favoritos' => 'Favoritos' ];
	$h     = '<div class="ga-feed-filtro" role="group" aria-label="Mostrar">';
	foreach ( $types as $k => $label ) {
		$h .= '<button type="button" data-ga-feed="' . esc_attr( $k ) . '" aria-pressed="' . ( 'tudo' === $k ? 'true' : 'false' ) . '">' . esc_html( $label ) . '</button>';
	}
	$h .= '</div><ol class="ga-feed">';
	foreach ( $p['feed'] as $i => $e ) {
		$class = 'ga-feed-' . ( 'download' === $e['acao'] ? 'download' : $e['tipo'] ) . ( 'alert' === $e['tom'] ? ' ga-feed-alert' : '' );
		$who   = $e['url'] ? '<a href="' . esc_url( $e['url'] ) . '">' . esc_html( $e['quem'] ) . '</a>' : '<b>' . esc_html( $e['quem'] ) . '</b>';
		$h    .= '<li class="' . esc_attr( $class ) . '" data-tipo="' . esc_attr( $e['tipo'] ) . '"' . ( $i >= 12 ? ' hidden' : '' ) . '>'
			. '<span class="ga-feed-ico">' . ga_icon( $e['icone'], '' ) . '</span>'
			. '<span><span class="ga-feed-quem">' . $who . '<time datetime="' . esc_attr( gmdate( 'c', (int) $e['quando'] ) ) . '" title="' . esc_attr( wp_date( 'd/m/Y H:i', (int) $e['quando'] ) ) . '">' . esc_html( ga_dash_ago( (int) $e['quando'] ) ) . '</time></span>'
			. '<span class="ga-feed-txt">' . wp_kses_post( $e['html'] ) . '</span></span></li>';
	}
	return $h . '</ol>' . ga_dash_foot( 'Sem as páginas vistas e sem a equipe · cada pessoa tem a linha do tempo completa na página de atividade' );
}

function ga_dash_pedidos( array $p ): string {
	$r      = $p['pedidos'];
	$labels = ga_request_statuses();
	$total  = max( 1, array_sum( $r['status'] ) );
	$base   = admin_url( 'edit.php?post_type=ga_request' );
	$k      = $p['kpi']['requests'];
	$h      = ga_dash_inds( [
		ga_dash_ind( 'Esperando resposta', ga_dash_num( $r['status']['received'] ?? 0 ), ( $r['status']['received'] ?? 0 ) ? 'status "Recebida"' : 'nada pendente', add_query_arg( 'ga_status', 'received', $base ), ( $r['status']['received'] ?? 0 ) ? 'ga-ind-alerta' : '' ),
		ga_dash_ind( 'Novas no período', ga_dash_num( $k[0] ), ga_dash_change( ...$k ) ),
	] );
	if ( array_sum( $r['status'] ) ) {
		$h .= ga_dash_sub( 'Por status' ) . '<div class="ga-funil" role="img" aria-label="' . esc_attr( implode( ', ', array_map( fn( $s, $n ) => $labels[ $s ] . ': ' . $n, array_keys( $r['status'] ), $r['status'] ) ) ) . '">';
		foreach ( $r['status'] as $s => $n ) {
			$h .= $n ? '<span class="ga-cor-' . esc_attr( $s ) . '" style="width:' . esc_attr( (string) round( $n / $total * 100, 2 ) ) . '%"></span>' : '';
		}
		$h .= '</div><ul class="ga-funil-leg">';
		foreach ( $r['status'] as $s => $n ) {
			$h .= '<li><i class="ga-cor-' . esc_attr( $s ) . '" aria-hidden="true"></i><a href="' . esc_url( add_query_arg( 'ga_status', $s, $base ) ) . '">' . esc_html( $labels[ $s ] ?? $s ) . '</a><b>' . esc_html( ga_dash_num( $n ) ) . '</b></li>';
		}
		$h .= '</ul>';
	}
	if ( $r['esperando'] ) {
		$h .= ga_dash_sub( 'Mais antigas sem resposta' ) . '<ul class="ga-lista">';
		foreach ( $r['esperando'] as $w ) {
			$title = esc_html( $w['titulo'] );
			$h    .= '<li>' . ( $w['url'] ? '<a href="' . esc_url( $w['url'] ) . '">' . $title . '</a>' : '<a>' . $title . '</a>' ) . '<span>' . esc_html( $w['quem'] . ' · ' . ga_dash_ago( (int) $w['quando'] ) ) . '</span></li>';
		}
		$h .= '</ul>';
	} elseif ( ! $r['total'] ) {
		$h .= ga_dash_empty( 'Ninguém pediu um template ainda.' );
	}
	return $h . ga_dash_foot( 'Pedidos feitos em /solicitar', 'Todas as solicitações', $base );
}

function ga_dash_catalogo( array $p ): string {
	$c    = $p['catalogo'];
	$list = admin_url( 'edit.php?post_type=ga_template' );
	$h    = ga_dash_inds( [
		ga_dash_ind( 'Publicados', ga_dash_num( $c['publicados'] ), $c['pagos'] ? esc_html( ga_plural( $c['pagos'], 'pago', 'pagos' ) ) : 'todos grátis', add_query_arg( 'post_status', 'publish', $list ) ),
		ga_dash_ind( 'Rascunhos', ga_dash_num( $c['rascunhos'] ), 'ainda fora do site', add_query_arg( 'post_status', 'draft', $list ) ),
		ga_dash_ind( 'Favoritos', ga_dash_num( $c['favoritos'] ), ga_dash_change( ...$p['kpi']['favorites'] ) . ( $p['kpi']['favorites'][0] ? ' <span class="ga-mudo">' . esc_html( '+' . ga_dash_num( $p['kpi']['favorites'][0] ) . ' no período' ) . '</span>' : '' ) ),
		ga_dash_ind( 'Nunca baixados', ga_dash_num( $c['sem_download'] ), $c['sem_download'] ? 'publicados e sem download' : 'todos já foram baixados', '', $c['sem_download'] ? 'ga-ind-alerta' : '' ),
	] );
	if ( $c['sem_arquivo'] ) {
		$h .= ga_dash_sub( 'Sem arquivo para baixar' ) . '<div class="ga-q-aviso"><p>Estes templates estão publicados, mas o botão de download não funciona:</p><ul class="ga-lista">';
		foreach ( $c['sem_arquivo'] as $t ) {
			$h .= '<li><a href="' . esc_url( $t['url'] ) . '">' . esc_html( $t['titulo'] ) . '</a><span>enviar o .zip</span></li>';
		}
		$h .= '</ul></div>';
	}
	if ( $c['mais_favs'] ) {
		$h .= ga_dash_sub( 'Mais favoritados' ) . ga_dash_bars( $c['mais_favs'], 'favoritos' );
	}
	return $h . ga_dash_foot( 'Favoritos de todos os usuários, sem a equipe', 'Novo template', admin_url( 'post-new.php?post_type=ga_template' ) );
}

function ga_dash_publico( array $p ): string {
	$a = $p['publico'];
	if ( ! $a['total'] ) {
		return ga_dash_empty( 'Ninguém se cadastrou ainda.' );
	}
	$pct = fn( $n ) => ga_dash_num( $n / max( 1, $a['total'] ) * 100 ) . '%';
	$h   = ga_dash_inds( [
		ga_dash_ind( 'Usuários', ga_dash_num( $a['total'] ), '', admin_url( 'users.php' ) ),
		ga_dash_ind( 'Já baixaram', $pct( $a['baixaram'] ), esc_html( ga_dash_num( $a['baixaram'] ) . ' pessoas · ' . ga_dash_num( $a['media'], 1 ) . ' templates cada' ) ),
		ga_dash_ind( 'Favoritaram', $pct( $a['favoritam'] ), esc_html( ga_dash_num( $a['favoritam'] ) . ' pessoas' ) ),
		ga_dash_ind( 'Pediram template', ga_dash_num( $a['pediram'] ), 'pessoas diferentes' ),
	] );

	$h .= ga_dash_sub( 'Como entram' ) . ga_dash_split( [
		[ 'Google', $a['google'], 'var(--ga-info-forte)' ],
		[ 'Twitch', $a['twitch'] ?? 0, '#9146ff' ],
		[ 'E-mail e senha', max( 0, $a['total'] - $a['google'] - ( $a['twitch'] ?? 0 ) ), 'var(--ga-acc)' ],
	] );
	$h .= ga_dash_sub( 'Idioma da conta' ) . ga_dash_split( [
		[ 'Português', $a['idiomas']['pt'] ?? 0, 'var(--ga-acc)' ],
		[ 'English', $a['idiomas']['en'] ?? 0, 'var(--ga-serie-2)' ],
		[ 'Español', $a['idiomas']['es'] ?? 0, 'var(--ga-live)' ],
	] );
	if ( $p['estilos'] ) {
		$h .= ga_dash_sub( 'Estilos que mais baixam' ) . ga_dash_bars( array_slice( $p['estilos'], 0, 4 ), 'downloads' );
	}
	return $h . ga_dash_foot( 'Usuários desde o início e estilos ' . ga_dash_period_note( $p ) . ', sem a equipe' );
}

function ga_dash_saude( array $p ): string {
	$items = [];
	$add   = function ( string $status, string $title, string $text, string $link = '' ) use ( &$items ) {
		$items[] = compact( 'status', 'title', 'text', 'link' );
	};
	$admin = current_user_can( 'manage_options' );

	if ( function_exists( 'ga_smtp' ) ) {
		$fail = ga_email_failure();
		if ( $fail ) {
			$add( 'critico', 'O último e-mail falhou', wp_date( 'd/m H:i', strtotime( $fail['quando'] ) ) . ': ' . $fail['erro'], $admin ? admin_url( 'admin.php?page=ga-emails' ) : '' );
		}
		$add( ga_smtp() ? 'ok' : 'atencao', 'Envio de e-mail', ga_smtp() ? 'Autenticado pela conta ' . GA_SMTP_USER . '.' : 'Sem conta autenticada: os avisos podem cair no spam.', $admin ? admin_url( 'admin.php?page=ga-emails' ) : '' );
	}
	$add( ga_option( 'google_client_id' ) ? 'ok' : 'atencao', 'Entrar com o Google', ga_option( 'google_client_id' ) ? 'Configurado.' : 'Sem o Client ID, o botão do Google fica escondido.', $admin ? admin_url( 'admin.php?page=getalive' ) : '' );
	$add( ga_twitch_enabled() ? 'ok' : 'atencao', 'Entrar com a Twitch', ga_twitch_enabled() ? 'Configurado.' : 'Sem o Client ID e o Client Secret, o botão da Twitch fica escondido.', $admin ? admin_url( 'admin.php?page=getalive' ) : '' );
	$add( ga_registration_open() ? 'ok' : 'critico', 'Cadastro de usuários', ga_registration_open() ? 'Aberto.' : 'Fechado: ninguém consegue criar conta para baixar.', $admin ? admin_url( 'options-general.php' ) : '' );
	$guard = file_exists( ga_private_dir() . '/.htaccess' );
	$add( $guard ? 'ok' : 'critico', 'Arquivos dos templates', $guard ? 'A pasta dos .zip está protegida: só sai pelo botão de download.' : 'A pasta dos .zip está sem a proteção (.htaccess).' );
	$missing = count( $p['catalogo']['sem_arquivo'] ?? [] );
	if ( $missing ) {
		$add( 'atencao', 'Templates sem arquivo', ga_plural( $missing, 'template publicado', 'templates publicados' ) . ' sem o .zip.', admin_url( 'edit.php?post_type=ga_template' ) );
	}
	$public = (bool) get_option( 'blog_public' );
	$add( $public ? 'ok' : 'critico', $public ? 'Visível no Google' : 'Escondido do Google', $public ? 'Os buscadores podem indexar o site.' : 'O site está pedindo para não aparecer nas buscas.', $public || ! $admin ? '' : admin_url( 'options-reading.php' ) );
	$https = 'https' === wp_parse_url( home_url(), PHP_URL_SCHEME );
	$add( $https ? 'ok' : 'atencao', 'Conexão segura (HTTPS)', $https ? 'Ativa.' : 'O endereço do site não usa HTTPS (normal no site local).' );
	if ( ga_option( 'premium_enabled' ) && ! class_exists( 'WooCommerce' ) ) {
		$add( 'atencao', 'Venda de templates', 'Ligada, mas o WooCommerce não está ativo: os templates pagos continuam ocultos.', $admin ? admin_url( 'admin.php?page=getalive' ) : '' );
	}
	$health = get_transient( 'health-check-site-status-result' );
	if ( $health ) {
		$h   = json_decode( $health, true );
		$cri = (int) ( $h['critical'] ?? 0 );
		$rec = (int) ( $h['recommended'] ?? 0 );
		$txt = array_filter( [ $cri ? ga_plural( $cri, 'problema crítico', 'problemas críticos' ) : '', $rec ? ga_plural( $rec, 'recomendação', 'recomendações' ) : '' ] );
		$add( $cri ? 'critico' : ( $rec ? 'atencao' : 'ok' ), 'Diagnóstico do WordPress', $txt ? implode( ' e ', $txt ) . '.' : 'Nenhum problema encontrado.', admin_url( 'site-health.php' ) );
	}
	$n = ga_admin_updates();
	if ( current_user_can( 'update_plugins' ) ) {
		$add( $n ? 'atencao' : 'ok', 'Atualizações', $n ? ga_plural( $n, 'atualização pendente', 'atualizações pendentes' ) . '.' : 'Tudo em dia.', $n ? admin_url( 'update-core.php' ) : '' );
	}
	if ( version_compare( PHP_VERSION, '8.1', '<' ) ) {
		$add( 'atencao', 'Versão do PHP', 'O servidor usa PHP ' . PHP_VERSION . '. O recomendado é 8.1 ou mais novo.' );
	}

	$labels = [ 'ok' => 'OK', 'atencao' => 'Atenção', 'critico' => 'Crítico' ];
	$order  = [ 'critico' => 0, 'atencao' => 1, 'ok' => 2 ];
	usort( $items, fn( $a, $b ) => $order[ $a['status'] ] <=> $order[ $b['status'] ] );
	$h = '<ul class="ga-saude">';
	foreach ( $items as $i ) {
		$t  = $i['link'] ? '<a href="' . esc_url( $i['link'] ) . '">' . esc_html( $i['title'] ) . '</a>' : esc_html( $i['title'] );
		$h .= '<li><span class="ga-saude-st ga-saude-' . esc_attr( $i['status'] ) . '">' . esc_html( $labels[ $i['status'] ] ) . '</span><span><strong>' . $t . '</strong> ' . esc_html( $i['text'] ) . '</span></li>';
	}
	return $h . '</ul>' . ga_dash_source( 'Verificações do tema e do próprio WordPress, agora' );
}

/* ---------------------------------------------------------------------------
 * Quadros do Google (inc/analytics.php)
 * ------------------------------------------------------------------------- */

/** Aviso quando o Google não está disponível; '' se os dados vieram. $part: 'analytics' ou 'busca'. */
function ga_dash_google_off( array $g, string $part = 'analytics' ): string {
	$admin = current_user_can( 'manage_options' );
	if ( 'ausente' === $g['situacao'] ) {
		return ga_dash_empty( 'Os acessos vêm do Google Analytics pelo plugin Site Kit, que não está instalado aqui (na produção ele está).' );
	}
	if ( 'analytics' === $part && 'sem_analytics' === $g['situacao'] ) {
		return ga_dash_empty( 'Conecte o Google Analytics no Site Kit para ver os acessos.' ) . ( $admin ? ga_dash_foot( '', 'Abrir o Site Kit', admin_url( 'admin.php?page=googlesitekit-settings' ) ) : '' );
	}
	if ( empty( $g[ $part ] ) ) {
		return ga_dash_empty( 'O Search Console não está conectado no Site Kit.' );
	}
	if ( ! empty( $g[ $part ]['erro'] ) ) {
		return ga_dash_empty( $g[ $part ]['erro'] ) . ( $admin ? ga_dash_foot( '', 'Abrir o Site Kit', admin_url( 'admin.php?page=googlesitekit-settings' ) ) : '' );
	}
	return '';
}

/** Rodapé dos quadros do Google. */
function ga_dash_google_foot( array $g, string $what = 'Google Analytics' ): string {
	$src = $what . ' · ' . (int) $g['dias'] . ' dias até ontem, com a equipe junto · atualizado às ' . wp_date( get_option( 'time_format' ), (int) $g['atualizado'] );
	return ga_dash_foot( $src, 'Site Kit', current_user_can( 'manage_options' ) && empty( $g['demo'] ) ? admin_url( 'admin.php?page=googlesitekit-dashboard' ) : '' );
}

function ga_dash_acessos( array $g ): string {
	$off = ga_dash_google_off( $g );
	if ( '' !== $off ) {
		return $off;
	}
	$a  = $g['analytics'];
	$h  = ga_dash_inds( [
		ga_dash_ind( 'Visitantes', ga_dash_num( $a['visitantes'][0] ), ga_dash_change( ...$a['visitantes'] ) ),
		ga_dash_ind( 'Visualizações', ga_dash_num( $a['visualizacoes'][0] ), ga_dash_change( ...$a['visualizacoes'] ) ),
		ga_dash_ind( 'Visitas', ga_dash_num( $a['sessoes'][0] ), ga_dash_change( ...$a['sessoes'] ) ),
		ga_dash_ind( 'Primeira vez', ga_dash_num( $a['novos'][0] ), $a['visitantes'][0] ? esc_html( ga_dash_num( $a['novos'][0] / $a['visitantes'][0] * 100 ) . '% dos visitantes' ) : '' ),
	] );
	$series = array_map( fn( $d ) => [ 'date' => substr( $d['data'], 0, 4 ) . '-' . substr( $d['data'], 4, 2 ) . '-' . substr( $d['data'], 6, 2 ), 'visitantes' => $d['valor'] ], $a['diario'] );
	$h     .= ga_dash_chart( $series, [ [ 'visitantes', 'Visitantes', 'visitante', 'visitantes' ] ], 'ontem' );
	if ( $a['dispositivos'] ) {
		$colors = [ 'Computador' => 'var(--ga-acc)', 'Celular' => 'var(--ga-serie-2)', 'Tablet' => 'var(--ga-live)', 'TV' => 'var(--ga-info-forte)' ];
		$h     .= ga_dash_sub( 'Dispositivos' ) . ga_dash_split( array_map( fn( $d ) => [ $d['rotulo'], $d['valor'], $colors[ $d['rotulo'] ] ?? 'var(--ga-mudo)' ], $a['dispositivos'] ) );
	}
	return $h . ga_dash_google_foot( $g );
}

function ga_dash_origem( array $g ): string {
	$off = ga_dash_google_off( $g );
	if ( '' !== $off ) {
		return $off;
	}
	$a = $g['analytics'];
	if ( ! $a['paises'] && ! $a['origens'] ) {
		return ga_dash_empty();
	}
	$h = '';
	if ( $a['paises'] ) {
		$total = max( 1, $a['visitantes'][0] );
		$h    .= ga_dash_sub( 'Países' ) . ga_dash_bars( array_slice( $a['paises'], 0, 5 ), 'visitantes', fn( $i ) => ga_dash_num( $i['valor'] / $total * 100 ) . '%' );
	}
	if ( $a['origens'] ) {
		$h .= ga_dash_sub( 'Como chegaram' ) . ga_dash_bars( array_slice( $a['origens'], 0, 4 ), 'visitas' );
	}
	return $h . ga_dash_google_foot( $g );
}

function ga_dash_paginas( array $g ): string {
	$off = ga_dash_google_off( $g );
	if ( '' !== $off ) {
		return $off;
	}
	$pages = $g['analytics']['paginas'];
	if ( ! $pages ) {
		return ga_dash_empty();
	}
	return ga_dash_bars( $pages, 'visualizações' ) . ga_dash_google_foot( $g, 'Google Analytics, somando os 3 idiomas' );
}

function ga_dash_google( array $g ): string {
	$off = ga_dash_google_off( $g, 'busca' );
	if ( '' !== $off ) {
		return $off;
	}
	$b   = $g['busca'];
	$ctr = fn( $x ) => $x['impressoes'] ? $x['cliques'] / $x['impressoes'] * 100 : 0;
	$h   = ga_dash_inds( [
		ga_dash_ind( 'Cliques', ga_dash_num( $b['atual']['cliques'] ), ga_dash_change( $b['atual']['cliques'], $b['anterior']['cliques'] ) ),
		ga_dash_ind( 'Apareceu', ga_dash_num( $b['atual']['impressoes'] ), ga_dash_change( $b['atual']['impressoes'], $b['anterior']['impressoes'] ) ),
		ga_dash_ind( 'Posição média', $b['atual']['posicao'] ? ga_dash_num( $b['atual']['posicao'], 1 ) : '—', $b['atual']['posicao'] ? ga_dash_change( $b['atual']['posicao'], $b['anterior']['posicao'], true ) : '' ),
		ga_dash_ind( 'Taxa de clique', ga_dash_num( $ctr( $b['atual'] ), 1 ) . '%', $b['anterior']['impressoes'] ? ga_dash_change( $ctr( $b['atual'] ), $ctr( $b['anterior'] ) ) : '' ),
	] );
	if ( $b['consultas'] ) {
		$h .= ga_dash_sub( 'Buscas que trouxeram gente' ) . ga_dash_bars( array_slice( $b['consultas'], 0, 6 ), 'cliques', fn( $i ) => 'pos. ' . ga_dash_num( $i['posicao'], 1 ) );
	} else {
		$h .= ga_dash_empty( 'Nenhuma busca com clique neste período ainda.' );
	}
	return $h . ga_dash_google_foot( $g, 'Search Console' );
}
