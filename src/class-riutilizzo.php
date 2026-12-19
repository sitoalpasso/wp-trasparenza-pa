<?php
/**
 * Le condizioni a cui si riutilizzano i dati della sezione.
 *
 * Righe di collaudo T-198.
 *
 * @package TrasparenzaPa
 */

declare( strict_types = 1 );

namespace TrasparenzaPa;

defined( 'ABSPATH' ) || exit;

/**
 * La condizione di riutilizzo scelta dall'ente, fra tre testi chiusi.
 *
 * L'art. 7 del d.lgs. 33/2013 rende i dati riutilizzabili senza restrizioni
 * diverse dall'obbligo di citare la fonte e di rispettarne l'integrita. L'ente
 * puo dichiararlo con la formula della legge oppure con una licenza aperta;
 * finche non sceglie vale la formula della legge, che non puo essere
 * sbagliata. Il plugin non inventa licenze: un valore fuori elenco non vale.
 */
final class Riutilizzo {

	/**
	 * Opzione che conserva la scelta.
	 */
	const OPZIONE = 'trasparenza_pa_riutilizzo';

	/**
	 * La formula dell'art. 7.
	 */
	const ART_7 = 'art_7';

	/**
	 * Creative Commons Attribuzione 4.0 Internazionale.
	 */
	const CC_BY = 'cc_by_4';

	/**
	 * Creative Commons CC0 1.0 Universale.
	 */
	const CC0 = 'cc0_1';

	/**
	 * Le scelte ammesse, nell'ordine in cui si mostrano.
	 */
	const SCELTE = array( self::ART_7, self::CC_BY, self::CC0 );

	/**
	 * Le pagine ufficiali delle licenze, in italiano.
	 */
	const LICENZE = array(
		self::CC_BY => 'https://creativecommons.org/licenses/by/4.0/deed.it',
		self::CC0   => 'https://creativecommons.org/publicdomain/zero/1.0/deed.it',
	);

	/**
	 * La scelta in vigore: quella conservata se ammessa, altrimenti la formula dell'art. 7.
	 *
	 * @return string
	 */
	public static function scelta(): string {
		$scelta = get_option( self::OPZIONE, '' );

		return is_string( $scelta ) && in_array( $scelta, self::SCELTE, true ) ? $scelta : self::ART_7;
	}

	/**
	 * Il nome di una scelta, per la schermata.
	 *
	 * @param string $scelta Scelta.
	 * @return string
	 */
	public static function nome( string $scelta ): string {
		switch ( $scelta ) {
			case self::CC_BY:
				return __( 'Licenza Creative Commons Attribuzione 4.0 Internazionale (CC BY 4.0)', 'trasparenza-pa' );
			case self::CC0:
				return __( 'Creative Commons CC0 1.0 Universale (pubblico dominio)', 'trasparenza-pa' );
			default:
				return __( 'Formula dell\'art. 7 del d.lgs. 33/2013', 'trasparenza-pa' );
		}
	}

	/**
	 * La frase pubblica di una scelta, senza il collegamento.
	 *
	 * @param string $scelta Scelta.
	 * @return string
	 */
	public static function frase( string $scelta ): string {
		switch ( $scelta ) {
			case self::CC_BY:
				return __( 'I dati di questa sezione sono rilasciati con licenza Creative Commons Attribuzione 4.0 Internazionale (CC BY 4.0): si possono riutilizzare citando la fonte.', 'trasparenza-pa' );
			case self::CC0:
				return __( 'I dati di questa sezione sono rilasciati nel pubblico dominio con Creative Commons CC0 1.0 Universale: si possono riutilizzare senza condizioni.', 'trasparenza-pa' );
			default:
				return __( 'I dati di questa sezione sono riutilizzabili ai sensi dell\'art. 7 del d.lgs. 33/2013, senza ulteriori restrizioni diverse dall\'obbligo di citare la fonte e di rispettarne l\'integrità.', 'trasparenza-pa' );
		}
	}

	/**
	 * La riga delle condizioni, da mostrare vicino agli scarichi e nella pagina iniziale.
	 *
	 * Dice anche dell'apostrofo che il CSV mette davanti alle celle che
	 * sembrano formule: il valore cambia di un carattere, e il JSON accanto
	 * resta integro.
	 *
	 * @return string
	 */
	public static function html(): string {
		$scelta = self::scelta();
		$html   = '<p class="trasparenza-pa-riutilizzo">' . esc_html( self::frase( $scelta ) );

		if ( isset( self::LICENZE[ $scelta ] ) ) {
			$html .= ' <a href="' . esc_url( self::LICENZE[ $scelta ] ) . '" rel="license">' . esc_html__( 'Testo della licenza', 'trasparenza-pa' ) . '</a>';
		}

		$html .= ' ' . esc_html__( 'Nei file CSV le celle di testo che cominciano con =, +, - o @ hanno un apostrofo davanti, perché i fogli di calcolo non le eseguano come formule; il file JSON riporta il dato integro.', 'trasparenza-pa' );

		return $html . '</p>';
	}
}
