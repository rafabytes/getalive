<?php
/**
 * getAlive (item próprio no menu do painel): acesso com Google e Twitch, contato, redes, scripts e venda.
 * Os envios de e-mail ficam na tela E-mails (inc/communication.php).
 */

defined( 'ABSPATH' ) || exit;

function ga_settings_fields(): array {
	return [
		'google_client_id'  => [ 'Google Client ID', 'text', 'ID do cliente OAuth (tipo "Aplicativo da Web") criado no Google Cloud Console. Em "Origens JavaScript autorizadas", adicione ' . home_url() . '. Vazio = botão do Google escondido.' ],
		'twitch_client_id'     => [ 'Twitch Client ID', 'text', 'Do aplicativo criado em dev.twitch.tv/console (categoria "Website Integration"). Em "OAuth Redirect URLs", cadastre ' . ga_twitch_redirect_uri() ],
		'twitch_client_secret' => [ 'Twitch Client Secret', 'password', 'Gerado no mesmo aplicativo ("New Secret"). Sem o ID e o segredo, o botão da Twitch fica escondido.' ],
		'contact_email'     => [ 'E-mail de contato', 'email', 'Aparece na Política de Privacidade como canal do titular de dados.' ],
		'request_email'     => [ 'E-mail dos avisos da equipe', 'email', 'Recebe os avisos de solicitação nova e de cadastro novo. Vazio = e-mail de contato.' ],
		'social_instagram'  => [ 'Instagram', 'url', '' ],
		'social_x'          => [ 'X (Twitter)', 'url', '' ],
		'social_youtube'    => [ 'YouTube', 'url', '' ],
		'social_twitch'     => [ 'Twitch', 'url', '' ],
		'social_discord'    => [ 'Discord', 'url', '' ],
		'social_tiktok'     => [ 'TikTok', 'url', '' ],
		'scripts_analytics' => [ 'Scripts de estatística', 'code', 'Ex.: Google Analytics. Só rodam depois que o visitante aceitar "Estatísticas".' ],
		'scripts_marketing' => [ 'Scripts de marketing', 'code', 'Ex.: Meta Pixel. Só rodam depois que o visitante aceitar "Marketing".' ],
		'premium_enabled'   => [ 'Venda de templates', 'checkbox', 'Publica os templates marcados como pagos e libera a compra pelo WooCommerce. Exige o WooCommerce ativo.' ],
	];
}

add_action( 'admin_menu', function () {
	add_menu_page( 'getAlive', 'getAlive', 'manage_options', 'getalive', 'ga_settings_page', 'dashicons-ga-mark', 80 );
} );

// O endereço antigo (Configurações → getAlive) continua funcionando.
add_action( 'admin_init', function () {
	global $pagenow;
	if ( 'options-general.php' === $pagenow && 'getalive' === ( $_GET['page'] ?? '' ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		wp_safe_redirect( admin_url( 'admin.php?page=getalive' ) );
		exit;
	}
} );

add_action( 'admin_init', function () {
	register_setting( 'getalive', 'ga_settings', [
		'type'              => 'array',
		'sanitize_callback' => 'ga_sanitize_settings',
		'default'           => [],
	] );
} );

function ga_sanitize_settings( $input ): array {
	$out = [];
	foreach ( ga_settings_fields() as $key => [ , $type ] ) {
		$value = $input[ $key ] ?? '';
		switch ( $type ) {
			case 'email':
				$out[ $key ] = sanitize_email( $value );
				break;
			case 'url':
				$out[ $key ] = esc_url_raw( $value );
				break;
			case 'checkbox':
				$out[ $key ] = empty( $value ) ? '' : '1';
				break;
			case 'code':
				// Só administradores com unfiltered_html podem gravar scripts.
				$out[ $key ] = current_user_can( 'unfiltered_html' ) ? trim( (string) $value ) : ga_option( $key );
				break;
			default:
				$out[ $key ] = sanitize_text_field( $value );
		}
	}
	return $out;
}

/** Seções da página: título, descrição, ícone e campos. */
function ga_settings_sections(): array {
	return [
		'acesso'  => [ 'Entrar com Google e Twitch', 'Os botões "Continuar com o Google" e "Continuar com a Twitch" no login e no cadastro.', 'dashicons-admin-network', [ 'google_client_id', 'twitch_client_id', 'twitch_client_secret' ] ],
		'contato' => [ 'Contato e avisos', 'Para onde vão os avisos da equipe e o contato da Política de Privacidade.', 'dashicons-email-alt', [ 'contact_email', 'request_email' ] ],
		'redes'   => [ 'Redes sociais', 'Aparecem no rodapé do site. Em branco, o ícone some.', 'dashicons-share', [ 'social_instagram', 'social_x', 'social_youtube', 'social_twitch', 'social_discord', 'social_tiktok' ] ],
		'scripts' => [ 'Scripts (LGPD)', 'Códigos de terceiros, bloqueados até o visitante aceitar os cookies da categoria.', 'dashicons-shield', [ 'scripts_analytics', 'scripts_marketing' ] ],
		'venda'   => [ 'Venda de templates', 'Preparado e desligado: templates pagos pelo WooCommerce.', 'dashicons-cart', [ 'premium_enabled' ] ],
	];
}

function ga_settings_page(): void {
	$wc     = class_exists( 'WooCommerce' );
	$fields = ga_settings_fields();
	?>
	<div class="wrap ga-cfg">
		<h1 class="wp-heading-inline">getAlive</h1>
		<hr class="wp-header-end">
		<p class="ga-intro">Ajustes do site. Os e-mails (modelos, testes e o que sai sozinho) ficam em <a href="<?php echo esc_url( admin_url( 'admin.php?page=ga-emails' ) ); ?>">E-mails</a>; textos da página inicial, em <a href="<?php echo esc_url( admin_url( 'customize.php' ) ); ?>">Personalizar</a>.</p>
		<?php settings_errors(); ?>
		<form method="post" action="options.php">
			<?php settings_fields( 'getalive' ); ?>
			<div class="ga-cfg-grade">
				<?php foreach ( ga_settings_sections() as $sec => [ $title, $desc, $icon, $keys ] ) : ?>
					<section class="ga-cfg-sec" id="ga-cfg-<?php echo esc_attr( $sec ); ?>">
						<div class="ga-cfg-sec-cab">
							<span class="ga-mais-ico"><span class="dashicons <?php echo esc_attr( $icon ); ?>" aria-hidden="true"></span></span>
							<div><h2><?php echo esc_html( $title ); ?></h2><p><?php echo esc_html( $desc ); ?></p></div>
						</div>
						<div class="ga-cfg-campos">
							<?php foreach ( $keys as $key ) : ?>
								<?php
								[ $label, $type, $help ] = $fields[ $key ];
								$value = ga_option( $key );
								$name  = "ga_settings[{$key}]";
								$id    = 'ga-' . $key;
								?>
								<div class="ga-cfg-campo">
									<?php if ( 'checkbox' === $type ) : ?>
										<label class="ga-chave"><input type="checkbox" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" value="1" <?php checked( $value, '1' ); ?> <?php disabled( ! $wc && 'premium_enabled' === $key ); ?>><span><?php echo esc_html( $label ); ?></span></label>
										<?php if ( 'premium_enabled' === $key && ! $wc ) : ?>
											<input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $value ); ?>">
											<p class="description"><?php echo ga_admin_badge( 'mudo', 'WooCommerce não está ativo' ); // phpcs:ignore WordPress.Security.EscapeOutput ?></p>
										<?php endif; ?>
									<?php else : ?>
										<label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label>
										<?php if ( 'code' === $type ) : ?>
											<textarea id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" rows="5" class="large-text code" spellcheck="false"><?php echo esc_textarea( $value ); ?></textarea>
										<?php else : ?>
											<input type="<?php echo esc_attr( $type ); ?>" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $value ); ?>"<?php echo 'url' === $type ? ' placeholder="https://"' : ''; ?><?php echo 'password' === $type ? ' autocomplete="new-password" spellcheck="false"' : ''; ?>>
										<?php endif; ?>
									<?php endif; ?>
									<?php if ( $help ) : ?><p class="description"><?php echo esc_html( $help ); ?></p><?php endif; ?>
								</div>
							<?php endforeach; ?>
							<?php if ( 'acesso' === $sec ) : ?>
								<p class="description"><?php echo ga_option( 'google_client_id' ) ? ga_admin_badge( 'ok', 'Botão do Google ligado' ) : ga_admin_badge( 'mudo', 'Botão do Google escondido' ); // phpcs:ignore WordPress.Security.EscapeOutput ?> <?php echo ga_twitch_enabled() ? ga_admin_badge( 'ok', 'Botão da Twitch ligado' ) : ga_admin_badge( 'mudo', 'Botão da Twitch escondido' ); // phpcs:ignore WordPress.Security.EscapeOutput ?></p>
							<?php endif; ?>
						</div>
					</section>
				<?php endforeach; ?>
			</div>
			<div class="ga-cfg-rodape">
				<?php submit_button( 'Salvar alterações', 'primary', 'submit', false ); ?>
				<p class="description">As mudanças valem na hora para todo o site.</p>
			</div>
		</form>
	</div>
	<?php
}

function ga_socials(): array {
	$out = [];
	foreach ( [ 'instagram', 'x', 'youtube', 'twitch', 'discord', 'tiktok' ] as $network ) {
		$url = ga_option( "social_{$network}" );
		if ( $url ) {
			$out[ $network ] = $url;
		}
	}
	return $out;
}
