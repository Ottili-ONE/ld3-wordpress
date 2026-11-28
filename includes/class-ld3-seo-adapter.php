<?php
/**
 * Plugin-aware SEO metadata adapter for LD3.
 *
 * @package ld3-connector
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LD3_SEO_Adapter {

	/** Identify active plugins by their public bootstrap symbols. */
	public function detected_plugins() {
		$plugins = array();

		if ( defined( 'RANK_MATH_VERSION' ) || function_exists( 'rank_math' ) ) {
			$plugins[] = 'rank_math';
		}
		if ( defined( 'WPSEO_VERSION' ) || class_exists( 'WPSEO_Meta' ) ) {
			$plugins[] = 'yoast';
		}
		if ( defined( 'AIOSEO_VERSION' ) || function_exists( 'aioseo' ) ) {
			$plugins[] = 'aioseo';
		}
		if ( defined( 'SEOPRESS_VERSION' ) || defined( 'SEOPRESS_PRO_VERSION' ) ) {
			$plugins[] = 'seopress';
		}
		if ( function_exists( 'tsf' ) || function_exists( 'the_seo_framework' ) || defined( 'THE_SEO_FRAMEWORK_VERSION' ) ) {
			$plugins[] = 'the_seo_framework';
		}

		return $plugins;
	}

	/** One active plugin is required: guessing between SEO plugins can silently write to the wrong indexer. */
	public function capabilities() {
		$detected = $this->detected_plugins();
		if ( count( $detected ) > 1 ) {
			return array(
				'available' => false,
				'plugin'    => null,
				'conflict'  => true,
				'detected'  => $detected,
				'fields'    => array(),
				'code'      => 'seo_plugin_conflict',
			);
		}
		if ( empty( $detected ) ) {
			return array(
				'available' => false,
				'plugin'    => null,
				'conflict'  => false,
				'detected'  => array(),
				'fields'    => array(),
				'code'      => 'seo_plugin_not_found',
			);
		}

		$plugin = $detected[0];
		$yoast_ability = 'yoast' === $plugin && function_exists( 'wp_get_ability' ) && wp_get_ability( 'yoast-seo/update-post-seo-data' );
		$fields = array(
			'title'         => true,
			'description'   => true,
			'focus_keyword' => in_array( $plugin, array( 'rank_math', 'seopress' ), true ) || ( 'yoast' === $plugin && ! $yoast_ability ),
			'canonical_url' => in_array( $plugin, array( 'rank_math', 'yoast', 'seopress', 'the_seo_framework' ), true ),
		);

		if ( 'aioseo' === $plugin ) {
			$fields['canonical_url'] = false;
		}
		if ( 'the_seo_framework' === $plugin ) {
			$fields['focus_keyword'] = false;
		}

		return array(
			'available' => true,
			'plugin'    => $plugin,
			'conflict'  => false,
			'detected'  => $detected,
			'fields'    => $fields,
		);
	}

	/**
	 * Write normalized metadata through the selected plugin's supported interface.
	 *
	 * @param int   $post_id WordPress post ID.
	 * @param array $input   Normalized LD3 metadata.
	 * @return array|WP_Error
	 */
	public function write( $post_id, $input ) {
		$post_id = absint( $post_id );
		$post    = get_post( $post_id );
		if ( ! $post || ! current_user_can( 'edit_post', $post_id ) ) {
			return new WP_Error( 'ld3_seo_forbidden', __( 'The connected WordPress user cannot edit this post.', 'ld3-connector' ), array( 'status' => 403 ) );
		}

		$capabilities = $this->capabilities();
		if ( ! $capabilities['available'] ) {
			$status = $capabilities['conflict'] ? 409 : 424;
			return new WP_Error( $capabilities['code'], __( 'Exactly one supported SEO plugin must be active on this site.', 'ld3-connector' ), array( 'status' => $status, 'detected' => $capabilities['detected'] ) );
		}

		$values = $this->normalize( $input, $capabilities['fields'] );
		if ( is_wp_error( $values ) ) {
			return $values;
		}
		if ( empty( $values ) ) {
			return new WP_Error( 'ld3_seo_empty', __( 'No supported SEO metadata was supplied.', 'ld3-connector' ), array( 'status' => 422 ) );
		}

		$plugin = $capabilities['plugin'];
		$result = $this->write_plugin( $plugin, $post_id, $values );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$readback = $this->read_plugin( $plugin, $post_id, array_keys( $values ) );
		foreach ( $values as $field => $expected ) {
			if ( ! array_key_exists( $field, $readback ) || (string) $readback[ $field ] !== (string) $expected ) {
				return new WP_Error(
					'ld3_seo_verify_failed',
					sprintf( __( 'The %1$s SEO field could not be verified after writing to %2$s.', 'ld3-connector' ), $field, $plugin ),
					array( 'status' => 502, 'plugin' => $plugin, 'field' => $field )
				);
			}
		}

		return array(
			'ok'       => true,
			'post_id'  => $post_id,
			'plugin'   => $plugin,
			'fields'   => array_keys( $values ),
			'verified' => true,
		);
	}

	/** Validate and trim values before they reach a plugin API. */
	private function normalize( $input, $supported ) {
		if ( ! is_array( $input ) ) {
			return new WP_Error( 'ld3_seo_invalid_payload', __( 'SEO metadata must be an object.', 'ld3-connector' ), array( 'status' => 400 ) );
		}
		$limits = array(
			'title'         => 200,
			'description'   => 320,
			'focus_keyword' => 200,
			'canonical_url' => 2048,
		);
		$values = array();
		foreach ( $limits as $field => $limit ) {
			if ( ! array_key_exists( $field, $input ) || ! $supported[ $field ] ) {
				continue;
			}
			if ( ! is_string( $input[ $field ] ) ) {
				return new WP_Error( 'ld3_seo_invalid_field', sprintf( __( 'SEO field %s must be a string.', 'ld3-connector' ), $field ), array( 'status' => 400, 'field' => $field ) );
			}
			$value = sanitize_text_field( wp_unslash( $input[ $field ] ) );
			$value = function_exists( 'mb_substr' ) ? mb_substr( $value, 0, $limit ) : substr( $value, 0, $limit );
			if ( 'canonical_url' === $field && '' !== $value ) {
				$value = esc_url_raw( $value, array( 'http', 'https' ) );
				if ( '' === $value || ! wp_http_validate_url( $value ) ) {
					return new WP_Error( 'ld3_seo_invalid_url', __( 'The canonical URL must be a valid HTTP or HTTPS URL.', 'ld3-connector' ), array( 'status' => 400 ) );
				}
			}
			$values[ $field ] = $value;
		}
		return $values;
	}

	/** Dispatch to the actual plugin API; no writes are made to multiple plugins. */
	private function write_plugin( $plugin, $post_id, $values ) {
		switch ( $plugin ) {
			case 'rank_math':
				$keys = array(
					'title'         => 'rank_math_title',
					'description'   => 'rank_math_description',
					'focus_keyword' => 'rank_math_focus_keyword',
					'canonical_url' => 'rank_math_canonical_url',
				);
				$meta = array();
				foreach ( $values as $field => $value ) {
					$meta[ $keys[ $field ] ] = $value;
				}
				$request = new WP_REST_Request( 'POST', '/rankmath/v1/updateMeta' );
				$request->set_body_params( array( 'objectType' => 'post', 'objectID' => $post_id, 'meta' => $meta ) );
				$response = rest_do_request( $request );
				if ( is_wp_error( $response ) ) {
					return $response;
				}
				if ( $response->get_status() < 200 || $response->get_status() >= 300 ) {
					return new WP_Error( 'ld3_seo_plugin_rejected', __( 'Rank Math refused the metadata update.', 'ld3-connector' ), array( 'status' => $response->get_status() ) );
				}
				return true;

			case 'yoast':
				if ( ! current_user_can( 'wpseo_edit_advanced_metadata' ) ) {
					return new WP_Error( 'ld3_seo_forbidden', __( 'The connected WordPress user lacks the Yoast metadata capability.', 'ld3-connector' ), array( 'status' => 403 ) );
				}

				// WordPress 6.9+ exposes Yoast's documented update ability. Prefer it over internal storage APIs.
				$ability = function_exists( 'wp_get_ability' ) ? wp_get_ability( 'yoast-seo/update-post-seo-data' ) : null;
				if ( $ability ) {
					$input = array( 'post_id' => $post_id );
					$ability_fields = array(
						'title'         => 'seo_title',
						'description'   => 'meta_description',
						'canonical_url' => 'canonical',
					);
					foreach ( $values as $field => $value ) {
						$input[ $ability_fields[ $field ] ] = $value;
					}
					$request = new WP_REST_Request( 'POST', '/wp-abilities/v1/abilities/yoast-seo/update-post-seo-data/run' );
					$request->set_body_params( array( 'input' => $input ) );
					$response = rest_do_request( $request );
					if ( is_wp_error( $response ) ) {
						return $response;
					}
					if ( $response->get_status() < 200 || $response->get_status() >= 300 ) {
						return new WP_Error( 'ld3_seo_plugin_rejected', __( 'Yoast SEO refused the metadata update.', 'ld3-connector' ), array( 'status' => $response->get_status() ) );
					}
					return true;
				}

				// Compatibility path for WordPress versions before the Abilities API (WordPress 6.0–6.8).
				if ( ! class_exists( 'WPSEO_Meta' ) || ! method_exists( 'WPSEO_Meta', 'set_value' ) ) {
					return new WP_Error( 'ld3_seo_api_unavailable', __( 'Yoast SEO does not expose a supported metadata writer on this site.', 'ld3-connector' ), array( 'status' => 424 ) );
				}
				$keys = array( 'title' => 'title', 'description' => 'metadesc', 'focus_keyword' => 'focuskw', 'canonical_url' => 'canonical' );
				foreach ( $values as $field => $value ) {
					WPSEO_Meta::set_value( $keys[ $field ], $value, $post_id );
				}
				return true;

			case 'aioseo':
				$post = get_post( $post_id );
				$post_type_object = get_post_type_object( $post->post_type );
				$rest_base = $post_type_object && ! empty( $post_type_object->rest_base ) ? $post_type_object->rest_base : $post->post_type . 's';
				$request = new WP_REST_Request( 'POST', '/wp/v2/' . $rest_base . '/' . $post_id );
				$request->set_param( 'context', 'edit' );
				$request->set_body_params( array( 'aioseo_meta_data' => $values ) );
				$response = rest_do_request( $request );
				if ( is_wp_error( $response ) ) {
					return $response;
				}
				if ( $response->get_status() < 200 || $response->get_status() >= 300 ) {
					return new WP_Error( 'ld3_seo_plugin_rejected', __( 'All in One SEO refused the metadata update.', 'ld3-connector' ), array( 'status' => $response->get_status() ) );
				}
				return true;

			case 'seopress':
				if ( isset( $values['title'] ) || isset( $values['description'] ) ) {
					$request = new WP_REST_Request( 'PUT', '/seopress/v1/posts/' . $post_id . '/title-description-metas' );
					$request->set_body_params( array(
						'title'       => isset( $values['title'] ) ? $values['title'] : '',
						'description' => isset( $values['description'] ) ? $values['description'] : '',
					) );
					$response = rest_do_request( $request );
					if ( is_wp_error( $response ) ) {
						return $response;
					}
					if ( $response->get_status() < 200 || $response->get_status() >= 300 ) {
						return new WP_Error( 'ld3_seo_plugin_rejected', __( 'SEOPress refused the title or description update.', 'ld3-connector' ), array( 'status' => $response->get_status() ) );
					}
				}
				if ( isset( $values['focus_keyword'] ) ) {
					$request = new WP_REST_Request( 'PUT', '/seopress/v1/posts/' . $post_id . '/target-keywords' );
					$request->set_body_params( array( '_seopress_analysis_target_kw' => $values['focus_keyword'] ) );
					$response = rest_do_request( $request );
					if ( is_wp_error( $response ) ) {
						return $response;
					}
					if ( $response->get_status() < 200 || $response->get_status() >= 300 ) {
						return new WP_Error( 'ld3_seo_plugin_rejected', __( 'SEOPress refused the target keyword update.', 'ld3-connector' ), array( 'status' => $response->get_status() ) );
					}
				}
				if ( isset( $values['canonical_url'] ) ) {
					$request = new WP_REST_Request( 'PUT', '/seopress/v1/posts/' . $post_id . '/meta-robot-settings' );
					$request->set_body_params( array( '_seopress_robots_canonical' => $values['canonical_url'] ) );
					$response = rest_do_request( $request );
					if ( is_wp_error( $response ) ) {
						return $response;
					}
					if ( $response->get_status() < 200 || $response->get_status() >= 300 ) {
						return new WP_Error( 'ld3_seo_plugin_rejected', __( 'SEOPress refused the canonical URL update.', 'ld3-connector' ), array( 'status' => $response->get_status() ) );
					}
				}
				return true;

			case 'the_seo_framework':
				$api = function_exists( 'tsf' ) ? tsf()->data()->plugin()->post() : ( function_exists( 'the_seo_framework' ) ? the_seo_framework() : null );
				if ( ! is_object( $api ) ) {
					return new WP_Error( 'ld3_seo_api_unavailable', __( 'The SEO Framework post metadata API is unavailable.', 'ld3-connector' ), array( 'status' => 424 ) );
				}
				$keys = array( 'title' => 'doctitle', 'description' => 'description', 'canonical_url' => 'canonical' );
				$modern_api = method_exists( $api, 'update_single_meta_item' );
				$legacy_api = method_exists( $api, 'update_single_post_meta_item' );
				if ( ! $modern_api && ! $legacy_api ) {
					return new WP_Error( 'ld3_seo_api_unavailable', __( 'The SEO Framework post metadata writer is unavailable.', 'ld3-connector' ), array( 'status' => 424 ) );
				}
				foreach ( $values as $field => $value ) {
					if ( $modern_api ) {
						$api->update_single_meta_item( $keys[ $field ], $value, $post_id );
					} else {
						$api->update_single_post_meta_item( $keys[ $field ], $value, $post_id );
					}
				}
				return true;
		}

		return new WP_Error( 'ld3_seo_api_unavailable', __( 'The selected SEO plugin is not supported.', 'ld3-connector' ), array( 'status' => 424 ) );
	}

	/** Read values through the corresponding plugin accessor so an HTTP 200 alone never counts as success. */
	private function read_plugin( $plugin, $post_id, $fields ) {
		$values = array();
		switch ( $plugin ) {
			case 'rank_math':
				$keys = array( 'title' => 'rank_math_title', 'description' => 'rank_math_description', 'focus_keyword' => 'rank_math_focus_keyword', 'canonical_url' => 'rank_math_canonical_url' );
				foreach ( $fields as $field ) {
					$values[ $field ] = (string) get_post_meta( $post_id, $keys[ $field ], true );
				}
				break;
			case 'yoast':
				$ability = function_exists( 'wp_get_ability' ) ? wp_get_ability( 'yoast-seo/get-post-seo-data' ) : null;
				if ( $ability ) {
					$request = new WP_REST_Request( 'POST', '/wp-abilities/v1/abilities/yoast-seo/get-post-seo-data/run' );
					$request->set_body_params( array( 'input' => array( 'post_id' => $post_id ) ) );
					$response = rest_do_request( $request );
					if ( is_wp_error( $response ) || $response->get_status() < 200 || $response->get_status() >= 300 ) {
						return array();
					}
					$data = $response->get_data();
					$item = is_array( $data ) && isset( $data[0] ) && is_array( $data[0] ) ? $data[0] : $data;
					$keys = array( 'title' => 'seo_title', 'description' => 'meta_description', 'focus_keyword' => 'focus_keyphrase', 'canonical_url' => 'canonical' );
					foreach ( $fields as $field ) {
						if ( isset( $keys[ $field ] ) && is_array( $item ) && array_key_exists( $keys[ $field ], $item ) ) {
							$values[ $field ] = (string) ( $item[ $keys[ $field ] ] ?? '' );
						}
					}
				} else {
					// Compatibility path for WordPress versions before the Abilities API (WordPress 6.0–6.8).
					$keys = array( 'title' => 'title', 'description' => 'metadesc', 'focus_keyword' => 'focuskw', 'canonical_url' => 'canonical' );
					foreach ( $fields as $field ) {
						$values[ $field ] = (string) WPSEO_Meta::get_value( $keys[ $field ], $post_id );
					}
				}
				break;
			case 'aioseo':
				$post = get_post( $post_id );
				$post_type_object = get_post_type_object( $post->post_type );
				$rest_base = $post_type_object && ! empty( $post_type_object->rest_base ) ? $post_type_object->rest_base : $post->post_type . 's';
				$request = new WP_REST_Request( 'GET', '/wp/v2/' . $rest_base . '/' . $post_id );
				$request->set_param( 'context', 'edit' );
				$response = rest_do_request( $request );
				if ( is_wp_error( $response ) || $response->get_status() >= 300 ) {
					return array();
				}
				$data = $response->get_data();
				$meta = isset( $data['aioseo_meta_data'] ) ? $data['aioseo_meta_data'] : array();
				if ( is_object( $meta ) ) {
					$meta = (array) $meta;
				}
				if ( ! is_array( $meta ) ) {
					$meta = array();
				}
				foreach ( $fields as $field ) {
					if ( array_key_exists( $field, $meta ) ) {
						$values[ $field ] = (string) $meta[ $field ];
					}
				}
				break;
			case 'seopress':
				$keys = array( 'title' => '_seopress_titles_title', 'description' => '_seopress_titles_desc', 'focus_keyword' => '_seopress_analysis_target_kw', 'canonical_url' => '_seopress_robots_canonical' );
				foreach ( $fields as $field ) {
					$values[ $field ] = isset( $keys[ $field ] ) ? (string) get_post_meta( $post_id, $keys[ $field ], true ) : '';
				}
				break;
			case 'the_seo_framework':
				$api = function_exists( 'tsf' ) ? tsf()->data()->plugin()->post() : ( function_exists( 'the_seo_framework' ) ? the_seo_framework() : null );
				$keys = array( 'title' => 'doctitle', 'description' => 'description', 'canonical_url' => 'canonical' );
				$modern_api = is_object( $api ) && method_exists( $api, 'get_meta_item' );
				$legacy_api = is_object( $api ) && method_exists( $api, 'get_post_meta_item' );
				foreach ( $fields as $field ) {
					if ( ! isset( $keys[ $field ] ) ) {
						continue;
					}
					if ( $modern_api ) {
						$values[ $field ] = (string) $api->get_meta_item( $keys[ $field ], $post_id );
					} elseif ( $legacy_api ) {
						$values[ $field ] = (string) $api->get_post_meta_item( $keys[ $field ], $post_id );
					}
				}
				break;
		}
		return $values;
	}
}
