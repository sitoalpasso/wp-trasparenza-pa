<?php
/**
 * La schermata della mappa dei link: indirizzo, stato e riga ATmap del robots.
 *
 * Righe di collaudo T-206..T-207 e T-212.
 *
 * @package TrasparenzaPa
 */

declare( strict_types = 1 );

namespace TrasparenzaPa;

defined( 'ABSPATH' ) || exit;

/**
 * Mappa dei link: dice dove sta il file e se esce, e accende o spegne la riga ATmap.
 *
 * Stessa forma della schermata del riutilizzo: permesso e nonce prima di
 * tutto, un salvataggio alla volta, prima il registro e poi il dato, riletto
 * dopo averlo scritto.
 */
final class SchermataMappaLink {

	/**
	 * Identificativo della schermata.
	 */
	const PAGINA = 'trasparenza-pa-mappa-link';

	/**
	 * Azione del modulo e del nonce.
	 */
	const AZIONE = 'trasparenza_pa_mappa_link';

	/**
	 * Campo della casella.
	 */
	const CAMPO = 'riga_atmap';

	/**
	 * Campo nascosto con lo stato mostrato all'apertura del modulo.
	 */
	const CAMPO_PARTENZA = 'partenza';

	/**
	 * Nome dell'operazione nel registro delle modifiche.
	 */
	const AZIONE_REGISTRO = 'riga_atmap';

	/**
	 * Prefisso del dato temporaneo che porta l'esito alla schermata.
	 */
	const ESITO = 'trasparenza_pa_esito_mappa_link_';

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
			__( 'Mappa dei link', 'trasparenza-pa' ),
			__( 'Mappa dei link', 'trasparenza-pa' ),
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
	 * Salva la scelta della riga ATmap.
	 *
	 * @param array<string, mixed> $richiesta Campi del modulo, gia senza barre inverse.
	 * @return array{codice: string, messaggio: string}
	 */
	public static function salva( array $richiesta ): array {
		if ( ! current_user_can( Permessi::AMMINISTRAZIONE ) ) {
			return self::esito( 'permesso', __( 'Non avete il permesso di cambiare le impostazioni della mappa dei link.', 'trasparenza-pa' ) );
		}

		$nonce = $richiesta['_wpnonce'] ?? '';

		if ( ! is_string( $nonce ) || ! wp_verify_nonce( $nonce, self::AZIONE ) ) {
			return self::esito( 'nonce', __( 'La richiesta è scaduta o non viene da questa schermata: niente salvato. Ricaricare la schermata e riprovare.', 'trasparenza-pa' ) );
		}

		$partenza = $richiesta[ self::CAMPO_PARTENZA ] ?? null;

		if ( ! in_array( $partenza, array( '0', '1' ), true ) ) {
			return self::esito( 'dati', __( 'Niente salvato: la richiesta non diceva cosa mostrava il modulo. Ricaricare la schermata e riprovare.', 'trasparenza-pa' ) );
		}

		$nuova = '1' === ( $richiesta[ self::CAMPO ] ?? null ) ? '1' : '0';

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
	 * @param string $nuova    '1' accesa, '0' spenta.
	 * @param string $partenza Stato mostrato all'apertura del modulo.
	 * @return array{codice: string, messaggio: string}
	 */
	private static function scrivi( string $nuova, string $partenza ): array {
		$conservata = Opzione::leggi( AtMap::OPZIONE_ROBOTS );

		if ( is_wp_error( $conservata ) ) {
			return self::esito( 'lettura', __( 'Niente salvato: l\'impostazione attuale non si è potuta leggere dalla banca dati. Riprovare fra qualche minuto.', 'trasparenza-pa' ) );
		}

		$attuale = '1' === $conservata ? '1' : '0';

		if ( $nuova === $attuale ) {
			return self::esito( 'salvato', __( 'Nessun cambio.', 'trasparenza-pa' ) );
		}

		if ( $attuale !== $partenza ) {
			return self::esito( 'conflitto', __( 'Niente salvato: dopo l\'apertura di questa schermata qualcun altro ha cambiato l\'impostazione. Ricaricare la schermata e riprovare.', 'trasparenza-pa' ) );
		}

		$traccia = conformita_core_registra_voce(
			array(
				'sezione'  => SEZIONE,
				'azione'   => self::AZIONE_REGISTRO,
				'dettagli' => array(
					'prima' => '1' === $attuale,
					'dopo'  => '1' === $nuova,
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

		update_option( AtMap::OPZIONE_ROBOTS, $nuova, true );

		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( AtMap::OPZIONE_ROBOTS, 'options' );

		if ( Opzione::leggi( AtMap::OPZIONE_ROBOTS ) !== $nuova ) {
			return self::esito( 'scrittura', __( 'L\'impostazione non si è potuta scrivere: resta quella di prima. Il registro delle modifiche contiene un cambio che non è avvenuto.', 'trasparenza-pa' ) );
		}

		return self::esito( 'salvato', '1' === $nuova ? __( 'Riga ATmap accesa.', 'trasparenza-pa' ) : __( 'Riga ATmap spenta.', 'trasparenza-pa' ) );
	}

	/**
	 * La schermata come testo.
	 *
	 * @return string
	 */
	public static function schermata(): string {
		$html   = '<div class="wrap"><h1>' . esc_html__( 'Mappa dei link', 'trasparenza-pa' ) . '</h1>';
		$chiave = self::ESITO . get_current_user_id();
		$esito  = get_transient( $chiave );

		if ( is_array( $esito ) && isset( $esito['codice'], $esito['messaggio'] ) ) {
			delete_transient( $chiave );

			$html .= '<div class="notice ' . ( 'salvato' === $esito['codice'] ? 'notice-success' : 'notice-error' ) . '"><p>' . esc_html( (string) $esito['messaggio'] ) . '</p></div>';
		}

		$html .= '<p>' . esc_html__( 'La mappa dei link (at_map) è il file che la Guida dell\'Autorità suggerisce di pubblicare: associa a ogni voce del modello dell\'Autorità l\'indirizzo della sua pagina nella sezione, così chi controlla la sezione in automatico sa dove guardare. Il componente la scrive da solo, dall\'albero e dalla pagina della sezione, e la pubblica solo se lo schema dell\'Autorità la accetta.', 'trasparenza-pa' ) . '</p>';

		$json = AtMap::mappa_json();

		if ( is_wp_error( $json ) ) {
			$html .= '<p class="trasparenza-at-map-stato">' . esc_html( sprintf( /* translators: %s: motivo. */ __( 'Oggi la mappa non esce: %s', 'trasparenza-pa' ), $json->get_error_message() ) ) . '</p>';
		} else {
			$html .= '<p class="trasparenza-at-map-stato">' . esc_html__( 'La mappa esce, valida, a questo indirizzo:', 'trasparenza-pa' ) . ' <a href="' . esc_url( AtMap::indirizzo() ) . '">' . esc_html( AtMap::indirizzo() ) . '</a></p>';
		}

		$accesa = AtMap::riga_accesa() ? '1' : '0';

		$html .= '<h2>' . esc_html__( 'Riga ATmap nel file robots.txt', 'trasparenza-pa' ) . '</h2>';
		$html .= '<p>' . esc_html__( 'La Guida suggerisce, senza obbligo, una riga nel file robots.txt con l\'indirizzo della mappa, perché i servizi automatici la trovino. La riga compare solo mentre la mappa esce.', 'trasparenza-pa' ) . '</p>';
		$html .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		$html .= '<input type="hidden" name="action" value="' . esc_attr( self::AZIONE ) . '">';
		$html .= '<input type="hidden" name="' . esc_attr( self::CAMPO_PARTENZA ) . '" value="' . esc_attr( $accesa ) . '">';
		$html .= wp_nonce_field( self::AZIONE, '_wpnonce', true, false );
		$html .= '<p><label><input type="checkbox" name="' . esc_attr( self::CAMPO ) . '" value="1"' . checked( $accesa, '1', false ) . '> ' . esc_html( sprintf( /* translators: %s: riga. */ __( 'Aggiungere la riga "%s"', 'trasparenza-pa' ), AtMap::riga() ) ) . '</label></p>';
		$html .= get_submit_button( __( 'Salva', 'trasparenza-pa' ) );
		$html .= '</form>';
		$html .= PaginaIniziale::riquadro();
		$html .= ControlloAccesso::riquadro();
		$html .= '</div>';

		return $html;
	}

	/**
	 * Disegna la schermata.
	 */
	public static function mostra(): void {
		if ( ! current_user_can( Permessi::AMMINISTRAZIONE ) ) {
			wp_die( esc_html__( 'Non avete il permesso di cambiare le impostazioni della mappa dei link.', 'trasparenza-pa' ), '', array( 'response' => 403 ) );
		}

		echo self::schermata(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- costruita con escaping in schermata().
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
