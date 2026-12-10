<?php
/**
 * AI Assistant: menu and widget abilities.
 *
 * @package ColorMag
 * @since   4.3.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * Lets AI apps read and change menus and widgets through the same Customizer changeset as theme settings.
 *
 * @since 4.3.0
 */
class ColorMag_AI_Menus_Widgets {

	/**
	 * Kinds of menu item the AI can add.
	 *
	 * @var string[]
	 */
	const ITEM_TYPES = array( 'custom', 'page', 'post', 'category' );

	/**
	 * Register the menu and widget abilities.
	 *
	 * @since 4.3.0
	 *
	 * @param bool $can_change Whether the change abilities are allowed too.
	 */
	public static function register( $can_change ) {
		$empty = array(
			'type'                 => 'object',
			'default'              => array(),
			'additionalProperties' => false,
			'properties'           => array(),
		);

		wp_register_ability(
			'colormag/list-menus',
			array(
				'label'               => __( 'List menus', 'colormag' ),
				'description'         => __( 'Lists the site menus with their items (ID, title, link, type, parent and position) and the menu locations of the theme. To choose which menu shows in a location, change the theme setting nav_menu_locations[location].', 'colormag' ),
				'category'            => ColorMag_AI_Assistant::CATEGORY,
				'input_schema'        => $empty,
				'execute_callback'    => array( __CLASS__, 'list_menus' ),
				'permission_callback' => array( 'ColorMag_AI_Theme_Settings', 'can_read' ),
				'meta'                => ColorMag_AI_Assistant::ability_meta( true ),
			)
		);

		wp_register_ability(
			'colormag/list-widgets',
			array(
				'label'               => __( 'List widgets', 'colormag' ),
				'description'         => __( 'Lists the widget areas with the widgets in each (ID, type and settings), and the widget types that can be added.', 'colormag' ),
				'category'            => ColorMag_AI_Assistant::CATEGORY,
				'input_schema'        => $empty,
				'execute_callback'    => array( __CLASS__, 'list_widgets' ),
				'permission_callback' => array( 'ColorMag_AI_Theme_Settings', 'can_read' ),
				'meta'                => ColorMag_AI_Assistant::ability_meta( true ),
			)
		);

		if ( ! $can_change ) {
			return;
		}

		wp_register_ability(
			'colormag/update-menu',
			array(
				'label'               => __( 'Change a menu', 'colormag' ),
				'description'         => __( 'Adds, renames, moves or removes items in one menu. Get item IDs from the list menus ability. New items link to a page, post or category by ID, or to any URL with type custom. Changes go into the same Customizer changeset as theme settings, so they wait for the owner when they want to approve changes first.', 'colormag' ),
				'category'            => ColorMag_AI_Assistant::CATEGORY,
				'input_schema'        => array(
					'type'                 => 'object',
					'required'             => array( 'menu_id' ),
					'additionalProperties' => false,
					'properties'           => array(
						'menu_id' => array(
							'type'        => 'integer',
							'description' => __( 'Menu ID from the list menus ability.', 'colormag' ),
						),
						'add'     => array(
							'type'  => 'array',
							'items' => array(
								'type'       => 'object',
								'required'   => array( 'type' ),
								'properties' => array(
									'type'      => array( 'enum' => self::ITEM_TYPES ),
									'object_id' => array( 'type' => 'integer' ),
									'title'     => array( 'type' => 'string' ),
									'url'       => array( 'type' => 'string' ),
									'parent'    => array( 'type' => 'integer' ),
									'position'  => array( 'type' => 'integer' ),
								),
							),
						),
						'rename'  => array(
							'type'  => 'array',
							'items' => array(
								'type'       => 'object',
								'required'   => array( 'id', 'title' ),
								'properties' => array(
									'id'    => array( 'type' => 'integer' ),
									'title' => array( 'type' => 'string' ),
									'url'   => array( 'type' => 'string' ),
								),
							),
						),
						'move'    => array(
							'type'  => 'array',
							'items' => array(
								'type'       => 'object',
								'required'   => array( 'id' ),
								'properties' => array(
									'id'       => array( 'type' => 'integer' ),
									'parent'   => array( 'type' => 'integer' ),
									'position' => array( 'type' => 'integer' ),
								),
							),
						),
						'remove'  => array(
							'type'  => 'array',
							'items' => array( 'type' => 'integer' ),
						),
					),
				),
				'execute_callback'    => array( __CLASS__, 'update_menu' ),
				'permission_callback' => array( 'ColorMag_AI_Theme_Settings', 'can_change' ),
				'meta'                => ColorMag_AI_Assistant::ability_meta( false ),
			)
		);

		wp_register_ability(
			'colormag/update-widgets',
			array(
				'label'               => __( 'Change widgets', 'colormag' ),
				'description'         => __( 'Changes widget settings, adds widgets to a widget area or removes them. Get widget IDs, types and setting names from the list widgets ability. Changes go into the same Customizer changeset as theme settings, so they wait for the owner when they want to approve changes first.', 'colormag' ),
				'category'            => ColorMag_AI_Assistant::CATEGORY,
				'input_schema'        => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'properties'           => array(
						'change' => array(
							'type'  => 'array',
							'items' => array(
								'type'       => 'object',
								'required'   => array( 'id', 'settings' ),
								'properties' => array(
									'id'       => array( 'type' => 'string' ),
									'settings' => array( 'type' => 'object' ),
								),
							),
						),
						'add'    => array(
							'type'  => 'array',
							'items' => array(
								'type'       => 'object',
								'required'   => array( 'sidebar', 'type' ),
								'properties' => array(
									'sidebar'  => array( 'type' => 'string' ),
									'type'     => array( 'type' => 'string' ),
									'settings' => array( 'type' => 'object' ),
									'position' => array( 'type' => 'integer' ),
								),
							),
						),
						'remove' => array(
							'type'  => 'array',
							'items' => array( 'type' => 'string' ),
						),
					),
				),
				'execute_callback'    => array( __CLASS__, 'update_widgets' ),
				'permission_callback' => array( 'ColorMag_AI_Theme_Settings', 'can_change' ),
				'meta'                => ColorMag_AI_Assistant::ability_meta( false ),
			)
		);
	}

	/**
	 * List menus, their items and the theme's menu locations.
	 *
	 * @since 4.3.0
	 *
	 * @return array
	 */
	public static function list_menus() {
		$assigned = get_nav_menu_locations();
		$menus    = array();

		foreach ( wp_get_nav_menus() as $menu ) {
			$items = wp_get_nav_menu_items( $menu->term_id );

			$menus[] = array(
				'id'        => (int) $menu->term_id,
				'name'      => $menu->name,
				'locations' => array_keys( array_map( 'intval', $assigned ), (int) $menu->term_id, true ),
				'items'     => array_map(
					function ( $item ) {
						return array(
							'id'        => (int) $item->ID,
							'title'     => $item->title,
							'url'       => $item->url,
							'type'      => 'custom' === $item->type ? 'custom' : $item->object,
							'object_id' => (int) $item->object_id,
							'parent'    => (int) $item->menu_item_parent,
							'position'  => (int) $item->menu_order,
						);
					},
					$items ? $items : array()
				),
			);
		}

		return array(
			'menus'     => $menus,
			'locations' => get_registered_nav_menus(),
		);
	}

	/**
	 * Add, rename, move or remove items in one menu.
	 *
	 * @since 4.3.0
	 *
	 * @param array $input Ability input.
	 * @return array|WP_Error
	 */
	public static function update_menu( $input = array() ) {
		$menu_id = isset( $input['menu_id'] ) ? absint( $input['menu_id'] ) : 0;

		if ( ! wp_get_nav_menu_object( $menu_id ) ) {
			return new WP_Error( 'colormag_ai_no_menu', __( 'There is no menu with this ID. Use the list menus ability.', 'colormag' ) );
		}

		$items    = wp_get_nav_menu_items( $menu_id );
		$ids      = $items ? array_map( 'intval', wp_list_pluck( $items, 'ID' ) ) : array();
		$last     = $items ? max( array_map( 'intval', wp_list_pluck( $items, 'menu_order' ) ) ) : 0;
		$values   = array();
		$rejected = array();

		foreach ( self::input_list( $input, 'add' ) as $index => $add ) {
			$value = self::new_item( $add, $menu_id, $ids, ++$last );

			if ( is_wp_error( $value ) ) {
				$rejected[ 'add ' . $index ] = $value->get_error_message();
				continue;
			}

			$values[ 'nav_menu_item[' . ( -1 - $index - wp_rand( 1, 99999 ) * 100 ) . ']' ] = $value;
		}

		$parents = array();

		foreach ( $items ? $items : array() as $item ) {
			$staged = self::pending( 'nav_menu_item[' . $item->ID . ']' );

			$parents[ (int) $item->ID ] = is_array( $staged ) && isset( $staged['menu_item_parent'] ) ? (int) $staged['menu_item_parent'] : (int) $item->menu_item_parent;
		}

		$changes = array(
			'rename' => self::input_list( $input, 'rename' ),
			'move'   => self::input_list( $input, 'move' ),
		);

		foreach ( $changes as $action => $list ) {
			foreach ( $list as $change ) {
				$id = isset( $change['id'] ) ? absint( $change['id'] ) : 0;

				if ( ! in_array( $id, $ids, true ) ) {
					$rejected[ $action . ' ' . $id ] = __( 'This item is not in the menu.', 'colormag' );
					continue;
				}

				$key   = 'nav_menu_item[' . $id . ']';
				$value = isset( $values[ $key ] ) ? $values[ $key ] : self::current_value( $key );

				if ( 'rename' === $action ) {
					$value['title'] = sanitize_text_field( $change['title'] );

					if ( isset( $change['url'] ) && 'custom' === $value['type'] ) {
						$value['url'] = esc_url_raw( $change['url'] );

						if ( ! $value['url'] ) {
							$rejected[ $action . ' ' . $id ] = __( 'This URL type is not allowed. Use an http or https link.', 'colormag' );
							continue;
						}
					}
				} else {
					if ( isset( $change['parent'] ) ) {
						$parent = absint( $change['parent'] );

						if ( $parent && ! in_array( $parent, $ids, true ) ) {
							$rejected[ $action . ' ' . $id ] = __( 'The parent must be another item in the same menu.', 'colormag' );
							continue;
						}

						if ( $parent && self::is_descendant( $parents, $parent, $id ) ) {
							$rejected[ $action . ' ' . $id ] = __( 'This would put the item under one of its own sub-items, which makes a loop. Move that sub-item first.', 'colormag' );
							continue;
						}

						$value['menu_item_parent'] = $parent;
						$parents[ $id ]            = $parent;
					}

					if ( isset( $change['position'] ) ) {
						$value['position'] = max( 1, (int) $change['position'] );
					}
				}

				$values[ $key ] = $value;
			}
		}

		foreach ( self::input_list( $input, 'remove' ) as $id ) {
			$id = absint( $id );

			if ( ! in_array( $id, $ids, true ) ) {
				$rejected[ 'remove ' . $id ] = __( 'This item is not in the menu.', 'colormag' );
				continue;
			}

			$values[ 'nav_menu_item[' . $id . ']' ] = false;
		}

		return self::save( $values, $rejected );
	}

	/**
	 * List widget areas, their widgets and the widget types that can be added.
	 *
	 * @since 4.3.0
	 *
	 * @return array
	 */
	public static function list_widgets() {
		global $wp_registered_sidebars, $wp_widget_factory;

		$sidebars = wp_get_sidebars_widgets();
		$areas    = array();

		foreach ( $wp_registered_sidebars as $sidebar_id => $sidebar ) {
			$widgets = array();

			foreach ( isset( $sidebars[ $sidebar_id ] ) ? (array) $sidebars[ $sidebar_id ] : array() as $widget_id ) {
				$parsed = self::parse_widget_id( $widget_id );

				if ( ! $parsed ) {
					continue;
				}

				$object    = $wp_widget_factory->get_widget_object( $parsed['id_base'] );
				$widgets[] = array(
					'id'       => $widget_id,
					'type'     => $parsed['id_base'],
					'name'     => $object ? $object->name : $parsed['id_base'],
					'settings' => self::instance( $parsed['id_base'], $parsed['number'] ),
				);
			}

			$areas[] = array(
				'id'      => $sidebar_id,
				'name'    => $sidebar['name'],
				'widgets' => $widgets,
			);
		}

		$types = array();

		foreach ( $wp_widget_factory->widgets as $object ) {
			$types[] = array(
				'type' => $object->id_base,
				'name' => $object->name,
			);
		}

		return array(
			'areas' => $areas,
			'types' => $types,
		);
	}

	/**
	 * Change, add or remove widgets.
	 *
	 * @since 4.3.0
	 *
	 * @param array $input Ability input.
	 * @return array|WP_Error
	 */
	public static function update_widgets( $input = array() ) {
		global $wp_registered_sidebars, $wp_widget_factory;

		$widgets  = ColorMag_AI_Theme_Settings::manager()->widgets;
		$sidebars = wp_get_sidebars_widgets();
		foreach ( $sidebars as $sidebar_id => $list ) {
			$staged = self::pending( 'sidebars_widgets[' . $sidebar_id . ']' );

			if ( is_array( $staged ) ) {
				$sidebars[ $sidebar_id ] = $staged;
			}
		}
		$lists    = array();
		$values   = array();
		$rejected = array();
		$numbers  = array();

		if ( ! $widgets ) {
			return new WP_Error( 'colormag_ai_no_widgets', __( 'Widgets cannot be changed on this site.', 'colormag' ) );
		}

		foreach ( self::input_list( $input, 'change' ) as $change ) {
			$widget_id = isset( $change['id'] ) ? sanitize_key( $change['id'] ) : '';
			$parsed    = self::parse_widget_id( $widget_id );
			$object    = $parsed ? $wp_widget_factory->get_widget_object( $parsed['id_base'] ) : null;

			if ( ! $object || ! self::sidebar_of( $sidebars, $widget_id ) ) {
				$rejected[ 'change ' . $widget_id ] = __( 'This widget is not in a widget area. Use the list widgets ability.', 'colormag' );
				continue;
			}

			$old      = self::staged_instance( $widgets, $parsed['id_base'], $parsed['number'] );
			$settings = isset( $change['settings'] ) && is_array( $change['settings'] ) ? $change['settings'] : array();
			$instance = $object->update( array_merge( $old, $settings ), $old );

			if ( ! is_array( $instance ) ) {
				$rejected[ 'change ' . $widget_id ] = __( 'The widget refused these settings.', 'colormag' );
				continue;
			}

			$values[ $widgets->get_setting_id( $widget_id ) ] = $widgets->sanitize_widget_js_instance( $instance, $parsed['id_base'] );
		}

		foreach ( self::input_list( $input, 'add' ) as $index => $add ) {
			$sidebar = isset( $add['sidebar'] ) ? sanitize_key( $add['sidebar'] ) : '';
			$id_base = isset( $add['type'] ) ? sanitize_key( $add['type'] ) : '';
			$object  = $wp_widget_factory->get_widget_object( $id_base );

			if ( ! isset( $wp_registered_sidebars[ $sidebar ] ) || ! $object ) {
				$rejected[ 'add ' . $index ] = __( 'Unknown widget area or widget type. Use the list widgets ability.', 'colormag' );
				continue;
			}

			$settings = isset( $add['settings'] ) && is_array( $add['settings'] ) ? $add['settings'] : array();
			$instance = $object->update( $settings, array() );

			if ( ! is_array( $instance ) ) {
				$rejected[ 'add ' . $index ] = __( 'The widget refused these settings.', 'colormag' );
				continue;
			}

			if ( ! isset( $numbers[ $id_base ] ) ) {
				$numbers[ $id_base ] = self::max_number( $id_base );
			}

			++$numbers[ $id_base ];

			$widget_id = $id_base . '-' . $numbers[ $id_base ];
			$list      = isset( $lists[ $sidebar ] ) ? $lists[ $sidebar ] : ( isset( $sidebars[ $sidebar ] ) ? (array) $sidebars[ $sidebar ] : array() );
			$position  = isset( $add['position'] ) ? max( 0, (int) $add['position'] - 1 ) : count( $list );

			array_splice( $list, $position, 0, array( $widget_id ) );

			$lists[ $sidebar ]                                = $list;
			$values[ $widgets->get_setting_id( $widget_id ) ] = $widgets->sanitize_widget_js_instance( $instance, $id_base );
		}

		foreach ( self::input_list( $input, 'remove' ) as $widget_id ) {
			$widget_id = sanitize_key( $widget_id );
			$sidebar   = self::sidebar_of( $sidebars, $widget_id );

			if ( ! $sidebar ) {
				$rejected[ 'remove ' . $widget_id ] = __( 'This widget is not in a widget area.', 'colormag' );
				continue;
			}

			$list              = isset( $lists[ $sidebar ] ) ? $lists[ $sidebar ] : (array) $sidebars[ $sidebar ];
			$lists[ $sidebar ] = array_values( array_diff( $list, array( $widget_id ) ) );
		}

		foreach ( $lists as $sidebar => $list ) {
			$values[ 'sidebars_widgets[' . $sidebar . ']' ] = $list;
		}

		return self::save( $values, $rejected );
	}

	/**
	 * Validate values with each setting's own callbacks, then save them into the AI changeset.
	 *
	 * @since 4.3.0
	 *
	 * @param array $values   Map of setting ID to new value.
	 * @param array $rejected Reasons for anything already skipped.
	 * @return array|WP_Error
	 */
	private static function save( $values, $rejected ) {
		$manager = ColorMag_AI_Theme_Settings::manager();
		$data    = array();

		$manager->add_dynamic_settings( array_keys( $values ) );

		foreach ( $values as $id => $value ) {
			$value   = json_decode( wp_json_encode( $value ), true );
			$setting = $manager->get_setting( $id );
			$clean   = $setting ? $setting->sanitize( $value ) : null;

			if ( null === $clean || is_wp_error( $clean ) || is_wp_error( $setting->validate( $clean ) ) ) {
				$rejected[ $id ] = __( 'This value is not allowed.', 'colormag' );
				continue;
			}

			$data[ $id ] = array( 'value' => $value );
		}

		return ColorMag_AI_Theme_Settings::save_changeset( $data, $rejected );
	}

	/**
	 * Build the Customizer value for a new menu item.
	 *
	 * @since 4.3.0
	 *
	 * @param array $add      Item from the input.
	 * @param int   $menu_id  Menu ID.
	 * @param int[] $ids      IDs of the items already in the menu.
	 * @param int   $position Position to use when none is given.
	 * @return array|WP_Error
	 */
	private static function new_item( $add, $menu_id, $ids, $position ) {
		$type      = isset( $add['type'] ) && in_array( $add['type'], self::ITEM_TYPES, true ) ? $add['type'] : '';
		$object_id = isset( $add['object_id'] ) ? absint( $add['object_id'] ) : 0;
		$title     = isset( $add['title'] ) ? sanitize_text_field( $add['title'] ) : '';
		$url       = isset( $add['url'] ) ? esc_url_raw( $add['url'] ) : '';
		$parent    = isset( $add['parent'] ) ? absint( $add['parent'] ) : 0;

		if ( $parent && ! in_array( $parent, $ids, true ) ) {
			return new WP_Error( 'colormag_ai_bad_parent', __( 'The parent must be an item already in this menu.', 'colormag' ) );
		}

		if ( 'custom' === $type ) {
			if ( ! $url && ! empty( $add['url'] ) ) {
				return new WP_Error( 'colormag_ai_bad_url', __( 'This URL type is not allowed. Use an http or https link.', 'colormag' ) );
			}

			if ( ! $url || ! $title ) {
				return new WP_Error( 'colormag_ai_bad_link', __( 'A custom link needs a title and a URL.', 'colormag' ) );
			}
		} elseif ( 'category' === $type ) {
			if ( ! term_exists( $object_id, 'category' ) ) {
				return new WP_Error( 'colormag_ai_bad_object', __( 'There is no category with this ID.', 'colormag' ) );
			}
		} elseif ( ! $type || get_post_type( $object_id ) !== $type || 'publish' !== get_post_status( $object_id ) ) {
			return new WP_Error( 'colormag_ai_bad_object', __( 'Menus can only link to a published page or post. Give its ID.', 'colormag' ) );
		}

		return array(
			'object_id'        => 'custom' === $type ? 0 : $object_id,
			'object'           => $type,
			'type'             => 'custom' === $type ? 'custom' : ( 'category' === $type ? 'taxonomy' : 'post_type' ),
			'title'            => $title,
			'url'              => 'custom' === $type ? $url : '',
			'menu_item_parent' => $parent,
			'position'         => isset( $add['position'] ) ? max( 1, (int) $add['position'] ) : $position,
			'nav_menu_term_id' => $menu_id,
			'status'           => 'publish',
			'target'           => '',
			'attr_title'       => '',
			'description'      => '',
			'classes'          => '',
			'xfn'              => '',
			'original_title'   => '',
		);
	}

	/**
	 * Current Customizer value of a menu item setting.
	 *
	 * @since 4.3.0
	 *
	 * @param string $key Setting ID.
	 * @return array
	 */
	private static function current_value( $key ) {
		$staged = self::pending( $key );

		if ( is_array( $staged ) ) {
			return $staged;
		}

		$manager = ColorMag_AI_Theme_Settings::manager();

		$manager->add_dynamic_settings( array( $key ) );

		$setting = $manager->get_setting( $key );
		$value   = $setting ? $setting->value() : array();

		return is_array( $value ) ? $value : array();
	}

	/**
	 * Whether an item is the same as, or sits below, another item.
	 *
	 * @since 4.3.0
	 *
	 * @param int[] $parents Map of item ID to parent ID.
	 * @param int   $item    Item to check.
	 * @param int   $other   Item it might sit below.
	 * @return bool
	 */
	private static function is_descendant( $parents, $item, $other ) {
		for ( $depth = 0; $item && $depth < 100; $depth++ ) {
			if ( $item === $other ) {
				return true;
			}

			$item = isset( $parents[ $item ] ) ? $parents[ $item ] : 0;
		}

		return false;
	}

	/**
	 * Value of a setting in the AI's waiting changeset, if it has one.
	 *
	 * @since 4.3.0
	 *
	 * @param string $id Setting ID.
	 * @return mixed|null
	 */
	private static function pending( $id ) {
		$manager = ColorMag_AI_Theme_Settings::manager();

		$manager->add_dynamic_settings( array( $id ) );

		$values = $manager->unsanitized_post_values();

		return array_key_exists( $id, $values ) ? $values[ $id ] : null;
	}

	/**
	 * Settings of one widget, from the waiting changeset first and the live site second.
	 *
	 * @since 4.3.0
	 *
	 * @param WP_Customize_Widgets $widgets Customizer widgets.
	 * @param string               $id_base Widget type.
	 * @param int                  $number  Widget number.
	 * @return array
	 */
	private static function staged_instance( $widgets, $id_base, $number ) {
		$staged = self::pending( 'widget_' . $id_base . '[' . $number . ']' );
		$clean  = is_array( $staged ) ? $widgets->sanitize_widget_instance( $staged, $id_base ) : null;

		return is_array( $clean ) ? $clean : self::instance( $id_base, $number );
	}

	/**
	 * Highest widget number in use for a type, live or waiting.
	 *
	 * @since 4.3.0
	 *
	 * @param string $id_base Widget type.
	 * @return int
	 */
	private static function max_number( $id_base ) {
		$numbers = array_filter( array_keys( (array) get_option( 'widget_' . $id_base, array() ) ), 'is_int' );

		foreach ( array_keys( ColorMag_AI_Theme_Settings::manager()->unsanitized_post_values() ) as $key ) {
			if ( preg_match( '/^widget_' . preg_quote( $id_base, '/' ) . '\[(\d+)\]$/', $key, $matches ) ) {
				$numbers[] = (int) $matches[1];
			}
		}

		return $numbers ? max( $numbers ) : 1;
	}

	/**
	 * Stored settings of one widget.
	 *
	 * @since 4.3.0
	 *
	 * @param string $id_base Widget type.
	 * @param int    $number  Widget number.
	 * @return array
	 */
	private static function instance( $id_base, $number ) {
		$all = (array) get_option( 'widget_' . $id_base, array() );

		return isset( $all[ $number ] ) && is_array( $all[ $number ] ) ? $all[ $number ] : array();
	}

	/**
	 * Split a widget ID such as text-3 into its type and number.
	 *
	 * @since 4.3.0
	 *
	 * @param string $widget_id Widget ID.
	 * @return array|null
	 */
	private static function parse_widget_id( $widget_id ) {
		if ( ! preg_match( '/^(.+)-(\d+)$/', (string) $widget_id, $matches ) ) {
			return null;
		}

		return array(
			'id_base' => $matches[1],
			'number'  => (int) $matches[2],
		);
	}

	/**
	 * Widget area that holds a widget.
	 *
	 * @since 4.3.0
	 *
	 * @param array  $sidebars  Sidebars and their widget IDs.
	 * @param string $widget_id Widget ID.
	 * @return string Widget area ID, or empty when the widget is in none.
	 */
	private static function sidebar_of( $sidebars, $widget_id ) {
		foreach ( $sidebars as $sidebar_id => $list ) {
			if ( 'wp_inactive_widgets' !== $sidebar_id && is_array( $list ) && in_array( $widget_id, $list, true ) ) {
				return $sidebar_id;
			}
		}

		return '';
	}

	/**
	 * A list from the ability input, or an empty one.
	 *
	 * @since 4.3.0
	 *
	 * @param array  $input Ability input.
	 * @param string $key   Input key.
	 * @return array
	 */
	private static function input_list( $input, $key ) {
		return isset( $input[ $key ] ) && is_array( $input[ $key ] ) ? array_values( $input[ $key ] ) : array();
	}
}
