<?php
/**
 * Entrar com o Google (Google Identity Services, fluxo de token no navegador).
 *
 * O navegador recebe um access token pelo popup do Google e o envia para a API.
 * Aqui o token é validado (aud = nosso Client ID) e os dados do perfil são lidos
 * direto do Google, então nada que vem do navegador é confiado sem checagem.
 */

defined( 'ABSPATH' ) || exit;

/**
 * @return array{sub:string,email:string,name:string,picture:string}|WP_Error
 */
function ga_google_profile( string $access_token ) {
	$client_id = ga_option( 'google_client_id' );
	if ( ! $client_id ) {
		return new WP_Error( 'google_off', __( 'O login com Google não está configurado.', 'getalive' ) );
	}

	$info = wp_remote_get( 'https://oauth2.googleapis.com/tokeninfo?access_token=' . rawurlencode( $access_token ), [ 'timeout' => 10 ] );
	if ( is_wp_error( $info ) || 200 !== wp_remote_retrieve_response_code( $info ) ) {
		return new WP_Error( 'google_token', __( 'Não conseguimos confirmar seu login com o Google. Tente de novo.', 'getalive' ) );
	}
	$info = json_decode( wp_remote_retrieve_body( $info ), true );
	if ( ( $info['aud'] ?? '' ) !== $client_id && ( $info['azp'] ?? '' ) !== $client_id ) {
		return new WP_Error( 'google_aud', __( 'Esse login do Google não pertence a este site.', 'getalive' ) );
	}

	$res = wp_remote_get( 'https://openidconnect.googleapis.com/v1/userinfo', [
		'timeout' => 10,
		'headers' => [ 'Authorization' => 'Bearer ' . $access_token ],
	] );
	if ( is_wp_error( $res ) || 200 !== wp_remote_retrieve_response_code( $res ) ) {
		return new WP_Error( 'google_profile', __( 'Não conseguimos ler seu perfil do Google.', 'getalive' ) );
	}
	$profile = json_decode( wp_remote_retrieve_body( $res ), true );

	if ( empty( $profile['email'] ) || empty( $profile['email_verified'] ) ) {
		return new WP_Error( 'google_email', __( 'Sua conta Google precisa ter um e-mail verificado.', 'getalive' ) );
	}

	return [
		'sub'     => (string) $profile['sub'],
		'email'   => sanitize_email( $profile['email'] ),
		'name'    => sanitize_text_field( $profile['name'] ?? trim( ( $profile['given_name'] ?? '' ) . ' ' . ( $profile['family_name'] ?? '' ) ) ),
		'picture' => esc_url_raw( $profile['picture'] ?? '' ),
	];
}

/**
 * Encontra (pelo ID do Google ou e-mail) ou cria o usuário e faz login.
 *
 * @return array{user_id:int,created:bool}|WP_Error
 */
function ga_google_sign_in( string $access_token ) {
	$profile = ga_google_profile( $access_token );
	if ( is_wp_error( $profile ) ) {
		return $profile;
	}

	$users   = get_users( [ 'meta_key' => 'ga_google_sub', 'meta_value' => $profile['sub'], 'number' => 1, 'fields' => 'ID' ] );
	$user_id = $users ? (int) $users[0] : (int) email_exists( $profile['email'] );
	$created = false;

	if ( ! $user_id ) {
		if ( ! ga_registration_open() ) {
			return new WP_Error( 'closed', __( 'Os cadastros estão fechados no momento.', 'getalive' ) );
		}
		$name = $profile['name'] ?: ucfirst( strstr( $profile['email'], '@', true ) );
		// Senha aleatória: a conta entra pelo Google, e pode definir uma senha depois.
		$user_id = ga_register_user( $name, $profile['email'], wp_generate_password( 32, true, true ), [ 'source' => 'google' ] );
		if ( is_wp_error( $user_id ) ) {
			return $user_id;
		}
		update_user_meta( $user_id, 'ga_password_unset', 1 );
		$created = true;
	}

	ga_google_save( $user_id, $profile );

	// Conta antiga sem nome: completa com o nome do Google.
	$user = get_userdata( $user_id );
	if ( ! $user->first_name && $profile['name'] ) {
		$parts = explode( ' ', $profile['name'], 2 );
		wp_update_user( [ 'ID' => $user_id, 'first_name' => $parts[0], 'last_name' => $parts[1] ?? '', 'display_name' => $profile['name'] ] );
	}

	ga_login_as( $user_id );
	return [ 'user_id' => $user_id, 'created' => $created ];
}

/** Guarda ID, e-mail e foto do Google na conta. */
function ga_google_save( int $user_id, array $profile ): void {
	update_user_meta( $user_id, 'ga_google_sub', $profile['sub'] );
	update_user_meta( $user_id, 'ga_google_email', $profile['email'] );
	if ( $profile['picture'] ) {
		update_user_meta( $user_id, 'ga_google_picture', $profile['picture'] );
	}
}

/*
 * Conectar o Google à conta aberta (Minha conta › Perfil): o popup entrega o token,
 * a API confere com o Google e vincula, com qualquer e-mail.
 */
add_action( 'rest_api_init', function () {
	register_rest_route( 'getalive/v1', '/account/google-link', [
		'methods'             => 'POST',
		'permission_callback' => fn() => is_user_logged_in(),
		'callback'            => 'ga_rest_google_link',
	] );
} );

function ga_rest_google_link( WP_REST_Request $req ) {
	if ( ! ga_rate_limit( 'google', 20, 15 * MINUTE_IN_SECONDS ) ) {
		return ga_rest_fail( 'throttled', __( 'Muitas tentativas. Espere alguns minutos.', 'getalive' ), 429 );
	}
	$profile = ga_google_profile( (string) $req->get_param( 'access_token' ) );
	if ( is_wp_error( $profile ) ) {
		return ga_rest_error( $profile, 401 );
	}
	$user_id = get_current_user_id();
	$owner   = get_users( [ 'meta_key' => 'ga_google_sub', 'meta_value' => $profile['sub'], 'number' => 1, 'fields' => 'ID' ] );
	if ( $owner && (int) $owner[0] !== $user_id ) {
		return ga_rest_fail( 'google_other', __( 'Essa conta do Google já está conectada a outra conta do site.', 'getalive' ), 409 );
	}
	ga_google_save( $user_id, $profile );
	return [ 'ok' => true, 'message' => __( 'Google conectado à sua conta.', 'getalive' ) ];
}
