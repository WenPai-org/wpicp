<?php
/**
 * Ad-Law scanner HTML DOM segment extraction, masking, and text scanning engine.
 *
 * @package WenPai\ICP\Compliance
 */

namespace WenPai\ICP\Compliance;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait AdLawScannerEngineTrait {

	/**
	 * Scan an HTML fragment for Chinese Advertising Law prohibited terms.
	 *
	 * @param string   $html      HTML fragment to scan.
	 * @param string[] $allowlist Optional site-specific allowlisted phrases.
	 * @return array<int, array{term:string, category:string, selector:string, excerpt:string, suggestions:string[]}>
	 */
	public static function scan_html( $html, array $allowlist = array() ) {
		if ( ! is_string( $html ) || '' === trim( $html ) ) {
			return array();
		}

		// Strip <script>, <style>, and HTML comments before DOM parsing.
		$cleaned = preg_replace( '/<!--[\s\S]*?-->/', '', $html );
		$cleaned = preg_replace( '/<script\b[^>]*>[\s\S]*?<\/script>/i', '', (string) $cleaned );
		$cleaned = preg_replace( '/<style\b[^>]*>[\s\S]*?<\/style>/i', '', (string) $cleaned );

		if ( '' === trim( (string) $cleaned ) ) {
			return array();
		}

		$exclusions = self::prepare_exclusions( $allowlist );
		$dictionary = self::ordered_dictionary();
		$segments   = self::extract_visible_segments( (string) $cleaned );
		$findings   = array();

		foreach ( $segments as $segment ) {
			$hits = self::scan_text_segment(
				$segment['text'],
				$segment['selector'],
				$dictionary,
				$exclusions
			);
			foreach ( $hits as $hit ) {
				$findings[] = $hit;
			}
		}

		return $findings;
	}

	/**
	 * Build sorted exclusion list combining built-in safe compounds and `$allowlist`.
	 *
	 * @param string[] $allowlist Custom allowlist terms.
	 * @return string[]
	 */
	private static function prepare_exclusions( array $allowlist ) {
		$merged = self::safe_compounds();
		foreach ( $allowlist as $item ) {
			if ( ! is_scalar( $item ) ) {
				continue;
			}
			$clean = trim( (string) $item );
			if ( '' !== $clean && ! in_array( $clean, $merged, true ) ) {
				$merged[] = $clean;
			}
		}
		usort(
			$merged,
			static function ( $a, $b ) {
				return self::str_len( $b ) - self::str_len( $a );
			}
		);
		return $merged;
	}

	/**
	 * Return dictionary sorted longest-term-first so specific phrases match
	 * before shorter substrings (e.g. `全网第一` before `第一`).
	 *
	 * @return array<string, array{category:string, suggestions:string[]}>
	 */
	private static function ordered_dictionary() {
		$dict     = self::dictionary();
		$settings = function_exists( 'get_option' ) ? get_option( 'wpicp_settings', array() ) : array();
		if ( ! is_array( $settings ) ) {
			$settings = array();
		}

		$remote_on = ! array_key_exists( 'ad_law_remote_sync', $settings ) || ! empty( $settings['ad_law_remote_sync'] );
		if ( $remote_on && class_exists( __NAMESPACE__ . '\\WordYeahClient' ) ) {
			$cached = WordYeahClient::cached();
			if ( ! empty( $cached['terms'] ) ) {
				$dict = array_merge( $dict, $cached['terms'] );
			}
		}

		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'wpicp_ad_law_rules', $dict );
			if ( is_array( $filtered ) ) {
				$dict = $filtered;
			}
		}

		// Filter by active rule groups when explicitly configured.
		if ( isset( $settings['ad_law_rule_groups'] ) && is_array( $settings['ad_law_rule_groups'] ) && ! empty( $settings['ad_law_rule_groups'] ) ) {
			$active = array();
			foreach ( $settings['ad_law_rule_groups'] as $grp ) {
				if ( 'promise' === (string) $grp ) {
					$active[] = 'unverified-promise';
				} else {
					$active[] = (string) $grp;
				}
			}
			$dict = array_filter(
				$dict,
				static function ( $meta ) use ( $active ) {
					$cat = is_array( $meta ) && isset( $meta['category'] ) ? (string) $meta['category'] : 'absolute';
					return in_array( $cat, $active, true );
				}
			);
		}

		$keys = array_keys( $dict );
		usort(
			$keys,
			static function ( $a, $b ) {
				return self::str_len( (string) $b ) - self::str_len( (string) $a );
			}
		);
		$ordered = array();
		foreach ( $keys as $key ) {
			$ordered[ (string) $key ] = $dict[ $key ];
		}
		return $ordered;
	}

	/**
	 * Extract visible text nodes and user-facing attributes (`alt`, `placeholder`, `title`)
	 * with deterministic CSS selectors.
	 *
	 * @param string $cleaned_html HTML with script/style/comments removed.
	 * @return array<int, array{text:string, selector:string}>
	 */
	private static function extract_visible_segments( $cleaned_html ) {
		$doc        = new DOMDocument( '1.0', 'UTF-8' );
		$use_errors = libxml_use_internal_errors( true );
		$loaded     = $doc->loadHTML(
			'<?xml encoding="utf-8" ?><div id="wpicp-adlaw-root">' . $cleaned_html . '</div>',
			LIBXML_NONET | LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
		);
		libxml_clear_errors();
		libxml_use_internal_errors( $use_errors );

		if ( ! $loaded ) {
			return array(
				array(
					'text'     => wp_strip_all_tags( $cleaned_html ),
					'selector' => 'root',
				),
			);
		}

		$root = null;
		foreach ( $doc->getElementsByTagName( 'div' ) as $candidate ) {
			if ( 'wpicp-adlaw-root' === $candidate->getAttribute( 'id' ) ) {
				$root = $candidate;
				break;
			}
		}
		if ( ! $root instanceof DOMElement ) {
			return array();
		}

		$segments = array();
		self::walk_dom_nodes( $root, $root, $segments );
		return $segments;
	}

	/**
	 * Depth-first walk collecting user-facing attribute values and text nodes.
	 *
	 * @param DOMNode                                         $node      Current node.
	 * @param DOMElement                                      $root      Wrapper root node.
	 * @param array<int, array{text:string, selector:string}> &$segments Collected segments.
	 * @return void
	 */
	private static function walk_dom_nodes( DOMNode $node, DOMElement $root, array &$segments ) {
		// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Native PHP DOMNode properties.
		if ( $node instanceof DOMElement && $node !== $root ) {
			$tag = strtolower( $node->tagName );
			if ( in_array( $tag, array( 'script', 'style' ), true ) ) {
				return;
			}

			$el_selector = self::build_selector( $node, $root );
			foreach ( self::USER_FACING_ATTRS as $attr ) {
				if ( ! $node->hasAttribute( $attr ) ) {
					continue;
				}
				$val = trim( (string) $node->getAttribute( $attr ) );
				if ( '' !== $val ) {
					$segments[] = array(
						'text'     => $val,
						'selector' => $el_selector . '[' . $attr . ']',
					);
				}
			}
		}

		if ( $node instanceof DOMText ) {
			$text = preg_replace( '/\s+/u', ' ', (string) $node->nodeValue );
			$text = trim( (string) $text );
			if ( '' !== $text ) {
				$parent     = $node->parentNode;
				$selector   = ( $parent instanceof DOMElement && $parent !== $root )
					? self::build_selector( $parent, $root )
					: 'root';
				$segments[] = array(
					'text'     => $text,
					'selector' => $selector,
				);
			}
			return;
		}

		if ( $node->hasChildNodes() ) {
			foreach ( $node->childNodes as $child ) {
				self::walk_dom_nodes( $child, $root, $segments );
			}
		}
	}

	/**
	 * Build a readable CSS selector for `$el` relative to `$root`.
	 *
	 * @param DOMElement $el   Target element.
	 * @param DOMElement $root Fragment root wrapper.
	 * @return string
	 */
	private static function build_selector( DOMElement $el, DOMElement $root ) {
		$parts = array();
		$curr  = $el;

		while ( $curr instanceof DOMElement && $curr !== $root ) {
			$tag = strtolower( $curr->tagName );

			$id = trim( (string) $curr->getAttribute( 'id' ) );
			if ( '' !== $id && preg_match( '/^[a-zA-Z][a-zA-Z0-9_-]*$/', $id ) ) {
				array_unshift( $parts, $tag . '#' . $id );
				break;
			}

			$bs_id = trim( (string) $curr->getAttribute( 'data-bs-id' ) );
			if ( '' !== $bs_id && preg_match( '/^[a-zA-Z0-9_-]+$/', $bs_id ) ) {
				array_unshift( $parts, $tag . '[data-bs-id="' . $bs_id . '"]' );
				break;
			}

			$nth       = 1;
			$same_tags = 0;
			if ( $curr->parentNode instanceof DOMNode ) {
				foreach ( $curr->parentNode->childNodes as $sib ) {
					if ( $sib instanceof DOMElement && strtolower( $sib->tagName ) === $tag ) {
						++$same_tags;
						if ( $sib === $curr ) {
							$nth = $same_tags;
						}
					}
				}
			}

			$step = ( $same_tags > 1 ) ? sprintf( '%s:nth-of-type(%d)', $tag, $nth ) : $tag;
			array_unshift( $parts, $step );
			$curr = $curr->parentNode;
		}

		return empty( $parts ) ? 'root' : implode( ' > ', $parts );
		// phpcs:enable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
	}

	/**
	 * Scan a single visible text or attribute string against exclusions and dictionary.
	 *
	 * @param string                                                      $raw_text   Original visible text.
	 * @param string                                                      $selector   Element CSS selector.
	 * @param array<string, array{category:string, suggestions:string[]}> $dictionary Ordered trigger dictionary.
	 * @param string[]                                                    $exclusions Safe compounds + allowlist.
	 * @return array<int, array{term:string, category:string, selector:string, excerpt:string, suggestions:string[]}>
	 */
	private static function scan_text_segment( $raw_text, $selector, array $dictionary, array $exclusions ) {
		$masked = $raw_text;

		// Neutralize safe compounds and allowlisted terms while preserving character offsets.
		foreach ( $exclusions as $safe_phrase ) {
			$masked = self::mask_occurrences( $masked, $safe_phrase );
		}

		$hits = array();
		foreach ( $dictionary as $term => $meta ) {
			$term_len = self::str_len( $term );
			$offset   = 0;

			while ( true ) {
				$pos = self::str_ipos( $masked, $term, $offset );
				if ( false === $pos ) {
					break;
				}

				$hits[] = array(
					'term'        => self::str_sub( $raw_text, $pos, $term_len ),
					'category'    => $meta['category'],
					'selector'    => $selector,
					'excerpt'     => self::build_excerpt( $raw_text, $pos, $term_len ),
					'suggestions' => $meta['suggestions'],
				);

				// Mask matched characters so shorter overlapping triggers do not double-fire.
				$masked = self::replace_char_range( $masked, $pos, $term_len );
				$offset = $pos + $term_len;
			}
		}

		return $hits;
	}

	/**
	 * Replace every case-insensitive occurrence of `$needle` in `$text` with `MASK_CHAR`.
	 *
	 * @param string $text   UTF-8 text.
	 * @param string $needle Phrase to mask.
	 * @return string
	 */
	private static function mask_occurrences( $text, $needle ) {
		$len = self::str_len( $needle );
		if ( 0 === $len ) {
			return $text;
		}
		$offset = 0;
		while ( true ) {
			$pos = self::str_ipos( $text, $needle, $offset );
			if ( false === $pos ) {
				break;
			}
			$text   = self::replace_char_range( $text, $pos, $len );
			$offset = $pos + $len;
		}
		return $text;
	}

	/**
	 * Replace `$len` UTF-8 characters starting at `$pos` with `MASK_CHAR`.
	 *
	 * @param string $text UTF-8 string.
	 * @param int    $pos  Character start offset.
	 * @param int    $len  Character count.
	 * @return string
	 */
	private static function replace_char_range( $text, $pos, $len ) {
		$mask = str_repeat( self::MASK_CHAR, $len );
		return self::str_sub( $text, 0, $pos ) . $mask . self::str_sub( $text, $pos + $len );
	}

	/**
	 * Extract a concise context excerpt around a matched trigger.
	 *
	 * @param string $raw_text Full segment text.
	 * @param int    $pos      Match start character offset.
	 * @param int    $len      Match character length.
	 * @return string
	 */
	private static function build_excerpt( $raw_text, $pos, $len ) {
		$total  = self::str_len( $raw_text );
		$radius = 16;
		$start  = max( 0, $pos - $radius );
		$end    = min( $total, $pos + $len + $radius );
		$slice  = self::str_sub( $raw_text, $start, $end - $start );

		$prefix = ( $start > 0 ) ? '…' : '';
		$suffix = ( $end < $total ) ? '…' : '';
		return $prefix . $slice . $suffix;
	}

	/**
	 * UTF-8 character length helper with non-mbstring fallback.
	 *
	 * @param string $str Input string.
	 * @return int
	 */
	private static function str_len( $str ) {
		if ( function_exists( 'mb_strlen' ) ) {
			return (int) mb_strlen( $str, 'UTF-8' );
		}
		return (int) preg_match_all( '/./us', $str );
	}

	/**
	 * UTF-8 case-insensitive substring search helper.
	 *
	 * @param string $haystack Haystack string.
	 * @param string $needle   Needle string.
	 * @param int    $offset   Character offset.
	 * @return int|false
	 */
	private static function str_ipos( $haystack, $needle, $offset = 0 ) {
		if ( function_exists( 'mb_stripos' ) ) {
			$total = self::str_len( $haystack );
			if ( $offset > $total ) {
				return false;
			}
			return mb_stripos( $haystack, $needle, $offset, 'UTF-8' );
		}
		$byte_pos = stripos( $haystack, $needle );
		return false === $byte_pos ? false : $byte_pos;
	}

	/**
	 * UTF-8 substring helper.
	 *
	 * @param string   $str   Input string.
	 * @param int      $start Character start index.
	 * @param int|null $len   Optional character length.
	 * @return string
	 */
	private static function str_sub( $str, $start, $len = null ) {
		if ( function_exists( 'mb_substr' ) ) {
			return null === $len
				? (string) mb_substr( $str, $start, null, 'UTF-8' )
				: (string) mb_substr( $str, $start, $len, 'UTF-8' );
		}
		return null === $len ? (string) substr( $str, $start ) : (string) substr( $str, $start, $len );
	}
}
