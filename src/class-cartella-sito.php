<?php
/**
 * La cartella del server che risponde all'indirizzo principale del sito.
 *
 * Righe di collaudo T-205, T-208.
 *
 * @package TrasparenzaPa
 */

declare( strict_types = 1 );

namespace TrasparenzaPa;

defined( 'ABSPATH' ) || exit;

/**
 * Dove il server cerca un file chiesto alla radice del sito, come `robots.txt`
 * o `at_map.json`.
 *
 * Di solito e la cartella di WordPress. Con WordPress in una sottocartella e il
 * sito servito dalla radice (indirizzo del sito diverso dall'indirizzo di
 * WordPress), e la cartella sopra: la stessa logica di `get_home_path()`, che
 * sta nei file della bacheca, fatta qui sulle due impostazioni e su ABSPATH.
 * Se la sottocartella non si riconosce nel percorso, resta la cartella di
 * WordPress.
 */
final class CartellaSito {

	/**
	 * La cartella, con la barra finale.
	 *
	 * @param string|null $wordpress Cartella di WordPress; ABSPATH se nulla.
	 * @return string
	 */
	public static function percorso( ?string $wordpress = null ): string {
		$wordpress = trailingslashit( $wordpress ?? ABSPATH );
		$sito      = wp_parse_url( (string) get_option( 'home' ), PHP_URL_PATH );
		$codice    = wp_parse_url( (string) get_option( 'siteurl' ), PHP_URL_PATH );
		$sito      = trim( is_string( $sito ) ? $sito : '', '/' );
		$codice    = trim( is_string( $codice ) ? $codice : '', '/' );

		if ( $sito === $codice || ( '' !== $sito && ! str_starts_with( $codice, $sito . '/' ) ) ) {
			return $wordpress;
		}

		$sotto = trim( substr( $codice, strlen( $sito ) ), '/' );

		if ( '' === $sotto || ! str_ends_with( $wordpress, '/' . $sotto . '/' ) ) {
			return $wordpress;
		}

		return substr( $wordpress, 0, strlen( $wordpress ) - strlen( $sotto ) - 1 );
	}
}
