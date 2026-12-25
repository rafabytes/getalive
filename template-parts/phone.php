<?php
/**
 * Celular na frente do monitor ou do card, com as cenas verticais.
 * Quem troca a imagem é o palco (stage.js) ou o card (cards.js), pelo data-pairs do elemento que envolve os dois.
 *
 * $args: images (int[] IDs de anexo), layout (GA_IMAGE_SIZES), class, active (posição da primeira), tag e attr (HTML pronto).
 */

defined( 'ABSPATH' ) || exit;

$tag    = $args['tag'] ?? 'span';
$active = (int) ( $args['active'] ?? 0 );
?>
<<?php echo tag_escape( $tag ); ?> class="phone <?php echo esc_attr( $args['class'] ?? '' ); ?>" <?php echo $args['attr'] ?? 'aria-hidden="true"'; // phpcs:ignore WordPress.Security.EscapeOutput -- montado no tema, já escapado. ?>>
	<span class="phone__screen">
		<?php foreach ( $args['images'] as $i => $image ) : ?>
			<?php echo ga_image( $image, 'ga-v', $args['layout'], [ 'loading' => 'lazy', 'decoding' => 'async', 'class' => $active === $i ? 'is-active' : '' ] ); ?>
		<?php endforeach; ?>
	</span>
</<?php echo tag_escape( $tag ); ?>>
