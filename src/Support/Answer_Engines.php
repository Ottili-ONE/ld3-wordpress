<?php
namespace Ottili\LD3\Connector\Support;

use WP_Error;

/**
 * What a site says to answer engines (AI search) about an LD3 article.
 *
 * LD3 sends the short answer, the questions, the sources and the subjects of an article as plain
 * fields. This class keeps them with the post, prints them as JSON-LD in the page head and lists
 * the newest articles in /llms.txt. It never accepts markup or ready-made JSON-LD from outside.
 *
 * @package ld3-connector
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Answer_Engines {
	const REST_NAMESPACE = 'ld3/v1';
	const META_KEY       = '_ld3_answers';
	const LLMS_POSTS     = 50;

	/** schema.org types LD3 may name for an article. */
	private $types = array( 'Article', 'NewsArticle', 'BlogPosting', 'TechArticle' );

	public function register_integration_hooks() {
		add_action( 'rest_api_init', array( $this, 'register_rest_routes' ) );
		add_action( 'wp_head', array( $this, 'print_structured_data' ), 30 );
		add_action( 'template_redirect', array( $this, 'maybe_serve_llms_txt' ), 0 );
	}

	public function register_rest_routes() {
		register_rest_route(
			self::REST_NAMESPACE,
			'/posts/(?P<post_id>\d+)/answers',
			array(
				'methods'             => 'PUT',
				'callback'            => array( $this, 'rest_update' ),
				'permission_callback' => array( $this, 'rest_permission' ),
			)
		);
	}

	public function rest_permission( $request ) {
		$post_id = absint( $request->get_param( 'post_id' ) );
		return $post_id > 0 && current_user_can( 'edit_post', $post_id );
	}

	public function rest_update( $request ) {
		$post_id = absint( $request->get_param( 'post_id' ) );
		if ( ! get_post( $post_id ) ) {
			return new WP_Error( 'ld3_post_not_found', __( 'The WordPress post could not be found.', 'ld3-connector' ), array( 'status' => 404 ) );
		}
		$body = $request->get_json_params();
		if ( ! is_array( $body ) ) {
			return new WP_Error( 'ld3_answers_invalid', __( 'Answer data must be sent as a JSON object.', 'ld3-connector' ), array( 'status' => 400 ) );
		}
		$answers = $this->clean( $body );
		if ( $this->is_empty( $answers ) ) {
			delete_post_meta( $post_id, self::META_KEY );
		} else {
			// update_post_meta() removes one level of slashes, so a quotation mark in an answer survives only when added first.
			update_post_meta( $post_id, self::META_KEY, wp_slash( $answers ) );
		}
		$stored   = get_post_meta( $post_id, self::META_KEY, true );
		$verified = $this->is_empty( $answers ) ? empty( $stored ) : $stored === $answers;
		return rest_ensure_response(
			array(
				'post_id'  => $post_id,
				'verified' => $verified,
				'faq'      => count( $answers['faq'] ),
				'sources'  => count( $answers['sources'] ),
			)
		);
	}

	private function text( $value, $max ) {
		if ( ! is_string( $value ) ) {
			return '';
		}
		$value = sanitize_text_field( $value );
		return function_exists( 'mb_substr' ) ? mb_substr( $value, 0, $max ) : substr( $value, 0, $max );
	}

	/** Known fields only, as plain text, with bounded lengths. */
	public function clean( $body ) {
		$faq = array();
		foreach ( array_slice( isset( $body['faq'] ) && is_array( $body['faq'] ) ? $body['faq'] : array(), 0, 10 ) as $entry ) {
			$question = $this->text( is_array( $entry ) && isset( $entry['question'] ) ? $entry['question'] : '', 300 );
			$answer   = $this->text( is_array( $entry ) && isset( $entry['answer'] ) ? $entry['answer'] : '', 2000 );
			if ( '' !== $question && '' !== $answer ) {
				$faq[] = array( 'question' => $question, 'answer' => $answer );
			}
		}
		$sources = array();
		foreach ( array_slice( isset( $body['sources'] ) && is_array( $body['sources'] ) ? $body['sources'] : array(), 0, 20 ) as $entry ) {
			$url = is_array( $entry ) && isset( $entry['url'] ) && is_string( $entry['url'] ) ? esc_url_raw( $entry['url'], array( 'http', 'https' ) ) : '';
			if ( '' === $url ) {
				continue;
			}
			$sources[] = array(
				'url'       => $url,
				'title'     => $this->text( isset( $entry['title'] ) ? $entry['title'] : '', 300 ),
				'publisher' => $this->text( isset( $entry['publisher'] ) ? $entry['publisher'] : '', 200 ),
			);
		}
		$about = array();
		foreach ( array_slice( isset( $body['about'] ) && is_array( $body['about'] ) ? $body['about'] : array(), 0, 12 ) as $name ) {
			$name = $this->text( $name, 120 );
			if ( '' !== $name && ! in_array( $name, $about, true ) ) {
				$about[] = $name;
			}
		}
		$type = isset( $body['type'] ) && in_array( $body['type'], $this->types, true ) ? $body['type'] : 'Article';
		return array(
			'type'    => $type,
			'summary' => $this->text( isset( $body['summary'] ) ? $body['summary'] : '', 600 ),
			'faq'     => $faq,
			'sources' => $sources,
			'about'   => $about,
		);
	}

	private function is_empty( $answers ) {
		return '' === $answers['summary'] && ! $answers['faq'] && ! $answers['sources'] && ! $answers['about'];
	}

	private function answers_of( $post_id ) {
		$stored = get_post_meta( $post_id, self::META_KEY, true );
		return is_array( $stored ) && isset( $stored['faq'], $stored['sources'], $stored['about'], $stored['summary'] ) ? $stored : null;
	}

	/** An active SEO plugin already describes the article; a second Article node would contradict it. */
	private function seo_plugin_active() {
		foreach ( ( new \Ottili\LD3\Connector\Bridge\Seo\Seo_Bridge() )->rest_providers() as $provider ) {
			if ( ! empty( $provider['active'] ) ) {
				return true;
			}
		}
		return false;
	}

	/** The JSON-LD graph of one post, or null when LD3 sent nothing for it. */
	public function graph_of( $post_id ) {
		$answers = $this->answers_of( $post_id );
		if ( null === $answers ) {
			return null;
		}
		$url  = get_permalink( $post_id );
		$node = array();
		if ( '' !== $answers['summary'] ) {
			$node['abstract'] = $answers['summary'];
		}
		if ( $answers['about'] ) {
			$node['about'] = array_map(
				function ( $name ) {
					return array( '@type' => 'Thing', 'name' => $name );
				},
				$answers['about']
			);
		}
		if ( $answers['sources'] ) {
			$node['citation'] = array_map(
				function ( $source ) {
					$work = array( '@type' => 'CreativeWork', 'url' => $source['url'] );
					if ( '' !== $source['title'] ) {
						$work['name'] = $source['title'];
					}
					if ( '' !== $source['publisher'] ) {
						$work['publisher'] = array( '@type' => 'Organization', 'name' => $source['publisher'] );
					}
					return $work;
				},
				$answers['sources']
			);
		}

		$graph = array();
		if ( $this->seo_plugin_active() ) {
			if ( $node ) {
				// The page the SEO plugin describes, by the same address and id: these fields add to it.
				$graph[] = array_merge( array( '@type' => 'WebPage', '@id' => $url . '#webpage', 'url' => $url ), $node );
			}
		} else {
			$post    = get_post( $post_id );
			$article = array(
				'@type'            => $answers['type'],
				'@id'              => $url . '#article',
				'headline'         => wp_strip_all_tags( get_the_title( $post_id ) ),
				'mainEntityOfPage' => $url,
				'datePublished'    => get_the_date( 'c', $post_id ),
				'dateModified'     => get_the_modified_date( 'c', $post_id ),
				'inLanguage'       => get_bloginfo( 'language' ),
				'publisher'        => array( '@type' => 'Organization', 'name' => get_bloginfo( 'name' ), 'url' => home_url( '/' ) ),
			);
			$author = $post ? get_the_author_meta( 'display_name', (int) $post->post_author ) : '';
			if ( '' !== (string) $author ) {
				$article['author'] = array( '@type' => 'Person', 'name' => $author );
			}
			$image = get_the_post_thumbnail_url( $post_id, 'full' );
			if ( $image ) {
				$article['image'] = $image;
			}
			$graph[] = array_merge( $article, $node );
		}
		if ( $answers['faq'] ) {
			$graph[] = array(
				'@type'      => 'FAQPage',
				'@id'        => $url . '#ld3-faq',
				'mainEntity' => array_map(
					function ( $entry ) {
						return array(
							'@type'          => 'Question',
							'name'           => $entry['question'],
							'acceptedAnswer' => array( '@type' => 'Answer', 'text' => $entry['answer'] ),
						);
					},
					$answers['faq']
				),
			);
		}
		return $graph ? array( '@context' => 'https://schema.org', '@graph' => $graph ) : null;
	}

	public function print_structured_data() {
		if ( ! is_singular() ) {
			return;
		}
		$post_id = (int) get_queried_object_id();
		if ( $post_id < 1 || post_password_required( $post_id ) ) {
			return;
		}
		$graph = $this->graph_of( $post_id );
		if ( null === $graph ) {
			return;
		}
		// JSON_HEX_TAG: a "</script>" inside an answer cannot close the element.
		echo '<script type="application/ld+json" class="ld3-answers">' . wp_json_encode( $graph, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/** One line of text for the Markdown list. */
	private function line( $value ) {
		return trim( preg_replace( '/\s+/u', ' ', str_replace( array( '[', ']' ), array( '(', ')' ), wp_strip_all_tags( html_entity_decode( (string) $value, ENT_QUOTES, 'UTF-8' ) ) ) ) );
	}

	/** The site in the llms.txt format: name, description, newest articles with their short answer. */
	public function llms_txt() {
		$lines   = array( '# ' . $this->line( get_bloginfo( 'name' ) ) );
		$tagline = $this->line( get_bloginfo( 'description' ) );
		if ( '' !== $tagline ) {
			$lines[] = '';
			$lines[] = '> ' . $tagline;
		}
		$posts = get_posts(
			array(
				'post_type'    => 'post',
				'post_status'  => 'publish',
				'has_password' => false,
				'numberposts'  => self::LLMS_POSTS,
				'orderby'      => 'date',
				'order'        => 'DESC',
			)
		);
		if ( $posts ) {
			$lines[] = '';
			$lines[] = 0 === strpos( (string) get_locale(), 'de' ) ? '## Artikel' : '## Articles';
			$lines[] = '';
			foreach ( $posts as $post ) {
				$answers = $this->answers_of( $post->ID );
				$summary = $this->line( $answers && '' !== $answers['summary'] ? $answers['summary'] : $post->post_excerpt );
				$lines[] = '- [' . $this->line( get_the_title( $post->ID ) ) . '](' . get_permalink( $post->ID ) . ')' . ( '' !== $summary ? ': ' . $summary : '' );
			}
		}
		return implode( "\n", $lines ) . "\n";
	}

	/**
	 * Answer /llms.txt when nothing else does: a file on disk is served by the web server before WordPress
	 * runs, and a page or another plugin that answers the address leaves no 404 here.
	 */
	public function maybe_serve_llms_txt() {
		if ( ! is_404() || '1' !== (string) get_option( 'blog_public', '1' ) ) {
			return;
		}
		$asked = isset( $_SERVER['REQUEST_URI'] ) ? wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_PATH ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( wp_parse_url( home_url( '/llms.txt' ), PHP_URL_PATH ) !== $asked ) {
			return;
		}
		status_header( 200 );
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'Cache-Control: public, max-age=3600' );
		echo $this->llms_txt(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}
}
