<?php
/**
 * DC Collage App: profilo e account dentro l'app.
 * Foto e copertina vengono salvate nel formato di Ultimate Member (stessa cartella, stessi nomi, stesso campo utente),
 * così restano visibili ovunque: pagine UM, elenco utenti, backend.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class DC_Collage_Profile {
	const MAX_UPLOAD = 4194304; // 4 MB: il browser invia già un file ritagliato e piccolo.

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'template_redirect', array( __CLASS__, 'redirect_um_pages' ), 1 );
		add_action( 'show_user_profile', array( __CLASS__, 'admin_box' ) );
		add_action( 'edit_user_profile', array( __CLASS__, 'admin_box' ) );
		add_action( 'personal_options_update', array( __CLASS__, 'admin_save' ) );
		add_action( 'edit_user_profile_update', array( __CLASS__, 'admin_save' ) );
	}

	/* ---------------- Pagine UM: gli iscritti usano quelle dell'app, gli amministratori restano sul backend ---------------- */

	public static function redirect_um_pages() {
		if ( ! is_user_logged_in() || current_user_can( 'manage_options' ) || ! function_exists( 'um_is_core_page' ) ) {
			return;
		}
		$panel = '';
		if ( um_is_core_page( 'account' ) ) {
			$panel = 'account';
		} elseif ( um_is_core_page( 'user' ) && ! get_query_var( 'um_user' ) ) {
			$panel = 'profile'; // il proprio profilo (non quello di altri membri)
		}
		if ( $panel ) {
			wp_safe_redirect( add_query_arg( 'panel', $panel, DC_Collage_PWA::app_url() ) );
			exit;
		}
	}

	/* ---------------- REST ---------------- */

	public static function routes() {
		$auth = function () {
			return is_user_logged_in();
		};
		$ns = DC_Collage_App::NS;
		register_rest_route(
			$ns,
			'/me',
			array(
				array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'rest_get' ), 'permission_callback' => $auth ),
				array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'rest_save' ), 'permission_callback' => $auth ),
			)
		);
		register_rest_route( $ns, '/me/password', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'rest_password' ), 'permission_callback' => $auth ) );
		register_rest_route( $ns, '/me/delete', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'rest_delete' ), 'permission_callback' => $auth ) );
		register_rest_route(
			$ns,
			'/me/photo/(?P<kind>avatar|cover)',
			array(
				array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'rest_photo' ), 'permission_callback' => $auth ),
				array( 'methods' => 'DELETE', 'callback' => array( __CLASS__, 'rest_photo_remove' ), 'permission_callback' => $auth ),
			)
		);
	}

	private static function err( $code, $status = 400 ) {
		return new WP_Error( $code, $code, array( 'status' => $status ) );
	}

	private static function ratio() {
		$r = function_exists( 'UM' ) ? (float) str_replace( ':1', '', (string) UM()->options()->get( 'profile_cover_ratio' ) ) : 0;
		return $r >= 1.5 && $r <= 5 ? $r : 2.7;
	}

	/* ---------------- Cartelle e indirizzi (come Ultimate Member) ---------------- */

	private static function dir( $uid, $create = false ) {
		$base = ( function_exists( 'UM' ) && method_exists( UM()->uploader(), 'get_upload_base_dir' ) )
			? UM()->uploader()->get_upload_base_dir()
			: trailingslashit( wp_upload_dir()['basedir'] ) . 'ultimatemember/';
		$dir = trailingslashit( $base ) . (int) $uid . '/';
		if ( $create && ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		return $dir;
	}

	private static function base_url() {
		$base = ( function_exists( 'UM' ) && method_exists( UM()->uploader(), 'get_upload_base_url' ) )
			? UM()->uploader()->get_upload_base_url()
			: trailingslashit( wp_upload_dir()['baseurl'] ) . 'ultimatemember/';
		return trailingslashit( $base );
	}

	private static function wipe( $uid, $prefix ) {
		$dir = self::dir( $uid );
		if ( ! is_dir( $dir ) ) {
			return;
		}
		foreach ( (array) glob( $dir . $prefix . '*' ) as $f ) {
			if ( is_file( $f ) ) {
				wp_delete_file( $f );
			}
		}
	}

	private static function forget( $uid ) {
		clean_user_cache( $uid );
		if ( function_exists( 'UM' ) && method_exists( UM()->user(), 'remove_cache' ) ) {
			UM()->user()->remove_cache( $uid );
		}
	}

	public static function photo_url( $uid, $kind ) {
		$avatar = 'avatar' === $kind;
		$key    = $avatar ? 'profile_photo' : 'cover_photo';
		if ( ! get_user_meta( $uid, $key, true ) ) {
			return '';
		}
		$file = $avatar ? 'profile_photo-190x190.jpg' : 'cover_photo-600.jpg';
		$path = self::dir( $uid ) . $file;
		if ( ! file_exists( $path ) ) {
			$file = $key . '.jpg';
			$path = self::dir( $uid ) . $file;
			if ( ! file_exists( $path ) ) {
				return '';
			}
		}
		return self::base_url() . (int) $uid . '/' . $file . '?v=' . filemtime( $path );
	}

	/* ---------------- Dati ---------------- */

	private static function me_data( $uid ) {
		$u      = get_userdata( $uid );
		$models = get_user_meta( $uid, DC_Collage_App::META, true );
		$avatar = self::photo_url( $uid, 'avatar' );
		return array(
			'id'           => (int) $uid,
			'first_name'   => (string) $u->first_name,
			'last_name'    => (string) $u->last_name,
			'display_name' => (string) $u->display_name,
			'email'        => (string) $u->user_email,
			'description'  => (string) $u->description,
			'avatar'       => $avatar ? $avatar : get_avatar_url( $uid, array( 'size' => 192 ) ),
			'has_avatar'   => (bool) $avatar,
			'cover'        => self::photo_url( $uid, 'cover' ),
			'cover_ratio'  => self::ratio(),
			'models'       => is_array( $models ) ? count( $models ) : 0,
			'can_delete'   => ! user_can( $uid, 'manage_options' ) && ! user_can( $uid, 'edit_posts' ),
		);
	}

	public static function rest_get() {
		return rest_ensure_response( self::me_data( get_current_user_id() ) );
	}

	public static function rest_save( WP_REST_Request $req ) {
		$uid = get_current_user_id();
		$p   = (array) $req->get_json_params();
		$upd = array( 'ID' => $uid );

		foreach ( array( 'first_name', 'last_name' ) as $k ) {
			if ( isset( $p[ $k ] ) ) {
				$upd[ $k ] = mb_substr( sanitize_text_field( (string) $p[ $k ] ), 0, 40 );
			}
		}
		if ( isset( $p['display_name'] ) ) {
			$dn = mb_substr( sanitize_text_field( (string) $p['display_name'] ), 0, 40 );
			if ( mb_strlen( $dn ) < 2 ) {
				return self::err( 'name_short' );
			}
			$upd['display_name'] = $dn;
		}
		if ( isset( $p['description'] ) ) {
			$upd['description'] = mb_substr( sanitize_textarea_field( (string) $p['description'] ), 0, 300 );
		}
		if ( isset( $p['email'] ) ) {
			$em = sanitize_email( (string) $p['email'] );
			if ( ! is_email( $em ) ) {
				return self::err( 'email_invalid' );
			}
			$other = email_exists( $em );
			if ( $other && (int) $other !== (int) $uid ) {
				return self::err( 'email_taken' );
			}
			$upd['user_email'] = $em;
		}
		$r = wp_update_user( $upd );
		if ( is_wp_error( $r ) ) {
			return self::err( 'save_failed', 500 );
		}
		self::forget( $uid );
		return rest_ensure_response( self::me_data( $uid ) );
	}

	public static function rest_password( WP_REST_Request $req ) {
		$uid = get_current_user_id();
		$p   = (array) $req->get_json_params();
		$cur = isset( $p['current'] ) ? (string) $p['current'] : '';
		$new = isset( $p['new'] ) ? (string) $p['new'] : '';
		$u   = get_userdata( $uid );
		if ( ! wp_check_password( $cur, $u->user_pass, $uid ) ) {
			return self::err( 'wrong_password', 403 );
		}
		if ( strlen( $new ) < 8 || strlen( $new ) > 200 ) {
			return self::err( 'weak_password' );
		}
		$r = wp_update_user( array( 'ID' => $uid, 'user_pass' => $new ) ); // WordPress rinnova da solo l'accesso di chi cambia la propria password.
		if ( is_wp_error( $r ) ) {
			return self::err( 'save_failed', 500 );
		}
		return rest_ensure_response( array( 'ok' => true, 'nonce' => wp_create_nonce( 'wp_rest' ) ) );
	}

	public static function rest_delete( WP_REST_Request $req ) {
		$uid = get_current_user_id();
		if ( user_can( $uid, 'manage_options' ) || user_can( $uid, 'edit_posts' ) ) {
			return self::err( 'forbidden', 403 ); // gli account di gestione si eliminano solo dal backend
		}
		$p = (array) $req->get_json_params();
		$u = get_userdata( $uid );
		if ( ! wp_check_password( isset( $p['password'] ) ? (string) $p['password'] : '', $u->user_pass, $uid ) ) {
			return self::err( 'wrong_password', 403 );
		}
		require_once ABSPATH . 'wp-admin/includes/user.php';
		wp_logout();
		wp_delete_user( $uid );
		return rest_ensure_response( array( 'ok' => true ) );
	}

	/* ---------------- Foto e copertina ---------------- */

	public static function rest_photo( WP_REST_Request $req ) {
		$uid  = get_current_user_id();
		$kind = (string) $req['kind'];

		// al massimo 30 caricamenti all'ora per utente
		$tk = 'dcc_up_' . $uid;
		$n  = (int) get_transient( $tk );
		if ( $n >= 30 ) {
			return self::err( 'limit', 429 );
		}
		set_transient( $tk, $n + 1, HOUR_IN_SECONDS );

		$files = $req->get_file_params();
		if ( empty( $files['file']['tmp_name'] ) || ! is_uploaded_file( $files['file']['tmp_name'] ) ) {
			return self::err( 'bad_image' );
		}
		if ( (int) $files['file']['size'] > self::MAX_UPLOAD ) {
			return self::err( 'too_big', 413 );
		}
		$r = self::store( $uid, $kind, $files['file']['tmp_name'] );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		return rest_ensure_response( self::me_data( $uid ) );
	}

	public static function rest_photo_remove( WP_REST_Request $req ) {
		$uid = get_current_user_id();
		self::remove( $uid, (string) $req['kind'] );
		return rest_ensure_response( self::me_data( $uid ) );
	}

	/** Salva l'immagine (già ritagliata dal browser) e crea le miniature, come fa Ultimate Member. */
	private static function store( $uid, $kind, $tmp ) {
		$mime = wp_get_image_mime( $tmp );
		if ( ! in_array( $mime, array( 'image/jpeg', 'image/png', 'image/webp' ), true ) ) {
			return self::err( 'bad_image' );
		}
		$info = wp_getimagesize( $tmp );
		if ( ! $info || $info[0] < 64 || $info[1] < 32 || $info[0] > 4000 || $info[1] > 4000 ) {
			return self::err( 'bad_image' );
		}
		$avatar = 'avatar' === $kind;
		$key    = $avatar ? 'profile_photo' : 'cover_photo';
		$ratio  = self::ratio();
		$w      = $avatar ? 512 : 1620;
		$h      = $avatar ? 512 : (int) round( 1620 / $ratio );

		$ed = wp_get_image_editor( $tmp ); // ricodifica il file: elimina metadati e contenuti nascosti
		if ( is_wp_error( $ed ) ) {
			return self::err( 'bad_image' );
		}
		$ed->resize( $w, $h, true );
		$ed->set_quality( 88 );

		$dir = self::dir( $uid, true );
		self::wipe( $uid, $key );
		$main  = $dir . $key . '.jpg';
		$saved = $ed->save( $main, 'image/jpeg' );
		if ( is_wp_error( $saved ) ) {
			return self::err( 'save_failed', 500 );
		}

		$sizes = function_exists( 'UM' ) ? (array) UM()->options()->get( $avatar ? 'photo_thumb_sizes' : 'cover_thumb_sizes' ) : array();
		$sizes = $sizes ? array_map( 'intval', $sizes ) : ( $avatar ? array( 40, 80, 190 ) : array( 300, 600 ) );
		foreach ( $sizes as $t ) {
			if ( $t < 16 || $t > 2000 ) {
				continue;
			}
			$e2 = wp_get_image_editor( $main );
			if ( is_wp_error( $e2 ) ) {
				continue;
			}
			$e2->resize( $t, $avatar ? $t : (int) round( $t / $ratio ), true );
			$e2->set_quality( 88 );
			$e2->save( $dir . ( $avatar ? "profile_photo-{$t}x{$t}.jpg" : "cover_photo-{$t}.jpg" ), 'image/jpeg' );
		}

		update_user_meta( $uid, $key, $key . '.jpg' );
		delete_user_meta( $uid, $key . '_metadata' );
		self::forget( $uid );
		return true;
	}

	public static function remove( $uid, $kind ) {
		$key = 'avatar' === $kind ? 'profile_photo' : 'cover_photo';
		self::wipe( $uid, $key );
		delete_user_meta( $uid, $key );
		delete_user_meta( $uid, $key . '_metadata' );
		self::forget( $uid );
	}

	/* ---------------- Backend: riquadro nella scheda utente ---------------- */

	public static function admin_box( $user ) {
		if ( ! current_user_can( 'edit_user', $user->ID ) ) {
			return;
		}
		$av     = self::photo_url( $user->ID, 'avatar' );
		$cv     = self::photo_url( $user->ID, 'cover' );
		$models = get_user_meta( $user->ID, DC_Collage_App::META, true );
		wp_nonce_field( 'dcc_user_photos_' . $user->ID, 'dcc_user_photos_nonce' );
		?>
		<h2>DCollage</h2>
		<table class="form-table" role="presentation">
			<tr>
				<th>Foto profilo</th>
				<td>
					<?php if ( $av ) : ?>
						<img src="<?php echo esc_url( $av ); ?>" width="96" height="96" style="border-radius:50%;object-fit:cover;display:block;margin-bottom:8px" alt="">
						<label><input type="checkbox" name="dcc_rm_avatar" value="1"> Rimuovi la foto profilo</label>
					<?php else : ?>
						<span class="description">Nessuna foto caricata dall'utente.</span>
					<?php endif; ?>
				</td>
			</tr>
			<tr>
				<th>Copertina</th>
				<td>
					<?php if ( $cv ) : ?>
						<img src="<?php echo esc_url( $cv ); ?>" style="max-width:360px;width:100%;border-radius:8px;display:block;margin-bottom:8px" alt="">
						<label><input type="checkbox" name="dcc_rm_cover" value="1"> Rimuovi la copertina</label>
					<?php else : ?>
						<span class="description">Nessuna copertina caricata dall'utente.</span>
					<?php endif; ?>
				</td>
			</tr>
			<tr>
				<th>Modelli salvati nell'app</th>
				<td><?php echo (int) ( is_array( $models ) ? count( $models ) : 0 ); ?></td>
			</tr>
		</table>
		<?php
	}

	public static function admin_save( $uid ) {
		if ( ! current_user_can( 'edit_user', $uid ) || empty( $_POST['dcc_user_photos_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['dcc_user_photos_nonce'] ) ), 'dcc_user_photos_' . $uid ) ) {
			return;
		}
		if ( ! empty( $_POST['dcc_rm_avatar'] ) ) {
			self::remove( $uid, 'avatar' );
		}
		if ( ! empty( $_POST['dcc_rm_cover'] ) ) {
			self::remove( $uid, 'cover' );
		}
	}
}

DC_Collage_Profile::init();
