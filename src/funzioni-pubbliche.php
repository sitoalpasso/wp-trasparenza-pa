<?php
/**
 * Funzioni pubbliche per i temi: gli indirizzi che il piè di pagina di un sito mostra.
 *
 * Un tema le chiama solo se esistono (function_exists()) e non legge le
 * opzioni interne del plugin. Restituiscono sempre una stringa, vuota quando
 * non c'e niente da mostrare: un tema non mostra mai un collegamento che non
 * si apre. Righe di collaudo T-249..T-251.
 *
 * @package TrasparenzaPa
 */

declare( strict_types = 1 );

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'trasparenza_pa_indirizzo_dichiarazione' ) ) {
	/**
	 * L'indirizzo della dichiarazione di accessibilita indicato dall'ente (l. 4/2004, art. 3-quater).
	 *
	 * Vuoto se l'ente non l'ha indicato, se il dato non e valido o se la
	 * lettura non riesce. L'indirizzo e sempre in HTTPS.
	 *
	 * @return string
	 */
	function trasparenza_pa_indirizzo_dichiarazione(): string {
		$dati = \TrasparenzaPa\Accessibilita::dati();

		return is_array( $dati ) ? $dati['dichiarazione'] : '';
	}
}

if ( ! function_exists( 'trasparenza_pa_indirizzo_sezione' ) ) {
	/**
	 * L'indirizzo della pagina della sezione Amministrazione trasparente (d.lgs. 33/2013, art. 9, c. 1).
	 *
	 * Vuoto se la pagina della sezione non e scelta, non e pubblicata, ha una
	 * password o non contiene la sezione, e se il plugin non si e avviato.
	 *
	 * @return string
	 */
	function trasparenza_pa_indirizzo_sezione(): string {
		if ( ! \TrasparenzaPa\Avvio::registrata() ) {
			return '';
		}

		$pagina = \TrasparenzaPa\VecchiIndirizzi::sezione();

		if ( null === $pagina ) {
			return '';
		}

		$indirizzo = get_permalink( $pagina );

		return is_string( $indirizzo ) ? $indirizzo : '';
	}
}
