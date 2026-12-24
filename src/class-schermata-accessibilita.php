<?php
/**
 * La schermata in cui l'ente dichiara la sua dichiarazione di accessibilità, il riesame e gli obiettivi.
 *
 * Righe di collaudo T-224.
 *
 * @package TrasparenzaPa
 */

declare( strict_types = 1 );

namespace TrasparenzaPa;

use DateTimeImmutable;

defined( 'ABSPATH' ) || exit;

/**
 * Accessibilità: modulo e salvataggio con traccia nel registro.
 *
 * Stessa forma della schermata del piano adottato: permesso e nonce prima di
 * tutto, un salvataggio alla volta, prima il registro e poi il dato, riletto
 * dopo averlo scritto. Nessuna risposta e preselezionata. Il modulo porta
 * l'impronta del dato mostrato all'apertura: se nel frattempo e cambiato, e
 * un conflitto.
 */
final class SchermataAccessibilita {

	/**
	 * Identificativo della schermata.
	 */
	const PAGINA = 'trasparenza-pa-accessibilita';

	/**
	 * Azione del modulo e del nonce.
	 */
	const AZIONE = 'trasparenza_pa_accessibilita';

	/**
	 * Campo: l'ente pubblica gli obiettivi.
	 */
	const CAMPO_PUBBLICA = 'pubblica';

	/**
	 * Campo: indirizzo della dichiarazione.
	 */
	const CAMPO_DICHIARAZIONE = 'dichiarazione';

	/**
	 * Campo: giorno dell'ultimo riesame.
	 */
	const CAMPO_RIESAME = 'riesame';

	/**
	 * Campo: millesimo della scadenza a cui si riferisce il riesame.
	 */
	const CAMPO_SCADENZA = 'scadenza';

	/**
	 * Campo facoltativo: indirizzo degli obiettivi compilati con l'applicazione dell'AgID.
	 */
	const CAMPO_OBIETTIVI = 'obiettivi';

	/**
	 * Campo facoltativo: millesimo di quegli obiettivi.
	 */
	const CAMPO_MILLESIMO = 'millesimo';

	/**
	 * Campo nascosto con l'impronta del dato mostrato all'apertura, vuoto se non c'era.
	 */
	const CAMPO_PARTENZA = 'partenza';

	/**
	 * Nome dell'operazione nel registro delle modifiche.
	 */
	const AZIONE_REGISTRO = 'accessibilita';

	/**
	 * Prefisso del dato temporaneo che porta l'esito alla schermata.
	 */
	const ESITO = 'trasparenza_pa_esito_accessibilita_';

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
			__( 'Accessibilità', 'trasparenza-pa' ),
			__( 'Accessibilità', 'trasparenza-pa' ),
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
	 * L'impronta di un dato, per riconoscere un modulo aperto prima di un cambio.
	 *
	 * @param array<string, mixed>|null $dati Dato, nullo se non c'e.
	 * @return string
	 */
	public static function impronta( ?array $dati ): string {
		return null === $dati ? '' : hash( 'sha256', (string) wp_json_encode( $dati ) );
	}

	/**
	 * Salva quello che l'ente dichiara.
	 *
	 * @param array<string, mixed> $richiesta Campi del modulo, gia senza barre inverse.
	 * @return array{codice: string, messaggio: string}
	 */
	public static function salva( array $richiesta ): array {
		if ( ! current_user_can( Permessi::AMMINISTRAZIONE ) ) {
			return self::esito( 'permesso', __( 'Non avete il permesso di cambiare i dati della sottosezione Accessibilità.', 'trasparenza-pa' ) );
		}

		$nonce = $richiesta['_wpnonce'] ?? '';

		if ( ! is_string( $nonce ) || ! wp_verify_nonce( $nonce, self::AZIONE ) ) {
			return self::esito( 'nonce', __( 'La richiesta è scaduta o non viene da questa schermata: niente salvato. Ricaricare la schermata e riprovare.', 'trasparenza-pa' ) );
		}

		$nuovi = self::dai_campi( $richiesta );

		if ( is_string( $nuovi ) ) {
			return self::esito( 'dati', $nuovi );
		}

		$partenza = $richiesta[ self::CAMPO_PARTENZA ] ?? null;

		if ( ! is_string( $partenza ) || ( '' !== $partenza && 1 !== preg_match( '/^[0-9a-f]{64}$/', $partenza ) ) ) {
			return self::esito( 'dati', __( 'Niente salvato: la richiesta non diceva quali dati mostrava il modulo. Ricaricare la schermata e riprovare.', 'trasparenza-pa' ) );
		}

		if ( ! Blocco::prendi() ) {
			return self::esito( 'occupato', __( 'Niente salvato: un altro salvataggio della sezione è in corso. Riprovare fra qualche secondo.', 'trasparenza-pa' ) );
		}

		try {
			$esito = self::scrivi( $nuovi, $partenza );
		} finally {
			Blocco::rilascia();
		}

		if ( 'salvato' === $esito['codice'] && ! Accessibilita::su_agid( $nuovi['dichiarazione'] ) ) {
			$esito['messaggio'] .= ' ' . __( 'Attenzione: secondo l\'AgID la dichiarazione di accessibilità si redige e si pubblica solo con l\'applicazione form.agid.gov.it, e l\'indirizzo indicato non è su quel sito.', 'trasparenza-pa' );
		}

		return $esito;
	}

	/**
	 * Il dato costruito dai campi del modulo, o il motivo del rifiuto.
	 *
	 * @param array<string, mixed> $richiesta Campi del modulo.
	 * @return array{pubblica: string, dichiarazione: string, riesame: string, scadenza: int, obiettivi: string, millesimo: int|null}|string
	 */
	private static function dai_campi( array $richiesta ) {
		$pubblica      = $richiesta[ self::CAMPO_PUBBLICA ] ?? null;
		$dichiarazione = $richiesta[ self::CAMPO_DICHIARAZIONE ] ?? null;
		$riesame       = $richiesta[ self::CAMPO_RIESAME ] ?? null;
		$scadenza      = $richiesta[ self::CAMPO_SCADENZA ] ?? null;
		$obiettivi     = $richiesta[ self::CAMPO_OBIETTIVI ] ?? '';
		$millesimo     = $richiesta[ self::CAMPO_MILLESIMO ] ?? '';

		if ( ! is_string( $pubblica ) || ! in_array( $pubblica, array( Accessibilita::SI, Accessibilita::NO ), true ) ) {
			return __( 'Niente salvato: rispondere se l\'ente pubblica gli obiettivi di accessibilità.', 'trasparenza-pa' );
		}

		if ( ! is_string( $dichiarazione ) || ! Accessibilita::indirizzo_valido( trim( $dichiarazione ) ) ) {
			return __( 'Niente salvato: l\'indirizzo della dichiarazione di accessibilità deve essere un indirizzo completo che comincia con https://.', 'trasparenza-pa' );
		}

		$giorno = is_string( $riesame ) ? Accessibilita::giorno( trim( $riesame ) ) : null;

		if ( null === $giorno ) {
			return __( 'Niente salvato: il giorno dell\'ultimo riesame deve essere una data vera, nella forma AAAA-MM-GG.', 'trasparenza-pa' );
		}

		$oggi = new DateTimeImmutable( 'now', wp_timezone() );

		if ( $giorno->format( 'Y-m-d' ) > $oggi->format( 'Y-m-d' ) ) {
			return __( 'Niente salvato: il giorno dell\'ultimo riesame non può essere nel futuro.', 'trasparenza-pa' );
		}

		$millesimo_riesame = (int) $giorno->format( 'Y' );
		$scadenza          = is_string( $scadenza ) && 1 === preg_match( '/^[0-9]{4}$/', trim( $scadenza ) ) ? (int) trim( $scadenza ) : null;

		if ( ! in_array( $scadenza, array( $millesimo_riesame, $millesimo_riesame + 1 ), true ) ) {
			return sprintf(
				/* translators: 1: millesimo del riesame, 2: millesimo dopo. */
				__( 'Niente salvato: un riesame di quel giorno vale per la scadenza del 23 settembre %1$d o per quella del 23 settembre %2$d. Indicare quale.', 'trasparenza-pa' ),
				$millesimo_riesame,
				$millesimo_riesame + 1
			);
		}

		if ( ! is_string( $obiettivi ) || ! is_string( $millesimo ) ) {
			return __( 'Niente salvato: i campi degli obiettivi hanno valori che il modulo non manda. Ricaricare la schermata e riprovare.', 'trasparenza-pa' );
		}

		$obiettivi = trim( $obiettivi );
		$millesimo = trim( $millesimo );
		$limite    = (int) $oggi->format( 'Y' ) + 1;

		if ( '' === $obiettivi && '' !== $millesimo ) {
			return __( 'Niente salvato: il millesimo degli obiettivi serve solo con il loro indirizzo.', 'trasparenza-pa' );
		}

		if ( '' !== $obiettivi && ( ! Accessibilita::indirizzo_valido( $obiettivi ) || 1 !== preg_match( '/^[0-9]{4}$/', $millesimo ) || (int) $millesimo < Accessibilita::PRIMO_MILLESIMO || (int) $millesimo > $limite ) ) {
			return sprintf(
				/* translators: 1: primo millesimo ammesso, 2: ultimo millesimo ammesso. */
				__( 'Niente salvato: per gli obiettivi servono un indirizzo completo che comincia con https:// e il millesimo a cui si riferiscono, dal %1$d al %2$d.', 'trasparenza-pa' ),
				Accessibilita::PRIMO_MILLESIMO,
				$limite
			);
		}

		return array(
			'pubblica'      => $pubblica,
			'dichiarazione' => trim( $dichiarazione ),
			'riesame'       => $giorno->format( 'Y-m-d' ),
			'scadenza'      => $scadenza,
			'obiettivi'     => $obiettivi,
			'millesimo'     => '' === $obiettivi ? null : (int) $millesimo,
		);
	}

	/**
	 * Registra e scrive il dato, con il blocco gia preso.
	 *
	 * @param array<string, mixed> $nuovi    Dato controllato.
	 * @param string               $partenza Impronta del dato mostrato all'apertura del modulo.
	 * @return array{codice: string, messaggio: string}
	 */
	private static function scrivi( array $nuovi, string $partenza ): array {
		$conservati = Accessibilita::dati();

		if ( is_wp_error( $conservati ) ) {
			return self::esito( 'lettura', __( 'Niente salvato: i dati dichiarati finora non si sono potuti leggere dalla banca dati. Riprovare fra qualche minuto.', 'trasparenza-pa' ) );
		}

		if ( $nuovi === $conservati ) {
			return self::esito( 'salvato', __( 'Nessun cambio.', 'trasparenza-pa' ) . Istanti::se_manca( 'accessibilita' ) );
		}

		if ( self::impronta( $conservati ) !== $partenza ) {
			return self::esito( 'conflitto', __( 'Niente salvato: dopo l\'apertura di questa schermata qualcun altro ha cambiato i dati dell\'accessibilità. Ricaricare la schermata e riprovare.', 'trasparenza-pa' ) );
		}

		$traccia = conformita_core_registra_voce(
			array(
				'sezione'  => SEZIONE,
				'azione'   => self::AZIONE_REGISTRO,
				'dettagli' => array(
					'prima' => null === $conservati ? '' : (string) wp_json_encode( $conservati ),
					'dopo'  => (string) wp_json_encode( $nuovi ),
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

		$giorno = Istanti::prepara( 'accessibilita', $nuovi, $conservati );

		if ( is_wp_error( $giorno ) ) {
			return self::esito( 'scrittura', $giorno->get_error_message() );
		}

		update_option( Accessibilita::OPZIONE, $nuovi, false );

		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( Accessibilita::OPZIONE, 'options' );

		if ( Accessibilita::dati() !== $nuovi ) {
			return self::esito( 'scrittura', __( 'I dati dell\'accessibilità non si sono potuti scrivere: restano quelli di prima. Il registro delle modifiche contiene un cambio che non è avvenuto.', 'trasparenza-pa' ) );
		}

		return self::esito( 'salvato', __( 'Dati dell\'accessibilità salvati.', 'trasparenza-pa' ) );
	}

	/**
	 * Disegna la schermata.
	 */
	public static function mostra(): void {
		if ( ! current_user_can( Permessi::AMMINISTRAZIONE ) ) {
			wp_die( esc_html__( 'Non avete il permesso di cambiare i dati della sottosezione Accessibilità.', 'trasparenza-pa' ), '', array( 'response' => 403 ) );
		}

		echo '<div class="wrap"><h1>' . esc_html__( 'Accessibilità', 'trasparenza-pa' ) . '</h1>';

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

		$dati = Accessibilita::dati();

		if ( is_wp_error( $dati ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'I dati dichiarati finora non si sono potuti leggere dalla banca dati: ricaricare la schermata fra qualche minuto.', 'trasparenza-pa' ) . '</p></div></div>';

			return;
		}

		$valori = $dati ?? array(
			'pubblica'      => '',
			'dichiarazione' => '',
			'riesame'       => '',
			'scadenza'      => '',
			'obiettivi'     => '',
			'millesimo'     => '',
		);

		echo '<p>' . esc_html__( 'La dichiarazione di accessibilità (art. 3-quater della l. 4/2004) si compila con l\'applicazione dell\'AgID su form.agid.gov.it, che restituisce l\'indirizzo da indicare qui, e si riesamina entro ogni 23 settembre. Gli obiettivi annuali di accessibilità (art. 9, c. 7, del d.l. 179/2012) li pubblicano entro il 31 marzo le pubbliche amministrazioni dell\'art. 1, c. 2, del d.lgs. 165/2001: come contenuto della voce, con la casella "Obiettivi di accessibilità", o compilati con la stessa applicazione, indicandone qui l\'indirizzo.', 'trasparenza-pa' ) . '</p>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::AZIONE ) . '">';
		echo '<input type="hidden" name="' . esc_attr( self::CAMPO_PARTENZA ) . '" value="' . esc_attr( self::impronta( $dati ) ) . '">';
		wp_nonce_field( self::AZIONE );

		echo '<fieldset><legend>' . esc_html__( 'L\'ente è fra le pubbliche amministrazioni dell\'art. 1, c. 2, del d.lgs. 165/2001 e pubblica gli obiettivi di accessibilità?', 'trasparenza-pa' ) . '</legend>';

		foreach ( array(
			Accessibilita::SI => __( 'Sì', 'trasparenza-pa' ),
			Accessibilita::NO => __( 'No', 'trasparenza-pa' ),
		) as $valore => $nome ) {
			printf(
				'<p><label><input type="radio" name="%1$s" value="%2$s"%3$s> %4$s</label></p>',
				esc_attr( self::CAMPO_PUBBLICA ),
				esc_attr( $valore ),
				checked( $valori['pubblica'], $valore, false ),
				esc_html( $nome )
			);
		}

		echo '</fieldset>';

		self::campo( self::CAMPO_DICHIARAZIONE, 'url', __( 'Indirizzo della dichiarazione di accessibilità', 'trasparenza-pa' ), (string) $valori['dichiarazione'] );
		self::campo( self::CAMPO_RIESAME, 'date', __( 'Giorno dell\'ultimo riesame', 'trasparenza-pa' ), (string) $valori['riesame'] );
		self::campo( self::CAMPO_SCADENZA, 'number', __( 'Scadenza a cui si riferisce il riesame: quale 23 settembre? Il millesimo del riesame o quello dopo.', 'trasparenza-pa' ), (string) $valori['scadenza'] );
		self::campo( self::CAMPO_OBIETTIVI, 'url', __( 'Facoltativo: indirizzo degli obiettivi compilati con l\'applicazione dell\'AgID', 'trasparenza-pa' ), (string) $valori['obiettivi'] );
		self::campo( self::CAMPO_MILLESIMO, 'number', __( 'Facoltativo: millesimo di quegli obiettivi', 'trasparenza-pa' ), (string) $valori['millesimo'] );

		submit_button( __( 'Salva', 'trasparenza-pa' ) );
		echo '</form></div>';
	}

	/**
	 * Un campo del modulo con la sua etichetta.
	 *
	 * @param string $nome     Nome del campo.
	 * @param string $tipo     Tipo dell'input.
	 * @param string $etichetta Etichetta.
	 * @param string $valore   Valore mostrato.
	 */
	private static function campo( string $nome, string $tipo, string $etichetta, string $valore ): void {
		printf(
			'<p><label for="trasparenza-pa-accessibilita-%1$s">%2$s</label><br><input type="%3$s" id="trasparenza-pa-accessibilita-%1$s" name="%1$s" value="%4$s" class="regular-text"></p>',
			esc_attr( $nome ),
			esc_html( $etichetta ),
			esc_attr( $tipo ),
			esc_attr( $valore )
		);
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
