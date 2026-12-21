<?php
/**
 * Gli avvisi sui PDF allegati: scansioni e struttura per l'accessibilita.
 *
 * Righe di collaudo T-214..T-217. Scheda: `docs/implementazione/indizi-pdf.md`.
 *
 * @package TrasparenzaPa
 */

declare( strict_types = 1 );

namespace TrasparenzaPa;

defined( 'ABSPATH' ) || exit;

/**
 * Gli indizi di un PDF allegato, letti una volta e conservati con l'allegato.
 *
 * La lettura del file sta nel componente comune, la stessa per albo e
 * trasparenza: qui si decide quando leggerlo, dove conservarne l'esito e come
 * dirlo a chi carica. Sono indizi e non una verifica: non bloccano niente, e
 * non si mostrano sulla pagina pubblica.
 */
final class IndiziPdf {

	/**
	 * Metadato dell'allegato con l'esito della lettura.
	 */
	const META = '_trasparenza_pa_indizi_pdf';

	/**
	 * Se l'allegato e un PDF, dal tipo dichiarato o dal nome del file.
	 *
	 * @param int $allegato Allegato.
	 * @return bool
	 */
	public static function pdf( int $allegato ): bool {
		if ( 'application/pdf' === get_post_mime_type( $allegato ) ) {
			return true;
		}

		return 'pdf' === strtolower( (string) pathinfo( (string) get_attached_file( $allegato ), PATHINFO_EXTENSION ) );
	}

	/**
	 * L'esito dell'allegato: quello conservato, oppure letto adesso e conservato; nullo se non e un PDF.
	 *
	 * @param int $allegato Allegato.
	 * @return array{controllato: bool, motivo: string|null, indizi: array<int, string>}|null
	 */
	public static function esito( int $allegato ): ?array {
		if ( ! self::pdf( $allegato ) ) {
			return null;
		}

		$conservato = get_post_meta( $allegato, self::META, true );

		if ( self::valido( $conservato ) ) {
			return $conservato;
		}

		$esito = conformita_core_indizi_pdf( $allegato );

		if ( ! self::valido( $esito ) ) {
			return null;
		}

		// Un esito non conservato si rilegge la volta dopo: costa una lettura, non un avviso perso.
		update_post_meta( $allegato, self::META, $esito );

		return $esito;
	}

	/**
	 * Se un valore ha la forma dell'esito.
	 *
	 * @param mixed $esito Valore.
	 * @return bool
	 */
	private static function valido( $esito ): bool {
		return is_array( $esito )
			&& is_bool( $esito['controllato'] ?? null )
			&& array_key_exists( 'motivo', $esito )
			&& ( null === $esito['motivo'] || is_string( $esito['motivo'] ) )
			&& is_array( $esito['indizi'] ?? null );
	}

	/**
	 * Le frasi dell'esito: un indizio per frase, o il motivo per cui il file non e controllato.
	 *
	 * @param array{controllato: bool, motivo: string|null, indizi: array<int, string>} $esito Esito.
	 * @return array<int, string>
	 */
	public static function frasi( array $esito ): array {
		if ( ! $esito['controllato'] ) {
			$frase = conformita_core_testo_motivo_pdf( (string) $esito['motivo'] );

			return '' === $frase ? array() : array( $frase );
		}

		$frasi = array();

		foreach ( $esito['indizi'] as $indizio ) {
			$frase = conformita_core_testo_indizio_pdf( (string) $indizio );

			if ( '' !== $frase ) {
				$frasi[] = $frase;
			}
		}

		return $frasi;
	}

	/**
	 * La frase che chiude ogni avviso.
	 *
	 * @return string
	 */
	public static function chiusura(): string {
		return __( 'Sono indizi, non una verifica: la pubblicazione resta possibile. Per un controllo vero usare uno strumento di verifica dei PDF.', 'trasparenza-pa' );
	}

	/**
	 * Gli indizi dell'allegato come testo semplice, per il messaggio dopo il caricamento; vuoto se non ce ne sono.
	 *
	 * @param int $allegato Allegato.
	 * @return string
	 */
	public static function testo( int $allegato ): string {
		$esito = self::esito( $allegato );
		$frasi = null === $esito ? array() : self::frasi( $esito );

		return array() === $frasi ? '' : implode( ' ', $frasi ) . ' ' . self::chiusura();
	}

	/**
	 * Gli indizi dell'allegato per il riquadro dei documenti; vuoto se non ce ne sono.
	 *
	 * @param int $allegato Allegato.
	 * @return string
	 */
	public static function html( int $allegato ): string {
		$esito = self::esito( $allegato );
		$frasi = null === $esito ? array() : self::frasi( $esito );

		if ( array() === $frasi ) {
			return '';
		}

		$html = '<ul class="trasparenza-indizi-pdf">';

		foreach ( $frasi as $frase ) {
			$html .= '<li>' . esc_html( $frase ) . '</li>';
		}

		return $html . '</ul><p class="description">' . esc_html( self::chiusura() ) . '</p>';
	}
}
