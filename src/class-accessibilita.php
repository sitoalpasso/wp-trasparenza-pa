<?php
/**
 * La sottosezione Accessibilità: dichiarazione, obiettivi e promemoria.
 *
 * Righe di collaudo T-223..T-228.
 *
 * @package TrasparenzaPa
 */

declare( strict_types = 1 );

namespace TrasparenzaPa;

use DateTimeImmutable;
use WP_Error;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Quello che l'ente dichiara sull'accessibilità, come si mostra nella voce e quando la bacheca lo ricorda.
 *
 * La dichiarazione di accessibilità (art. 3-quater della l. 4/2004) si
 * compila sull'applicazione dell'AgID, che restituisce un indirizzo: il
 * componente conserva l'indirizzo, l'ultimo riesame e la scadenza annuale a
 * cui si riferisce. Gli obiettivi annuali (art. 9, c. 7, del d.l. 179/2012)
 * li pubblicano solo le amministrazioni dell'art. 1, c. 2, del d.lgs.
 * 165/2001, come contenuto della voce con la casella apposta o come
 * collegamento all'applicazione dell'AgID. Il componente non sa niente di
 * tutto questo finche l'ente non lo dichiara. La voce sta nel file
 * dell'albero, come collocazione.
 */
final class Accessibilita {

	/**
	 * Nome della collocazione nel file dell'albero.
	 */
	const DATO = 'accessibilita';

	/**
	 * Opzione con quello che l'ente dichiara.
	 */
	const OPZIONE = 'trasparenza_pa_accessibilita';

	/**
	 * Risposte alla domanda se l'ente pubblica gli obiettivi.
	 */
	const SI = 'si';

	/**
	 * Risposta negativa.
	 */
	const NO = 'no';

	/**
	 * Metadato del contenuto che porta gli obiettivi: `1`, o assente.
	 */
	const META_OBIETTIVI = '_trasparenza_pa_obiettivi_accessibilita';

	/**
	 * Termine per gli obiettivi: 31 marzo (art. 9, c. 7, del d.l. 179/2012).
	 */
	const TERMINE_OBIETTIVI = '03-31';

	/**
	 * Giorno della scadenza annuale del riesame: 23 settembre (pagina AgID sulla dichiarazione di accessibilita).
	 */
	const SCADENZA_RIESAME = '09-23';

	/**
	 * Host dell'applicazione dell'AgID con cui si pubblica la dichiarazione.
	 */
	const HOST_AGID = 'form.agid.gov.it';

	/**
	 * Primo millesimo ammesso per gli obiettivi: quello dopo la legge di conversione del d.l. 179/2012.
	 */
	const PRIMO_MILLESIMO = 2013;

	/**
	 * Dato temporaneo con i millesimi dei contenuti che portano gli obiettivi.
	 */
	const CONSERVATI = 'trasparenza_pa_obiettivi_pubblicati';

	/**
	 * Per quanto il promemoria usa il risultato conservato, se nel frattempo niente lo svuota.
	 */
	const DURATA_CONSERVATI = 6 * HOUR_IN_SECONDS;

	/**
	 * Quello che l'ente ha dichiarato: nullo se manca o non e valido, errore se la lettura non riesce.
	 *
	 * @return array{pubblica: string, dichiarazione: string, riesame: string, scadenza: int, obiettivi: string, millesimo: int|null}|null|WP_Error
	 */
	public static function dati() {
		$valore = Opzione::leggi( self::OPZIONE );

		if ( is_wp_error( $valore ) ) {
			return $valore;
		}

		return is_array( $valore ) ? self::valido( $valore ) : null;
	}

	/**
	 * Un dato conservato, se ha la forma che la schermata scrive.
	 *
	 * @param array<mixed> $valore Dato letto.
	 * @return array{pubblica: string, dichiarazione: string, riesame: string, scadenza: int, obiettivi: string, millesimo: int|null}|null
	 */
	public static function valido( array $valore ): ?array {
		$chiavi = array_keys( $valore );
		sort( $chiavi );

		if ( array( 'dichiarazione', 'millesimo', 'obiettivi', 'pubblica', 'riesame', 'scadenza' ) !== $chiavi ) {
			return null;
		}

		$giorno = is_string( $valore['riesame'] ) ? self::giorno( $valore['riesame'] ) : null;

		if ( ! in_array( $valore['pubblica'], array( self::SI, self::NO ), true ) || ! is_string( $valore['dichiarazione'] ) || ! self::indirizzo_valido( $valore['dichiarazione'] ) || null === $giorno ) {
			return null;
		}

		$millesimo_riesame = (int) $giorno->format( 'Y' );

		if ( ! is_int( $valore['scadenza'] ) || ! in_array( $valore['scadenza'], array( $millesimo_riesame, $millesimo_riesame + 1 ), true ) ) {
			return null;
		}

		if ( '' === $valore['obiettivi'] ) {
			if ( null !== $valore['millesimo'] ) {
				return null;
			}
		} elseif ( ! is_string( $valore['obiettivi'] ) || ! self::indirizzo_valido( $valore['obiettivi'] ) || ! is_int( $valore['millesimo'] ) || $valore['millesimo'] < self::PRIMO_MILLESIMO ) {
			return null;
		}

		return $valore;
	}

	/**
	 * Un indirizzo HTTPS con un host, entro i duemila caratteri.
	 *
	 * @param string $indirizzo Indirizzo.
	 * @return bool
	 */
	public static function indirizzo_valido( string $indirizzo ): bool {
		if ( '' === $indirizzo || strlen( $indirizzo ) > 2000 || esc_url_raw( $indirizzo, array( 'https' ) ) !== $indirizzo ) {
			return false;
		}

		$parti = wp_parse_url( $indirizzo );

		return is_array( $parti ) && 'https' === ( $parti['scheme'] ?? '' ) && '' !== (string) ( $parti['host'] ?? '' );
	}

	/**
	 * L'indirizzo sta sull'applicazione dell'AgID.
	 *
	 * @param string $indirizzo Indirizzo gia valido.
	 * @return bool
	 */
	public static function su_agid( string $indirizzo ): bool {
		return self::HOST_AGID === strtolower( (string) wp_parse_url( $indirizzo, PHP_URL_HOST ) );
	}

	/**
	 * Un giorno AAAA-MM-GG nel fuso del sito, nullo se non e una data vera.
	 *
	 * @param string $testo Giorno.
	 * @return DateTimeImmutable|null
	 */
	public static function giorno( string $testo ): ?DateTimeImmutable {
		$giorno = DateTimeImmutable::createFromFormat( '!Y-m-d', $testo, wp_timezone() );

		return false !== $giorno && $giorno->format( 'Y-m-d' ) === $testo ? $giorno : null;
	}

	/**
	 * L'ultima scadenza annuale del riesame gia passata, come millesimo.
	 *
	 * La scadenza e il 23 settembre: dal 24 settembre l'ultima passata e quella
	 * del millesimo in corso, prima e quella del millesimo precedente.
	 *
	 * @param DateTimeImmutable $oggi Adesso.
	 * @return int
	 */
	public static function ultima_scadenza( DateTimeImmutable $oggi ): int {
		$oggi = $oggi->setTimezone( wp_timezone() );
		$y    = (int) $oggi->format( 'Y' );

		return $oggi->format( 'm-d' ) > self::SCADENZA_RIESAME ? $y : $y - 1;
	}

	/**
	 * La voce della sottosezione nell'albero, se il file la indica.
	 *
	 * @param Alberatura $albero Albero in vigore.
	 * @return string|null
	 */
	public static function voce( Alberatura $albero ): ?string {
		return $albero->collocazione( self::DATO );
	}

	/**
	 * Quello che la voce mostra: il collegamento alla dichiarazione e quello agli obiettivi, o niente.
	 *
	 * @param Alberatura $albero Albero in vigore.
	 * @param string     $voce   Voce mostrata.
	 * @return string
	 */
	public static function html( Alberatura $albero, string $voce ): string {
		if ( self::voce( $albero ) !== $voce ) {
			return '';
		}

		$dati = self::dati();

		if ( ! is_array( $dati ) ) {
			return '';
		}

		$riesame = self::giorno( $dati['riesame'] );
		$html    = '<p class="trasparenza-pa-accessibilita"><a href="' . esc_url( $dati['dichiarazione'] ) . '">' . esc_html__( 'Dichiarazione di accessibilità', 'trasparenza-pa' ) . '</a> '
			. esc_html(
				sprintf(
					/* translators: 1: giorno dell'ultimo riesame, 2: millesimo della scadenza. */
					__( '(ultimo riesame il %1$s, per la scadenza del 23 settembre %2$d)', 'trasparenza-pa' ),
					null === $riesame ? '' : wp_date( 'd/m/Y', $riesame->getTimestamp(), wp_timezone() ),
					$dati['scadenza']
				)
			) . '</p>';

		if ( '' !== $dati['obiettivi'] ) {
			$html .= '<p class="trasparenza-pa-accessibilita"><a href="' . esc_url( $dati['obiettivi'] ) . '">'
				/* translators: %d: millesimo degli obiettivi. */
				. esc_html( sprintf( __( 'Obiettivi di accessibilità per il %d', 'trasparenza-pa' ), (int) $dati['millesimo'] ) ) . '</a></p>';
		}

		return $html;
	}

	/**
	 * Il contenuto porta gli obiettivi, o il motivo per cui non si sa.
	 *
	 * Si legge dalla banca dati: una lettura fallita non vale come casella
	 * non spuntata.
	 *
	 * @param int $contenuto Contenuto.
	 * @return bool|WP_Error
	 */
	public static function obiettivo( int $contenuto ) {
		$valori = Metadato::leggi( $contenuto, self::META_OBIETTIVI );

		return is_wp_error( $valori ) ? $valori : array( '1' ) === $valori;
	}

	/**
	 * Il millesimo della pubblicazione di un contenuto, nel fuso del sito.
	 *
	 * @param WP_Post $contenuto Contenuto.
	 * @return string
	 */
	public static function millesimo( WP_Post $contenuto ): string {
		return wp_date( 'Y', (int) get_post_time( 'U', true, $contenuto ), wp_timezone() );
	}

	/**
	 * L'etichetta di un contenuto che porta gli obiettivi, vuota per gli altri.
	 *
	 * @param Alberatura $albero    Albero in vigore.
	 * @param string     $voce      Voce mostrata.
	 * @param WP_Post    $contenuto Contenuto.
	 * @return string
	 */
	public static function etichetta( Alberatura $albero, string $voce, WP_Post $contenuto ): string {
		// Con la lettura fallita il contenuto resta al suo posto, senza etichetta: niente di inventato.
		if ( self::voce( $albero ) !== $voce || true !== self::obiettivo( $contenuto->ID ) ) {
			return '';
		}

		/* translators: %s: millesimo della pubblicazione. */
		return '<p class="trasparenza-pa-obiettivi">' . esc_html( sprintf( __( 'Obiettivi di accessibilità per il %s', 'trasparenza-pa' ), self::millesimo( $contenuto ) ) ) . '</p>';
	}

	/**
	 * Gli avvisi della bacheca, come classe e testo: la dichiarazione mancante, il riesame scaduto, gli obiettivi mancanti.
	 *
	 * @param Alberatura        $albero Albero in vigore.
	 * @param DateTimeImmutable $oggi   Adesso.
	 * @return array<string, string>
	 */
	public static function avvisi( Alberatura $albero, DateTimeImmutable $oggi ): array {
		$voce = self::voce( $albero );

		if ( null === $voce ) {
			return array();
		}

		$dati = self::dati();

		if ( is_wp_error( $dati ) ) {
			return array( 'trasparenza-accessibilita-illeggibile' => __( 'Quello che l\'ente ha dichiarato sull\'accessibilità non si è potuto leggere dalla banca dati: la sottosezione non mostra la dichiarazione finché la lettura non riesce.', 'trasparenza-pa' ) );
		}

		if ( null === $dati ) {
			return array( 'trasparenza-accessibilita-da-dichiarare' => __( 'Indicate l\'indirizzo della dichiarazione di accessibilità, il suo ultimo riesame e se l\'ente pubblica gli obiettivi di accessibilità: finché mancano, la sottosezione Accessibilità non li mostra.', 'trasparenza-pa' ) );
		}

		$oggi    = $oggi->setTimezone( wp_timezone() );
		$avvisi  = array();
		$passata = self::ultima_scadenza( $oggi );

		if ( $dati['scadenza'] < $passata ) {
			$avvisi['trasparenza-accessibilita-riesame'] = sprintf(
				/* translators: 1: millesimo della scadenza passata, 2: millesimo dell'ultimo riesame dichiarato. */
				__( 'Promemoria: la dichiarazione di accessibilità si riesamina entro ogni 23 settembre. Manca il riesame per la scadenza del 23 settembre %1$d: l\'ultimo dichiarato è per il %2$d.', 'trasparenza-pa' ),
				$passata,
				$dati['scadenza']
			);
		}

		if ( self::SI !== $dati['pubblica'] || $oggi->format( 'm-d' ) <= self::TERMINE_OBIETTIVI ) {
			return $avvisi;
		}

		$corrente = (int) $oggi->format( 'Y' );

		if ( '' !== $dati['obiettivi'] && $corrente === $dati['millesimo'] ) {
			return $avvisi;
		}

		$pubblicati = self::pubblicati( $albero, $voce );

		if ( is_wp_error( $pubblicati ) ) {
			$avvisi['trasparenza-accessibilita-illeggibile'] = __( 'I contenuti della sottosezione Accessibilità non si sono potuti leggere dalla banca dati: non si sa se gli obiettivi in corso sono pubblicati.', 'trasparenza-pa' );

			return $avvisi;
		}

		if ( ! in_array( (string) $corrente, $pubblicati, true ) ) {
			$avvisi['trasparenza-accessibilita-obiettivi'] = sprintf(
				/* translators: %d: millesimo in corso. */
				__( 'Promemoria: gli obiettivi di accessibilità si pubblicano entro il 31 marzo (art. 9, c. 7, del d.l. 179/2012), ma per il %d non c\'è un contenuto con la casella "Obiettivi di accessibilità" né il collegamento agli obiettivi compilati con l\'applicazione dell\'AgID. Lo stesso comma chiede anche lo stato di attuazione del piano per il telelavoro.', 'trasparenza-pa' ),
				$corrente
			);
		}

		return $avvisi;
	}

	/**
	 * I millesimi di pubblicazione dei contenuti visibili della voce che portano gli obiettivi.
	 *
	 * Il risultato si conserva per qualche ora, e lo svuota ogni salvataggio,
	 * cestinamento o cambio di voce o di casella di un contenuto della sezione.
	 * Una lettura fallita non si conserva.
	 *
	 * @param Alberatura $albero Albero in vigore.
	 * @param string     $voce   Voce della sottosezione.
	 * @return array<int, string>|WP_Error
	 */
	private static function pubblicati( Alberatura $albero, string $voce ) {
		$firma      = $albero->versione() . '|' . $voce . '|' . wp_timezone_string();
		$conservati = get_transient( self::CONSERVATI );

		if ( is_array( $conservati ) && ( $conservati['firma'] ?? null ) === $firma && is_array( $conservati['millesimi'] ?? null ) ) {
			return $conservati['millesimi'];
		}

		$contenuti = ContenutiPubblici::visibili( $albero, array( $voce ) );

		if ( is_wp_error( $contenuti ) ) {
			return $contenuti;
		}

		$millesimi = array();

		foreach ( $contenuti as $riga ) {
			$obiettivo = self::obiettivo( $riga['contenuto']->ID );

			if ( is_wp_error( $obiettivo ) ) {
				return $obiettivo;
			}

			if ( $obiettivo ) {
				$millesimi[] = self::millesimo( $riga['contenuto'] );
			}
		}

		$millesimi = array_values( array_unique( $millesimi ) );

		set_transient(
			self::CONSERVATI,
			array(
				'firma'     => $firma,
				'millesimi' => $millesimi,
			),
			self::DURATA_CONSERVATI
		);

		return $millesimi;
	}

	/**
	 * Aggancia lo svuotamento del risultato conservato e gli avvisi in bacheca.
	 */
	public static function aggancia(): void {
		add_action( 'clean_post_cache', array( self::class, 'svuota_per_contenuto' ), 10, 2 );

		foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $azione ) {
			add_action( $azione, array( self::class, 'svuota_per_metadato' ), 10, 3 );
		}

		add_action( 'admin_notices', array( self::class, 'mostra_avvisi' ) );
	}

	/**
	 * Svuota il risultato conservato quando cambia un contenuto della sezione.
	 *
	 * @param int   $id        Contenuto.
	 * @param mixed $contenuto Il contenuto, come WordPress lo passa.
	 */
	public static function svuota_per_contenuto( $id, $contenuto ): void {
		unset( $id );

		if ( $contenuto instanceof WP_Post && TIPO_CONTENUTO === $contenuto->post_type ) {
			delete_transient( self::CONSERVATI );
		}
	}

	/**
	 * Svuota il risultato conservato quando un contenuto cambia voce o casella.
	 *
	 * @param mixed $meta   Riga o righe dei metadati.
	 * @param mixed $id     Contenuto.
	 * @param mixed $chiave Chiave del metadato.
	 */
	public static function svuota_per_metadato( $meta, $id, $chiave ): void {
		unset( $meta, $id );

		if ( SchedaContenuto::META_COLLOCAZIONE === $chiave || self::META_OBIETTIVI === $chiave ) {
			delete_transient( self::CONSERVATI );
		}
	}

	/**
	 * Mostra gli avvisi in bacheca a chi amministra la sezione.
	 */
	public static function mostra_avvisi(): void {
		if ( ! current_user_can( Permessi::AMMINISTRAZIONE ) || ! Avvio::registrata() ) {
			return;
		}

		$albero = PaginaPubblica::albero();

		if ( null === $albero ) {
			return;
		}

		foreach ( self::avvisi( $albero, new DateTimeImmutable( 'now', wp_timezone() ) ) as $classe => $testo ) {
			printf(
				'<div class="notice notice-warning %1$s"><p>%2$s <a href="%3$s">%4$s</a></p></div>',
				esc_attr( $classe ),
				esc_html( $testo ),
				esc_url( admin_url( 'admin.php?page=' . SchermataAccessibilita::PAGINA ) ),
				esc_html__( 'Accessibilità', 'trasparenza-pa' )
			);
		}
	}
}
