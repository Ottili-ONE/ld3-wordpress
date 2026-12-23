<?php
/**
 * Provider-aware per-post SEO metadata integration.
 *
 * @package ld3-connector
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LD3_SEO_Integration {

	private function aioseo_write_permissions() {
		$capabilities = array(
			'general'  => 'aioseo_page_general_settings',
			'social'   => 'aioseo_page_social_settings',
			'schema'   => 'aioseo_page_schema_settings',
			'advanced' => 'aioseo_page_advanced_settings',
		);
		$permissions = array();
		foreach ( $capabilities as $key => $capability ) {
			$permissions[ $key ] = current_user_can( $capability );
		}
		return $permissions;
	}

	private function aioseo_can_write() {
		return in_array( true, $this->aioseo_write_permissions(), true );
	}

	private function yoast_abilities_available() {
		return function_exists( 'wp_has_ability' )
			&& function_exists( 'wp_get_ability' )
			&& wp_has_ability( 'yoast-seo/get-post-seo-data' )
			&& wp_has_ability( 'yoast-seo/update-post-seo-data' );
	}

	/** Execute a permission-checked Yoast SEO Ability through WordPress 6.9+. */
	private function execute_yoast_ability( $name, $input ) {
		$ability = wp_get_ability( 'yoast-seo/' . $name );
		if ( ! $ability || ! is_object( $ability ) || ! method_exists( $ability, 'execute' ) ) {
			return new WP_Error(
				'ld3_yoast_ability_unavailable',
				__( 'The requested Yoast SEO Ability is not registered.', 'ld3-connector' ),
				array( 'status' => 503 )
			);
		}

		$result = $ability->execute( $input );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( null === $result ) {
			return new WP_Error(
				'ld3_yoast_ability_denied',
				__( 'Yoast SEO denied this metadata operation. Check the advanced metadata capability and post edit permission.', 'ld3-connector' ),
				array( 'status' => 403 )
			);
		}
		return $result;
	}

	private function yoast_ability_post_data( $result ) {
		if ( is_object( $result ) ) {
			$result = get_object_vars( $result );
		}
		if ( is_array( $result ) && isset( $result[0] ) ) {
			$result = $result[0];
		}
		if ( is_object( $result ) ) {
			$result = get_object_vars( $result );
		}
		return is_array( $result ) ? $result : array();
	}

	/** Return The SEO Framework's public per-post metadata API, or null when the installed version exposes none. */
	private function the_seo_framework_post_api() {
		try {
			if ( function_exists( 'tsf' ) ) {
				$framework = tsf();
				if ( is_object( $framework ) && method_exists( $framework, 'data' ) ) {
					$data = $framework->data();
					if ( is_object( $data ) && method_exists( $data, 'plugin' ) ) {
						$plugin = $data->plugin();
						if ( is_object( $plugin ) && method_exists( $plugin, 'post' ) ) {
							$post = $plugin->post();
							return is_object( $post ) ? $post : null;
						}
					}
				}
			}
			if ( function_exists( 'the_seo_framework' ) ) {
				$framework = the_seo_framework();
				return is_object( $framework ) ? $framework : null;
			}
		} catch ( Throwable $error ) {
			return null;
		}
		return null;
	}

	/** Fields exposed by Yoast's current post SEO Abilities. */
	private function yoast_ability_fields() {
		return array(
			'title'                  => 'seo_title',
			'title_rendered'         => 'seo_title_rendered',
			'description'            => 'meta_description',
			'description_rendered'   => 'meta_description_rendered',
			'focus_keyword'          => 'focus_keyphrase',
			'canonical_url'          => 'canonical',
			'canonical_url_rendered' => 'canonical_rendered',
			'og_title'               => 'open_graph_title',
			'og_title_rendered'      => 'open_graph_title_rendered',
			'og_description'         => 'open_graph_description',
			'og_description_rendered'=> 'open_graph_description_rendered',
			'twitter_title'          => 'twitter_title',
			'twitter_title_rendered' => 'twitter_title_rendered',
			'twitter_description'    => 'twitter_description',
			'twitter_description_rendered' => 'twitter_description_rendered',
			'is_cornerstone'         => 'is_cornerstone',
			'noindex'                => 'noindex',
			'nofollow'               => 'nofollow',
			'noimageindex'           => 'noimageindex',
			'noarchive'              => 'noarchive',
			'nosnippet'              => 'nosnippet',
			'schema_page_type'       => 'schema_page_type',
			'schema_article_type'    => 'schema_article_type',
			'seo_score'              => 'seo_score',
			'readability_score'      => 'readability_score',
			'inclusive_language_score' => 'inclusive_language_score',
		);
	}

	/** Read the real schema from the installed Yoast Ability instead of assuming its version. */
	private function yoast_ability_schema_properties( $ability_name, $schema_method ) {
		if ( ! function_exists( 'wp_get_ability' ) ) {
			return array();
		}
		$ability = wp_get_ability( 'yoast-seo/' . $ability_name );
		if ( ! is_object( $ability ) || ! method_exists( $ability, $schema_method ) ) {
			return array();
		}
		try {
			$schema = $ability->{$schema_method}();
		} catch ( Throwable $error ) {
			return array();
		}
		if ( ! is_array( $schema ) ) {
			return array();
		}
		$properties = isset( $schema['properties'] ) && is_array( $schema['properties'] )
			? $schema['properties']
			: ( isset( $schema['items']['properties'] ) && is_array( $schema['items']['properties'] ) ? $schema['items']['properties'] : array() );
		return array_keys( $properties );
	}

	private function yoast_ability_read_fields() {
		$available = $this->yoast_ability_schema_properties( 'get-post-seo-data', 'get_output_schema' );
		$fields = array();
		foreach ( $this->yoast_ability_fields() as $field => $ability_field ) {
			if ( in_array( $ability_field, $available, true ) ) {
				$fields[] = $field;
			}
		}
		return $fields;
	}

	private function yoast_ability_write_fields() {
		$available = $this->yoast_ability_schema_properties( 'update-post-seo-data', 'get_input_schema' );
		$read_only = array( 'focus_keyword', 'title_rendered', 'description_rendered', 'canonical_url_rendered', 'og_title_rendered', 'og_description_rendered', 'twitter_title_rendered', 'twitter_description_rendered', 'seo_score', 'readability_score', 'inclusive_language_score' );
		$fields = array();
		foreach ( $this->yoast_ability_fields() as $field => $ability_field ) {
			if ( in_array( $ability_field, $available, true ) && ! in_array( $field, $read_only, true ) ) {
				$fields[] = $field;
			}
		}
		return $fields;
	}

	private function yoast_metadata_from_ability( $data ) {
		$metadata = array();
		$nullable_fields = array( 'noindex', 'schema_page_type', 'schema_article_type', 'title_rendered', 'description_rendered', 'canonical_url_rendered', 'og_title_rendered', 'og_description_rendered', 'twitter_title_rendered', 'twitter_description_rendered' );
		$boolean_fields = array( 'is_cornerstone', 'nofollow', 'noimageindex', 'noarchive', 'nosnippet' );
		$ability_fields = $this->yoast_ability_fields();
		foreach ( $this->yoast_ability_read_fields() as $field ) {
			$ability_field = $ability_fields[ $field ];
			if ( ! array_key_exists( $ability_field, $data ) ) {
				continue;
			}
			$value = $data[ $ability_field ];
			if ( in_array( $field, $nullable_fields, true ) || in_array( $field, $boolean_fields, true ) ) {
				$metadata[ $field ] = $value;
			} else {
				$metadata[ $field ] = null === $value ? '' : (string) $value;
			}
		}
		return $metadata;
	}

	private function seo_metadata_value_matches( $field, $expected, $actual ) {
		$boolean_fields = array( 'is_cornerstone', 'nofollow', 'noimageindex', 'noarchive', 'nosnippet' );
		if ( in_array( $field, $boolean_fields, true ) ) {
			return is_bool( $actual ) && $expected === $actual;
		}
		if ( 'noindex' === $field || 'schema_page_type' === $field || 'schema_article_type' === $field ) {
			return $expected === $actual;
		}
		return (string) $actual === (string) $expected;
	}

	private function definitions() {
		return array(
			'rank_math' => array(
				'name'             => 'Rank Math',
				'plugin_file'      => 'seo-by-rank-math/rank-math.php',
				'version_constant' => 'RANK_MATH_VERSION',
				'class'            => 'RankMath\Helper',
				'fields'           => array(
					'title'               => 'rank_math_title',
					'description'         => 'rank_math_description',
					'focus_keyword'       => 'rank_math_focus_keyword',
					'canonical_url'       => 'rank_math_canonical_url',
					'og_title'             => 'rank_math_facebook_title',
					'og_description'       => 'rank_math_facebook_description',
					'twitter_title'        => 'rank_math_twitter_title',
					'twitter_description'  => 'rank_math_twitter_description',
				),
			),
			'yoast' => array(
				'name'             => 'Yoast SEO',
				'plugin_file'      => 'wordpress-seo/wp-seo.php',
				'version_constant' => 'WPSEO_VERSION',
				'class'            => 'WPSEO_Options',
				'fields'           => array(
					'title'               => '_yoast_wpseo_title',
					'description'         => '_yoast_wpseo_metadesc',
					'focus_keyword'       => '_yoast_wpseo_focuskw',
					'canonical_url'       => '_yoast_wpseo_canonical',
					'og_title'             => '_yoast_wpseo_opengraph-title',
					'og_description'       => '_yoast_wpseo_opengraph-description',
					'twitter_title'        => '_yoast_wpseo_twitter-title',
					'twitter_description'  => '_yoast_wpseo_twitter-description',
				),
			),
			'aioseo' => array(
				'name'             => 'All in One SEO',
				'plugin_file'      => 'all-in-one-seo-pack/all_in_one_seo_pack.php',
				'version_constant' => 'AIOSEO_VERSION',
				'class'            => 'AIOSEO\Plugin\Common\Main',
				'fields'           => array(
					'title'         => 'title',
					'description'   => 'description',
					'focus_keyword' => 'keyphrases',
				),
			),
			'seopress' => array(
				'name'             => 'SEOPress',
				'plugin_file'      => 'wp-seopress/seopress.php',
				'version_constant' => 'SEOPRESS_VERSION',
				'class'            => 'SEOPRESS_VERSION',
				'fields'           => array(
					'title'               => '_seopress_titles_title',
					'description'         => '_seopress_titles_desc',
					'focus_keyword'       => '_seopress_analysis_target_kw',
					'canonical_url'       => '_seopress_robots_canonical',
					'og_title'             => '_seopress_social_fb_title',
					'og_description'       => '_seopress_social_fb_desc',
					'twitter_title'        => '_seopress_social_twitter_title',
					'twitter_description'  => '_seopress_social_twitter_desc',
				),
			),
			'the_seo_framework' => array(
				'name'             => 'The SEO Framework',
				'plugin_file'      => 'autodescription/autodescription.php',
				'version_constant' => 'THE_SEO_FRAMEWORK_VERSION',
				'class'            => 'The_SEO_Framework\Load',
				'fields'           => array(
					'title'         => '_genesis_title',
					'description'   => '_genesis_description',
					'canonical_url' => '_genesis_canonical_uri',
				),
			),
		);
	}

	public function get_providers() {
		$active_plugins  = (array) get_option( 'active_plugins', array() );
		$network_plugins = function_exists( 'get_site_option' )
			? array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) )
			: array();
		$result = array();

		foreach ( $this->definitions() as $slug => $definition ) {
			$active = in_array( $definition['plugin_file'], $active_plugins, true )
				|| in_array( $definition['plugin_file'], $network_plugins, true )
				|| defined( $definition['version_constant'] )
				|| class_exists( $definition['class'] );

			$permissions      = array();
			$can_edit_content = false;
			$can_read_seo     = true;
			$can_write_seo    = true;
			if ( $active && function_exists( 'current_user_can' ) ) {
				$can_edit_content = current_user_can( 'edit_posts' ) || current_user_can( 'edit_pages' );
				if ( ! $can_edit_content && function_exists( 'get_post_types' ) ) {
					$types = get_post_types( array( 'show_in_rest' => true ), 'objects' );
					foreach ( $types as $type ) {
						$capability = isset( $type->cap->edit_posts ) ? $type->cap->edit_posts : 'edit_posts';
						if ( current_user_can( $capability ) ) {
							$can_edit_content = true;
							break;
						}
					}
				}

				if ( 'aioseo' === $slug ) {
					// AIOSEO documents these as alternative permissions for REST updates.
					$permissions = $this->aioseo_write_permissions();
					$can_write_seo = in_array( true, $permissions, true );
				} elseif ( 'yoast' === $slug ) {
					// Yoast's Abilities API and the pre-6.9 adapter both require this capability.
					$permissions['advanced_metadata'] = current_user_can( 'wpseo_edit_advanced_metadata' );
					$can_read_seo  = $permissions['advanced_metadata'];
					$can_write_seo = $permissions['advanced_metadata'];
				} elseif ( 'the_seo_framework' === $slug ) {
					$api = $this->the_seo_framework_post_api();
					$can_read_seo = is_object( $api ) && ( method_exists( $api, 'get_meta_item' ) || method_exists( $api, 'get_post_meta_item' ) );
					$can_write_seo = $can_read_seo && ( method_exists( $api, 'update_single_meta_item' ) || method_exists( $api, 'update_single_post_meta_item' ) );
				}
			}

			$read_fields  = array_keys( $definition['fields'] );
			$write_fields = $read_fields;
			if ( 'yoast' === $slug && $this->yoast_abilities_available() ) {
				// Advertise only fields present in the installed Ability schemas. Yoast
				// adds fields over time, so this also keeps older Ability versions honest.
				$read_fields = $this->yoast_ability_read_fields();
				$write_fields = $this->yoast_ability_write_fields();
				$can_read_seo = $can_read_seo && ! empty( $read_fields );
				$can_write_seo = $can_write_seo && ! empty( $write_fields );
			}

			$read_outputs = 'aioseo' === $slug ? array( 'rendered_output' ) : array();
			$result[] = array(
				'id'                 => $slug,
				'name'               => $definition['name'],
				'active'             => (bool) $active,
				'version'            => defined( $definition['version_constant'] ) ? (string) constant( $definition['version_constant'] ) : '',
				'fields'             => $read_fields,
				'read_fields'        => $read_fields,
				'write_fields'       => $write_fields,
				'read_outputs'       => $read_outputs,
				'read'               => (bool) ( $active && $can_edit_content && $can_read_seo ),
				'write'              => (bool) ( $active && $can_edit_content && $can_write_seo && ! empty( $write_fields ) ),
				'write_permissions'  => $permissions,
				'write_mode'         => 'rank_math' === $slug ? 'rankmath_rest_api' : ( 'aioseo' === $slug ? 'aioseo_rest_api' : ( 'seopress' === $slug ? 'seopress_rest_api' : ( 'yoast' === $slug && $this->yoast_abilities_available() ? 'yoast_abilities_api' : ( 'yoast' === $slug ? 'yoast_meta_api' : ( 'the_seo_framework' === $slug ? 'tsf_post_api' : 'unsupported' ) ) ) ) ),
			);
		}
		return $result;
	}

	public function get_active_providers() {
		return array_values(
			array_filter(
				$this->get_providers(),
				function ( $provider ) {
					return ! empty( $provider['active'] );
				}
			)
		);
	}

	public function resolve_provider( $slug = '' ) {
		$definitions = $this->definitions();
		$active      = $this->get_active_providers();

		if ( '' !== $slug ) {
			$slug = sanitize_key( $slug );
			foreach ( $active as $provider ) {
				if ( $slug === $provider['id'] ) {
					return array( 'id' => $slug, 'definition' => $definitions[ $slug ] );
				}
			}
			return new WP_Error(
				'ld3_seo_provider_inactive',
				__( 'The requested SEO provider is not active on this site.', 'ld3-connector' ),
				array( 'status' => 404 )
			);
		}

		if ( 1 !== count( $active ) ) {
			return new WP_Error(
				'ld3_seo_provider_ambiguous',
				empty( $active )
					? __( 'No supported SEO plugin is active on this site.', 'ld3-connector' )
					: __( 'More than one supported SEO plugin is active. Select a provider explicitly before writing metadata.', 'ld3-connector' ),
				array( 'status' => 409, 'providers' => array_column( $active, 'id' ) )
			);
		}

		return array( 'id' => $active[0]['id'], 'definition' => $definitions[ $active[0]['id'] ] );
	}

	public function read_post( $post_id, $provider_slug = '' ) {
		$post = get_post( absint( $post_id ) );
		if ( ! $post ) {
			return new WP_Error( 'ld3_seo_post_not_found', __( 'The requested post does not exist.', 'ld3-connector' ), array( 'status' => 404 ) );
		}

		$provider = $this->resolve_provider( $provider_slug );
		if ( is_wp_error( $provider ) ) {
			return $provider;
		}
		if ( 'yoast' === $provider['id'] && ! current_user_can( 'wpseo_edit_advanced_metadata' ) ) {
			return new WP_Error( 'ld3_yoast_forbidden', __( 'The connected WordPress user lacks the Yoast advanced metadata capability.', 'ld3-connector' ), array( 'status' => 403 ) );
		}

		$rendered_output = null;
		if ( 'yoast' === $provider['id'] && $this->yoast_abilities_available() ) {
			if ( empty( $this->yoast_ability_read_fields() ) ) {
				return new WP_Error( 'ld3_yoast_ability_schema_unavailable', __( 'Yoast SEO does not expose a readable post SEO schema on this site.', 'ld3-connector' ), array( 'status' => 424 ) );
			}
			$response = $this->execute_yoast_ability(
				'get-post-seo-data',
				array( 'post_id' => (int) $post->ID )
			);
			if ( is_wp_error( $response ) ) {
				return $response;
			}
			$data = $this->yoast_ability_post_data( $response );
			if ( empty( $data ) ) {
				return new WP_Error( 'ld3_yoast_post_not_found', __( 'Yoast SEO returned no metadata for this post.', 'ld3-connector' ), array( 'status' => 404 ) );
			}
			$metadata = $this->yoast_metadata_from_ability( $data );
		} elseif ( 'aioseo' === $provider['id'] ) {
			$response = $this->aioseo_request( $post, 'GET' );
			if ( is_wp_error( $response ) ) {
				return $response;
			}
			$data = isset( $response['aioseo_meta_data'] ) && is_array( $response['aioseo_meta_data'] )
				? $response['aioseo_meta_data']
				: array();
			$metadata = array(
				'title'         => isset( $data['title'] ) ? (string) $data['title'] : '',
				'description'   => isset( $data['description'] ) ? (string) $data['description'] : '',
				'focus_keyword' => $this->aioseo_focus_keyword( $data ),
			);
			if ( isset( $response['aioseo_head_json'] ) && ( is_array( $response['aioseo_head_json'] ) || is_object( $response['aioseo_head_json'] ) ) ) {
				// Pass the provider's rendered head structure through without assuming its shape.
				$rendered_output = $response['aioseo_head_json'];
			}
		} elseif ( 'seopress' === $provider['id'] ) {
			$metadata = array();
			$groups = array(
				'title-description-metas' => array( 'title' => 'title', 'description' => 'description' ),
				'target-keywords'         => array( 'focus_keyword' => '_seopress_analysis_target_kw' ),
				'social-settings'         => array(
					'og_title'             => '_seopress_social_fb_title',
					'og_description'       => '_seopress_social_fb_desc',
					'twitter_title'        => '_seopress_social_twitter_title',
					'twitter_description'  => '_seopress_social_twitter_desc',
				),
				'meta-robot-settings'     => array( 'canonical_url' => '_seopress_robots_canonical' ),
			);
			foreach ( $groups as $route => $fields ) {
				$response = $this->seopress_request( $post, $route, 'GET' );
				if ( is_wp_error( $response ) ) {
					return $response;
				}
				$data = isset( $response['data'] ) && is_array( $response['data'] ) ? $response['data'] : $response;
				foreach ( $fields as $field => $key ) {
					if ( array_key_exists( $key, $data ) ) {
						$metadata[ $field ] = (string) $data[ $key ];
					} elseif ( array_key_exists( $field, $data ) ) {
						$metadata[ $field ] = (string) $data[ $field ];
					}
				}
			}
		} elseif ( 'the_seo_framework' === $provider['id'] ) {
			$api = $this->the_seo_framework_post_api();
			$keys = array( 'title' => 'doctitle', 'description' => 'description', 'canonical_url' => 'canonical' );
			$modern_api = is_object( $api ) && method_exists( $api, 'get_meta_item' );
			$legacy_api = is_object( $api ) && method_exists( $api, 'get_post_meta_item' );
			if ( ! $modern_api && ! $legacy_api ) {
				return new WP_Error( 'ld3_tsf_api_unavailable', __( 'The SEO Framework post metadata reader is unavailable.', 'ld3-connector' ), array( 'status' => 424 ) );
			}
			$metadata = array();
			try {
				foreach ( $provider['definition']['fields'] as $field => $meta_key ) {
					if ( ! isset( $keys[ $field ] ) ) {
						continue;
					}
					$value = $modern_api ? $api->get_meta_item( $keys[ $field ], $post->ID ) : $api->get_post_meta_item( $keys[ $field ], $post->ID );
					$metadata[ $field ] = is_scalar( $value ) ? (string) $value : '';
				}
			} catch ( Throwable $error ) {
				return new WP_Error( 'ld3_tsf_read_failed', __( 'The SEO Framework could not read this post metadata.', 'ld3-connector' ), array( 'status' => 502 ) );
			}
		} elseif ( 'yoast' === $provider['id'] ) {
			if ( ! class_exists( 'WPSEO_Meta' ) || ! method_exists( 'WPSEO_Meta', 'get_value' ) ) {
				return new WP_Error( 'ld3_yoast_api_unavailable', __( 'Yoast SEO does not expose a supported metadata reader on this site.', 'ld3-connector' ), array( 'status' => 424 ) );
			}
			$yoast_fields = array(
				'title' => 'title', 'description' => 'metadesc', 'focus_keyword' => 'focuskw',
				'canonical_url' => 'canonical', 'og_title' => 'opengraph-title', 'og_description' => 'opengraph-description',
				'twitter_title' => 'twitter-title', 'twitter_description' => 'twitter-description',
			);
			$metadata = array();
			foreach ( $provider['definition']['fields'] as $field => $meta_key ) {
				if ( isset( $yoast_fields[ $field ] ) ) {
					$value = WPSEO_Meta::get_value( $yoast_fields[ $field ], $post->ID );
					$metadata[ $field ] = is_scalar( $value ) ? (string) $value : '';
				}
			}
		} else {
			$metadata = array();
			foreach ( $provider['definition']['fields'] as $field => $meta_key ) {
				$metadata[ $field ] = (string) get_post_meta( $post->ID, $meta_key, true );
			}
		}

		$result = array(
			'post_id'  => (int) $post->ID,
			'provider' => $provider['id'],
			'metadata' => $metadata,
			'fields'   => array_keys( $metadata ),
		);
		if ( null !== $rendered_output ) {
			$result['rendered_output'] = $rendered_output;
		}
		return $result;
	}

	public function update_post( $post_id, $metadata, $provider_slug = '' ) {
		$post = get_post( absint( $post_id ) );
		if ( ! $post ) {
			return new WP_Error( 'ld3_seo_post_not_found', __( 'The requested post does not exist.', 'ld3-connector' ), array( 'status' => 404 ) );
		}
		if ( ! is_array( $metadata ) || empty( $metadata ) ) {
			return new WP_Error( 'ld3_seo_metadata_invalid', __( 'Provide at least one SEO metadata field.', 'ld3-connector' ), array( 'status' => 400 ) );
		}

		$provider = $this->resolve_provider( $provider_slug );
		if ( is_wp_error( $provider ) ) {
			return $provider;
		}
		if ( 'aioseo' === $provider['id'] && ! $this->aioseo_can_write() ) {
			return new WP_Error( 'ld3_aioseo_forbidden', __( 'The connected WordPress user lacks an AIOSEO REST metadata write capability.', 'ld3-connector' ), array( 'status' => 403 ) );
		}
		if ( 'yoast' === $provider['id'] && ! current_user_can( 'wpseo_edit_advanced_metadata' ) ) {
			return new WP_Error( 'ld3_yoast_forbidden', __( 'The connected WordPress user lacks the Yoast advanced metadata capability.', 'ld3-connector' ), array( 'status' => 403 ) );
		}

		$allowed = $provider['definition']['fields'];
		if ( 'yoast' === $provider['id'] && $this->yoast_abilities_available() ) {
			// The installed Ability input schema is the authority for writable fields.
			$allowed = array_fill_keys( $this->yoast_ability_write_fields(), true );
		}
		$limits = array(
			'title'               => 200,
			'description'         => 320,
			'focus_keyword'       => 200,
			'canonical_url'       => 2048,
			'og_title'             => 200,
			'og_description'       => 320,
			'twitter_title'        => 200,
			'twitter_description'  => 320,
			'schema_page_type'     => 80,
			'schema_article_type'  => 80,
		);
		$boolean_fields = array( 'is_cornerstone', 'nofollow', 'noimageindex', 'noarchive', 'nosnippet' );
		$clean   = array();
		$unknown = array();
		foreach ( $metadata as $field => $value ) {
			$field = sanitize_key( $field );
			if ( ! array_key_exists( $field, $allowed ) ) {
				$unknown[] = $field;
				continue;
			}
			if ( in_array( $field, $boolean_fields, true ) ) {
				if ( ! is_bool( $value ) ) {
					return new WP_Error( 'ld3_seo_value_invalid', __( 'Technical SEO flags must be boolean values.', 'ld3-connector' ), array( 'status' => 400, 'field' => $field ) );
				}
				$clean[ $field ] = $value;
			} elseif ( 'noindex' === $field ) {
				if ( null !== $value && ! is_bool( $value ) ) {
					return new WP_Error( 'ld3_seo_value_invalid', __( 'The noindex value must be true, false or null.', 'ld3-connector' ), array( 'status' => 400, 'field' => $field ) );
				}
				$clean[ $field ] = $value;
			} elseif ( in_array( $field, array( 'schema_page_type', 'schema_article_type' ), true ) ) {
				if ( null !== $value && ! is_string( $value ) ) {
					return new WP_Error( 'ld3_seo_value_invalid', __( 'Schema types must be strings or null.', 'ld3-connector' ), array( 'status' => 400, 'field' => $field ) );
				}
				$raw_value = null === $value ? null : sanitize_text_field( trim( $value ) );
				if ( null !== $raw_value && strlen( $raw_value ) > $limits[ $field ] ) {
					return new WP_Error( 'ld3_seo_value_invalid', __( 'Schema type values are too long.', 'ld3-connector' ), array( 'status' => 400, 'field' => $field ) );
				}
				$clean[ $field ] = '' === $raw_value ? null : $raw_value;
			} elseif ( is_array( $value ) || is_object( $value ) ) {
				return new WP_Error( 'ld3_seo_value_invalid', __( 'SEO values must be scalar strings.', 'ld3-connector' ), array( 'status' => 400, 'field' => $field ) );
			} elseif ( 'canonical_url' === $field ) {
				$raw_url = trim( (string) $value );
				if ( strlen( $raw_url ) > $limits[ $field ] ) {
					return new WP_Error( 'ld3_seo_url_invalid', __( 'Canonical URLs must not exceed 2048 characters.', 'ld3-connector' ), array( 'status' => 400 ) );
				}
				$clean[ $field ] = esc_url_raw( $raw_url, array( 'http', 'https' ) );
				if ( '' !== $raw_url && '' === $clean[ $field ] ) {
					return new WP_Error( 'ld3_seo_url_invalid', __( 'Canonical URLs must use HTTP or HTTPS.', 'ld3-connector' ), array( 'status' => 400 ) );
				}
			} else {
				$raw_value = in_array( $field, array( 'description', 'og_description', 'twitter_description' ), true )
					? sanitize_textarea_field( (string) $value )
					: sanitize_text_field( (string) $value );
				$limit = $limits[ $field ];
				$clean[ $field ] = function_exists( 'mb_substr' )
					? mb_substr( $raw_value, 0, $limit )
					: substr( $raw_value, 0, $limit );
			}
		}
		if ( empty( $clean ) ) {
			return new WP_Error( 'ld3_seo_fields_unsupported', __( 'None of the supplied fields is supported by this SEO provider.', 'ld3-connector' ), array( 'status' => 400, 'unsupported_fields' => $unknown ) );
		}

		if ( 'yoast' === $provider['id'] && $this->yoast_abilities_available() ) {
			$yoast_fields = $this->yoast_ability_fields();
			$input = array( 'post_id' => (int) $post->ID );
			foreach ( $clean as $field => $value ) {
				$input[ $yoast_fields[ $field ] ] = in_array( $field, array( 'noindex', 'is_cornerstone', 'nofollow', 'noimageindex', 'noarchive', 'nosnippet' ), true )
					? $value
					: ( null === $value || '' === $value ? null : $value );
			}
			$result = $this->execute_yoast_ability( 'update-post-seo-data', $input );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
		} elseif ( 'yoast' === $provider['id'] ) {
			if ( ! class_exists( 'WPSEO_Meta' ) || ! method_exists( 'WPSEO_Meta', 'set_value' ) ) {
				return new WP_Error( 'ld3_yoast_api_unavailable', __( 'Yoast SEO does not expose a supported metadata writer on this site.', 'ld3-connector' ), array( 'status' => 424 ) );
			}
			$yoast_fields = array(
				'title' => 'title', 'description' => 'metadesc', 'focus_keyword' => 'focuskw',
				'canonical_url' => 'canonical', 'og_title' => 'opengraph-title', 'og_description' => 'opengraph-description',
				'twitter_title' => 'twitter-title', 'twitter_description' => 'twitter-description',
			);
			foreach ( $clean as $field => $value ) {
				WPSEO_Meta::set_value( $yoast_fields[ $field ], $value, $post->ID );
			}
		} elseif ( 'rank_math' === $provider['id'] ) {
			$rank_math_fields = array(
				'title' => 'rank_math_title', 'description' => 'rank_math_description', 'focus_keyword' => 'rank_math_focus_keyword',
				'canonical_url' => 'rank_math_canonical_url', 'og_title' => 'rank_math_facebook_title',
				'og_description' => 'rank_math_facebook_description', 'twitter_title' => 'rank_math_twitter_title',
				'twitter_description' => 'rank_math_twitter_description',
			);
			$meta = array();
			foreach ( $clean as $field => $value ) {
				$meta[ $rank_math_fields[ $field ] ] = $value;
			}
			$request = new WP_REST_Request( 'POST', '/rankmath/v1/updateMeta' );
			$request->set_body_params( array( 'objectType' => $post->post_type, 'objectID' => (int) $post->ID, 'meta' => $meta ) );
			$response = rest_do_request( $request );
			if ( is_wp_error( $response ) ) {
				return $response;
			}
			if ( ! method_exists( $response, 'get_status' ) || $response->get_status() < 200 || $response->get_status() >= 300 ) {
				return new WP_Error( 'ld3_rank_math_rejected', __( 'Rank Math refused the metadata update.', 'ld3-connector' ), array( 'status' => method_exists( $response, 'get_status' ) ? $response->get_status() : 502 ) );
			}
		} elseif ( 'aioseo' === $provider['id'] ) {
			$aioseo_fields = $clean;
			if ( array_key_exists( 'focus_keyword', $clean ) ) {
				$current = $this->aioseo_request( $post, 'GET' );
				if ( is_wp_error( $current ) ) {
					return $current;
				}
				$stored = isset( $current['aioseo_meta_data'] ) && is_array( $current['aioseo_meta_data'] ) ? $current['aioseo_meta_data'] : array();
				$aioseo_fields = $this->aioseo_with_focus_keyword( $clean, $stored );
			}
			$result = $this->aioseo_request( $post, 'POST', $aioseo_fields );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
		} elseif ( 'seopress' === $provider['id'] ) {
			$routes = array(
				'title-description-metas' => array(
					'title'       => 'title',
					'description' => 'description',
				),
				'target-keywords'         => array( 'focus_keyword' => '_seopress_analysis_target_kw' ),
				'social-settings'         => array(
					'og_title'             => '_seopress_social_fb_title',
					'og_description'       => '_seopress_social_fb_desc',
					'twitter_title'        => '_seopress_social_twitter_title',
					'twitter_description'  => '_seopress_social_twitter_desc',
				),
				'meta-robot-settings'     => array( 'canonical_url' => '_seopress_robots_canonical' ),
			);
			$updated = array();
			$failed  = array();
			foreach ( $routes as $route => $fields ) {
				$payload = array();
				foreach ( $fields as $field => $provider_key ) {
					if ( array_key_exists( $field, $clean ) ) {
						$payload[ $provider_key ] = $clean[ $field ];
					}
				}
				if ( empty( $payload ) ) {
					continue;
				}
				$response = $this->seopress_request( $post, $route, 'PUT', $payload );
				if ( is_wp_error( $response ) ) {
					$failed[] = array(
						'route'  => $route,
						'code'   => $response->get_error_code(),
						'detail' => $response->get_error_message(),
					);
				} else {
					$updated = array_merge( $updated, array_intersect( array_keys( $fields ), array_keys( $clean ) ) );
				}
			}
			if ( ! empty( $failed ) ) {
				return new WP_Error(
					'ld3_seopress_partial_update',
					__( 'SEOPress accepted only part of the metadata update. Read the metadata back before retrying.', 'ld3-connector' ),
					array(
						'status'         => 502,
						'updated_fields' => array_values( array_unique( $updated ) ),
						'failed_routes'  => $failed,
					)
				);
			}
		} elseif ( 'the_seo_framework' === $provider['id'] ) {
			$api = $this->the_seo_framework_post_api();
			$keys = array( 'title' => 'doctitle', 'description' => 'description', 'canonical_url' => 'canonical' );
			$modern_api = is_object( $api ) && method_exists( $api, 'update_single_meta_item' );
			$legacy_api = is_object( $api ) && method_exists( $api, 'update_single_post_meta_item' );
			if ( ! $modern_api && ! $legacy_api ) {
				return new WP_Error( 'ld3_tsf_api_unavailable', __( 'The SEO Framework post metadata writer is unavailable.', 'ld3-connector' ), array( 'status' => 424 ) );
			}
			try {
				foreach ( $clean as $field => $value ) {
					if ( ! isset( $keys[ $field ] ) ) {
						continue;
					}
					if ( $modern_api ) {
						$api->update_single_meta_item( $keys[ $field ], $value, $post->ID );
					} else {
						$api->update_single_post_meta_item( $keys[ $field ], $value, $post->ID );
					}
				}
			} catch ( Throwable $error ) {
				return new WP_Error( 'ld3_tsf_write_failed', __( 'The SEO Framework could not save this post metadata.', 'ld3-connector' ), array( 'status' => 502 ) );
			}
		} else {
			return new WP_Error( 'ld3_seo_api_unavailable', __( 'The selected SEO plugin has no supported metadata writer.', 'ld3-connector' ), array( 'status' => 424 ) );
		}

		$readback = $this->read_post( $post->ID, $provider['id'] );
		if ( is_wp_error( $readback ) || ! isset( $readback['metadata'] ) || ! is_array( $readback['metadata'] ) ) {
			return new WP_Error(
				'ld3_seo_verify_failed',
				__( 'The SEO provider could not verify the metadata after saving. Read the metadata before retrying.', 'ld3-connector' ),
				array( 'status' => 502, 'provider' => $provider['id'], 'cause' => is_wp_error( $readback ) ? $readback->get_error_code() : 'readback_invalid' )
			);
		}
		foreach ( $clean as $field => $expected ) {
			if ( ! array_key_exists( $field, $readback['metadata'] ) || ! $this->seo_metadata_value_matches( $field, $expected, $readback['metadata'][ $field ] ) ) {
				return new WP_Error(
					'ld3_seo_verify_failed',
					sprintf( __( 'The %1$s SEO field could not be verified after writing to %2$s.', 'ld3-connector' ), $field, $provider['id'] ),
					array( 'status' => 502, 'provider' => $provider['id'], 'field' => $field )
				);
			}
		}
		$result = array(
			'post_id'            => (int) $post->ID,
			'provider'           => $provider['id'],
			'updated_fields'     => array_keys( $clean ),
			'unsupported_fields' => $unknown,
			'metadata'           => $readback['metadata'],
		);
		if ( isset( $readback['rendered_output'] ) ) {
			$result['rendered_output'] = $readback['rendered_output'];
		}
		return $result;
	}

	/**
	 * Use SEOPress' own permission-aware post metadata endpoints.
	 *
	 * @return array|WP_Error
	 */
	private function seopress_request( $post, $route, $method, $payload = array() ) {
		if ( ! class_exists( 'WP_REST_Request' ) || ! function_exists( 'rest_do_request' ) ) {
			return new WP_Error( 'ld3_seopress_rest_unavailable', __( 'The WordPress REST request API is unavailable.', 'ld3-connector' ), array( 'status' => 503 ) );
		}
		$route = sanitize_key( $route );
		$allowed_routes = array(
			'title-description-metas',
			'target-keywords',
			'social-settings',
			'meta-robot-settings',
		);
		if ( ! in_array( $route, $allowed_routes, true ) ) {
			return new WP_Error( 'ld3_seopress_route_invalid', __( 'The requested SEOPress metadata route is not supported.', 'ld3-connector' ), array( 'status' => 400 ) );
		}
		$request = new WP_REST_Request( $method, '/seopress/v1/posts/' . (int) $post->ID . '/' . $route );
		if ( 'PUT' === $method ) {
			$request->set_body_params( $payload );
		}
		$response = rest_do_request( $request );
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		if ( method_exists( $response, 'get_status' ) && $response->get_status() >= 400 ) {
			$data = method_exists( $response, 'get_data' ) ? $response->get_data() : array();
			$message = isset( $data['message'] ) ? (string) $data['message'] : __( 'SEOPress rejected the metadata request.', 'ld3-connector' );
			$code = isset( $data['code'] ) ? sanitize_key( $data['code'] ) : 'ld3_seopress_request_failed';
			return new WP_Error( $code, $message, array( 'status' => $response->get_status() ) );
		}
		return method_exists( $response, 'get_data' ) ? (array) $response->get_data() : array();
	}

	/** The keyphrases of an AIOSEO post as an array; AIOSEO returns them decoded or as a JSON string, depending on its version. */
	private function aioseo_keyphrases( $data ) {
		$keyphrases = isset( $data['keyphrases'] ) ? $data['keyphrases'] : array();
		if ( is_string( $keyphrases ) ) {
			$keyphrases = json_decode( $keyphrases, true );
		} elseif ( is_object( $keyphrases ) ) {
			$keyphrases = json_decode( wp_json_encode( $keyphrases ), true );
		}
		return is_array( $keyphrases ) ? $keyphrases : array();
	}

	/** AIOSEO 5 keeps the focus keyword in its own field, AIOSEO 4 inside `keyphrases`. */
	private function aioseo_focus_keyword( $data ) {
		if ( isset( $data['focus_keyword'] ) && is_string( $data['focus_keyword'] ) && '' !== $data['focus_keyword'] ) {
			return $data['focus_keyword'];
		}
		$keyphrases = $this->aioseo_keyphrases( $data );
		return isset( $keyphrases['focus']['keyphrase'] ) && is_scalar( $keyphrases['focus']['keyphrase'] ) ? (string) $keyphrases['focus']['keyphrase'] : '';
	}

	/** The write for a focus keyword: the additional keyphrases the site set stay as they are. */
	private function aioseo_with_focus_keyword( $fields, $stored ) {
		$keyword    = (string) $fields['focus_keyword'];
		$keyphrases = $this->aioseo_keyphrases( $stored );
		$focus      = isset( $keyphrases['focus'] ) && is_array( $keyphrases['focus'] ) ? $keyphrases['focus'] : array();
		if ( ! isset( $focus['keyphrase'] ) || $focus['keyphrase'] !== $keyword ) {
			// The stored score and analysis belong to the old keyword.
			$focus = array( 'keyphrase' => $keyword, 'score' => 0, 'analysis' => array() );
		}
		$fields['keyphrases'] = array(
			'focus'      => $focus,
			'additional' => isset( $keyphrases['additional'] ) && is_array( $keyphrases['additional'] ) ? $keyphrases['additional'] : array(),
		);
		if ( ! defined( 'AIOSEO_VERSION' ) || version_compare( AIOSEO_VERSION, '5.0.0', '<' ) ) {
			unset( $fields['focus_keyword'] );
		}
		return $fields;
	}

	private function aioseo_request( $post, $method, $metadata = array() ) {
		if ( ! class_exists( 'WP_REST_Request' ) || ! function_exists( 'rest_do_request' ) ) {
			return new WP_Error( 'ld3_aioseo_rest_unavailable', __( 'The WordPress REST request API is unavailable.', 'ld3-connector' ), array( 'status' => 503 ) );
		}
		$type = get_post_type_object( $post->post_type );
		if ( ! $type || empty( $type->show_in_rest ) ) {
			return new WP_Error( 'ld3_aioseo_post_type_unsupported', __( 'This post type is not available through the WordPress REST API.', 'ld3-connector' ), array( 'status' => 400 ) );
		}
		$base = ! empty( $type->rest_base ) ? $type->rest_base : $post->post_type;
		$request = new WP_REST_Request( $method, '/wp/v2/' . $base . '/' . (int) $post->ID );
		$request->set_param( 'context', 'edit' );
		if ( 'GET' === $method ) {
			$request->set_param( '_fields', 'id,aioseo_meta_data,aioseo_head_json' );
		} else {
			$request->set_body_params( array( 'aioseo_meta_data' => $metadata ) );
		}
		$response = rest_do_request( $request );
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		if ( method_exists( $response, 'get_status' ) && $response->get_status() >= 400 ) {
			$data = method_exists( $response, 'get_data' ) ? $response->get_data() : array();
			$message = isset( $data['message'] ) ? (string) $data['message'] : __( 'AIOSEO rejected the metadata request.', 'ld3-connector' );
			return new WP_Error( 'ld3_aioseo_request_failed', $message, array( 'status' => $response->get_status() ) );
		}
		return method_exists( $response, 'get_data' ) ? (array) $response->get_data() : array();
	}
}
