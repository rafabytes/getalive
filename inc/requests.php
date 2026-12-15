<?php
/**
 * Solicitações de novos templates feitas pelos usuários.
 */

defined( 'ABSPATH' ) || exit;

function ga_request_statuses(): array {
	return [
		'received'   => __( 'Recebida', 'getalive' ),
		'reviewing'  => __( 'Em análise', 'getalive' ),
		'production' => __( 'Em produção', 'getalive' ),
		'published'  => __( 'Publicada', 'getalive' ),
		'declined'   => __( 'Não vamos fazer', 'getalive' ),
	];
}

/**
 * Opções do formulário de pedido. Ficam gravadas no idioma em que a pessoa pediu.
 */
function ga_request_options(): array {
	return [
		'vibes'     => array_map( 'ga_t', [ 'Retrô / pixel art', 'Minimalista', 'Neon / synthwave', 'Anime / kawaii', 'Aconchegante / lo-fi', 'Gamer / esports', 'Terror', 'Natureza', 'Corporativo / podcast' ] ),
		'scenes'    => array_map( 'ga_t', [ 'Começando', 'Jogo', 'Conversa', 'React', 'Já volto', 'Encerrando', 'Alertas', 'Chat na tela', 'Painéis da Twitch' ] ),
		'platforms' => [ 'Twitch', 'YouTube', 'Kick', 'TikTok' ],
	];
}

/**
 * Cria a solicitação a partir de dados já validados.
 */
function ga_create_request( int $user_id, array $data ) {
	$id = wp_insert_post( [
		'post_type'    => 'ga_request',
		'post_status'  => 'publish',
		'post_author'  => $user_id,
		'post_title'   => $data['title'],
		'post_content' => $data['description'],
	], true );

	if ( is_wp_error( $id ) ) {
		return $id;
	}

	update_post_meta( $id, '_ga_status', 'received' );
	update_post_meta( $id, '_ga_vibes', $data['vibes'] );
	update_post_meta( $id, '_ga_scenes', $data['scenes'] );
	update_post_meta( $id, '_ga_platforms', $data['platforms'] );
	update_post_meta( $id, '_ga_references', $data['references'] );

	ga_log_activity( $user_id, 'request', [ 'object_id' => $id, 'detail' => [ 'title' => $data['title'] ] ] );
	ga_notify_request( $id );
	return $id;
}

/** Aviso de solicitação nova para a equipe (modelo em inc/communication.php; liga e desliga em E-mails). */
function ga_notify_request( int $id ): void {
	ga_email_send_request( $id );
}

function ga_user_requests( int $user_id = 0 ): array {
	return get_posts( [
		'post_type'      => 'ga_request',
		'author'         => $user_id ?: get_current_user_id(),
		'posts_per_page' => 50,
		'post_status'    => 'publish',
	] );
}

/* ---------------------------------------------------------------------------
 * Painel
 * ------------------------------------------------------------------------- */

add_action( 'add_meta_boxes_ga_request', function () {
	add_meta_box( 'ga_request_info', 'Detalhes', 'ga_metabox_request', 'ga_request', 'side', 'high' );
} );

function ga_metabox_request( WP_Post $post ): void {
	wp_nonce_field( 'ga_save_request', 'ga_request_nonce' );
	$status = get_post_meta( $post->ID, '_ga_status', true ) ?: 'received';
	$user   = get_userdata( $post->post_author );
	$list   = fn( $key ) => implode( ', ', (array) get_post_meta( $post->ID, $key, true ) ) ?: '—';
	$tpl    = (int) get_post_meta( $post->ID, '_ga_template_id', true );
	$tpls   = get_posts( [ 'post_type' => 'ga_template', 'post_status' => 'publish', 'numberposts' => 100, 'orderby' => 'date', 'order' => 'DESC' ] );
	$first  = $user ? ( $user->first_name ?: $user->display_name ) : '';
	?>
	<div class="ga-req-box">
		<p><label for="ga_status"><strong>Status</strong></label><br>
			<select id="ga_status" name="ga_status" style="width:100%">
				<?php foreach ( ga_request_statuses() as $key => $label ) : ?>
					<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $status, $key ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>
		<p class="ga-req-tpl"<?php echo 'published' === $status ? '' : ' hidden'; ?>><label for="ga_template_id"><strong>Template publicado</strong></label><br>
			<select id="ga_template_id" name="ga_template_id" style="width:100%">
				<option value="0">—</option>
				<?php foreach ( $tpls as $t ) : ?>
					<option value="<?php echo (int) $t->ID; ?>" <?php selected( $tpl, $t->ID ); ?>><?php echo esc_html( $t->post_title ); ?></option>
				<?php endforeach; ?>
			</select>
			<span class="description">Vira o botão "Ver o template" no e-mail.</span>
		</p>
		<?php if ( $user ) : ?>
			<p class="ga-req-avisar">
				<label class="ga-chave"><input type="checkbox" name="ga_status_email" value="1" <?php checked( ga_email_auto( 'status' ) ); ?>><span>Avisar <?php echo esc_html( $first ); ?> por e-mail se o status mudar</span></label>
			</p>
			<p><label for="ga_status_note"><strong>Recado no e-mail</strong> <span class="description">(opcional)</span></label>
				<textarea id="ga_status_note" name="ga_status_note" rows="3" style="width:100%" placeholder="Ex.: já começamos os rascunhos!"></textarea>
				<a href="<?php echo esc_url( ga_com_url( [ 'modelo' => 'status', 'st' => 'received' === $status ? 'production' : $status ] ) ); ?>" target="_blank" rel="noopener">Ver como fica o e-mail</a>
			</p>
		<?php endif; ?>
		<?php
		$sent = get_post_meta( $post->ID, '_ga_status_emails', true );
		if ( is_array( $sent ) && $sent ) {
			echo '<p><strong>E-mails mandados</strong><br>';
			foreach ( array_reverse( array_slice( $sent, -5 ) ) as $e ) {
				echo esc_html( ( ga_request_statuses()[ $e['status'] ] ?? $e['status'] ) . ' · ' . mysql2date( 'd/m/Y H:i', $e['quando'] ) ) . ( $e['ok'] ? '' : ' <b>(falhou)</b>' ) . '<br>';
			}
			echo '</p>';
		}
		?>
	</div>
	<script>
	(function(){var s=document.getElementById('ga_status'),t=document.querySelector('.ga-req-tpl');if(s&&t){s.addEventListener('change',function(){t.hidden=s.value!=='published';});}})();
	</script>
	<hr>
	<p><strong>Quem pediu</strong><br><?php echo $user ? esc_html( $user->display_name ) . '<br><a href="mailto:' . esc_attr( $user->user_email ) . '">' . esc_html( $user->user_email ) . '</a>' : '—'; ?>
		<?php if ( $user && function_exists( 'ga_user_activity_url' ) && ga_user_activity_url( $user->ID ) ) : ?><br><a href="<?php echo esc_url( ga_user_activity_url( $user->ID ) ); ?>">Ver atividade</a><?php endif; ?></p>
	<p><strong>Estilo</strong><br><?php echo esc_html( $list( '_ga_vibes' ) ); ?></p>
	<p><strong>Cenas</strong><br><?php echo esc_html( $list( '_ga_scenes' ) ); ?></p>
	<p><strong>Plataformas</strong><br><?php echo esc_html( $list( '_ga_platforms' ) ); ?></p>
	<?php
	$refs = (array) get_post_meta( $post->ID, '_ga_references', true );
	if ( $refs ) {
		echo '<p><strong>Referências</strong><br>';
		foreach ( $refs as $ref ) {
			echo '<a href="' . esc_url( $ref ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $ref ) . '</a><br>';
		}
		echo '</p>';
	}
}

add_action( 'save_post_ga_request', function ( $post_id ) {
	if ( ! isset( $_POST['ga_request_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['ga_request_nonce'] ), 'ga_save_request' ) || ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}
	$status = sanitize_key( $_POST['ga_status'] ?? '' );
	if ( isset( ga_request_statuses()[ $status ] ) ) {
		$old = get_post_meta( $post_id, '_ga_status', true );
		update_post_meta( $post_id, '_ga_status', $status );
		update_post_meta( $post_id, '_ga_template_id', 'published' === $status ? absint( $_POST['ga_template_id'] ?? 0 ) : 0 );
		if ( $old && $old !== $status ) {
			ga_log_activity( (int) get_post_field( 'post_author', $post_id ), 'request_status', [
				'object_id' => $post_id,
				'detail'    => [ 'title' => get_the_title( $post_id ), 'status' => ga_request_statuses()[ $status ], 'by' => wp_get_current_user()->display_name ],
			] );
			// E-mail para quem pediu, se a caixa "Avisar por e-mail" ficou marcada.
			if ( ! empty( $_POST['ga_status_email'] ) && 'received' !== $status ) {
				$ok     = ga_email_send_status( $post_id, $status, sanitize_textarea_field( wp_unslash( $_POST['ga_status_note'] ?? '' ) ) );
				$sent   = get_post_meta( $post_id, '_ga_status_emails', true );
				$sent   = is_array( $sent ) ? $sent : [];
				$sent[] = [ 'status' => $status, 'quando' => current_time( 'mysql' ), 'ok' => $ok ];
				update_post_meta( $post_id, '_ga_status_emails', array_slice( $sent, -20 ) );
			}
		}
	}
} );

// Colunas, filtros por status e busca da lista: inc/admin-lists.php.

/**
 * Contador de solicitações novas no menu (Solicitações é item próprio do menu).
 */
function ga_requests_new_count(): int {
	return count( get_posts( [
		'post_type'      => 'ga_request',
		'posts_per_page' => 99,
		'fields'         => 'ids',
		'meta_key'       => '_ga_status', // phpcs:ignore WordPress.DB.SlowDBQuery
		'meta_value'     => 'received', // phpcs:ignore WordPress.DB.SlowDBQuery
	] ) );
}

add_action( 'admin_menu', function () {
	global $menu;
	$count = ga_requests_new_count();
	if ( ! $count ) {
		return;
	}
	foreach ( $menu as &$item ) {
		if ( 'edit.php?post_type=ga_request' === ( $item[2] ?? '' ) ) {
			$item[0] .= ' <span class="awaiting-mod count-' . $count . '"><span class="pending-count">' . $count . '</span></span>';
		}
	}
}, 99 );
