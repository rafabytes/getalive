<?php
/**
 * Sobe um template de uma vez: importa no site local e leva para a produção, sem abrir o painel.
 *
 * Uso:  php tools/publish-template.php <slug> [--draft] [--local] [--dry] [--yes]
 *
 *   1. importa tools/templates/<slug>.json no site local (tools/import-template.php), com as traduções
 *      de languages/templates/<slug>.json;
 *   2. monta o pacote do template (o mesmo de Templates → Exportar / Importar);
 *   3. manda o pacote para a produção em pedaços e mostra o que vai acontecer lá;
 *   4. com --yes, importa na produção e mostra o link.
 *
 *   --draft   entra como rascunho (local e produção)
 *   --local   só o passo 1
 *   --dry     mostra o que aconteceria na produção e para
 *   --yes     importa na produção sem perguntar
 *
 * A produção é configurada em tools/.remote.json (fora do Git):
 *   { "url": "https://getalive.appmaster.com.br", "user": "admin", "password": "xxxx xxxx xxxx xxxx xxxx xxxx" }
 * A senha é uma senha de aplicativo: na produção, Usuários › Perfil › Senhas de aplicativo › Adicionar.
 * Também dá para usar as variáveis GA_REMOTE_URL, GA_REMOTE_USER e GA_REMOTE_PASSWORD.
 */

if ( PHP_SAPI !== 'cli' ) {
	exit( "Rode pela linha de comando.\n" );
}

$args  = array_slice( $argv, 1 );
$slug  = current( array_filter( $args, fn( $a ) => '--' !== substr( $a, 0, 2 ) ) ) ?: '';
$flag  = fn( $f ) => in_array( "--{$f}", $args, true );
$tools = __DIR__;

if ( ! preg_match( '/^[a-z0-9-]+$/', $slug ) ) {
	fwrite( STDERR, "Uso: php tools/publish-template.php <slug> [--draft] [--local] [--dry] [--yes]\n" );
	exit( 1 );
}
$manifest = "{$tools}/templates/{$slug}.json";
if ( ! is_file( $manifest ) ) {
	fwrite( STDERR, "Manifesto não encontrado: tools/templates/{$slug}.json\n" );
	exit( 1 );
}

// 1. Site local
echo "== 1/3 Site local\n";
passthru( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( "{$tools}/import-template.php" ) . ' ' . escapeshellarg( $manifest ) . ( $flag( 'draft' ) ? ' --draft' : '' ), $code );
if ( 0 !== $code ) {
	fwrite( STDERR, "A importação local falhou: nada foi mandado para a produção.\n" );
	exit( $code );
}
if ( $flag( 'local' ) ) {
	exit( 0 );
}

// Produção
$cfg_file = "{$tools}/.remote.json";
$cfg      = is_file( $cfg_file ) ? (array) json_decode( (string) file_get_contents( $cfg_file ), true ) : [];
$remote   = [
	'url'      => rtrim( (string) ( getenv( 'GA_REMOTE_URL' ) ?: ( $cfg['url'] ?? '' ) ), '/' ),
	'user'     => (string) ( getenv( 'GA_REMOTE_USER' ) ?: ( $cfg['user'] ?? '' ) ),
	'password' => (string) ( getenv( 'GA_REMOTE_PASSWORD' ) ?: ( $cfg['password'] ?? '' ) ),
];
if ( ! $remote['url'] || ! $remote['user'] || ! $remote['password'] ) {
	fwrite( STDERR, "Falta configurar a produção em tools/.remote.json (veja o começo deste arquivo).\n" );
	exit( 1 );
}

// Carrega o WordPress local para montar o pacote.
$_SERVER['HTTP_HOST']   = parse_url( getenv( 'WP_HOME' ) ?: 'http://getalive.local', PHP_URL_HOST );
$_SERVER['REQUEST_URI'] = '/';
require ( getenv( 'WP_PATH' ) ?: dirname( __DIR__, 4 ) ) . '/wp-load.php';

$post = get_page_by_path( $slug, OBJECT, 'ga_template' );
if ( ! $post ) {
	fwrite( STDERR, "Template {$slug} não encontrado no site local.\n" );
	exit( 1 );
}

echo "\n== 2/3 Pacote\n";
$path = ga_transfer_export( [ $post->ID ] );
if ( is_wp_error( $path ) ) {
	fwrite( STDERR, $path->get_error_message() . "\n" );
	exit( 1 );
}
$size = filesize( $path );
$md5  = md5_file( $path );
echo "  {$post->post_title}: " . size_format( $size, 1 ) . "\n";

/** Chamada à API da produção. Devolve [código HTTP, corpo decodificado]. */
function ga_publish_call( array $remote, string $route, array $query = [], $body = null, string $type = 'application/json' ): array {
	$auth = 'Basic ' . base64_encode( $remote['user'] . ':' . $remote['password'] );
	$url  = add_query_arg( array_merge( [ 'rest_route' => '/getalive/v1/' . $route ], $query ), $remote['url'] . '/' );
	$res  = wp_remote_post( $url, [
		'timeout'   => 300,
		'headers'   => [ 'Authorization' => $auth, 'X-GA-Auth' => $auth, 'Content-Type' => $type ],
		'body'      => 'application/json' === $type ? wp_json_encode( $body ?? new stdClass() ) : $body,
		'sslverify' => true,
	] );
	if ( is_wp_error( $res ) ) {
		return [ 0, [ 'message' => $res->get_error_message() ] ];
	}
	return [ (int) wp_remote_retrieve_response_code( $res ), json_decode( wp_remote_retrieve_body( $res ), true ) ?: [ 'message' => substr( wp_strip_all_tags( wp_remote_retrieve_body( $res ) ), 0, 300 ) ] ];
}

$fail = function ( string $what, array $r ) use ( $path ) {
	wp_delete_file( $path );
	fwrite( STDERR, "{$what} (HTTP {$r[0]}): " . ( $r[1]['message'] ?? 'sem resposta' ) . "\n" );
	if ( in_array( $r[0], [ 401, 403 ], true ) ) {
		fwrite( STDERR, "Confira o usuário e a senha de aplicativo em tools/.remote.json (a conta precisa ser administradora).\n" );
	} elseif ( 404 === $r[0] ) {
		fwrite( STDERR, "A produção ainda não tem esta versão do tema (rota getalive/v1/transfer). Faça o deploy do tema e rode de novo.\n" );
	}
	exit( 1 );
};

echo "\n== 3/3 Produção ({$remote['url']})\n";
$ping = ga_publish_call( $remote, 'transfer/ping' );
if ( 200 !== $ping[0] ) {
	$fail( 'Não foi possível entrar na produção', $ping );
}
echo "  conta: {$ping[1]['user']}\n";

// Pedaços de até 4 MB (ou menos, se o servidor aceitar menos por envio).
$chunk  = (int) max( 256 * 1024, min( 4 * MB_IN_BYTES, (int) ( $ping[1]['max'] ?? 0 ) - 64 * 1024 ) );
$name   = 'remote-' . $slug . '-' . gmdate( 'Ymd-His' ) . '.zip';
$handle = fopen( $path, 'rb' );
$sent   = 0;
while ( ! feof( $handle ) ) {
	$data = fread( $handle, $chunk );
	if ( '' === $data || false === $data ) {
		break;
	}
	$r = ga_publish_call( $remote, 'transfer/chunk', [ 'name' => $name, 'offset' => $sent ], $data, 'application/octet-stream' );
	if ( 200 !== $r[0] ) {
		fclose( $handle );
		$fail( 'O envio do pacote falhou', $r );
	}
	$sent += strlen( $data );
	echo "\r  enviando: " . (int) round( $sent / max( 1, $size ) * 100 ) . '%';
}
fclose( $handle );
echo "\n";

$dry = ga_publish_call( $remote, 'transfer/import', [], [ 'name' => $name, 'md5' => $md5, 'dry' => true ] );
if ( 200 !== $dry[0] ) {
	$fail( 'A revisão do pacote falhou', $dry );
}
foreach ( $dry[1]['preview'] as $r ) {
	echo sprintf( "  %s: %s (%s) · %s%s\n", $r['exists'] ? 'atualiza' : 'NOVO', $r['title'], $r['status'], $r['summary'], $r['newer'] ? ' · ATENÇÃO: a cópia da produção foi editada depois daqui e será sobrescrita' : '' );
}

$go = $flag( 'yes' );
if ( ! $go && ! $flag( 'dry' ) && function_exists( 'stream_isatty' ) && stream_isatty( STDIN ) ) {
	echo 'Importar na produção? [s/N] ';
	$go = in_array( strtolower( trim( (string) fgets( STDIN ) ) ), [ 's', 'sim', 'y', 'yes' ], true );
}
if ( ! $go ) {
	ga_publish_call( $remote, 'transfer/import', [], [ 'name' => $name, 'cancel' => true ] );
	echo "Nada mudou na produção. Rode com --yes para importar.\n";
	wp_delete_file( $path );
	exit( 0 );
}

$imp = ga_publish_call( $remote, 'transfer/import', [], [ 'name' => $name, 'md5' => $md5 ] );
wp_delete_file( $path );
if ( 200 !== $imp[0] ) {
	$fail( 'A importação na produção falhou', $imp );
}
echo '  ' . implode( "\n  ", $imp[1]['log'] ) . "\n";
foreach ( $imp[1]['templates'] as $t ) {
	echo "\nPronto: {$t['title']} ({$t['status']})\n  site:   {$t['url']}\n  painel: {$t['edit']}\n";
	if ( $t['news'] ) {
		echo "  aviso por e-mail aos usuários agendado para {$t['news']} (despublique antes para cancelar)\n";
	}
}
