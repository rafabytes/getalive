<?php
/**
 * Entrar com a Twitch (OAuth 2 / OpenID Connect, fluxo de código).
 *
 * O botão leva para /auth/twitch, que guarda um "state" (transient + cookie do navegador,
 * contra login forjado) e manda para a Twitch. A Twitch volta em /auth/twitch/callback com
 * um código, que o servidor troca pelo token usando o Client Secret. O perfil (e-mail
 * verificado, nome e foto) é lido direto da Twitch: nada que vem do navegador é confiado.
 *
 * O endereço de retorno é fixo (sem o prefixo de idioma), porque a Twitch só aceita os
 * endereços cadastrados no aplicativo. O idioma e o destino ficam guardados com o state.
 *
 * Quem já está logado pode conectar a Twitch em Minha conta › Perfil (modo "link"): aí a Twitch
 * é vinculada à conta aberta, com qualquer e-mail. Em todo login ou vínculo guardamos o ID
 * (ga_twitch_sub), o username (ga_twitch_login) e a foto (ga_twitch_picture).
 */

defined( 'ABSPATH' ) || exit;

const GA_TWITCH_STATE_COOKIE = 'ga_twitch_state';

function ga_twitch_enabled(): bool {
	return (bool) ( ga_option( 'twitch_client_id' ) && ga_option( 'twitch_client_secret' ) );
}

/** Rota da API sem o prefixo de idioma: a mesma em qualquer idioma do site. */
function ga_twitch_route_url( string $route ): string {
	return untrailingslashit( get_option( 'home' ) ) . '/' . rest_get_url_prefix() . '/getalive/v1/' . $route;
}

/** "OAuth Redirect URL" que precisa estar cadastrada no aplicativo da Twitch. */
function ga_twitch_redirect_uri(): string {
	return ga_twitch_route_url( 'auth/twitch/callback' );
}

/** Para onde o botão leva (o React acrescenta redirect_to e back). */
function ga_twitch_start_url(): string {
	return ga_twitch_enabled() ? add_query_arg( 'lang', ga_lang(), ga_twitch_route_url( 'auth/twitch' ) ) : '';
}

/** "Conectar a Twitch" de quem já está logado: volta para Minha conta › Perfil. */
function ga_twitch_link_url(): string {
	if ( ! ga_twitch_enabled() || ! is_user_logged_in() ) {
		return '';
	}
	$back = ga_account_tab_url( 'perfil' );
	return add_query_arg( array_map( 'rawurlencode', [
		'modo'        => 'link',
		'lang'        => ga_lang(),
		'back'        => $back,
		'redirect_to' => $back,
		'_wpnonce'    => wp_create_nonce( 'wp_rest' ), // a API só reconhece quem está logado com o nonce
	] ), ga_twitch_route_url( 'auth/twitch' ) );
}

/** Username da Twitch vinculado à conta ('' se não tem). */
function ga_twitch_login( int $user_id ): string {
	return (string) get_user_meta( $user_id, 'ga_twitch_login', true );
}

/** Mensagem de cada erro que volta para a tela de login em ?twitch_erro=. */
function ga_twitch_error_message( string $code ): string {
	return match ( $code ) {
		'cancelado' => __( 'Login com a Twitch cancelado.', 'getalive' ),
		'expirou'   => __( 'O login com a Twitch demorou demais. Tente de novo.', 'getalive' ),
		'email'     => __( 'Sua conta da Twitch precisa ter um e-mail verificado.', 'getalive' ),
		'fechado'   => __( 'Os cadastros estão fechados no momento.', 'getalive' ),
		'limite'    => __( 'Muitas tentativas. Espere alguns minutos.', 'getalive' ),
		'off'       => __( 'O login com a Twitch não está configurado.', 'getalive' ),
		'outra'     => __( 'Essa conta da Twitch já está conectada a outra conta do site.', 'getalive' ),
		'sessao'    => __( 'Entre na sua conta antes de conectar a Twitch.', 'getalive' ),
		''          => '',
		default     => __( 'Não conseguimos confirmar seu login com a Twitch. Tente de novo.', 'getalive' ),
	};
}

add_action( 'rest_api_init', function () {
	register_rest_route( 'getalive/v1', '/auth/twitch', [
		'methods'             => 'GET',
		'permission_callback' => '__return_true',
		'callback'            => 'ga_rest_twitch_start',
	] );
	register_rest_route( 'getalive/v1', '/auth/twitch/callback', [
		'methods'             => 'GET',
		'permission_callback' => '__return_true',
		'callback'            => 'ga_rest_twitch_callback',
	] );
	register_rest_route( 'getalive/v1', '/account/twitch-unlink', [
		'methods'             => 'POST',
		'permission_callback' => fn() => is_user_logged_in(),
		'callback'            => 'ga_rest_twitch_unlink',
	] );
} );

function ga_twitch_go( string $url ): WP_REST_Response {
	$res = new WP_REST_Response( null, 302 );
	$res->header( 'Location', $url );
	$res->header( 'Cache-Control', 'no-store' );
	return $res;
}

/** Volta para a tela de login (no idioma de onde a pessoa veio) com o código do erro. */
function ga_twitch_back( string $back, string $code ): WP_REST_Response {
	$back = wp_validate_redirect( $back, ga_page_url( 'login' ) );
	return ga_twitch_go( add_query_arg( 'twitch_erro', $code, remove_query_arg( 'twitch_erro', $back ) ) );
}

function ga_twitch_cookie( string $value, int $expires ): void {
	setcookie( GA_TWITCH_STATE_COOKIE, $value, [
		'expires'  => $expires,
		'path'     => COOKIEPATH ?: '/',
		'domain'   => COOKIE_DOMAIN ?: '',
		'secure'   => is_ssl(),
		'httponly' => true,
		'samesite' => 'Lax',
	] );
}

function ga_rest_twitch_start( WP_REST_Request $req ): WP_REST_Response {
	$back = (string) $req->get_param( 'back' );
	if ( ! ga_twitch_enabled() ) {
		return ga_twitch_back( $back, 'off' );
	}
	if ( ! ga_rate_limit( 'twitch', 20, 15 * MINUTE_IN_SECONDS ) ) {
		return ga_twitch_back( $back, 'limite' );
	}

	// Conectar à conta aberta: só com a sessão confirmada pelo nonce (senão a API vê um visitante).
	$link = 'link' === $req->get_param( 'modo' );
	if ( $link && ! is_user_logged_in() ) {
		return ga_twitch_back( $back, 'sessao' );
	}

	$lang  = (string) $req->get_param( 'lang' );
	$state = wp_generate_password( 40, false );
	set_transient( 'ga_twitch_' . $state, [
		'redirect' => ga_safe_redirect_target( (string) $req->get_param( 'redirect_to' ) ),
		'back'     => wp_validate_redirect( $back, ga_page_url( 'login' ) ),
		'lang'     => isset( GA_LANGS[ $lang ] ) ? $lang : GA_LANG_DEFAULT,
		'link'     => $link ? get_current_user_id() : 0,
	], 15 * MINUTE_IN_SECONDS );
	ga_twitch_cookie( $state, time() + 15 * MINUTE_IN_SECONDS );

	return ga_twitch_go( add_query_arg( array_map( 'rawurlencode', [
		'client_id'     => ga_option( 'twitch_client_id' ),
		'redirect_uri'  => ga_twitch_redirect_uri(),
		'response_type' => 'code',
		'scope'         => 'openid user:read:email',
		'state'         => $state,
		'claims'        => wp_json_encode( [ 'userinfo' => [ 'email' => null, 'email_verified' => null, 'picture' => null, 'preferred_username' => null ] ] ),
	] ), 'https://id.twitch.tv/oauth2/authorize' ) );
}

function ga_rest_twitch_callback( WP_REST_Request $req ): WP_REST_Response {
	$state  = (string) $req->get_param( 'state' );
	$cookie = (string) ( $_COOKIE[ GA_TWITCH_STATE_COOKIE ] ?? '' );
	$saved  = '' !== $state ? get_transient( 'ga_twitch_' . $state ) : false;
	ga_twitch_cookie( '', time() - HOUR_IN_SECONDS );

	// Sem state válido deste navegador: link velho, aba trocada ou tentativa de login forjado.
	if ( ! is_array( $saved ) || '' === $cookie || ! hash_equals( $state, $cookie ) ) {
		return ga_twitch_back( ga_page_url( 'login' ), 'expirou' );
	}
	delete_transient( 'ga_twitch_' . $state );
	$GLOBALS['ga_lang'] = $saved['lang']; // a conta nova nasce no idioma em que a pessoa estava

	// O WordPress apaga $_GET['error'] (query var reservada dele): lê direto da query string.
	parse_str( (string) ( $_SERVER['QUERY_STRING'] ?? '' ), $query );
	$error = (string) ( $query['error'] ?? $req->get_param( 'error' ) ?? '' );
	if ( '' !== $error || '' === (string) $req->get_param( 'code' ) ) {
		return ga_twitch_back( $saved['back'], 'access_denied' === $error ? 'cancelado' : 'falhou' );
	}

	if ( ! empty( $saved['link'] ) ) {
		$result = ga_twitch_link( (int) $saved['link'], (string) $req->get_param( 'code' ) );
		if ( is_wp_error( $result ) ) {
			return ga_twitch_back( $saved['back'], $result->get_error_code() );
		}
		return ga_twitch_go( add_query_arg( 'twitch', 'conectada', remove_query_arg( 'twitch_erro', $saved['back'] ) ) );
	}

	$result = ga_twitch_sign_in( (string) $req->get_param( 'code' ) );
	if ( is_wp_error( $result ) ) {
		return ga_twitch_back( $saved['back'], $result->get_error_code() );
	}
	return ga_twitch_go( $saved['redirect'] );
}

/**
 * Troca o código pelo token e lê o perfil. 'email' só vem preenchido se a Twitch diz que está verificado.
 *
 * @return array{sub:string,email:string,name:string,picture:string}|WP_Error
 */
function ga_twitch_profile( string $code ) {
	if ( ! ga_twitch_enabled() ) {
		return new WP_Error( 'off', 'Twitch não configurada.' );
	}
	if ( '' === $code ) {
		return new WP_Error( 'falhou', 'Sem código.' );
	}

	$res = wp_remote_post( 'https://id.twitch.tv/oauth2/token', [
		'timeout' => 10,
		'body'    => [
			'client_id'     => ga_option( 'twitch_client_id' ),
			'client_secret' => ga_option( 'twitch_client_secret' ),
			'code'          => $code,
			'grant_type'    => 'authorization_code',
			'redirect_uri'  => ga_twitch_redirect_uri(),
		],
	] );
	$token = is_wp_error( $res ) ? '' : (string) ( json_decode( wp_remote_retrieve_body( $res ), true )['access_token'] ?? '' );
	if ( '' === $token ) {
		return new WP_Error( 'falhou', 'Troca do código falhou.' );
	}

	$res = wp_remote_get( 'https://id.twitch.tv/oauth2/userinfo', [
		'timeout' => 10,
		'headers' => [ 'Authorization' => 'Bearer ' . $token ],
	] );

	// O token só serve para ler o perfil: devolve logo em seguida.
	wp_remote_post( 'https://id.twitch.tv/oauth2/revoke', [
		'timeout'  => 3,
		'blocking' => false,
		'body'     => [ 'client_id' => ga_option( 'twitch_client_id' ), 'token' => $token ],
	] );

	if ( is_wp_error( $res ) || 200 !== wp_remote_retrieve_response_code( $res ) ) {
		return new WP_Error( 'falhou', 'Perfil da Twitch indisponível.' );
	}
	$profile = json_decode( wp_remote_retrieve_body( $res ), true );

	if ( empty( $profile['sub'] ) ) {
		return new WP_Error( 'falhou', 'Perfil sem ID.' );
	}

	return [
		'sub'     => (string) $profile['sub'],
		'email'   => empty( $profile['email_verified'] ) ? '' : sanitize_email( $profile['email'] ?? '' ),
		'name'    => sanitize_text_field( $profile['preferred_username'] ?? '' ),
		'picture' => esc_url_raw( $profile['picture'] ?? '' ),
	];
}

/**
 * Encontra (pelo ID da Twitch ou e-mail) ou cria o usuário e faz login.
 *
 * @return array{user_id:int,created:bool}|WP_Error
 */
function ga_twitch_sign_in( string $code ) {
	$profile = ga_twitch_profile( $code );
	if ( is_wp_error( $profile ) ) {
		return $profile;
	}
	if ( '' === $profile['email'] ) {
		return new WP_Error( 'email', 'E-mail não verificado.' );
	}

	$users   = get_users( [ 'meta_key' => 'ga_twitch_sub', 'meta_value' => $profile['sub'], 'number' => 1, 'fields' => 'ID' ] );
	$user_id = $users ? (int) $users[0] : (int) email_exists( $profile['email'] );
	$created = false;

	if ( ! $user_id ) {
		if ( ! ga_registration_open() ) {
			return new WP_Error( 'fechado', 'Cadastros fechados.' );
		}
		$name = mb_strlen( $profile['name'] ) >= 2 ? $profile['name'] : ucfirst( strstr( $profile['email'], '@', true ) );
		// Senha aleatória: a conta entra pela Twitch, e pode definir uma senha depois.
		$user_id = ga_register_user( $name, $profile['email'], wp_generate_password( 32, true, true ), [ 'source' => 'twitch' ] );
		if ( is_wp_error( $user_id ) ) {
			return new WP_Error( 'falhou', $user_id->get_error_message() );
		}
		update_user_meta( $user_id, 'ga_password_unset', 1 );
		$created = true;
	}

	ga_twitch_save( $user_id, $profile );
	ga_login_as( $user_id );
	return [ 'user_id' => $user_id, 'created' => $created ];
}

/** Guarda ID, username e foto da Twitch na conta. */
function ga_twitch_save( int $user_id, array $profile ): void {
	update_user_meta( $user_id, 'ga_twitch_sub', $profile['sub'] );
	if ( $profile['name'] ) {
		update_user_meta( $user_id, 'ga_twitch_login', $profile['name'] );
	}
	if ( $profile['picture'] ) {
		update_user_meta( $user_id, 'ga_twitch_picture', $profile['picture'] );
	}
}

/**
 * Conecta a Twitch à conta que já está aberta (Minha conta › Perfil), com qualquer e-mail.
 *
 * @return true|WP_Error
 */
function ga_twitch_link( int $user_id, string $code ) {
	if ( ! get_userdata( $user_id ) ) {
		return new WP_Error( 'sessao', 'Conta não existe.' );
	}
	$profile = ga_twitch_profile( $code );
	if ( is_wp_error( $profile ) ) {
		return $profile;
	}
	$owner = get_users( [ 'meta_key' => 'ga_twitch_sub', 'meta_value' => $profile['sub'], 'number' => 1, 'fields' => 'ID' ] );
	if ( $owner && (int) $owner[0] !== $user_id ) {
		return new WP_Error( 'outra', 'Twitch já vinculada a outra conta.' );
	}
	ga_twitch_save( $user_id, $profile );
	return true;
}

/** A conta tem outro jeito de entrar além da Twitch (senha própria ou Google)? */
function ga_twitch_can_unlink( int $user_id ): bool {
	return ! get_user_meta( $user_id, 'ga_password_unset', true ) || (bool) get_user_meta( $user_id, 'ga_google_sub', true );
}

function ga_rest_twitch_unlink() {
	$user_id = get_current_user_id();
	if ( ! ga_twitch_can_unlink( $user_id ) ) {
		return ga_rest_fail( 'twitch_only', __( 'Sua conta só entra pela Twitch. Crie uma senha antes de desconectar.', 'getalive' ), 400 );
	}
	foreach ( [ 'ga_twitch_sub', 'ga_twitch_login', 'ga_twitch_picture' ] as $key ) {
		delete_user_meta( $user_id, $key );
	}
	return [ 'ok' => true, 'message' => __( 'Twitch desconectada.', 'getalive' ) ];
}
