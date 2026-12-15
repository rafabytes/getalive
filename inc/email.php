<?php
/**
 * E-mail: o envio autenticado (SMTP), o layout do get a live que todo e-mail do site usa e o idioma de cada um.
 *
 * Sem configuração, o WordPress usa o mail() do servidor com o remetente wordpress@<domínio>: o servidor diz
 * "enviado" e a mensagem some ou cai no spam. Para entregar de verdade, crie uma conta de e-mail no domínio e
 * ponha no wp-config.php do servidor (fora do Git):
 *
 *   define( 'GA_SMTP_HOST', 'mail.seudominio.com.br' );
 *   define( 'GA_SMTP_USER', 'nao-responda@seudominio.com.br' );
 *   define( 'GA_SMTP_PASS', 'senha da conta' );
 *   define( 'GA_SMTP_PORT', 465 ); // opcional: 465 (SSL, padrão) ou 587 (TLS)
 *
 * Layout: ga_email_html() monta o e-mail inteiro (topo escuro com o ícone, faixa roxo/vermelho/lime, cartão
 * branco e rodapé) em tabelas com estilo na linha, o que funciona no Gmail, no Outlook e no celular.
 * Os modelos, a tela E-mails (prévia e testes) e os envios automáticos ficam em inc/communication.php.
 * E-mail em texto puro de outro lugar (avisos do WordPress, plugins) ganha o mesmo layout.
 *
 * Idioma: e-mail para a equipe sai em português; para o usuário, no idioma da conta dele (pt, en ou es),
 * com os textos traduzidos em languages/<locale>.l10n.php (ga_email_in_locale).
 */

defined( 'ABSPATH' ) || exit;

/** Cores e fontes do e-mail (as do site: tailwind.config.js). */
const GA_EMAIL_COLOR = [
	'ink'    => '#0e0e12',
	'ink-bg' => '#08080a',
	'muted'  => '#5a5a66',
	'line'   => '#e7e7ee',
	'bg'     => '#ececf1',
	'soft'   => '#f5f4f9',
	'signal' => '#7c3aff',
	'live'   => '#ff3b4e',
	'lime'   => '#d7ff3a',
];
const GA_EMAIL_FONT    = "'Inter Variable',Inter,'Segoe UI',Roboto,Helvetica,Arial,sans-serif";
const GA_EMAIL_DISPLAY = "'Bricolage Grotesque Variable','Inter Variable','Segoe UI',Roboto,Helvetica,Arial,sans-serif";

/* ---------------------------------------------------------------------------
 * Envio autenticado
 * ------------------------------------------------------------------------- */

/** O SMTP está configurado no wp-config.php? */
function ga_smtp(): bool {
	return defined( 'GA_SMTP_HOST' ) && defined( 'GA_SMTP_USER' ) && defined( 'GA_SMTP_PASS' ) && GA_SMTP_HOST && GA_SMTP_USER;
}

function ga_smtp_port(): int {
	return defined( 'GA_SMTP_PORT' ) ? (int) GA_SMTP_PORT : 465;
}

add_action( 'phpmailer_init', function ( $m ) {
	if ( ! ga_smtp() ) {
		return;
	}
	$port = ga_smtp_port();
	$m->isSMTP();
	$m->Host       = GA_SMTP_HOST; // phpcs:ignore WordPress.NamingConventions.ValidVariableName
	$m->Port       = $port; // phpcs:ignore WordPress.NamingConventions.ValidVariableName
	$m->SMTPAuth   = true; // phpcs:ignore WordPress.NamingConventions.ValidVariableName
	$m->SMTPSecure = 465 === $port ? 'ssl' : 'tls'; // phpcs:ignore WordPress.NamingConventions.ValidVariableName
	$m->Username   = GA_SMTP_USER; // phpcs:ignore WordPress.NamingConventions.ValidVariableName
	$m->Password   = GA_SMTP_PASS; // phpcs:ignore WordPress.NamingConventions.ValidVariableName
	$m->Timeout    = 15; // phpcs:ignore WordPress.NamingConventions.ValidVariableName
	// a maioria dos servidores só aceita remetente igual à conta autenticada
	$m->setFrom( GA_SMTP_USER, ga_email_from_name(), true );
} );

// Todo e-mail em HTML leva também a versão em texto: quem lê em texto vê o conteúdo, e os filtros de spam gostam.
add_action( 'phpmailer_init', function ( $m ) {
	if ( 'text/html' === $m->ContentType && '' === (string) $m->AltBody ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName
		$m->AltBody = ga_email_text( $m->Body ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName
	}
}, 20 );

/** Nome do remetente (E-mails › Envios automáticos; padrão: o nome do site). */
function ga_email_from_name(): string {
	$name = trim( (string) ( get_option( 'ga_email', [] )['from_name'] ?? '' ) );
	return '' !== $name ? $name : wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
}
add_filter( 'wp_mail_from_name', fn( $n ) => 'WordPress' === $n ? ga_email_from_name() : $n );

// Guarda a última falha e o último envio aceito, para a tela E-mails e o quadro Saúde do site.
add_action( 'wp_mail_failed', function ( WP_Error $error ) {
	$d = $error->get_error_data();
	update_option( 'ga_email_failure', [
		'quando' => current_time( 'mysql' ),
		'erro'   => $error->get_error_message(),
		'para'   => is_array( $d ) && ! empty( $d['to'] ) ? implode( ', ', (array) $d['to'] ) : '',
	], false );
} );
add_action( 'wp_mail_succeeded', fn() => update_option( 'ga_email_ok', current_time( 'mysql' ), false ) );

/** A última tentativa de e-mail falhou (e não houve envio aceito depois)? Devolve a falha ou null. */
function ga_email_failure(): ?array {
	$f  = get_option( 'ga_email_failure' );
	$ok = (string) get_option( 'ga_email_ok' );
	return is_array( $f ) && $f['quando'] > $ok ? $f : null;
}

/* ---------------------------------------------------------------------------
 * Idioma
 * ------------------------------------------------------------------------- */

/** Carrega os textos do tema num idioma (o português é o texto do código). */
function ga_email_load_domain( string $locale ): void {
	unload_textdomain( 'getalive', true );
	if ( 'pt_BR' !== $locale ) {
		load_textdomain( 'getalive', GA_DIR . "/languages/{$locale}.mo", $locale );
	}
}

/**
 * Roda $fn com o WordPress e os textos do tema em $locale (pt_BR, en_US ou es_ES) e volta ao idioma de antes.
 * O switch_to_locale() não recarrega o domínio do tema (ele é carregado à mão em inc/i18n.php).
 */
function ga_email_in_locale( string $locale, callable $fn ) {
	$locale = in_array( $locale, array_column( GA_LANGS, 'locale' ), true ) ? $locale : 'pt_BR';
	// O domínio do tema é recarregado mesmo sem trocar: quando o próprio WordPress troca o idioma (e-mails de
	// senha e de conta nova), ele descarrega os textos do tema, que não estão na pasta padrão.
	$switched = $locale !== determine_locale() && switch_to_locale( $locale );
	ga_email_load_domain( $locale );
	try {
		return $fn();
	} finally {
		if ( $switched ) {
			restore_previous_locale();
		}
		ga_email_load_domain( determine_locale() );
	}
}

/** O locale (pt_BR, en_US, es_ES) de um usuário. */
function ga_email_user_locale( $user ): string {
	$locale = $user instanceof WP_User ? (string) get_user_meta( $user->ID, 'locale', true ) : '';
	return in_array( $locale, array_column( GA_LANGS, 'locale' ), true ) ? $locale : 'pt_BR';
}

/** Código do idioma (pt, en, es) de um locale. */
function ga_email_lang_code( string $locale ): string {
	foreach ( GA_LANGS as $code => $lang ) {
		if ( $lang['locale'] === $locale ) {
			return $code;
		}
	}
	return GA_LANG_DEFAULT;
}

/** Um endereço do site no idioma do usuário (/en/account/, /es/cuenta/...). */
function ga_email_url( string $url, string $locale ): string {
	$code = ga_email_lang_code( $locale );
	$root = untrailingslashit( set_url_scheme( get_option( 'home' ) ) ) . '/';
	if ( GA_LANG_DEFAULT === $code || ! str_starts_with( $url, $root ) ) {
		return $url;
	}
	return ga_lang_url( $code, substr( $url, strlen( $root ) ) );
}

/* ---------------------------------------------------------------------------
 * Layout
 * ------------------------------------------------------------------------- */

/** Estilo de texto comum (fonte, tamanho, cor). */
function ga_email_font( int $size = 15, string $color = 'ink', string $extra = '' ): string {
	return 'font-family:' . GA_EMAIL_FONT . ';font-size:' . $size . 'px;line-height:1.6;color:' . ( GA_EMAIL_COLOR[ $color ] ?? $color ) . ';' . $extra;
}

/** Parágrafo. $html já vem escapado. */
function ga_email_p( string $html, string $extra = '' ): string {
	return '<p style="margin:0 0 16px;' . ga_email_font( 15, 'ink', $extra ) . '">' . $html . '</p>';
}

/** Subtítulo dentro do cartão. */
function ga_email_h2( string $text ): string {
	return '<h2 style="margin:28px 0 8px;font-family:' . GA_EMAIL_DISPLAY . ';font-size:18px;font-weight:700;line-height:1.25;letter-spacing:-.01em;color:' . GA_EMAIL_COLOR['ink'] . '">' . esc_html( $text ) . '</h2>';
}

/**
 * Botões: lista de [url, texto, estilo]. Estilo 'signal' (a ação principal, roxo) ou 'outline'.
 * Pílulas como no site; cada uma é uma tabela num bloco em linha: lado a lado quando cabem, um embaixo do
 * outro no celular. O fundo fica na célula, para o Outlook respeitar o tamanho.
 */
function ga_email_buttons( array $buttons ): string {
	$h = '';
	foreach ( $buttons as $b ) {
		if ( empty( $b[0] ) ) {
			continue;
		}
		$main = 'outline' !== ( $b[2] ?? 'signal' );
		$h   .= '<div style="display:inline-block;vertical-align:top;margin:0 10px 10px 0"><table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr>'
			. '<td style="border-radius:999px;background:' . ( $main ? GA_EMAIL_COLOR['signal'] : '#ffffff' ) . ';' . ( $main ? '' : 'border:1.5px solid ' . GA_EMAIL_COLOR['line'] . ';' ) . '">'
			. '<a href="' . esc_url( $b[0], [ 'http', 'https', 'mailto' ] ) . '" style="display:inline-block;padding:' . ( $main ? '14px 26px' : '13px 24px' ) . ';' . ga_email_font( 15, $main ? '#ffffff' : 'ink', 'font-weight:600;line-height:1.2;text-decoration:none;border-radius:999px' ) . '">' . esc_html( $b[1] ) . '</a>'
			. '</td></tr></table></div>';
	}
	return $h ? '<div style="margin:24px 0 0;font-size:0;line-height:0">' . $h . '</div>' : '';
}
function ga_email_button( string $url, string $text, string $style = 'signal' ): string {
	return ga_email_buttons( [ [ $url, $text, $style ] ] );
}

/** Tabela de dados: rótulo => valor (o valor já vem escapado; vazio some). */
function ga_email_data( array $rows ): string {
	$h = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:8px 0;border-top:1px solid ' . GA_EMAIL_COLOR['line'] . '">';
	foreach ( $rows as $k => $v ) {
		if ( '' === (string) $v ) {
			continue;
		}
		$h .= '<tr><td valign="top" width="120" style="width:120px;padding:10px 12px 10px 0;border-bottom:1px solid ' . GA_EMAIL_COLOR['line'] . ';' . ga_email_font( 13, 'muted', 'line-height:1.45' ) . '">' . esc_html( $k ) . '</td>'
			. '<td valign="top" style="padding:10px 0;border-bottom:1px solid ' . GA_EMAIL_COLOR['line'] . ';' . ga_email_font( 15, 'ink', 'line-height:1.45;word-break:break-word' ) . '">' . $v . '</td></tr>';
	}
	return $h . '</table>';
}

/** Caixa clara (texto de uma mensagem, passos, links). $html já vem escapado. */
function ga_email_box( string $html, string $extra = '' ): string {
	return '<div style="margin:0 0 16px;padding:16px 18px;border-radius:14px;background:' . GA_EMAIL_COLOR['soft'] . ';' . ga_email_font( 15, 'ink', $extra ) . '">' . $html . '</div>';
}

/** Selo (status) em roxo claro. */
function ga_email_chip( string $text, string $bg = '#efe8ff', string $color = '#4f12c4' ): string {
	return '<span style="display:inline-block;padding:3px 12px;border-radius:999px;background:' . $bg . ';' . ga_email_font( 13, $color, 'font-weight:700;line-height:1.5' ) . '">' . esc_html( $text ) . '</span>';
}

/** Nota no pé do cartão, em cinza, separada por uma linha. */
function ga_email_note( string $html ): string {
	return '<p style="margin:24px 0 0;padding-top:16px;border-top:1px solid ' . GA_EMAIL_COLOR['line'] . ';' . ga_email_font( 13, 'muted', 'line-height:1.55' ) . '">' . $html . '</p>';
}

/** Link no estilo do e-mail. */
function ga_email_link( string $url, string $text = '' ): string {
	// o endereço à mostra pode quebrar em qualquer ponto (cabe no celular); um texto, só entre palavras
	return '<a href="' . esc_url( $url, [ 'http', 'https', 'mailto' ] ) . '" style="color:' . GA_EMAIL_COLOR['signal'] . ';text-decoration:underline' . ( '' === $text ? ';word-break:break-all' : '' ) . '">' . esc_html( '' !== $text ? $text : $url ) . '</a>';
}

/** Lista numerada em passos (1, 2, 3) com o número num círculo roxo. Itens já escapados. */
function ga_email_steps( array $items ): string {
	$h = '<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="margin:0 0 16px">';
	foreach ( array_values( $items ) as $i => $item ) {
		$h .= '<tr><td valign="top" width="40" style="width:40px;padding:6px 0"><div style="width:28px;height:28px;border-radius:50%;background:#efe8ff;text-align:center;' . ga_email_font( 13, '#4f12c4', 'font-weight:700;line-height:28px' ) . '">' . ( $i + 1 ) . '</div></td>'
			. '<td valign="top" style="padding:9px 0 6px;' . ga_email_font( 15, 'ink', 'line-height:1.45' ) . '">' . $item . '</td></tr>';
	}
	return $h . '</table>';
}

/**
 * O e-mail inteiro. $a:
 *   titulo   título grande do cartão
 *   etiqueta texto curto acima do título (em roxo), opcional
 *   previa   a frase que o Gmail mostra ao lado do assunto, opcional
 *   corpo    HTML já montado com os ga_email_*()
 *   rodape   por que a pessoa recebeu este e-mail, opcional
 *   assunto  vira o <title>
 * Textos fixos do layout (rodapé) saem no idioma atual: chame dentro de ga_email_in_locale() para o usuário.
 */
function ga_email_html( array $a ): string {
	$a    = wp_parse_args( $a, [ 'titulo' => '', 'etiqueta' => '', 'previa' => '', 'corpo' => '', 'rodape' => '', 'assunto' => '' ] );
	$c    = GA_EMAIL_COLOR;
	$name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	$site = home_url( '/' );
	$host = preg_replace( '/^www\./', '', (string) wp_parse_url( $site, PHP_URL_HOST ) );
	$icon = get_site_icon_url( 96 ) ?: GA_URI . '/assets/site-icon.png';
	$lang = str_replace( '_', '-', determine_locale() );

	$h  = '<!DOCTYPE html><html lang="' . esc_attr( $lang ) . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
	$h .= '<meta name="color-scheme" content="light"><meta name="supported-color-schemes" content="light"><title>' . esc_html( $a['assunto'] ?: $a['titulo'] ) . '</title>';
	$h .= '<style>' . ga_admin_fonts_css() . 'body{margin:0;padding:0;-webkit-text-size-adjust:100%}a{color:' . $c['signal'] . '}'
		. '@media (max-width:600px){.ga-card{padding:26px 20px 8px!important}.ga-title{font-size:24px!important}.ga-top{padding:18px 20px!important}}</style></head>';
	$h .= '<body style="margin:0;padding:0;background:' . $c['bg'] . '">';
	if ( $a['previa'] ) {
		$h .= '<div style="display:none;max-height:0;max-width:0;overflow:hidden;opacity:0;mso-hide:all">' . esc_html( $a['previa'] ) . str_repeat( '&#8199;&#65279;&#847; ', 40 ) . '</div>';
	}
	$h .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:' . $c['bg'] . '"><tr><td align="center" style="padding:28px 12px 32px">';
	$h .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:580px">';

	// topo escuro: ícone + nome, como o cabeçalho do site
	$h .= '<tr><td class="ga-top" style="padding:20px 28px;background:' . $c['ink-bg'] . ';border-radius:20px 20px 0 0">'
		. '<a href="' . esc_url( $site ) . '" style="text-decoration:none"><table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr>'
		. '<td valign="middle"><img src="' . esc_url( $icon ) . '" width="36" height="36" alt="" style="display:block;width:36px;height:36px;border:0;border-radius:9px"></td>'
		. '<td valign="middle" style="padding-left:12px;font-family:' . GA_EMAIL_DISPLAY . ';font-size:22px;font-weight:600;letter-spacing:-.02em;line-height:1;color:#ffffff">' . esc_html( $name ) . '</td>'
		. '</tr></table></a></td></tr>';
	// faixa de assinatura: roxo, vermelho e lime
	$h .= '<tr><td style="font-size:0;line-height:0"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr>'
		. '<td aria-hidden="true" width="64%" height="5" style="height:5px;background:' . $c['signal'] . ';font-size:0;line-height:0">&nbsp;</td>'
		. '<td aria-hidden="true" width="18%" height="5" style="height:5px;background:' . $c['live'] . ';font-size:0;line-height:0">&nbsp;</td>'
		. '<td aria-hidden="true" width="18%" height="5" style="height:5px;background:' . $c['lime'] . ';font-size:0;line-height:0">&nbsp;</td>'
		. '</tr></table></td></tr>';

	// cartão
	$h .= '<tr><td style="background:#ffffff;border-radius:0 0 20px 20px">';
	$h .= '<div class="ga-card" style="padding:32px 32px 12px">';
	if ( $a['etiqueta'] ) {
		$h .= '<p style="margin:0 0 10px;font-family:\'JetBrains Mono\',ui-monospace,Menlo,Consolas,monospace;font-size:11px;font-weight:500;letter-spacing:.18em;text-transform:uppercase;line-height:1.4;color:' . $c['signal'] . '">' . esc_html( $a['etiqueta'] ) . '</p>';
	}
	if ( $a['titulo'] ) {
		$h .= '<h1 class="ga-title" style="margin:0 0 18px;font-family:' . GA_EMAIL_DISPLAY . ';font-size:28px;font-weight:700;line-height:1.12;letter-spacing:-.025em;color:' . $c['ink'] . '">' . esc_html( $a['titulo'] ) . '</h1>';
	}
	$h .= $a['corpo'];
	$h .= '<div style="height:22px;line-height:22px;font-size:0">&nbsp;</div></div>';
	$h .= '</td></tr>';

	// rodapé
	$h .= '<tr><td align="center" style="padding:22px 16px 0;' . ga_email_font( 12, 'muted', 'line-height:1.6' ) . '">';
	if ( $a['rodape'] ) {
		$h .= esc_html( $a['rodape'] ) . '<br>';
	}
	$h .= '<b style="color:' . $c['ink'] . '">' . esc_html( $name ) . '</b> · ' . esc_html__( 'layouts de live para o OBS Studio', 'getalive' )
		. '<br><a href="' . esc_url( $site ) . '" style="color:' . $c['muted'] . ';text-decoration:underline">' . esc_html( $host ) . '</a>';
	$h .= '</td></tr></table></td></tr></table></body></html>';
	return $h;
}

/** A versão em texto de um e-mail em HTML (links com o endereço entre parênteses). */
function ga_email_text( string $html ): string {
	$t = preg_replace( '#<(head|style|title)\b.*?</\1>#is', '', $html );
	$t = preg_replace( '#<div style="display:none.*?</div>#is', '', $t ); // a prévia escondida
	$t = preg_replace( '#<td aria-hidden="true".*?</td>#is', '', $t ); // faixa de cores
	$t = preg_replace_callback(
		'#<a\b[^>]*href="([^"]+)"[^>]*>(.*?)</a>#is',
		function ( $m ) {
			$url  = preg_replace( '#^mailto:([^?]+).*$#', '$1', html_entity_decode( $m[1], ENT_QUOTES, 'UTF-8' ) );
			$text = trim( wp_strip_all_tags( $m[2] ) );
			return $text === $url || '' === $text ? $url : $text . ' (' . $url . ')';
		},
		$t
	);
	$t = preg_replace( '#<br\s*/?>#i', "\n", $t );
	$t = preg_replace( '#</(p|h1|h2|h3|div|tr|table|li)>#i', "\n\n", $t );
	$t = preg_replace( '#</td>#i', '  ', $t );
	$t = html_entity_decode( wp_strip_all_tags( $t ), ENT_QUOTES, 'UTF-8' );
	$t = preg_replace( "/[ \t\x{00A0}\x{2007}\x{FEFF}\x{034F}]+/u", ' ', $t );
	$t = preg_replace( "/ *\n */", "\n", $t );
	return trim( preg_replace( "/\n{3,}/", "\n\n", $t ) );
}

/**
 * Manda um e-mail com o layout. $a são as chaves de ga_email_html() mais:
 *   assunto   o assunto
 *   responder e-mail (ou "Nome <e-mail>") para o "Responder", opcional
 * Devolve se o servidor aceitou.
 */
function ga_email_send( string $to, array $a, array $headers = [] ): bool {
	if ( ! $to ) {
		return false;
	}
	if ( ! empty( $a['responder'] ) ) {
		$headers[] = 'Reply-To: ' . $a['responder'];
	}
	$headers[] = 'Content-Type: text/html; charset=UTF-8';
	return wp_mail( $to, $a['assunto'], ga_email_html( $a ), $headers );
}

/* ---------------------------------------------------------------------------
 * E-mail em texto de outros lugares (WordPress, plugins)
 * ------------------------------------------------------------------------- */

/** Texto puro → corpo do layout: parágrafos, quebras e links clicáveis. */
function ga_email_from_text( string $text ): string {
	$text = preg_replace( '#<(https?://[^>\s]+)>#', '$1', str_replace( "\r\n", "\n", $text ) );
	$h    = '';
	foreach ( preg_split( "/\n\s*\n/", trim( $text ) ) as $par ) {
		$h .= ga_email_p( make_clickable( nl2br( esc_html( trim( $par ) ), false ) ), 'word-break:break-word' );
	}
	return $h;
}

// Avisos do WordPress e de plugins que saem em texto puro ganham o layout, no idioma de quem recebe.
// Quem já manda HTML fica como está.
add_filter( 'wp_mail', function ( $m ) {
	$head = is_array( $m['headers'] ) ? implode( "\n", $m['headers'] ) : (string) $m['headers'];
	if ( stripos( $head, 'content-type' ) !== false || preg_match( '#<(html|body|div|p|table|br|a)\b#i', (string) $m['message'] ) ) {
		return $m;
	}
	if ( 'text/plain' !== apply_filters( 'wp_mail_content_type', 'text/plain' ) ) {
		return $m;
	}
	$subject = trim( preg_replace( '/^\[[^\]]*\]\s*/', '', wp_specialchars_decode( (string) $m['subject'] ) ) );
	$to      = is_array( $m['to'] ) ? ( 1 === count( $m['to'] ) ? reset( $m['to'] ) : '' ) : ( str_contains( (string) $m['to'], ',' ) ? '' : (string) $m['to'] );
	$user    = $to ? get_user_by( 'email', trim( preg_replace( '/^.*<([^>]+)>.*$/', '$1', $to ) ) ) : null;
	$locale  = $user && ! ga_is_team( $user ) ? ga_email_user_locale( $user ) : 'pt_BR';
	$body    = ga_email_from_text( (string) $m['message'] );

	$m['message'] = ga_email_in_locale( $locale, fn() => ga_email_html( [ 'assunto' => $subject, 'titulo' => $subject, 'corpo' => $body ] ) );
	if ( is_array( $m['headers'] ) ) {
		$m['headers'][] = 'Content-Type: text/html; charset=UTF-8';
	} else {
		$m['headers'] = trim( $head . "\nContent-Type: text/html; charset=UTF-8" );
	}
	return $m;
}, 99 );
