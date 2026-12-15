<?php
/**
 * Painel do WordPress com a cara do get a live, na estrutura do painel do Mapa da Moda (WowDash):
 *
 *   - fontes do site (Bricolage Grotesque, Inter, JetBrains Mono), servidas do dist/ do próprio tema;
 *   - escuro por padrão, como o site, com um botão para o claro (a escolha fica no navegador);
 *   - barra de cima de 64px com a marca, busca de templates, tema e conta;
 *   - menu só com o que se usa no dia a dia, em grupos (Catálogo, Comunidade, Site, Sistema); o resto do
 *     WordPress e dos plugins vai para a página "Mais" e continua funcionando pelos mesmos endereços;
 *   - trilha (Início / Templates / Editar template) acima do título.
 *
 * O Início (quadros) fica em inc/dashboard.php; os números, em inc/stats.php.
 * Assinantes não entram aqui (inc/setup.php): tudo é para a equipe.
 */

defined( 'ABSPATH' ) || exit;

/** Itens que ficam no menu, nesta ordem. "separator-ga-site" é criado aqui; os outros separadores são do WordPress. */
const GA_ADMIN_MENU = [
	'index.php',
	'separator1',
	'edit.php?post_type=ga_template',
	'edit.php?post_type=ga_request',
	'separator2',
	'users.php',
	'ga-emails',
	'separator-ga-site',
	'edit.php?post_type=page',
	'upload.php',
	'getalive',
	'separator-last',
	'ga-more',
];

/** Separador => grupo (o título vem do admin-ui.css). */
const GA_ADMIN_GROUPS = [
	'separator1'        => 'catalogo',
	'separator2'        => 'comunidade',
	'separator-ga-site' => 'site',
	'separator-last'    => 'sistema',
];

/** Versão de um arquivo do tema (data de alteração), para o navegador não usar o CSS velho. */
function ga_admin_ver( string $file ): string {
	$path = GA_DIR . '/' . $file;
	return file_exists( $path ) ? (string) filemtime( $path ) : GA_VERSION;
}

/** Quem é da equipe (vê o painel). */
function ga_is_team( $user = null ): bool {
	return $user ? user_can( $user, 'edit_posts' ) : current_user_can( 'edit_posts' );
}

/* ---------------------------------------------------------------------------
 * Fontes do site no painel
 * ------------------------------------------------------------------------- */

/**
 * @font-face das fontes do site, com os arquivos que o Parcel gerou em dist/ (o nome tem um hash que muda a
 * cada build, então o arquivo é procurado pelo começo do nome). Só latim e latim estendido.
 */
function ga_admin_fonts_css(): string {
	static $css = null;
	if ( null !== $css ) {
		return $css;
	}
	$ranges = [
		'latin'     => 'U+0000-00FF,U+0131,U+0152-0153,U+02BB-02BC,U+02C6,U+02DA,U+02DC,U+0304,U+0308,U+0329,U+2000-206F,U+20AC,U+2122,U+2191,U+2193,U+2212,U+2215,U+FEFF,U+FFFD',
		'latin-ext' => 'U+0100-02BA,U+02BD-02C5,U+02C7-02CC,U+02CE-02D7,U+02DD-02FF,U+0304,U+0308,U+0329,U+1D00-1DBF,U+1E00-1E9F,U+1EF2-1EFF,U+2020,U+20A0-20AB,U+20AD-20C0,U+2113,U+2C60-2C7F,U+A720-A7FF',
	];
	$fonts  = [
		// família, arquivo (sem o subset), peso, extra
		[ 'Bricolage Grotesque Variable', 'bricolage-grotesque-%s-wdth-normal', '200 800', 'font-stretch:75% 100%;' ],
		[ 'Inter Variable', 'inter-%s-wght-normal', '100 900', '' ],
		[ 'JetBrains Mono', 'jetbrains-mono-%s-400-normal', '400', '' ],
		[ 'JetBrains Mono', 'jetbrains-mono-%s-500-normal', '500', '' ],
	];
	$css = '';
	foreach ( $fonts as [ $family, $pattern, $weight, $extra ] ) {
		foreach ( $ranges as $subset => $range ) {
			$found = glob( GA_DIR . '/dist/' . sprintf( $pattern, $subset ) . '.*.woff2' );
			if ( ! $found ) {
				continue;
			}
			$css .= "@font-face{font-family:'{$family}';font-style:normal;font-display:swap;font-weight:{$weight};{$extra}"
				. 'src:url(' . esc_url( GA_URI . '/dist/' . basename( $found[0] ) ) . ") format('woff2');unicode-range:{$range}}";
		}
	}
	return $css;
}

/* ---------------------------------------------------------------------------
 * Claro / escuro
 * ------------------------------------------------------------------------- */

/**
 * Script do <head>: põe data-ga-theme no <html> antes de a página aparecer (sem piscar) e liga os botões
 * [data-ga-theme-toggle]. Sem escolha, fica escuro, como o site.
 */
function ga_admin_theme_script(): void {
	?>
<script id="ga-theme-js">(function(){var d=document.documentElement,k='ga-admin-tema';
function salvo(){try{var t=localStorage.getItem(k);return t==='light'||t==='dark'?t:'dark'}catch(e){return 'dark'}}
function marcar(t){var b=document.querySelectorAll('[data-ga-theme-toggle]');for(var i=0;i<b.length;i++){var r=t==='dark'?'Usar o modo claro':'Usar o modo escuro';b[i].setAttribute('aria-pressed',t==='light'?'true':'false');b[i].setAttribute('aria-label',r);b[i].setAttribute('title',r);}}
function aplicar(t){d.setAttribute('data-ga-theme',t);marcar(t);}
aplicar(salvo());
window.addEventListener('storage',function(e){if(e.key===k){aplicar(salvo());}});
document.addEventListener('click',function(e){var b=e.target&&e.target.closest?e.target.closest('[data-ga-theme-toggle]'):null;if(!b){return;}e.preventDefault();var t=d.getAttribute('data-ga-theme')==='dark'?'light':'dark';try{localStorage.setItem(k,t);}catch(x){}aplicar(t);});
document.addEventListener('DOMContentLoaded',function(){marcar(d.getAttribute('data-ga-theme'));});})();</script>
	<?php
}
add_action( 'admin_head', 'ga_admin_theme_script', 0 );

/** O botão: sol no escuro (vai para o claro), lua no claro. */
function ga_admin_theme_button(): string {
	return '<button type="button" class="ga-theme-btn" data-ga-theme-toggle aria-pressed="false" aria-label="Trocar entre claro e escuro" title="Trocar entre claro e escuro">'
		. '<svg class="ga-theme-moon" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false"><path d="M20.5 14.6A8.5 8.5 0 0 1 9.4 3.5a8.5 8.5 0 1 0 11.1 11.1Z" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linejoin="round"/></svg>'
		. '<svg class="ga-theme-sun" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="4.2" fill="none" stroke="currentColor" stroke-width="1.9"/><path d="M12 2.5v2.2M12 19.3v2.2M4.6 4.6l1.6 1.6M17.8 17.8l1.6 1.6M2.5 12h2.2M19.3 12h2.2M4.6 19.4l1.6-1.6M17.8 6.2l1.6-1.6" stroke="currentColor" stroke-width="1.9" stroke-linecap="round"/></svg>'
		. '</button>';
}

/* ---------------------------------------------------------------------------
 * CSS do painel e da barra
 * ------------------------------------------------------------------------- */

add_action( 'admin_enqueue_scripts', function () {
	wp_enqueue_style( 'ga-admin-ui', GA_URI . '/assets/admin-ui.css', [ 'colors' ], ga_admin_ver( 'assets/admin-ui.css' ) );
	wp_add_inline_style( 'ga-admin-ui', ga_admin_fonts_css() );
} );

// Editor clássico: o texto aparece com a fonte do tema e acompanha o claro/escuro do painel.
add_filter( 'mce_css', function ( $css ) {
	if ( ! is_admin() ) {
		return $css;
	}
	$own = GA_URI . '/assets/editor-content.css?ver=' . ga_admin_ver( 'assets/editor-content.css' );
	return $css ? $css . ',' . $own : $own;
} );

add_action( 'admin_print_footer_scripts', function () {
	if ( ! wp_script_is( 'wp-tinymce', 'done' ) && ! wp_script_is( 'editor', 'done' ) ) {
		return;
	}
	?>
<script>(function(){if(!window.tinymce){return;}var d=document.documentElement;
function tema(){return d.getAttribute('data-ga-theme')==='light'?'light':'dark';}
function aplicar(ed){var b=ed&&ed.getBody&&ed.getBody();if(b){b.setAttribute('data-ga-theme',tema());}}
function todos(){(tinymce.get()||[]).forEach(aplicar);}
tinymce.on('AddEditor',function(e){e.editor.on('init',function(){aplicar(e.editor);});});todos();
new MutationObserver(todos).observe(d,{attributes:true,attributeFilter:['data-ga-theme']});})();</script>
	<?php
}, 100 );

// A barra de administração com as mesmas cores no painel e no site.
function ga_admin_bar_css(): void {
	if ( is_admin_bar_showing() ) {
		wp_enqueue_style( 'ga-admin-bar', GA_URI . '/assets/admin-bar.css', [ 'admin-bar' ], ga_admin_ver( 'assets/admin-bar.css' ) );
	}
}
add_action( 'admin_enqueue_scripts', 'ga_admin_bar_css' );
add_action( 'wp_enqueue_scripts', 'ga_admin_bar_css' );

// Todo mundo no esquema de cores padrão: o admin-ui.css é escrito por cima dele. Sem a escolha no perfil.
add_filter( 'get_user_option_admin_color', fn() => 'fresh' );
add_action( 'admin_init', function () {
	remove_action( 'admin_color_scheme_picker', 'admin_color_scheme_picker' );
} );

/* ---------------------------------------------------------------------------
 * Barra de cima
 * ------------------------------------------------------------------------- */

// A marca do get a live no lugar do W (no painel e no site); no painel, a busca de templates.
add_action( 'admin_bar_menu', function ( WP_Admin_Bar $bar ) {
	$bar->remove_node( 'wp-logo' );
	$bar->add_node( [
		'id'    => 'ga-brand',
		'title' => '<span class="ga-mark" aria-hidden="true"></span><span class="ga-brand-name">' . esc_html( get_bloginfo( 'name' ) ) . '</span>',
		'href'  => admin_url(),
		'meta'  => [ 'title' => 'Início do painel' ],
	] );
	if ( is_admin() && current_user_can( 'edit_posts' ) ) {
		$q = 'ga_template' === ( $_GET['post_type'] ?? '' ) ? sanitize_text_field( wp_unslash( $_GET['s'] ?? '' ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- só repete a busca no campo
		$bar->add_node( [
			'id'    => 'ga-search',
			'title' => '<form class="ga-search" action="' . esc_url( admin_url( 'edit.php' ) ) . '" method="get" role="search">'
				. '<input type="hidden" name="post_type" value="ga_template">'
				. '<label class="screen-reader-text" for="ga-search-q">Buscar templates</label>'
				. '<span class="dashicons dashicons-search" aria-hidden="true"></span>'
				. '<input type="search" id="ga-search-q" name="s" placeholder="Buscar template..." value="' . esc_attr( $q ) . '">'
				. '</form>',
		] );
	}
}, 11 );

// No painel: o nome do site vira "Ver o site" (a marca já leva ao Início) e o botão de tema entra antes da conta.
add_action( 'admin_bar_menu', function ( WP_Admin_Bar $bar ) {
	if ( ! is_admin() ) {
		return;
	}
	$site = $bar->get_node( 'site-name' );
	if ( $site ) {
		$site->title = 'Ver o site';
		$bar->add_node( (array) $site );
	}
	$bar->add_node( [
		'id'     => 'ga-theme',
		'parent' => 'top-secondary',
		'title'  => ga_admin_theme_button(),
	] );
}, 100 );

// Sem atalhos para o que foi para "Mais" (comentários, post novo); "+ Novo" cria um template.
add_action( 'admin_bar_menu', function ( WP_Admin_Bar $bar ) {
	$bar->remove_node( 'comments' );
	$bar->remove_node( 'new-post' );
	$new = $bar->get_node( 'new-content' );
	if ( $new ) {
		$new->href = admin_url( 'post-new.php?post_type=ga_template' );
		$bar->add_node( (array) $new );
	}
}, 999 );

add_filter( 'admin_footer_text', fn() => '<span id="footer-thankyou"><span class="ga-dot" aria-hidden="true"></span>' . esc_html( get_bloginfo( 'name' ) ) . ' · layouts de live para o OBS Studio</span>' );

/* ---------------------------------------------------------------------------
 * Menu enxuto + página "Mais"
 * ------------------------------------------------------------------------- */

add_action( 'admin_menu', function () {
	add_menu_page( 'Mais', 'Mais', 'edit_posts', 'ga-more', 'ga_admin_more_page', 'dashicons-ellipsis', 99 );
}, 9 );

/** Itens tirados do menu (slug => titulo, numero, cap, icone, sub), para a página "Mais". */
function ga_admin_stashed( ?array $new = null ): array {
	static $stash = [];
	if ( null !== $new ) {
		$stash = $new;
	}
	return $stash;
}

/** Título de um item do menu sem a bolinha de contagem ("Comentários <span…>3</span>" → "Comentários"). */
function ga_admin_label( $t ): string {
	$l = trim( wp_strip_all_tags( preg_replace( '/<span\b.*$/s', '', (string) $t ) ) );
	return '' !== $l ? $l : trim( wp_strip_all_tags( (string) $t ) );
}

/** O número da bolinha de contagem de um item do menu (0 se não tiver). */
function ga_admin_count( $t ): int {
	return preg_match( '/class=["\'][^"\']*(?:pending-count|update-count|plugin-count|awaiting-mod)[^"\']*["\'][^>]*>\s*(?:<span[^>]*>)?\s*(\d+)/', (string) $t, $m ) ? (int) $m[1] : 0;
}

/** Bolinha de contagem no estilo do WordPress. */
function ga_admin_bubble( int $n ): string {
	return $n > 0 ? ' <span class="update-plugins count-' . $n . '"><span class="update-count">' . esc_html( number_format_i18n( $n ) ) . '</span></span>' : '';
}

/** Selo com bolinha: tom ok, atencao, info, roxo, erro ou mudo. $title vira a dica ao passar o mouse. */
function ga_admin_badge( string $tone, string $text, string $title = '' ): string {
	return '<span class="ga-selo ga-selo-' . esc_attr( $tone ) . '"' . ( '' !== $title ? ' title="' . esc_attr( $title ) . '"' : '' ) . '><i aria-hidden="true"></i>' . esc_html( $text ) . '</span>';
}

/** Quantas atualizações (WordPress, plugins, temas, traduções) esperam, para quem pode atualizar. */
function ga_admin_updates(): int {
	if ( ! current_user_can( 'update_core' ) && ! current_user_can( 'update_plugins' ) && ! current_user_can( 'update_themes' ) ) {
		return 0;
	}
	$d = wp_get_update_data();
	return (int) ( $d['counts']['total'] ?? 0 );
}

// Depois de todos os plugins montarem o menu: guarda e tira o que não é do dia a dia; separadores viram grupos.
add_action( 'admin_menu', function () {
	global $menu, $submenu;

	// Um separador a mais, para o grupo "Site".
	$menu[] = [ '', 'read', 'separator-ga-site', '', 'wp-menu-separator' ]; // phpcs:ignore WordPress.WP.GlobalVariablesOverride

	$stash = [];
	foreach ( (array) $menu as $pos => $item ) {
		$slug = (string) ( $item[2] ?? '' );
		if ( '' === $slug || in_array( $slug, GA_ADMIN_MENU, true ) || str_contains( (string) ( $item[4] ?? '' ), 'wp-menu-separator' ) ) {
			continue;
		}
		$stash[ $slug ] = [
			'titulo' => ga_admin_label( $item[0] ),
			'numero' => ga_admin_count( $item[0] ),
			'cap'    => $item[1],
			'icone'  => (string) ( $item[6] ?? '' ),
			'sub'    => $submenu[ $slug ] ?? [],
		];
		unset( $menu[ $pos ] ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride
	}
	ga_admin_stashed( $stash );

	// "Painel › Início / Atualizações" vira só "Início"; as atualizações ficam em "Mais".
	unset( $submenu['index.php'] ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride
	$total = ga_admin_updates() + ( $stash['edit-comments.php']['numero'] ?? 0 );
	foreach ( (array) $menu as $pos => $item ) {
		$slug = $item[2] ?? '';
		if ( isset( GA_ADMIN_GROUPS[ $slug ] ) ) {
			$menu[ $pos ][4] = 'wp-menu-separator ga-grupo ga-grupo-' . GA_ADMIN_GROUPS[ $slug ]; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
		} elseif ( 'index.php' === $slug ) {
			$menu[ $pos ][0] = 'Início'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
		} elseif ( 'ga-more' === $slug ) {
			$menu[ $pos ][0] = 'Mais' . ga_admin_bubble( $total ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride
		}
	}
}, 9999 );

add_filter( 'custom_menu_order', '__return_true' );
add_filter( 'menu_order', fn() => GA_ADMIN_MENU );

// Numa tela que foi para "Mais" (Posts, Configurações, um plugin...), "Mais" fica marcado no menu.
add_filter( 'parent_file', function ( $parent ) {
	global $pagenow;
	if ( 'update-core.php' === $pagenow || isset( ga_admin_stashed()[ $parent ] ) ) {
		return 'ga-more';
	}
	return $parent;
} );

// Para telas com submenu (Configurações › Geral...), o WordPress refaz o pai depois do filtro acima
// e não há gancho antes de imprimir o menu: marca "Mais" logo depois dele.
add_action( 'in_admin_header', function () {
	global $parent_file;
	if ( 'ga-more' === $parent_file || ! isset( ga_admin_stashed()[ $parent_file ] ) ) {
		return;
	}
	echo '<script>(function(){var li=document.getElementById("toplevel_page_ga-more");if(!li){return;}li.classList.remove("wp-not-current-submenu");li.classList.add("current");var a=li.querySelector("a.menu-top");if(a){a.classList.add("current");a.setAttribute("aria-current","page");}})();</script>';
} );

/** URL de um item do menu, com a mesma regra do WordPress (_wp_menu_output). $parent vazio = item de primeiro nível. */
function ga_admin_url( string $slug, string $parent = '' ): string {
	$file = strtok( $slug, '?' );
	$is_plugin_file = fn() => 'index.php' !== $slug && file_exists( WP_PLUGIN_DIR . '/' . $file ) && ! file_exists( ABSPATH . 'wp-admin/' . $file );
	if ( '' === $parent ) {
		return admin_url( get_plugin_page_hook( $slug, 'admin.php' ) || $is_plugin_file() ? 'admin.php?page=' . $slug : $slug );
	}
	if ( ! get_plugin_page_hook( $slug, $parent ) && ! $is_plugin_file() ) {
		return admin_url( $slug );
	}
	$base = file_exists( ABSPATH . 'wp-admin/' . strtok( $parent, '?' ) ) ? $parent : 'admin.php';
	return admin_url( add_query_arg( 'page', $slug, $base ) );
}

/** Ícone de um item do menu: dashicon, imagem (SVG em base64 ou URL) ou o genérico. */
function ga_admin_icon( string $icon ): string {
	if ( str_starts_with( $icon, 'data:image/' ) || preg_match( '#^https?://#', $icon ) ) {
		return '<img src="' . esc_attr( $icon ) . '" alt="">';
	}
	$class = str_starts_with( $icon, 'dashicons-' ) ? $icon : 'dashicons-admin-generic';
	return '<span class="dashicons ' . esc_attr( $class ) . '" aria-hidden="true"></span>';
}

function ga_admin_more_page(): void {
	$cards = [];
	if ( ga_admin_updates() || current_user_can( 'update_core' ) ) {
		$cards[] = [ 'titulo' => 'Atualizações', 'url' => admin_url( 'update-core.php' ), 'numero' => ga_admin_updates(), 'icone' => 'dashicons-update', 'links' => [] ];
	}
	foreach ( ga_admin_stashed() as $slug => $g ) {
		if ( ! current_user_can( $g['cap'] ) ) {
			continue;
		}
		$links = [];
		foreach ( (array) $g['sub'] as $s ) {
			if ( empty( $s[2] ) || ! current_user_can( $s[1] ) ) {
				continue;
			}
			$label = ga_admin_label( $s[0] );
			if ( '' !== $label ) {
				$links[] = [ $label, ga_admin_url( $s[2], $slug ), ga_admin_count( $s[0] ) ];
			}
		}
		$cards[] = [
			'titulo' => $g['titulo'],
			'url'    => $links ? $links[0][1] : ga_admin_url( $slug ),
			'numero' => $g['numero'],
			'icone'  => $g['icone'],
			'links'  => count( $links ) > 1 ? $links : [],
		];
	}
	?>
	<div class="wrap ga-mais">
		<h1>Mais</h1>
		<p class="ga-intro">O resto do WordPress e dos plugins: o que não se usa no dia a dia. Tudo continua funcionando como antes; só saiu do menu para ele ficar curto.</p>
		<div class="ga-mais-grade">
		<?php foreach ( $cards as $c ) : ?>
			<section class="ga-mais-cartao">
				<h2>
					<a href="<?php echo esc_url( $c['url'] ); ?>"><span class="ga-mais-ico"><?php echo ga_admin_icon( $c['icone'] ); // phpcs:ignore WordPress.Security.EscapeOutput -- escapado em ga_admin_icon(). ?></span><?php echo esc_html( $c['titulo'] ); ?></a>
					<?php if ( $c['numero'] ) : ?><span class="ga-mais-num"><?php echo esc_html( number_format_i18n( $c['numero'] ) ); ?></span><?php endif; ?>
				</h2>
				<?php if ( $c['links'] ) : ?>
				<ul>
					<?php foreach ( $c['links'] as [ $label, $url, $n ] ) : ?>
					<li><a href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $label ); ?><?php echo $n ? ' <b>' . esc_html( number_format_i18n( $n ) ) . '</b>' : ''; ?></a></li>
					<?php endforeach; ?>
				</ul>
				<?php endif; ?>
			</section>
		<?php endforeach; ?>
		</div>
	</div>
	<?php
}

/* ---------------------------------------------------------------------------
 * Trilha (Início / Templates / Editar template)
 * ------------------------------------------------------------------------- */

/** Os passos da trilha da tela atual: [rótulo, url]; o último é a tela, sem link. */
function ga_admin_trail(): array {
	global $menu, $parent_file, $pagenow;
	if ( 'index.php' === $pagenow ) {
		return [ [ 'Início', '' ] ];
	}
	$steps  = [];
	$title  = trim( wp_strip_all_tags( (string) get_admin_page_title() ) );
	$parent = (string) $parent_file;
	foreach ( (array) $menu as $item ) {
		if ( '' !== $parent && ( $item[2] ?? '' ) === $parent ) {
			$steps[] = [ ga_admin_label( $item[0] ), ga_admin_url( $parent ) ];
			break;
		}
	}
	if ( 'ga-more' === $parent && ! $steps ) {
		$steps[] = [ 'Mais', admin_url( 'admin.php?page=ga-more' ) ];
	}
	if ( '' !== $title && ( ! $steps || mb_strtolower( $steps[0][0] ) !== mb_strtolower( $title ) ) ) {
		$steps[] = [ $title, '' ];
	} elseif ( $steps ) {
		$steps[ count( $steps ) - 1 ][1] = '';
	}
	array_unshift( $steps, [ 'Início', admin_url() ] );
	return $steps;
}

// Primeira coisa do corpo da tela (antes dos avisos), na mesma linha de "Opções de tela".
add_action( 'admin_notices', function () {
	echo '<nav class="ga-trilha" aria-label="Você está em"><ol>';
	foreach ( ga_admin_trail() as $i => [ $label, $url ] ) {
		$ico = 0 === $i ? '<span class="dashicons dashicons-dashboard" aria-hidden="true"></span>' : '';
		echo '<li>' . ( $url ? '<a href="' . esc_url( $url ) . '">' . $ico . esc_html( $label ) . '</a>' : '<span aria-current="page">' . $ico . esc_html( $label ) . '</span>' ) . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput -- $ico é fixo
	}
	echo '</ol></nav>';
}, -9999 );

/* ---------------------------------------------------------------------------
 * Avisos de plugins
 * ------------------------------------------------------------------------- */

/*
 * Plugins enchem o painel de avisos (pedido de avaliação, promoções, dicas). Aqui eles somem, menos:
 *   - avisos de erro (classe notice-error ou error), que podem ser importantes;
 *   - nas telas do próprio plugin (as configurações do Rank Math mostram os avisos do Rank Math);
 *   - em Plugins e Atualizações.
 * Os avisos do WordPress e do tema continuam. Para ver tudo de novo:
 *   add_filter( 'ga_admin_hide_plugin_notices', '__return_false' );
 */

/** Arquivo onde uma função (ou método) foi escrita, ou '' se não der para saber. */
function ga_admin_callback_file( $cb ): string {
	try {
		if ( is_string( $cb ) && str_contains( $cb, '::' ) ) {
			$cb = explode( '::', $cb, 2 );
		}
		if ( is_array( $cb ) ) {
			$r = new ReflectionMethod( $cb[0], $cb[1] );
		} elseif ( $cb instanceof Closure || is_string( $cb ) ) {
			$r = new ReflectionFunction( $cb );
		} elseif ( is_object( $cb ) && method_exists( $cb, '__invoke' ) ) {
			$r = new ReflectionMethod( $cb, '__invoke' );
		} else {
			return '';
		}
		return wp_normalize_path( (string) $r->getFileName() );
	} catch ( ReflectionException $e ) {
		return '';
	}
}

/** Pasta do plugin (ex.: "seo-by-rank-math") de um arquivo, ou '' se o arquivo não é de plugin. */
function ga_admin_plugin_of( string $file ): string {
	foreach ( [ WP_PLUGIN_DIR, WPMU_PLUGIN_DIR ] as $dir ) {
		$dir = trailingslashit( wp_normalize_path( $dir ) );
		if ( '' !== $file && str_starts_with( $file, $dir ) ) {
			return strtok( substr( $file, strlen( $dir ) ), '/' );
		}
	}
	return '';
}

// Depois que todos os plugins registraram os avisos e antes de eles aparecerem.
add_action( 'in_admin_header', function () {
	global $wp_filter, $pagenow, $hook_suffix;
	if ( ! apply_filters( 'ga_admin_hide_plugin_notices', true ) || in_array( $pagenow, [ 'plugins.php', 'update-core.php', 'plugin-install.php' ], true ) ) {
		return;
	}
	// Tela de um plugin: os avisos dele ficam.
	$own = '';
	if ( $hook_suffix && ! empty( $wp_filter[ $hook_suffix ] ) ) {
		foreach ( $wp_filter[ $hook_suffix ]->callbacks as $cbs ) {
			foreach ( $cbs as $cb ) {
				$own = $own ?: ga_admin_plugin_of( ga_admin_callback_file( $cb['function'] ) );
			}
		}
	}
	foreach ( [ 'admin_notices', 'all_admin_notices', 'network_admin_notices', 'user_admin_notices' ] as $hook ) {
		if ( empty( $wp_filter[ $hook ] ) ) {
			continue;
		}
		foreach ( $wp_filter[ $hook ]->callbacks as $prio => $cbs ) {
			foreach ( $cbs as $id => $cb ) {
				$plugin = ga_admin_plugin_of( ga_admin_callback_file( $cb['function'] ) );
				if ( '' === $plugin || $plugin === $own ) {
					continue;
				}
				$orig = $cb['function'];
				// Roda o aviso e só deixa passar se for de erro.
				$wp_filter[ $hook ]->callbacks[ $prio ][ $id ]['function'] = function ( ...$args ) use ( $orig ) {
					ob_start();
					call_user_func_array( $orig, $args );
					$html = (string) ob_get_clean();
					if ( preg_match( '/class=["\'][^"\']*\b(notice-error|error)\b/', $html ) ) {
						echo $html; // phpcs:ignore WordPress.Security.EscapeOutput -- saída do próprio plugin
					}
				};
			}
		}
	}
}, 999 );
