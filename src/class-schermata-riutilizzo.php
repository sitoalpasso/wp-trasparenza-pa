<?php
/**
 * La schermata in cui l'ente sceglie le condizioni di riutilizzo dei dati.
 *
 * Righe di collaudo T-198.
 *
 * @package TrasparenzaPa
 */

declare( strict_types = 1 );

namespace TrasparenzaPa;

defined( 'ABSPATH' ) || exit;

/**
 * Riutilizzo: modulo e salvataggio con traccia nel registro.
 *
 * Stessa forma della schermata del responsabile: permesso e nonce prima di
 * tutto, un salvataggio alla volta, prima il registro e poi il dato, riletto
 * dopo averlo scritto. Il registro conserva la scelta di prima e quella dopo.
 */
final class SchermataRiutilizzo {

	/**
	 * Identificativo della schermata.
	 */
	const PAGINA = 'trasparenza-pa-riutilizzo';

	/**
	 * Azione del modulo e del nonce.
	 */
	const AZIONE = 'trasparenza_pa_riutilizzo';

	/**
	 * Campo della scelta.
	 */
	const CAMPO = 'riutilizzo';

	/**
	 * Campo nascosto con la scelta mostrata all'apertura del modulo.
	 */
	const CAMPO_PARTENZA = 'partenza';

	/**
	 * Nome dell'operazione nel registro delle modifiche.
	 */
	const AZIONE_REGISTRO = 'riutilizzo_dati';

	/**
	 * Prefisso del dato temporaneo che porta l'esito alla schermata.
	 */
	const ESITO = 'trasparenza_pa_esito_riutilizzo_';

	/**
	 * Aggancia la schermata a WordPress.
	 */
	public static function aggancia(): void {
		add_action( 'admin_menu', array( self::class, 'da_admin_menu' ), 11 );
		add_action( 'admin_post_' . self::AZIONE, array( self::class, 'da_admin_post' ) );
	}

	/**
	 * Sottovoce di menu, solo se la sezione e nostra.
	 */
	public static function da_admin_menu(): void {
		if ( ! Avvio::registrata() ) {
			return;
		}

		add_submenu_page(
			SchermataStati::PAGINA,
			__( 'Riutilizzo dei dati', 'trasparenza-pa' ),
			__( 'Riutilizzo dei dati', 'trasparenza-pa' ),
			Permessi::AMMINISTRAZIONE,
			self::PAGINA,
			array( self::class, 'mostra' )
		);
	}

	/**
	 * Risposta al modulo.
	 */
	public static function da_admin_post(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- il nonce lo verifica salva(), prima di leggere qualunque altro campo.
		$esito = self::salva( wp_unslash( $_POST ) );

		if ( in_array( $esito['codice'], array( 'permesso', 'nonce' ), true ) ) {
			wp_die( esc_html( $esito['messaggio'] ), '', array( 'response' => 403 ) );
		}

		set_transient( self::ESITO . get_current_user_id(), $esito, MINUTE_IN_SECONDS );

		wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGINA ) );
		exit;
	}

	/**
	 * Salva la scelta.
	 *
	 * La scelta mostrata all'apertura del modulo viaggia con la richiesta: se
	 * nel frattempo un altro salvataggio ha cambiato la scelta, e un conflitto
	 * e non si salva niente.
	 *
	 * @param array<string, mixed> $richiesta Campi del modulo, gia senza barre inverse.
	 * @return array{codice: string, messaggio: string}
	 */
	public static function salva( array $richiesta ): array {
		if ( ! current_user_can( Permessi::AMMINISTRAZIONE ) ) {
			return self::esito( 'permesso', __( 'Non avete il permesso di scegliere le condizioni di riutilizzo dei dati.', 'trasparenza-pa' ) );
		}

		$nonce = $richiesta['_wpnonce'] ?? '';

		if ( ! is_string( $nonce ) || ! wp_verify_nonce( $nonce, self::AZIONE ) ) {
			return self::esito( 'nonce', __( 'La richiesta è scaduta o non viene da questa schermata: niente salvato. Ricaricare la schermata e riprovare.', 'trasparenza-pa' ) );
		}

		$nuova    = $richiesta[ self::CAMPO ] ?? null;
		$partenza = $richiesta[ self::CAMPO_PARTENZA ] ?? null;

		if ( ! is_string( $nuova ) || ! in_array( $nuova, Riutilizzo::SCELTE, true ) ) {
			return self::esito( 'dati', __( 'Niente salvato: la condizione scelta non è fra quelle ammesse.', 'trasparenza-pa' ) );
		}

		if ( ! is_string( $partenza ) || ! in_array( $partenza, Riutilizzo::SCELTE, true ) ) {
			return self::esito( 'dati', __( 'Niente salvato: la richiesta non diceva quale condizione mostrava il modulo. Ricaricare la schermata e riprovare.', 'trasparenza-pa' ) );
		}

		if ( ! Blocco::prendi() ) {
			return self::esito( 'occupato', __( 'Niente salvato: un altro salvataggio della sezione è in corso. Riprovare fra qualche secondo.', 'trasparenza-pa' ) );
		}

		try {
			return self::scrivi( $nuova, $partenza );
		} finally {
			Blocco::rilascia();
		}
	}

	/**
	 * Registra e scrive la scelta, con il blocco gia preso.
	 *
	 * @param string $nuova    Scelta inviata.
	 * @param string $partenza Scelta mostrata all'apertura del modulo.
	 * @return array{codice: string, messaggio: string}
	 */
	private static function scrivi( string $nuova, string $partenza ): array {
		$conservata = Opzione::leggi( Riutilizzo::OPZIONE );

		if ( is_wp_error( $conservata ) ) {
			return self::esito( 'lettura', __( 'Niente salvato: la condizione attuale non si è potuta leggere dalla banca dati. Riprovare fra qualche minuto.', 'trasparenza-pa' ) );
		}

		$attuale = is_string( $conservata ) && in_array( $conservata, Riutilizzo::SCELTE, true ) ? $conservata : Riutilizzo::ART_7;

		if ( $nuova === $attuale ) {
			return self::esito( 'salvato', __( 'Nessun cambio.', 'trasparenza-pa' ) );
		}

		if ( $attuale !== $partenza ) {
			return self::esito( 'conflitto', __( 'Niente salvato: dopo l\'apertura di questa schermata qualcun altro ha cambiato la condizione di riutilizzo. Ricaricare la schermata e riprovare.', 'trasparenza-pa' ) );
		}

		$traccia = conformita_core_registra_voce(
			array(
				'sezione'  => SEZIONE,
				'azione'   => self::AZIONE_REGISTRO,
				'dettagli' => array(
					'prima' => $attuale,
					'dopo'  => $nuova,
				),
			)
		);

		if ( is_wp_error( $traccia ) ) {
			return self::esito(
				'registro',
				/* translators: %s: motivo riportato dal registro. */
				sprintf( __( 'Niente salvato: il registro delle modifiche non ha accettato il cambio, e un cambio senza traccia nel registro non si fa. Motivo: %s', 'trasparenza-pa' ), $traccia->get_error_message() )
			);
		}

		update_option( Riutilizzo::OPZIONE, $nuova, true );

		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( Riutilizzo::OPZIONE, 'options' );

		if ( Opzione::leggi( Riutilizzo::OPZIONE ) !== $nuova ) {
			return self::esito( 'scrittura', __( 'La condizione non si è potuta scrivere: resta quella di prima. Il registro delle modifiche contiene un cambio che non è avvenuto.', 'trasparenza-pa' ) );
		}

		return self::esito( 'salvato', __( 'Condizione di riutilizzo salvata.', 'trasparenza-pa' ) );
	}

	/**
	 * Disegna la schermata.
	 */
	public static function mostra(): void {
		if ( ! current_user_can( Permessi::AMMINISTRAZIONE ) ) {
			wp_die( esc_html__( 'Non avete il permesso di scegliere le condizioni di riutilizzo dei dati.', 'trasparenza-pa' ), '', array( 'response' => 403 ) );
		}

		echo '<div class="wrap"><h1>' . esc_html__( 'Riutilizzo dei dati', 'trasparenza-pa' ) . '</h1>';

		$chiave = self::ESITO . get_current_user_id();
		$esito  = get_transient( $chiave );

		if ( is_array( $esito ) && isset( $esito['codice'], $esito['messaggio'] ) ) {
			delete_transient( $chiave );

			printf(
				'<div class="notice %1$s"><p>%2$s</p></div>',
				'salvato' === $esito['codice'] ? 'notice-success' : 'notice-error',
				esc_html( (string) $esito['messaggio'] )
			);
		}

		$scelta = Riutilizzo::scelta();

		echo '<p>' . esc_html__( 'L\'art. 7 del d.lgs. 33/2013 rende i dati pubblicati riutilizzabili senza restrizioni diverse dall\'obbligo di citare la fonte e di rispettarne l\'integrità. La condizione scelta compare vicino agli scarichi dei dati e nella pagina iniziale della sezione. Finché non si sceglie, vale la formula dell\'art. 7.', 'trasparenza-pa' ) . '</p>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::AZIONE ) . '">';
		echo '<input type="hidden" name="' . esc_attr( self::CAMPO_PARTENZA ) . '" value="' . esc_attr( $scelta ) . '">';
		wp_nonce_field( self::AZIONE );

		echo '<fieldset><legend class="screen-reader-text">' . esc_html__( 'Condizione di riutilizzo', 'trasparenza-pa' ) . '</legend>';

		foreach ( Riutilizzo::SCELTE as $voce ) {
			printf(
				'<p><label><input type="radio" name="%1$s" value="%2$s"%3$s> %4$s</label><br><span class="description">%5$s</span></p>',
				esc_attr( self::CAMPO ),
				esc_attr( $voce ),
				checked( $scelta, $voce, false ),
				esc_html( Riutilizzo::nome( $voce ) ),
				esc_html( Riutilizzo::frase( $voce ) )
			);
		}

		echo '</fieldset>';
		submit_button( __( 'Salva', 'trasparenza-pa' ) );
		echo '</form></div>';
	}

	/**
	 * Un esito, nella forma che la schermata legge.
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
