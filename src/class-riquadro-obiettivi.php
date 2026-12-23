<?php
/**
 * La casella "Obiettivi di accessibilità" sui contenuti della sottosezione Accessibilità.
 *
 * Righe di collaudo T-226.
 *
 * @package TrasparenzaPa
 */

declare( strict_types = 1 );

namespace TrasparenzaPa;

use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Riquadro e salvataggio della casella, con permesso, nonce e traccia nel registro.
 *
 * La casella vale solo per i contenuti della voce della sottosezione: la voce
 * contiene anche il catalogo dei dati, e solo la casella dice quali contenuti
 * sono gli obiettivi. Si salva dopo la voce del contenuto, che il riquadro
 * della voce scrive prima. Il valore mostrato all'apertura dice solo se chi
 * salva ha toccato la casella: con due soli valori un modulo vecchio non puo
 * riportare indietro un cambio altrui, perche se la casella e diversa da
 * quella mostrata e uguale a quella conservata non c'e niente da scrivere.
 */
final class RiquadroObiettivi {

	/**
	 * Identificativo del riquadro.
	 */
	const ID_RIQUADRO = 'trasparenza-pa-obiettivi';

	/**
	 * Campo del nonce.
	 */
	const CAMPO_NONCE = 'trasparenza_pa_obiettivi_nonce';

	/**
	 * Casella; non spuntata, non arriva.
	 */
	const CAMPO = 'trasparenza_pa_obiettivi';

	/**
	 * Valore della casella mostrato all'apertura: `1` o vuoto.
	 */
	const CAMPO_PARTENZA = 'trasparenza_pa_obiettivi_partenza';

	/**
	 * Nome dell'operazione nel registro delle modifiche.
	 */
	const AZIONE_REGISTRO = 'obiettivi_accessibilita';

	/**
	 * Prefisso del dato temporaneo con l'esito.
	 */
	const ESITO = 'trasparenza_pa_esito_obiettivi_';

	/**
	 * Aggancia riquadro e salvataggio.
	 */
	public static function aggancia(): void {
		add_action( 'add_meta_boxes_' . TIPO_CONTENUTO, array( self::class, 'aggiungi_riquadro' ) );
		add_action( 'save_post_' . TIPO_CONTENUTO, array( self::class, 'da_save_post' ), 20, 2 );
		add_action( 'admin_notices', array( self::class, 'mostra_esito' ) );
	}

	/**
	 * Chiave del dato temporaneo dell'esito, per l'utente corrente e un contenuto.
	 *
	 * @param int $id Contenuto.
	 * @return string
	 */
	public static function chiave_esito( int $id ): string {
		return self::ESITO . get_current_user_id() . '_' . $id;
	}

	/**
	 * Mostra l'esito della casella, una volta, a chi ha salvato, sulla schermata di quel contenuto.
	 */
	public static function mostra_esito(): void {
		$schermata = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$contenuto = get_post();

		if ( null === $schermata || 'post' !== $schermata->base || TIPO_CONTENUTO !== $schermata->post_type || ! $contenuto instanceof WP_Post || TIPO_CONTENUTO !== $contenuto->post_type ) {
			return;
		}

		$chiave = self::chiave_esito( $contenuto->ID );
		$esito  = get_transient( $chiave );

		if ( ! is_array( $esito ) || ! isset( $esito['codice'], $esito['messaggio'] ) ) {
			return;
		}

		delete_transient( $chiave );

		printf(
			'<div class="notice %1$s"><p>%2$s</p></div>',
			'salvato' === $esito['codice'] ? 'notice-success' : 'notice-error',
			esc_html( (string) $esito['messaggio'] )
		);
	}

	/**
	 * Aggiunge il riquadro.
	 */
	public static function aggiungi_riquadro(): void {
		add_meta_box( self::ID_RIQUADRO, __( 'Obiettivi di accessibilità', 'trasparenza-pa' ), array( self::class, 'disegna' ), TIPO_CONTENUTO, 'side' );
	}

	/**
	 * Azione del nonce per un contenuto.
	 *
	 * @param int $id Contenuto.
	 * @return string
	 */
	public static function azione_nonce( int $id ): string {
		return 'trasparenza_pa_obiettivi_' . $id;
	}

	/**
	 * Stampa il riquadro.
	 *
	 * @param WP_Post $contenuto Contenuto.
	 */
	public static function disegna( WP_Post $contenuto ): void {
		echo self::riquadro( $contenuto ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- costruito con escaping in riquadro().
	}

	/**
	 * Il riquadro come testo.
	 *
	 * @param WP_Post $contenuto Contenuto.
	 * @return string
	 */
	public static function riquadro( WP_Post $contenuto ): string {
		$albero = PaginaPubblica::albero();
		$voce   = null === $albero ? null : Accessibilita::voce( $albero );

		if ( null === $voce ) {
			return '<p>' . esc_html__( 'L\'albero delle voci non indica la sottosezione Accessibilità.', 'trasparenza-pa' ) . '</p>';
		}

		$letto = Accessibilita::obiettivo( $contenuto->ID );

		// Senza il valore vero niente casella: una casella vuota per sbaglio farebbe scrivere nel registro un "prima" falso.
		if ( is_wp_error( $letto ) ) {
			return '<p>' . esc_html__( 'La casella degli obiettivi non si è potuta leggere dalla banca dati: ricaricare la schermata fra qualche minuto.', 'trasparenza-pa' ) . '</p>';
		}

		$attuale = $letto ? '1' : '';

		if ( SchedaContenuto::collocazione( $contenuto->ID ) !== $voce && '' === $attuale ) {
			return '<p>' . esc_html(
				sprintf(
					/* translators: %s: nome della voce. */
					__( 'La casella vale solo per i contenuti della voce «%s»: sceglierla, salvare, e la casella compare qui.', 'trasparenza-pa' ),
					(string) ( $albero->voce( $voce )['nome'] ?? $voce )
				)
			) . '</p>';
		}

		$html  = wp_nonce_field( self::azione_nonce( $contenuto->ID ), self::CAMPO_NONCE, false, false );
		$html .= '<input type="hidden" name="' . esc_attr( self::CAMPO_PARTENZA ) . '" value="' . esc_attr( $attuale ) . '">';
		$html .= '<p><label><input type="checkbox" name="' . esc_attr( self::CAMPO ) . '" value="1"' . ( '1' === $attuale ? ' checked' : '' ) . '> ' . esc_html__( 'Il contenuto porta gli obiettivi di accessibilità del millesimo della sua pubblicazione', 'trasparenza-pa' ) . '</label></p>';

		return $html;
	}

	/**
	 * Al salvataggio del contenuto.
	 *
	 * @param int     $id        Contenuto.
	 * @param WP_Post $contenuto Contenuto.
	 */
	public static function da_save_post( int $id, WP_Post $contenuto ): void {
		unset( $contenuto );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- il nonce lo verifica applica(), prima di leggere qualunque altro campo.
		if ( ! isset( $_POST[ self::CAMPO_NONCE ] ) || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- come sopra.
		$esito = self::applica( $id, wp_unslash( $_POST ) );

		if ( 'invariato' !== $esito['codice'] ) {
			set_transient( self::chiave_esito( $id ), $esito, MINUTE_IN_SECONDS );
		}
	}

	/**
	 * Applica la casella a un contenuto.
	 *
	 * @param int                  $id        Contenuto.
	 * @param array<string, mixed> $richiesta Campi del modulo, gia senza barre inverse.
	 * @return array{codice: string, messaggio: string}
	 */
	public static function applica( int $id, array $richiesta ): array {
		$nonce = $richiesta[ self::CAMPO_NONCE ] ?? '';

		if ( ! is_string( $nonce ) || ! wp_verify_nonce( $nonce, self::azione_nonce( $id ) ) ) {
			return self::esito( 'nonce', __( 'Casella degli obiettivi non salvata: la richiesta è scaduta o non viene da questo contenuto. Ricaricare la schermata e riprovare.', 'trasparenza-pa' ) );
		}

		$contenuto = get_post( $id );

		if ( ! $contenuto instanceof WP_Post || TIPO_CONTENUTO !== $contenuto->post_type || ! current_user_can( 'edit_post', $id ) ) {
			return self::esito( 'permesso', __( 'Casella degli obiettivi non salvata: non avete il permesso di modificare questo contenuto.', 'trasparenza-pa' ) );
		}

		$nuova    = $richiesta[ self::CAMPO ] ?? '';
		$partenza = $richiesta[ self::CAMPO_PARTENZA ] ?? null;

		if ( ! in_array( $nuova, array( '', '1' ), true ) || ! in_array( $partenza, array( '', '1' ), true ) ) {
			return self::esito( 'dati', __( 'Casella degli obiettivi non salvata: la richiesta ha valori che il riquadro non manda. Ricaricare la schermata e riprovare.', 'trasparenza-pa' ) );
		}

		if ( $nuova === $partenza ) {
			return self::esito( 'invariato', '' );
		}

		$albero = PaginaPubblica::albero();
		$voce   = null === $albero ? null : Accessibilita::voce( $albero );

		if ( '1' === $nuova && ( null === $voce || SchedaContenuto::collocazione( $id ) !== $voce ) ) {
			return self::esito( 'dati', __( 'Casella degli obiettivi non salvata: vale solo per i contenuti della voce della sottosezione Accessibilità.', 'trasparenza-pa' ) );
		}

		if ( ! Blocco::prendi() ) {
			return self::esito( 'occupato', __( 'Casella degli obiettivi non salvata: un altro salvataggio della sezione è in corso. Riprovare fra qualche secondo.', 'trasparenza-pa' ) );
		}

		try {
			return self::scrivi( $id, $nuova );
		} finally {
			Blocco::rilascia();
		}
	}

	/**
	 * Registra e scrive la casella, con il blocco gia preso.
	 *
	 * @param int    $id       Contenuto.
	 * @param string $nuova    Valore inviato.
	 * @return array{codice: string, messaggio: string}
	 */
	private static function scrivi( int $id, string $nuova ): array {
		$valori = Metadato::leggi( $id, Accessibilita::META_OBIETTIVI );

		if ( is_wp_error( $valori ) ) {
			return self::esito( 'lettura', __( 'Casella degli obiettivi non salvata: il valore attuale non si è potuto leggere dalla banca dati. Riprovare fra qualche minuto.', 'trasparenza-pa' ) );
		}

		$attuale = array( '1' ) === $valori ? '1' : '';

		if ( $attuale === $nuova ) {
			return self::esito( 'invariato', '' );
		}

		$traccia = conformita_core_registra_voce(
			array(
				'sezione'   => SEZIONE,
				'contenuto' => $id,
				'azione'    => self::AZIONE_REGISTRO,
				'dettagli'  => array(
					'prima' => $attuale,
					'dopo'  => $nuova,
				),
			)
		);

		if ( is_wp_error( $traccia ) ) {
			return self::esito(
				'registro',
				/* translators: %s: motivo riportato dal registro. */
				sprintf( __( 'Casella degli obiettivi non salvata: il registro delle modifiche non ha accettato il cambio, e un cambio senza traccia nel registro non si fa. Motivo: %s', 'trasparenza-pa' ), $traccia->get_error_message() )
			);
		}

		if ( '1' === $nuova ) {
			update_post_meta( $id, Accessibilita::META_OBIETTIVI, '1' );
		} else {
			delete_post_meta( $id, Accessibilita::META_OBIETTIVI );
		}

		if ( Metadato::leggi( $id, Accessibilita::META_OBIETTIVI ) !== ( '1' === $nuova ? array( '1' ) : array() ) ) {
			return self::esito( 'scrittura', __( 'La casella degli obiettivi non si è potuta scrivere: resta com\'era. Il registro delle modifiche contiene un cambio che non è avvenuto.', 'trasparenza-pa' ) );
		}

		return self::esito( 'salvato', __( 'Casella degli obiettivi salvata.', 'trasparenza-pa' ) );
	}

	/**
	 * Un esito, nella forma che il riquadro legge.
	 *
	 * @param string $codice    Codice dell'esito.
	 * @param string $messaggio Messaggio per chi ha salvato.
	 * @return array{codice: string, messaggio: string}
	 */
	private static function esito( string $codice, string $messaggio ): array {
		return array(
			'codice'    => $codice,
			'messaggio' => $messaggio,
		);
	}
}
