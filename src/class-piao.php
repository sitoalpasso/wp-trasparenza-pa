<?php
/**
 * Il piano che l'ente dichiara di adottare e il PIAO nella sezione.
 *
 * Righe di collaudo T-218..T-222.
 *
 * @package TrasparenzaPa
 */

declare( strict_types = 1 );

namespace TrasparenzaPa;

use DateTimeImmutable;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * La dichiarazione del piano, la frase sulla voce del PIAO, i collegamenti dalle voci dei piani assorbiti e il promemoria.
 *
 * Il PIAO (art. 6 del d.l. 80/2021) lo adottano solo le pubbliche
 * amministrazioni dell'art. 1, c. 2, del d.lgs. 165/2001, in forma
 * semplificata sotto i cinquanta dipendenti; gli altri soggetti dell'art.
 * 2-bis del d.lgs. 33/2013 tengono il loro piano anticorruzione. Il plugin non
 * puo saperlo: lo dichiara l'ente, e finche non lo dichiara sul sito non
 * compare niente sul PIAO. Quale voce ospita il PIAO e quali piani assorbe
 * stanno nel file dell'albero, con le fonti.
 */
final class Piao {

	/**
	 * Opzione che conserva la dichiarazione.
	 */
	const OPZIONE = 'trasparenza_pa_piano_adottato';

	/**
	 * PIAO, per le amministrazioni con piu di cinquanta dipendenti.
	 */
	const COMPLETO = 'piao';

	/**
	 * PIAO semplificato, per quelle con meno di cinquanta.
	 */
	const SEMPLIFICATO = 'piao_semplificato';

	/**
	 * Piano anticorruzione o misure integrative, per i soggetti non tenuti al PIAO.
	 */
	const SENZA = 'senza_piao';

	/**
	 * Le dichiarazioni ammesse, nell'ordine in cui si mostrano.
	 */
	const SCELTE = array( self::COMPLETO, self::SEMPLIFICATO, self::SENZA );

	/**
	 * Mese e giorno dopo i quali il promemoria compare: il PIAO si adotta e si pubblica entro il 31 gennaio.
	 */
	const TERMINE = '01-31';

	/**
	 * Dato temporaneo con i millesimi in cui sono stati aggiornati i contenuti della voce del PIAO.
	 */
	const CONSERVATI = 'trasparenza_pa_piao_aggiornamenti';

	/**
	 * Per quanto il promemoria usa il risultato conservato, se nel frattempo niente lo svuota.
	 */
	const DURATA_CONSERVATI = 6 * HOUR_IN_SECONDS;

	/**
	 * La dichiarazione conservata: una delle scelte, nullo se manca o non e ammessa, errore se la lettura non riesce.
	 *
	 * @return string|null|WP_Error
	 */
	public static function scelta() {
		$scelta = Opzione::leggi( self::OPZIONE );

		if ( is_wp_error( $scelta ) ) {
			return $scelta;
		}

		return is_string( $scelta ) && in_array( $scelta, self::SCELTE, true ) ? $scelta : null;
	}

	/**
	 * La dichiarazione vale come PIAO, intero o semplificato.
	 *
	 * @param mixed $scelta Dichiarazione letta.
	 * @return bool
	 */
	public static function con_piao( $scelta ): bool {
		return self::COMPLETO === $scelta || self::SEMPLIFICATO === $scelta;
	}

	/**
	 * Il nome di una dichiarazione, per la schermata.
	 *
	 * @param string $scelta Dichiarazione.
	 * @return string
	 */
	public static function nome( string $scelta ): string {
		switch ( $scelta ) {
			case self::COMPLETO:
				return __( 'PIAO (pubbliche amministrazioni con più di cinquanta dipendenti)', 'trasparenza-pa' );
			case self::SEMPLIFICATO:
				return __( 'PIAO semplificato (pubbliche amministrazioni con meno di cinquanta dipendenti)', 'trasparenza-pa' );
			default:
				return __( 'Piano anticorruzione o misure integrative del modello del d.lgs. 231/2001 (soggetti non tenuti al PIAO)', 'trasparenza-pa' );
		}
	}

	/**
	 * La spiegazione di una dichiarazione, per la schermata.
	 *
	 * @param string $scelta Dichiarazione.
	 * @return string
	 */
	public static function spiegazione( string $scelta ): string {
		switch ( $scelta ) {
			case self::COMPLETO:
				return __( 'Art. 6 del d.l. 80/2021 e art. 1 del d.P.R. 81/2022: il PIAO assorbe il piano anticorruzione e il piano della performance. La voce del piano anticorruzione lo dice, e le voci del piano della performance e della prevenzione della corruzione rimandano a lei.', 'trasparenza-pa' );
			case self::SEMPLIFICATO:
				return __( 'Art. 6 del d.m. 132/2022: il PIAO semplificato comprende la parte sui rischi corruttivi e non quella sulla performance. La voce del piano anticorruzione lo dice, e la voce della prevenzione della corruzione rimanda a lei.', 'trasparenza-pa' );
			default:
				return __( 'Art. 1, c. 2-bis, della l. 190/2012: gli altri soggetti dell\'art. 2-bis del d.lgs. 33/2013 adottano misure di prevenzione della corruzione, anche integrative del modello del d.lgs. 231/2001. Sul sito non compare niente sul PIAO.', 'trasparenza-pa' );
		}
	}

	/**
	 * Quello che una voce mostra sul PIAO, secondo la dichiarazione: la frase, il collegamento o niente.
	 *
	 * Senza dichiarazione, con una lettura fallita o con il piano
	 * anticorruzione la pagina non dice niente: una frase sbagliata sul PIAO
	 * sarebbe peggio di nessuna frase.
	 *
	 * @param Alberatura $albero Albero in vigore.
	 * @param string     $voce   Voce mostrata.
	 * @param string     $base   Indirizzo della pagina della sezione.
	 * @return string
	 */
	public static function html( Alberatura $albero, string $voce, string $base ): string {
		$piano = $albero->voce_piao();

		if ( null === $piano ) {
			return '';
		}

		$scelta = self::scelta();

		if ( ! self::con_piao( $scelta ) ) {
			return '';
		}

		if ( $voce === $piano ) {
			$frase = self::SEMPLIFICATO === $scelta
				? __( 'Il piano triennale per la prevenzione della corruzione e della trasparenza è la sottosezione «Rischi corruttivi e trasparenza» del Piano integrato di attività e organizzazione (PIAO) in forma semplificata, pubblicato in questa voce (art. 6 del d.l. 80/2021; art. 6 del d.m. 132/2022).', 'trasparenza-pa' )
				: __( 'Il piano triennale per la prevenzione della corruzione e della trasparenza è la sottosezione «Rischi corruttivi e trasparenza» del Piano integrato di attività e organizzazione (PIAO), pubblicato in questa voce (art. 6 del d.l. 80/2021; art. 1, c. 2, del d.P.R. 81/2022).', 'trasparenza-pa' );

			return '<p class="trasparenza-pa-piao">' . esc_html( $frase ) . '</p>';
		}

		if ( ! in_array( $voce, $albero->assorbite_dal_piao( (string) $scelta ), true ) ) {
			return '';
		}

		$nome = (string) ( $albero->voce( $piano )['nome'] ?? '' );

		return '<p class="trasparenza-pa-piao">' . esc_html__( 'Contenuto nel PIAO: questo piano è una sezione del Piano integrato di attività e organizzazione, pubblicato nella voce', 'trasparenza-pa' )
			. ' <a href="' . esc_url( PaginaPubblica::indirizzo( $base, $piano, $albero->radice() ) ) . '">' . esc_html( $nome ) . '</a>.</p>';
	}

	/**
	 * Gli avvisi per la bacheca, in testo semplice.
	 *
	 * Tre casi: la dichiarazione manca, non si legge, oppure dice PIAO e dopo
	 * il 31 gennaio la voce del PIAO non ha un contenuto pubblicato o
	 * aggiornato dal 1 gennaio. Il termine puo slittare con il bilancio (art. 8,
	 * c. 2, del d.m. 132/2022), quindi e un promemoria e non un errore, e non
	 * compare sul sito.
	 *
	 * @param Alberatura        $albero Albero in vigore.
	 * @param DateTimeImmutable $oggi   Adesso, nel fuso del sito.
	 * @return array<string, string> Classe dell'avviso e testo.
	 */
	public static function avvisi( Alberatura $albero, DateTimeImmutable $oggi ): array {
		$piano = $albero->voce_piao();

		if ( null === $piano ) {
			return array();
		}

		$scelta = self::scelta();

		if ( is_wp_error( $scelta ) ) {
			return array( 'trasparenza-piao-illeggibile' => __( 'Il piano dichiarato dall\'ente (PIAO o piano anticorruzione) non si è potuto leggere dalla banca dati: la sezione non dice niente sul PIAO finché la lettura non riesce.', 'trasparenza-pa' ) );
		}

		if ( null === $scelta ) {
			return array( 'trasparenza-piao-da-dichiarare' => __( 'Dichiarate quale piano adotta l\'ente (PIAO, PIAO semplificato o piano anticorruzione): finché non lo dichiarate, la sezione non dice niente sul PIAO.', 'trasparenza-pa' ) );
		}

		$oggi = $oggi->setTimezone( wp_timezone() );

		if ( ! self::con_piao( $scelta ) || $oggi->format( 'm-d' ) <= self::TERMINE ) {
			return array();
		}

		$aggiornati = self::aggiornamenti( $albero, $piano );

		if ( is_wp_error( $aggiornati ) ) {
			return array( 'trasparenza-piao-illeggibile' => __( 'I contenuti della voce del PIAO non si sono potuti leggere dalla banca dati: non si sa se il PIAO in vigore è pubblicato.', 'trasparenza-pa' ) );
		}

		$corrente = $oggi->format( 'Y' );

		if ( in_array( $corrente, $aggiornati, true ) ) {
			return array();
		}

		$nome = (string) ( $albero->voce( $piano )['nome'] ?? '' );

		return array(
			'trasparenza-piao-promemoria' => sprintf(
				/* translators: 1: millesimo in corso, per esempio 2027, 2: nome della voce. */
				__( 'Promemoria: il PIAO si adotta e si pubblica entro il 31 gennaio, ma nella voce «%2$s» non c\'è un contenuto pubblicato o aggiornato dal 1 gennaio %1$s. Se il termine è slittato con il bilancio di previsione (art. 8, c. 2, del d.m. 132/2022), il PIAO va pubblicato entro trenta giorni dalla sua approvazione.', 'trasparenza-pa' ),
				$corrente,
				$nome
			),
		);
	}

	/**
	 * I millesimi, nel fuso del sito, in cui sono stati pubblicati o aggiornati i contenuti visibili della voce del PIAO.
	 *
	 * Il promemoria compare su ogni pagina della bacheca: il risultato si
	 * conserva per qualche ora, e lo svuota ogni salvataggio, cestinamento o
	 * cambio di voce di un contenuto della sezione. Una lettura fallita non si
	 * conserva.
	 *
	 * @param Alberatura $albero Albero in vigore.
	 * @param string     $piano  Voce del PIAO.
	 * @return array<int, string>|WP_Error
	 */
	private static function aggiornamenti( Alberatura $albero, string $piano ) {
		$firma      = $albero->versione() . '|' . $piano . '|' . wp_timezone_string();
		$conservati = get_transient( self::CONSERVATI );

		if ( is_array( $conservati ) && ( $conservati['firma'] ?? null ) === $firma && is_array( $conservati['millesimi'] ?? null ) ) {
			return $conservati['millesimi'];
		}

		$contenuti = ContenutiPubblici::visibili( $albero, array( $piano ) );

		if ( is_wp_error( $contenuti ) ) {
			return $contenuti;
		}

		$millesimi = array();

		foreach ( $contenuti as $riga ) {
			$millesimi[] = wp_date( 'Y', (int) get_post_modified_time( 'U', true, $riga['contenuto'] ), wp_timezone() );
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
			add_action( $azione, array( self::class, 'svuota_per_collocazione' ), 10, 3 );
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

		if ( $contenuto instanceof \WP_Post && TIPO_CONTENUTO === $contenuto->post_type ) {
			delete_transient( self::CONSERVATI );
		}
	}

	/**
	 * Svuota il risultato conservato quando un contenuto cambia voce.
	 *
	 * @param mixed $meta   Riga o righe dei metadati.
	 * @param mixed $id     Contenuto.
	 * @param mixed $chiave Chiave del metadato.
	 */
	public static function svuota_per_collocazione( $meta, $id, $chiave ): void {
		unset( $meta, $id );

		if ( SchedaContenuto::META_COLLOCAZIONE === $chiave ) {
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
				esc_url( admin_url( 'admin.php?page=' . SchermataPiao::PAGINA ) ),
				esc_html__( 'Piano anticorruzione e PIAO', 'trasparenza-pa' )
			);
		}
	}
}
