<?php
/**
 * AI Assistant: the AI user and its application passwords.
 *
 * @package ColorMag
 * @since   4.3.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * Creates a limited user for AI apps and manages its connections.
 *
 * @since 4.3.0
 */
class ColorMag_AI_Connect {

	/**
	 * Role given to the AI user.
	 *
	 * @var string
	 */
	const ROLE = 'colormag_ai';

	/**
	 * Login of the AI user.
	 *
	 * @var string
	 */
	const LOGIN = 'colormag-ai';

	/**
	 * REST namespace.
	 *
	 * @var string
	 */
	const REST_NAMESPACE = 'colormag/v1';

	/**
	 * Hook everything up.
	 *
	 * @since 4.3.0
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
		add_action( 'update_option_' . ColorMag_AI_Assistant::OPTION, array( __CLASS__, 'sync_role' ) );
		add_action( 'add_option_' . ColorMag_AI_Assistant::OPTION, array( __CLASS__, 'sync_role' ) );
	}

	/**
	 * Rights the AI user needs for what the owner allowed. No publishing, deleting or admin rights.
	 *
	 * @since 4.3.0
	 *
	 * @return array Capability => true.
	 */
	public static function role_caps() {
		$caps = array( 'read' => true );

		if ( 'off' !== ColorMag_AI_Assistant::access( 'theme_settings' ) ) {
			$caps['edit_theme_options'] = true;
		}

		if ( 'off' !== ColorMag_AI_Assistant::access( 'content' ) ) {
			$caps['edit_posts']        = true;
			$caps['edit_pages']        = true;
			$caps['edit_others_posts'] = true;
			$caps['edit_others_pages'] = true;
		}

		return $caps;
	}

	/**
	 * Keep the role's rights in step with the settings, so the password can do no more than the abilities allow.
	 *
	 * @since 4.3.0
	 */
	public static function sync_role() {
		remove_role( self::ROLE );
		add_role( self::ROLE, __( 'ColorMag AI', 'colormag' ), self::role_caps() );
	}

	/**
	 * Get the AI user, if one was made.
	 *
	 * @since 4.3.0
	 *
	 * @return WP_User|null
	 */
	public static function ai_user() {
		$users = get_users(
			array(
				'role'   => self::ROLE,
				'number' => 1,
			)
		);

		return $users ? $users[0] : null;
	}

	/**
	 * Make the AI user if needed, and a new application password for it.
	 *
	 * @since 4.3.0
	 *
	 * @param string $app_name Name of the AI app, used as the password name.
	 * @return array|WP_Error Login, password (shown once) and server address.
	 */
	public static function create_connection( $app_name ) {
		if ( ! wp_is_application_passwords_available() ) {
			return new WP_Error( 'colormag_ai_app_passwords_off', __( 'Application passwords are turned off on this site. They need https, and a host or security plugin may also turn them off.', 'colormag' ), array( 'status' => 400 ) );
		}

		self::sync_role();

		$user = self::ai_user();

		if ( ! $user ) {
			$user = self::create_user();

			if ( is_wp_error( $user ) ) {
				return $user;
			}
		}

		$app_name = substr( sanitize_text_field( $app_name ), 0, 60 );
		$created  = WP_Application_Passwords::create_new_application_password(
			$user->ID,
			array( 'name' => '' === $app_name ? __( 'AI app', 'colormag' ) : $app_name )
		);

		if ( is_wp_error( $created ) ) {
			return $created;
		}

		return array(
			'login'       => $user->user_login,
			'password'    => $created[0],
			'endpoint'    => rest_url( 'mcp/mcp-adapter-default-server' ),
			'connections' => self::connections(),
		);
	}

	/**
	 * Make the AI user. Its password is random and never shown, and its email can never receive mail.
	 *
	 * @since 4.3.0
	 *
	 * @return WP_User|WP_Error
	 */
	private static function create_user() {
		$login = self::LOGIN;
		$count = 1;

		while ( username_exists( $login ) ) {
			++$count;
			$login = self::LOGIN . '-' . $count;
		}

		$id = wp_insert_user(
			array(
				'user_login'           => $login,
				'user_pass'            => wp_generate_password( 64, true, true ),
				'user_email'           => $login . '@example.invalid',
				'display_name'         => __( 'ColorMag AI', 'colormag' ),
				'role'                 => self::ROLE,
				'show_admin_bar_front' => 'false',
			)
		);

		return is_wp_error( $id ) ? $id : get_userdata( $id );
	}

	/**
	 * Application passwords of the AI user.
	 *
	 * @since 4.3.0
	 *
	 * @return array List of uuid, name, created and last_used.
	 */
	public static function connections() {
		$user = self::ai_user();

		if ( ! $user ) {
			return array();
		}

		return array_values(
			array_map(
				function ( $item ) {
					return array(
						'uuid'      => $item['uuid'],
						'name'      => $item['name'],
						'created'   => (int) $item['created'],
						'last_used' => (int) $item['last_used'],
					);
				},
				WP_Application_Passwords::get_user_application_passwords( $user->ID )
			)
		);
	}

	/**
	 * Remove one application password, or all of them when no uuid is given.
	 *
	 * @since 4.3.0
	 *
	 * @param string $uuid Password uuid, or empty for all.
	 * @return array Remaining connections.
	 */
	public static function remove_connection( $uuid = '' ) {
		$user = self::ai_user();

		if ( $user ) {
			if ( '' === $uuid ) {
				WP_Application_Passwords::delete_all_application_passwords( $user->ID );
			} else {
				WP_Application_Passwords::delete_application_password( $user->ID, $uuid );
			}
		}

		return self::connections();
	}

	/**
	 * Register the dashboard routes.
	 *
	 * @since 4.3.0
	 */
	public static function register_routes() {
		register_rest_route(
			self::REST_NAMESPACE,
			'/ai/connections',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'rest_list' ),
					'permission_callback' => array( __CLASS__, 'can_manage' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( __CLASS__, 'rest_create' ),
					'permission_callback' => array( __CLASS__, 'can_manage' ),
					'args'                => array(
						'app' => array(
							'type'              => 'string',
							'default'           => '',
							'sanitize_callback' => 'sanitize_text_field',
						),
					),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( __CLASS__, 'rest_delete' ),
					'permission_callback' => array( __CLASS__, 'can_manage' ),
					'args'                => array(
						'uuid' => array(
							'type'              => 'string',
							'default'           => '',
							'sanitize_callback' => 'sanitize_text_field',
						),
					),
				),
			)
		);
	}

	/**
	 * Only site admins may create users and passwords for AI apps.
	 *
	 * @since 4.3.0
	 *
	 * @return bool
	 */
	public static function can_manage() {
		return current_user_can( 'manage_options' ) && current_user_can( 'create_users' );
	}

	/**
	 * List connections.
	 *
	 * @since 4.3.0
	 *
	 * @return WP_REST_Response
	 */
	public static function rest_list() {
		return rest_ensure_response( self::connections() );
	}

	/**
	 * Create a connection.
	 *
	 * @since 4.3.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function rest_create( $request ) {
		return rest_ensure_response( self::create_connection( $request['app'] ) );
	}

	/**
	 * Remove one connection, or all.
	 *
	 * @since 4.3.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function rest_delete( $request ) {
		return rest_ensure_response( self::remove_connection( $request['uuid'] ) );
	}
}

ColorMag_AI_Connect::init();
