<?php
/**
 * Synonyms for WordPress Mode search ("mobile" also finds "smartphone").
 *
 * @package SearchJet
 * @since 2.6.0
 */

namespace SearchJet\Local;

/**
 * The owner writes one group per line, words or phrases separated by commas: `mobile, smartphone, cell phone`.
 * Every member of a group stands for every other member, both ways. When what a visitor typed contains a member as
 * whole words, the search also runs with each other member put in its place (at most MAX_VARIANTS searches in all).
 * Only whole words are replaced, so typing "smartph" does not expand until the word is finished.
 */
class Synonyms {

	const OPTION       = 'searchjet_synonyms';
	const MAX_VARIANTS = 6;
	const MAX_GROUPS   = 200;

	/**
	 * Text from the settings box to clean groups: array of arrays of folded members (two or more each).
	 *
	 * @param string $text One group per line.
	 */
	public static function parse( $text ): array {
		$groups = array();
		foreach ( preg_split( '/\r\n|\r|\n/', (string) $text ) ?: array() as $line ) {
			$members = array();
			foreach ( explode( ',', $line ) as $member ) {
				$member = self::fold_words( $member );
				if ( '' !== $member && ! in_array( $member, $members, true ) ) {
					$members[] = $member;
				}
			}
			if ( count( $members ) >= 2 ) {
				$groups[] = $members;
			}
			if ( count( $groups ) >= self::MAX_GROUPS ) {
				break;
			}
		}
		return $groups;
	}

	/** Lower-case words separated by single spaces ("Cell-Phone" becomes "cell phone"). */
	private static function fold_words( $s ): string {
		$words = preg_split( '/[^\p{L}\p{N}]+/u', LocalSearch::fold( $s ), -1, PREG_SPLIT_NO_EMPTY ) ?: array();
		return implode( ' ', $words );
	}

	/**
	 * The phrase to search first, then its synonym variants.
	 *
	 * @param string $phrase Cleaned phrase as typed.
	 * @param array  $groups From parse().
	 * @return string[] Phrases (folded); the first is always the phrase as typed, folded.
	 */
	public static function variants_for( $phrase, array $groups ): array {
		$base = self::fold_words( $phrase );
		$out  = array( $base );
		if ( '' === $base || ! $groups ) {
			return $out;
		}
		$padded = ' ' . $base . ' ';
		foreach ( $groups as $group ) {
			foreach ( $group as $member ) {
				if ( false === strpos( $padded, ' ' . $member . ' ' ) ) {
					continue;
				}
				foreach ( $group as $other ) {
					if ( $other === $member ) {
						continue;
					}
					$alt = trim( str_replace( ' ' . $member . ' ', ' ' . $other . ' ', $padded ) );
					if ( '' !== $alt && ! in_array( $alt, $out, true ) ) {
						$out[] = $alt;
						if ( count( $out ) >= self::MAX_VARIANTS ) {
							return $out;
						}
					}
				}
			}
		}
		return $out;
	}

	/** The phrase and its variants using the groups the owner saved. */
	public static function variants( $phrase ): array {
		return self::variants_for( $phrase, self::groups() );
	}

	/** The saved groups, parsed once per request. */
	public static function groups(): array {
		static $cache = null;
		static $raw   = null;
		$text = (string) get_option( self::OPTION, '' );
		if ( null === $cache || $raw !== $text ) {
			$raw   = $text;
			$cache = '' === $text ? array() : self::parse( $text );
		}
		return $cache;
	}
}
