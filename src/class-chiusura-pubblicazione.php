<?php
/**
 * La pubblicazione delle voci, aperta solo ai dati validati o provvisori.
 *
 * Righe di collaudo T-40 e T-187.
 *
 * @package TrasparenzaPa
 */

declare( strict_types = 1 );

namespace TrasparenzaPa;

defined( 'ABSPATH' ) || exit;

/**
 * Un tentativo di pubblicare una voce il cui dato non e validato o
 * pubblicabile provvisoriamente la lascia in bozza, con il motivo.
 *
 * TRASP-28 vuole al pubblico solo dati validati, o provvisori con difformita
 * lievi segnalate al responsabile della trasparenza. Lo stato del dato si
 * legge nel momento del tentativo, dalla banca dati: una lettura fallita vale
 * no. Due sbarramenti, perche WordPress ha due strade: la scrittura di un
 * contenuto, che usano anche la modifica rapida e quella in blocco
 * dell'elenco, e il cambio di stato fatto direttamente, come in
 * `wp_publish_post()` e nella pubblicazione programmata.
 *
 * Solo il passaggio verso uno stato chiuso si controlla: una voce gia
 * pubblicata che si salva di nuovo resta pubblicata anche se il suo dato e
 * cambiato. Il dato cambiato non arriva comunque al pubblico, perche la
 * visibilita si decide alla lettura (vedi `DatiPubblici`), e torna visibile
 * quando qualcuno lo valida di nuovo.
 *
 * Limite: nella schermata della voce lo stato si scrive dopo la scrittura del
 * contenuto. Chi sceglie "Validato" e pubblica con lo stesso clic trova la
 * voce in bozza, con lo stato salvato, e pubblica di nuovo.
 */
final class ChiusuraPubblicazione {

	/**
	 * Stati che vorrebbero dire "visibile", o che lo diventerebbero da soli.
	 */
	const STATI_CHIUSI = array( 'publish', 'future', 'private' );

	/**
	 * Prefisso del dato temporaneo che conserva il motivo per l'utente.
	 */
	const MOTIVO = 'trasparenza_pa_motivo_bozza_';

	/**
	 * Registra i due sbarramenti e l'avviso.
	 */
	public static function aggancia(): void {
		add_filter( 'wp_insert_post_data', array( self::class, 'su_scrittura' ), PHP_INT_MAX, 2 );
		// Subito dopo il registro del componente comune, prima di ogni altro ascoltatore.
		add_action( 'transition_post_status', array( self::class, 'su_cambio_di_stato' ), PHP_INT_MIN + 1, 3 );
		add_action( 'admin_notices', array( self::class, 'mostra_motivo' ) );
	}

	/**
	 * Il motivo, uguale per ogni strada.
	 *
	 * @return string
	 */
	public static function motivo(): string {
		return __( 'La voce resta in bozza: si pubblica solo quando lo stato del dato, già salvato, è Validato o Pubblicabile provvisoriamente. Se lo stato è stato cambiato con lo stesso salvataggio, pubblicare di nuovo; se lo stato non si è potuto leggere, riprovare fra qualche minuto.', 'trasparenza-pa' );
	}

	/**
	 * La voce ha adesso un dato validato o pubblicabile provvisoriamente.
	 *
	 * @param int $voce Voce; zero per una voce nuova, che un dato non ce l'ha.
	 * @return bool
	 */
	public static function ammessa( int $voce ): bool {
		if ( $voce <= 0 ) {
			return false;
		}

		$stato = StatoDato::stato( $voce );

		return ! is_wp_error( $stato ) && in_array( $stato['stato'], StatoDato::CONFORMI, true );
	}

	/**
	 * Sbarramento sulla scrittura del contenuto.
	 *
	 * @param array<string, mixed> $dati      Dati che WordPress sta per scrivere.
	 * @param array<string, mixed> $richiesti Dati richiesti da chi scrive.
	 * @return array<string, mixed>
	 */
	public static function su_scrittura( $dati, $richiesti ) {
		if ( TIPO_VOCE !== ( $dati['post_type'] ?? '' ) || ! in_array( $dati['post_status'] ?? '', self::STATI_CHIUSI, true ) ) {
			return $dati;
		}

		$id = is_array( $richiesti ) && isset( $richiesti['ID'] ) ? (int) $richiesti['ID'] : 0;

		// Gia in quello stato: non e un passaggio, e la voce resta com'e.
		if ( $id > 0 && self::stato_scritto( $id ) === $dati['post_status'] ) {
			return $dati;
		}

		if ( ! self::ammessa( $id ) ) {
			$dati['post_status'] = 'draft';

			self::ricorda_motivo();
		}

		return $dati;
	}

	/**
	 * Lo stato della voce scritto nella banca dati, nullo se la lettura fallisce.
	 *
	 * @param int $id Voce.
	 * @return string|null
	 */
	private static function stato_scritto( int $id ): ?string {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- lo stato decide una pubblicazione: si legge dalla banca dati, non dalla memoria.
		$stato = $wpdb->get_var( $wpdb->prepare( "SELECT post_status FROM {$wpdb->posts} WHERE ID = %d", $id ) );

		return '' !== $wpdb->last_error || ! is_string( $stato ) ? null : $stato;
	}

	/**
	 * Sbarramento sul cambio di stato fatto senza passare dalla scrittura.
	 *
	 * @param string   $nuovo    Stato nuovo.
	 * @param string   $vecchio  Stato precedente.
	 * @param \WP_Post $articolo Contenuto.
	 */
	public static function su_cambio_di_stato( $nuovo, $vecchio, $articolo ): void {
		if ( ! $articolo instanceof \WP_Post || TIPO_VOCE !== $articolo->post_type || ! in_array( $nuovo, self::STATI_CHIUSI, true ) || $nuovo === $vecchio || self::ammessa( $articolo->ID ) ) {
			return;
		}

		global $wpdb;

		$wpdb->update( $wpdb->posts, array( 'post_status' => 'draft' ), array( 'ID' => $articolo->ID ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- riporta in bozza uno stato scritto direttamente.
		clean_post_cache( $articolo->ID );

		/*
		 * La scrittura diretta non passa da nessun aggancio, quindi il registro
		 * del componente comune, che ha gia scritto il passaggio allo stato
		 * chiuso, non saprebbe del ritorno in bozza. Il ritorno si annuncia
		 * come ogni cambio di stato, e il registro lo scrive.
		 */
		$riletto = get_post( $articolo->ID );

		if ( $riletto instanceof \WP_Post ) {
			wp_transition_post_status( 'draft', $nuovo, $riletto );
		}

		self::ricorda_motivo();
	}

	/**
	 * Mostra il motivo una volta, a chi ha tentato.
	 */
	public static function mostra_motivo(): void {
		$chiave = self::MOTIVO . get_current_user_id();

		if ( false === get_transient( $chiave ) ) {
			return;
		}

		delete_transient( $chiave );

		printf( '<div class="notice notice-warning"><p>%s</p></div>', esc_html( self::motivo() ) );
	}

	/**
	 * Conserva il motivo per l'utente corrente, per cinque minuti.
	 */
	private static function ricorda_motivo(): void {
		set_transient( self::MOTIVO . get_current_user_id(), 1, 5 * MINUTE_IN_SECONDS );
	}
}
