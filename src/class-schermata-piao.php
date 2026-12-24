<?php
/**
 * La schermata in cui l'ente dichiara quale piano adotta: PIAO, PIAO semplificato o piano anticorruzione.
 *
 * Righe di collaudo T-219.
 *
 * @package TrasparenzaPa
 */

declare( strict_types = 1 );

namespace TrasparenzaPa;

defined( 'ABSPATH' ) || exit;

/**
 * Piano adottato: modulo e salvataggio con traccia nel registro.
 *
 * Stessa forma della schermata del riutilizzo: permesso e nonce prima di
 * tutto, un salvataggio alla volta, prima il registro e poi il dato, riletto
 * dopo averlo scritto. Il registro conserva la dichiarazione di prima (vuota
 * la prima volta) e quella dopo. Nessuna dichiarazione e preselezionata.
 */
final class SchermataPiao {

	/**
	 * Identificativo della schermata.
	 */
	const PAGINA = 'trasparenza-pa-piano';

	/**
	 * Azione del modulo e del nonce.
	 */
	const AZIONE = 'trasparenza_pa_piano';

	/**
	 * Campo della dichiarazione.
	 */
	const CAMPO = 'piano';

	/**
	 * Campo nascosto con la dichiarazione mostrata all'apertura del modulo, vuoto se non ce n'era una.
	 */
	const CAMPO_PARTENZA = 'partenza';

	/**
	 * Nome dell'operazione nel registro delle modifiche.
	 */
	const AZIONE_REGISTRO = 'piano_adottato';

	/**
	 * Prefisso del dato temporaneo che porta l'esito alla schermata.
	 */
	const ESITO = 'trasparenza_pa_esito_piano_';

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
			__( 'Piano anticorruzione e PIAO', 'trasparenza-pa' ),
			__( 'Piano anticorruzione e PIAO', 'trasparenza-pa' ),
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
	 * Salva la dichiarazione.
	 *
	 * La dichiarazione mostrata all'apertura del modulo viaggia con la
	 * richiesta: se nel frattempo un altro salvataggio l'ha cambiata, e un
	 * conflitto e non si salva niente.
	 *
	 * @param array<string, mixed> $richiesta Campi del modulo, gia senza barre inverse.
	 * @return array{codice: string, messaggio: string}
	 */
	public static function salva( array $richiesta ): array {
		if ( ! current_user_can( Permessi::AMMINISTRAZIONE ) ) {
			return self::esito( 'permesso', __( 'Non avete il permesso di dichiarare il piano adottato dall\'ente.', 'trasparenza-pa' ) );
		}

		$nonce = $richiesta['_wpnonce'] ?? '';

		if ( ! is_string( $nonce ) || ! wp_verify_nonce( $nonce, self::AZIONE ) ) {
			return self::esito( 'nonce', __( 'La richiesta è scaduta o non viene da questa schermata: niente salvato. Ricaricare la schermata e riprovare.', 'trasparenza-pa' ) );
		}

		$nuova    = $richiesta[ self::CAMPO ] ?? null;
		$partenza = $richiesta[ self::CAMPO_PARTENZA ] ?? null;

		if ( ! is_string( $nuova ) || ! in_array( $nuova, Piao::SCELTE, true ) ) {
			return self::esito( 'dati', __( 'Niente salvato: scegliere uno dei piani elencati.', 'trasparenza-pa' ) );
		}

		if ( ! is_string( $partenza ) || ( '' !== $partenza && ! in_array( $partenza, Piao::SCELTE, true ) ) ) {
			return self::esito( 'dati', __( 'Niente salvato: la richiesta non diceva quale piano mostrava il modulo. Ricaricare la schermata e riprovare.', 'trasparenza-pa' ) );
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
	 * Registra e scrive la dichiarazione, con il blocco gia preso.
	 *
	 * @param string $nuova    Dichiarazione inviata.
	 * @param string $partenza Dichiarazione mostrata all'apertura del modulo, vuota se non c'era.
	 * @return array{codice: string, messaggio: string}
	 */
	private static function scrivi( string $nuova, string $partenza ): array {
		$conservata = Piao::scelta();

		if ( is_wp_error( $conservata ) ) {
			return self::esito( 'lettura', __( 'Niente salvato: il piano dichiarato finora non si è potuto leggere dalla banca dati. Riprovare fra qualche minuto.', 'trasparenza-pa' ) );
		}

		$attuale = (string) $conservata;

		if ( $nuova === $attuale ) {
			return self::esito( 'salvato', __( 'Nessun cambio.', 'trasparenza-pa' ) . Istanti::se_manca( 'piano' ) );
		}

		if ( $attuale !== $partenza ) {
			return self::esito( 'conflitto', __( 'Niente salvato: dopo l\'apertura di questa schermata qualcun altro ha cambiato il piano dichiarato. Ricaricare la schermata e riprovare.', 'trasparenza-pa' ) );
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

		$giorno = Istanti::prepara( 'piano', $nuova, $attuale );

		if ( is_wp_error( $giorno ) ) {
			return self::esito( 'scrittura', $giorno->get_error_message() );
		}

		update_option( Piao::OPZIONE, $nuova, true );

		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( Piao::OPZIONE, 'options' );

		if ( Opzione::leggi( Piao::OPZIONE ) !== $nuova ) {
			return self::esito( 'scrittura', __( 'La dichiarazione non si è potuta scrivere: resta quella di prima. Il registro delle modifiche contiene un cambio che non è avvenuto.', 'trasparenza-pa' ) );
		}

		return self::esito( 'salvato', __( 'Piano adottato salvato.', 'trasparenza-pa' ) );
	}

	/**
	 * Disegna la schermata.
	 */
	public static function mostra(): void {
		if ( ! current_user_can( Permessi::AMMINISTRAZIONE ) ) {
			wp_die( esc_html__( 'Non avete il permesso di dichiarare il piano adottato dall\'ente.', 'trasparenza-pa' ), '', array( 'response' => 403 ) );
		}

		echo '<div class="wrap"><h1>' . esc_html__( 'Piano anticorruzione e PIAO', 'trasparenza-pa' ) . '</h1>';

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

		$scelta = Piao::scelta();

		if ( is_wp_error( $scelta ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Il piano dichiarato finora non si è potuto leggere dalla banca dati: ricaricare la schermata fra qualche minuto.', 'trasparenza-pa' ) . '</p></div></div>';

			return;
		}

		$scelta = (string) $scelta;

		echo '<p>' . esc_html__( 'Il PIAO lo adottano le pubbliche amministrazioni dell\'art. 1, c. 2, del d.lgs. 165/2001, in forma semplificata sotto i cinquanta dipendenti; gli altri soggetti tengono il loro piano anticorruzione. Il componente non può saperlo da solo: finché l\'ente non lo dichiara, la sezione non dice niente sul PIAO.', 'trasparenza-pa' ) . '</p>';
		echo '<p>' . esc_html__( 'Con esattamente cinquanta dipendenti la norma non dice quale forma usare: il d.l. 80/2021 parla di più di cinquanta per il PIAO (art. 6, c. 1) e di meno di cinquanta per quello semplificato (art. 6, c. 6). La scelta resta all\'ente.', 'trasparenza-pa' ) . '</p>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::AZIONE ) . '">';
		echo '<input type="hidden" name="' . esc_attr( self::CAMPO_PARTENZA ) . '" value="' . esc_attr( $scelta ) . '">';
		wp_nonce_field( self::AZIONE );

		echo '<fieldset><legend class="screen-reader-text">' . esc_html__( 'Piano adottato', 'trasparenza-pa' ) . '</legend>';

		foreach ( Piao::SCELTE as $voce ) {
			printf(
				'<p><label><input type="radio" name="%1$s" value="%2$s"%3$s> %4$s</label><br><span class="description">%5$s</span></p>',
				esc_attr( self::CAMPO ),
				esc_attr( $voce ),
				checked( $scelta, $voce, false ),
				esc_html( Piao::nome( $voce ) ),
				esc_html( Piao::spiegazione( $voce ) )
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
