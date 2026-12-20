<?php
/**
 * Aiuti comuni alle prove.
 *
 * @package TrasparenzaPa
 */

declare( strict_types = 1 );

namespace TrasparenzaPa\Tests;

/**
 * Lettura della bacheca come la vede l'utente corrente.
 */
trait AmbienteTrasparenza {

	/**
	 * Un dato del modulo con una data di ultima modifica propria della voce.
	 *
	 * Due file dello stesso obbligo con le stesse date avrebbero lo stesso nome,
	 * e la validazione li rifiuta (T-199): le prove che validano piu dati
	 * dello stesso esempio danno a ogni voce un giorno suo, nel passato, e a
	 * ogni cambio del dato della stessa voce un giro in piu.
	 *
	 * @param array<string, mixed> $dato Valori, con o senza intestazione.
	 * @param int                  $voce Voce.
	 * @param int                  $giro Cambi gia fatti al dato della voce.
	 * @return array<string, mixed>
	 */
	protected static function con_date_nuove( array $dato, int $voce, int $giro = 0 ): array {
		$indietro = 1000 + ( $voce % 400 ) * 3 + $giro;

		$dato['intestazione']['dataPrimaPubblicazione'] = '01/01/2020';
		$dato['intestazione']['dataUltimaModifica']     = wp_date( 'd/m/Y', time() - DAY_IN_SECONDS * $indietro );

		return $dato;
	}

	/**
	 * Il testo che la bacheca stamperebbe adesso.
	 *
	 * @return string
	 */
	protected function avvisi_in_bacheca(): string {
		ob_start();
		do_action( 'admin_notices' );

		return (string) ob_get_clean();
	}
}
