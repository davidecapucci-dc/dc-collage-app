<?php
/**
 * DC Collage App: PWA separata dal sito (manifest, service worker, accesso e registrazione dentro l'app, impostazioni).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class DC_Collage_PWA {
	const OPT     = 'dc_collage_pwa';
	const SW_VER  = '1';

	public static function init() {
		add_action( 'init', array( __CLASS__, 'serve_static' ), 0 );
		add_action( 'init', array( __CLASS__, 'ensure_pages' ), 20 );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_render_auth' ), 10005 ); // dopo Ultimate Member, che elabora i moduli inviati
		add_filter( 'auth_cookie_expiration', array( __CLASS__, 'long_sessions' ), 10, 3 );
		add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_filter( 'wp_robots', array( __CLASS__, 'robots' ) );
	}

	/* ---------- impostazioni ---------- */

	public static function opts() {
		$o = get_option( self::OPT, array() );
		return wp_parse_args(
			is_array( $o ) ? $o : array(),
			array(
				'name'        => 'DCollage',
				'short_name'  => 'DCollage',
				'theme_color' => '#0d0e11',
				'hide_bar'    => 1,
				'status_bar'  => 'black',
				'icon_id'     => 0,
				'icons'       => array(),
			)
		);
	}

	public static function icon_urls() {
		$o    = self::opts();
		$base = plugins_url( 'icons/', __FILE__ );
		$def  = array(
			'192'      => $base . 'icon-192.png',
			'512'      => $base . 'icon-512.png',
			'maskable' => $base . 'icon-maskable-512.png',
			'apple'    => $base . 'apple-touch-icon.png',
			'favicon'  => $base . 'favicon-64.png',
		);
		return ! empty( $o['icons'] ) && is_array( $o['icons'] ) ? array_merge( $def, $o['icons'] ) : $def;
	}

	public static function app_url( $path = '' ) {
		return home_url( '/' . DC_Collage_App::app_slug() . '/' . ltrim( $path, '/' ) );
	}

	public static function app_path() {
		return (string) wp_parse_url( self::app_url(), PHP_URL_PATH );
	}

	/** Meta e link da mettere nell'head delle pagine dell'app. */
	public static function head_tags() {
		$o = self::opts();
		$i = self::icon_urls();
		$h  = '<link rel="manifest" href="' . esc_url( self::app_url( 'manifest.webmanifest' ) ) . '">';
		$h .= '<meta name="theme-color" content="' . esc_attr( $o['theme_color'] ) . '">';
		$h .= '<meta name="mobile-web-app-capable" content="yes"><meta name="apple-mobile-web-app-capable" content="yes">';
		$h .= '<meta name="apple-mobile-web-app-status-bar-style" content="' . esc_attr( $o['status_bar'] ) . '">';
		$h .= '<meta name="apple-mobile-web-app-title" content="' . esc_attr( $o['short_name'] ) . '">';
		$h .= '<meta name="application-name" content="' . esc_attr( $o['short_name'] ) . '">';
		$h .= '<link rel="apple-touch-icon" href="' . esc_url( $i['apple'] ) . '">';
		$h .= '<link rel="icon" type="image/png" href="' . esc_url( $i['favicon'] ) . '">';
		return $h;
	}

	/** Registrazione del service worker (solo dentro /dcollage/). */
	public static function sw_script() {
		return '<script>if("serviceWorker" in navigator){addEventListener("load",function(){navigator.serviceWorker.register(' . wp_json_encode( self::app_url( 'sw.js' ) ) . ',{scope:' . wp_json_encode( self::app_path() ) . '}).catch(function(){});});}</script>';
	}

	/* ---------- manifest e service worker ---------- */

	public static function serve_static() {
		$path = (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '', PHP_URL_PATH );
		$base = self::app_path();
		// Vecchio indirizzo (/collage-app/...): porta al nuovo (/dcollage/...), così le app già installate continuano a funzionare.
		$old = (string) wp_parse_url( home_url( '/' . DC_Collage_App::OLD_SLUG . '/' ), PHP_URL_PATH );
		if ( $old !== $base && 0 === strpos( $path, $old ) ) {
			$qs = ! empty( $_SERVER['QUERY_STRING'] ) ? '?' . wp_unslash( $_SERVER['QUERY_STRING'] ) : '';
			wp_safe_redirect( home_url( '/' . DC_Collage_App::app_slug() . '/' . ltrim( substr( $path, strlen( $old ) ), '/' ) ) . $qs, 301 );
			exit;
		}
		if ( $path === $base . 'manifest.webmanifest' ) {
			self::send_manifest();
		}
		if ( $path === $base . 'sw.js' ) {
			self::send_sw();
		}
	}

	private static function nocache() {
		nocache_headers();
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		do_action( 'litespeed_control_set_nocache', 'dc-collage-app: pwa' );
	}

	private static function send_manifest() {
		$o = self::opts();
		$i = self::icon_urls();
		$m = array(
			'id'               => self::app_path(),
			'name'             => $o['name'],
			'short_name'       => $o['short_name'],
			'description'      => 'Strip and grid collages, carousels and MP4 for Instagram.',
			'start_url'        => self::app_path() . '?source=pwa',
			'scope'            => self::app_path(),
			'display'          => 'standalone',
			'display_override' => array( 'standalone', 'minimal-ui' ),
			'orientation'      => 'any',
			'background_color' => $o['theme_color'],
			'theme_color'      => $o['theme_color'],
			'categories'       => array( 'photo', 'graphics' ),
			'icons'            => array(
				array( 'src' => $i['192'], 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any' ),
				array( 'src' => $i['512'], 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any' ),
				array( 'src' => $i['maskable'], 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable' ),
			),
		);
		self::nocache();
		header( 'Content-Type: application/manifest+json; charset=utf-8' );
		echo wp_json_encode( $m, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		exit;
	}

	private static function send_sw() {
		$scope = self::app_path();
		$plug  = (string) wp_parse_url( plugins_url( '', __FILE__ ), PHP_URL_PATH ); // cartella del plugin, qualunque nome abbia
		$ver   = self::SW_VER . '-' . DC_Collage_App::VERSION;
		$js    = <<<JS
/* DC Collage App service worker: solo l'app, mai il resto del sito. */
const V='dcc-$ver', SCOPE='$scope', APP=SCOPE;
self.addEventListener('install',e=>{self.skipWaiting();});
self.addEventListener('activate',e=>{e.waitUntil((async()=>{for(const k of await caches.keys()){ if(k.startsWith('dcc-')&&k!==V) await caches.delete(k); } await self.clients.claim();})());});
self.addEventListener('message',e=>{ if(e.data==='dcc-clear') e.waitUntil(caches.keys().then(ks=>Promise.all(ks.filter(k=>k.startsWith('dcc-')).map(k=>caches.delete(k))))); });
const OFFLINE='<!doctype html><meta charset=utf-8><meta name=viewport content="width=device-width,initial-scale=1"><title>Offline</title><body style="margin:0;display:grid;place-items:center;height:100vh;background:#0d0e11;color:#eceae6;font:16px system-ui;text-align:center;padding:24px"><div><p style="font-size:40px;margin:0">⦸</p><p>Offline</p><button onclick="location.reload()" style="font:inherit;padding:10px 18px;border-radius:10px;border:0;background:#c8a96a;color:#1a1206">↻</button></div>';
self.addEventListener('fetch',e=>{
  const r=e.request, u=new URL(r.url);
  if(r.method!=='GET') return;
  if(r.mode==='navigate' && u.origin===location.origin && u.pathname.startsWith(SCOPE)){
    const isApp = u.pathname===APP;
    e.respondWith((async()=>{
      try{
        const res=await fetch(r);
        if(isApp && res.ok && !res.redirected && res.type==='basic'){ const c=await caches.open(V); c.put(APP, res.clone()); }
        return res;
      }catch(err){
        if(isApp){ const c=await caches.open(V); const m=await c.match(APP); if(m) return m; }
        return new Response(OFFLINE,{headers:{'Content-Type':'text/html; charset=utf-8'}});
      }
    })());
    return;
  }
  if(u.hostname==='fonts.googleapis.com'||u.hostname==='fonts.gstatic.com'||(u.origin===location.origin&&(u.pathname.indexOf('$plug/icons/')===0||u.pathname.indexOf('$plug/luts/')===0))){
    e.respondWith(caches.open(V).then(async c=>{ const m=await c.match(r); if(m) return m; const res=await fetch(r); if(res.ok||res.type==='opaque') c.put(r,res.clone()); return res; }));
  }
});
JS;
		self::nocache();
		header( 'Content-Type: application/javascript; charset=utf-8' );
		header( 'Service-Worker-Allowed: ' . $scope );
		echo $js; // phpcs:ignore WordPress.Security.EscapeOutput
		exit;
	}

	/* ---------- accesso e registrazione dentro l'app ---------- */

	const AUTH_PAGES = array(
		'sign-in' => array( 'title' => 'Log in', 'core' => 'login' ),
		'signup' => array( 'title' => 'Sign up', 'core' => 'register' ),
	);

	/** Crea /dcollage/login/ e /dcollage/signup/ (pagine figlie) se mancano. */
	public static function ensure_pages() {
		if ( get_option( 'dc_collage_auth_pages_v' ) === DC_Collage_App::VERSION ) {
			return;
		}
		$parent = (int) get_option( 'dc_collage_page_id' );
		if ( ! $parent || ! function_exists( 'UM' ) ) {
			return;
		}
		$ids = array();
		foreach ( self::AUTH_PAGES as $slug => $cfg ) {
			$form = self::form_id( $cfg['core'] );
			if ( ! $form ) {
				$form = 'login' === $cfg['core'] ? (int) get_option( 'dc_collage_login_form', 0 ) : 0;
			}
			$sc   = $form ? '[ultimatemember form_id="' . $form . '"]' : '';
			$ex   = get_page_by_path( DC_Collage_App::app_slug() . '/' . $slug );
			if ( $ex ) {
				$ids[ $slug ] = $ex->ID;
				if ( $sc && false === strpos( $ex->post_content, 'ultimatemember' ) ) {
					wp_update_post( array( 'ID' => $ex->ID, 'post_content' => $sc ) );
				}
				continue;
			}
			$ids[ $slug ] = wp_insert_post(
				array(
					'post_title'   => $cfg['title'],
					'post_name'    => $slug,
					'post_parent'  => $parent,
					'post_status'  => 'publish',
					'post_type'    => 'page',
					'post_content' => $sc,
				)
			);
		}
		update_option( 'dc_collage_auth_pages', $ids );
		update_option( 'dc_collage_auth_pages_v', DC_Collage_App::VERSION );
	}

	private static function form_id( $core ) {
		$pid = (int) UM()->options()->get( 'core_' . $core );
		$c   = $pid ? (string) get_post_field( 'post_content', $pid ) : '';
		return preg_match( '/form_id=["\']?(\d+)/', $c, $m ) ? (int) $m[1] : 0;
	}

	public static function auth_url( $which, $redirect = true ) {
		$u = self::app_url( $which . '/' );
		return $redirect ? add_query_arg( 'redirect_to', rawurlencode( self::app_url() ), $u ) : $u;
	}

	private static function current_auth() {
		$ids = (array) get_option( 'dc_collage_auth_pages', array() );
		foreach ( $ids as $slug => $id ) {
			if ( $id && is_page( (int) $id ) ) {
				return $slug;
			}
		}
		return '';
	}

	public static function robots( $r ) {
		if ( self::current_auth() ) {
			$r['noindex']  = true;
			$r['nofollow'] = true;
		}
		return $r;
	}

	const T = array(
		'tag'    => array( 'en' => 'Strip and grid collages, carousels and MP4 for Instagram.', 'it' => 'Collage a strisce e a griglia, caroselli e MP4 per Instagram.', 'de' => 'Streifen- und Raster-Collagen, Karussells und MP4 für Instagram.', 'fr' => 'Collages en bandes et en grille, carrousels et MP4 pour Instagram.', 'es' => 'Collages en franjas y cuadrícula, carruseles y MP4 para Instagram.', 'pt' => 'Colagens em faixas e grade, carrosséis e MP4 para o Instagram.' ),
		'login'  => array( 'en' => 'Log in', 'it' => 'Accedi', 'de' => 'Anmelden', 'fr' => 'Connexion', 'es' => 'Acceder', 'pt' => 'Entrar' ),
		'signup' => array( 'en' => 'Create your account', 'it' => 'Crea il tuo account', 'de' => 'Konto erstellen', 'fr' => 'Créez votre compte', 'es' => 'Crea tu cuenta', 'pt' => 'Crie sua conta' ),
		'site'   => array( 'en' => 'Visit davidecapucci.com', 'it' => 'Visita davidecapucci.com', 'de' => 'davidecapucci.com besuchen', 'fr' => 'Visiter davidecapucci.com', 'es' => 'Visitar davidecapucci.com', 'pt' => 'Visitar davidecapucci.com' ),
		'in'     => array( 'en' => 'You are logged in.', 'it' => 'Hai già effettuato l\'accesso.', 'de' => 'Du bist angemeldet.', 'fr' => 'Vous êtes connecté.', 'es' => 'Ya has iniciado sesión.', 'pt' => 'Você já está conectado.' ),
		'open'   => array( 'en' => 'Open the app', 'it' => 'Apri l\'app', 'de' => 'App öffnen', 'fr' => 'Ouvrir l\'app', 'es' => 'Abrir la app', 'pt' => 'Abrir o app' ),
	);

	private static function t( $k ) {
		$l = DC_Collage_App::current_lang();
		return isset( self::T[ $k ][ $l ] ) ? self::T[ $k ][ $l ] : self::T[ $k ]['en'];
	}

	/** Pagina di accesso/registrazione "da app": solo il modulo, niente tema, niente popup del sito. */
	public static function maybe_render_auth() {
		$which = self::current_auth();
		if ( ! $which ) {
			return;
		}
		self::nocache();
		if ( is_user_logged_in() && empty( $_POST ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			wp_safe_redirect( self::app_url() );
			exit;
		}
				add_filter( 'um_login_form_button_two_url', function () { return DC_Collage_PWA::auth_url( 'signup' ); } );
		add_filter( 'um_register_form_button_two_url', function () { return DC_Collage_PWA::auth_url( 'sign-in' ); } );

		// Solo gli strumenti necessari al modulo: via tema, popup, preloader e manifest del sito.
		remove_all_actions( 'wp_head' );
		remove_all_actions( 'wp_footer' );
		remove_all_actions( 'wp_body_open' );
		add_action( 'wp_head', 'wp_enqueue_scripts', 1 );
		add_action( 'wp_head', 'wp_print_styles', 8 );
		add_action( 'wp_head', 'wp_print_head_scripts', 9 );
		add_action( 'wp_footer', 'wp_print_footer_scripts', 20 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'keep_only_um_assets' ), 9999 );
		add_action( 'wp_print_footer_scripts', array( __CLASS__, 'keep_only_um_assets' ), 1 );

		$form = do_shortcode( (string) get_post_field( 'post_content', get_queried_object_id() ) );
		$o    = self::opts();
		$i    = self::icon_urls();
		$css  = file_get_contents( __DIR__ . '/um-style.css' ) . file_get_contents( __DIR__ . '/auth.css' );

		header( 'Content-Type: text/html; charset=utf-8' );
		echo '<!doctype html><html lang="' . esc_attr( DC_Collage_App::current_lang() ) . '"><head><meta charset="utf-8">';
		echo '<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">';
		echo '<title>' . esc_html( self::t( 'sign-in' === $which ? 'login' : 'signup' ) . ' · ' . $o['name'] ) . '</title>';
		echo self::head_tags(); // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Syne:wght@400;600;700&display=swap">';
		wp_head();
		echo '<style id="dc-auth">' . $css . '</style>'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '</head><body class="dc-auth um-page">';
		echo '<main class="dc-auth-wrap">';
		echo '<header class="dc-auth-brand"><img src="' . esc_url( $i['192'] ) . '" alt="" width="64" height="64"><div><strong>' . esc_html( $o['name'] ) . '</strong><span>' . esc_html( self::t( 'tag' ) ) . '</span></div></header>';
		echo '<h1>' . esc_html( self::t( 'sign-in' === $which ? 'login' : 'signup' ) ) . '</h1>';
		echo $form; // phpcs:ignore WordPress.Security.EscapeOutput -- output di Ultimate Member.
		echo DC_Collage_App::switcher_html(); // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<a class="dc-auth-site" href="' . esc_url( home_url( '/' ) ) . '" target="_blank" rel="noopener">' . esc_html( self::t( 'site' ) ) . ' ↗</a>';
		echo '</main>';
		echo '<script>(function(){var r=document.querySelector(\'input[name="rememberme"]\');if(r&&!r.checked){r.checked=true;var l=r.closest("label");if(l){l.classList.add("active");var ic=l.querySelector("i");if(ic){ic.className="um-icon-android-checkbox-outline";}}}})();</script>';
		echo self::sw_script(); // phpcs:ignore WordPress.Security.EscapeOutput
		wp_footer();
		echo '</body></html>';
		exit;
	}

	public static function keep_only_um_assets() {
		$keep = '/^(um|um_|ultimate|jquery|select2|wp-|underscore|moment|regenerator|lodash|react)/i';
		foreach ( array( wp_styles(), wp_scripts() ) as $reg ) {
			foreach ( (array) $reg->queue as $h ) {
				if ( ! preg_match( $keep, $h ) ) {
					$reg->dequeue( $h );
				}
			}
		}
	}

	/** Sessione lunga per gli utenti dell'app (chi sceglie "resta collegato"), così l'icona apre subito l'app. */
	public static function long_sessions( $len, $user_id, $remember ) {
		if ( $remember && ! user_can( $user_id, 'edit_posts' ) ) {
			return YEAR_IN_SECONDS;
		}
		return $len;
	}

	/* ---------- pagina impostazioni ---------- */

	public static function admin_menu() {
		add_options_page( 'Collage App', 'Collage App', 'manage_options', 'dc-collage-app', array( __CLASS__, 'settings_page' ) );
	}

	public static function register_settings() {
		register_setting( 'dc_collage_pwa', self::OPT, array( 'sanitize_callback' => array( __CLASS__, 'sanitize' ) ) );
	}

	public static function sanitize( $in ) {
		$old = self::opts();
		$out = array(
			'name'        => sanitize_text_field( $in['name'] ?? $old['name'] ),
			'short_name'  => mb_substr( sanitize_text_field( $in['short_name'] ?? $old['short_name'] ), 0, 15 ),
			'theme_color' => sanitize_hex_color( $in['theme_color'] ?? '' ) ? sanitize_hex_color( $in['theme_color'] ) : $old['theme_color'],
			'icon_id'     => absint( $in['icon_id'] ?? 0 ),
			'hide_bar'    => empty( $in['hide_bar'] ) ? 0 : 1,
			'status_bar'  => in_array( $in['status_bar'] ?? '', array( 'black', 'black-translucent', 'default' ), true ) ? $in['status_bar'] : 'black',
			'icons'       => $old['icons'],
		);
		if ( $out['icon_id'] !== (int) $old['icon_id'] ) {
			$out['icons'] = $out['icon_id'] ? self::build_icons( $out['icon_id'], $out['theme_color'] ) : array();
		}
		return $out;
	}

	/** Dal logo scelto nella libreria Media crea le icone quadrate (192, 512, maskable, Apple, favicon). */
	private static function build_icons( $att_id, $bg ) {
		$file = get_attached_file( $att_id );
		if ( ! $file || ! file_exists( $file ) ) {
			return array();
		}
		$up  = wp_upload_dir();
		$dir = trailingslashit( $up['basedir'] ) . 'dc-collage-app';
		$url = trailingslashit( $up['baseurl'] ) . 'dc-collage-app';
		wp_mkdir_p( $dir );
		$ver  = time();
		$out  = array();
		$plan = array( '192' => array( 192, 0 ), '512' => array( 512, 0 ), 'maskable' => array( 512, 0.14 ), 'apple' => array( 180, 0.06 ), 'favicon' => array( 64, 0 ) );
		foreach ( $plan as $key => list( $size, $pad ) ) {
			$ed = wp_get_image_editor( $file );
			if ( is_wp_error( $ed ) ) {
				return array();
			}
			$inner = (int) round( $size * ( 1 - 2 * $pad ) );
			$ed->resize( $inner, $inner, true );
			$tmp = $dir . "/tmp-$key.png";
			$ed->save( $tmp, 'image/png' );
			// Centra su un quadrato del colore dell'app (serve per "maskable" e per l'icona Apple).
			if ( function_exists( 'imagecreatetruecolor' ) ) {
				$canvas = imagecreatetruecolor( $size, $size );
				list( $r, $g, $b ) = sscanf( $bg, '#%02x%02x%02x' );
				imagefill( $canvas, 0, 0, imagecolorallocate( $canvas, $r, $g, $b ) );
				$src = imagecreatefrompng( $tmp );
				$off = (int) ( ( $size - $inner ) / 2 );
				imagecopy( $canvas, $src, $off, $off, 0, 0, imagesx( $src ), imagesy( $src ) );
				imagepng( $canvas, $dir . "/icon-$key.png" );
				imagedestroy( $canvas );
				imagedestroy( $src );
				wp_delete_file( $tmp );
			} else {
				rename( $tmp, $dir . "/icon-$key.png" );
			}
			$out[ $key ] = $url . "/icon-$key.png?v=$ver";
		}
		return $out;
	}

	public static function settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		wp_enqueue_media();
		$o = self::opts();
		$i = self::icon_urls();
		?>
		<div class="wrap">
			<h1>Collage App</h1>
			<p>Impostazioni dell'app installabile (PWA) separata dal sito. Indirizzo dell'app: <a href="<?php echo esc_url( self::app_url() ); ?>" target="_blank"><?php echo esc_html( self::app_url() ); ?></a></p>
			<form method="post" action="options.php">
				<?php settings_fields( 'dc_collage_pwa' ); ?>
				<table class="form-table" role="presentation">
					<tr><th scope="row"><label for="dcc-name">Nome dell'app</label></th><td><input id="dcc-name" class="regular-text" name="<?php echo esc_attr( self::OPT ); ?>[name]" value="<?php echo esc_attr( $o['name'] ); ?>"><p class="description">Mostrato quando si installa l'app.</p></td></tr>
					<tr><th scope="row"><label for="dcc-short">Nome breve</label></th><td><input id="dcc-short" maxlength="15" name="<?php echo esc_attr( self::OPT ); ?>[short_name]" value="<?php echo esc_attr( $o['short_name'] ); ?>"><p class="description">Sotto l'icona sul telefono (massimo 15 caratteri, meglio 12).</p></td></tr>
					<tr><th scope="row"><label for="dcc-color">Colore di sfondo e barra</label></th><td><input id="dcc-color" type="color" name="<?php echo esc_attr( self::OPT ); ?>[theme_color]" value="<?php echo esc_attr( $o['theme_color'] ); ?>"></td></tr>
					<tr><th scope="row"><label for="dcc-sb">Barra di stato iPhone</label></th><td>
						<select id="dcc-sb" name="<?php echo esc_attr( self::OPT ); ?>[status_bar]">
							<option value="black" <?php selected( $o['status_bar'], 'black' ); ?>>Nera (consigliata): l'app parte sotto la barra, senza sfumatura</option>
							<option value="black-translucent" <?php selected( $o['status_bar'], 'black-translucent' ); ?>>Trasparente: l'app arriva fino in cima</option>
							<option value="default" <?php selected( $o['status_bar'], 'default' ); ?>>Chiara (bianca)</option>
						</select>
						<p class="description">Vale per l'app installata su iPhone. Dopo averla cambiata, chiudi l'app e riaprila; se non cambia, togli l'icona dalla Home e aggiungila di nuovo.</p>
					</td></tr>
					<tr><th scope="row">Barra mobile del sito</th><td>
						<input type="hidden" name="<?php echo esc_attr( self::OPT ); ?>[hide_bar]" value="0">
						<label><input type="checkbox" name="<?php echo esc_attr( self::OPT ); ?>[hide_bar]" value="1" <?php checked( (int) $o['hide_bar'], 1 ); ?>> Nascondi la barra in basso nelle pagine utente (registrazione, account, profilo)</label>
						<p class="description">Così la pagina finisce sul footer senza spazio vuoto. Togli la spunta per mostrarla di nuovo.</p>
					</td></tr>
					<tr><th scope="row">Logo / icona</th><td>
						<img id="dcc-prev" src="<?php echo esc_url( $i['192'] ); ?>" width="96" height="96" style="border-radius:20px;display:block;margin-bottom:8px;background:#0d0e11">
						<input type="hidden" id="dcc-icon" name="<?php echo esc_attr( self::OPT ); ?>[icon_id]" value="<?php echo (int) $o['icon_id']; ?>">
						<button type="button" class="button" id="dcc-pick">Scegli dalla libreria Media</button>
						<button type="button" class="button-link-delete" id="dcc-reset" style="margin-left:8px">Usa l'icona predefinita</button>
						<p class="description">Immagine quadrata PNG, almeno 512×512 px, con il logo centrato e un po' di margine. Le icone per Android, iPhone e computer vengono create in automatico.</p>
					</td></tr>
				</table>
				<?php submit_button( 'Salva' ); ?>
			</form>
			<p>Dopo aver cambiato logo o nome, chi ha già installato l'app vedrà l'aggiornamento al prossimo avvio (su iPhone a volte serve rimuovere e aggiungere di nuovo l'icona).</p>
		</div>
		<script>
		jQuery(function($){
			var f;
			$('#dcc-pick').on('click',function(e){e.preventDefault(); if(f){f.open();return;} f=wp.media({title:'Logo dell\'app',library:{type:'image'},multiple:false,button:{text:'Usa questa immagine'}});
				f.on('select',function(){var a=f.state().get('selection').first().toJSON(); $('#dcc-icon').val(a.id); $('#dcc-prev').attr('src',(a.sizes&&a.sizes.medium?a.sizes.medium.url:a.url));}); f.open();});
			$('#dcc-reset').on('click',function(){ $('#dcc-icon').val(0); $('#dcc-prev').attr('src',<?php echo wp_json_encode( plugins_url( 'icons/icon-192.png', __FILE__ ) ); ?>); });
		});
		</script>
		<?php
	}
}

DC_Collage_PWA::init();
