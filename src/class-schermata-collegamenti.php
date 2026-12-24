<?php
/**
 * La parte della schermata dei rinvii in cui l'ente dichiara i collegamenti interni.
 *
 * Righe di collaudo T-236..T-241. Scheda: `docs/implementazione/voce-per-collegamento.md`.
 *
 * @package TrasparenzaPa
 */

declare( strict_types = 1 );

namespace TrasparenzaPa;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Collegamenti a un'altra parte del sito e domini dell'ente: salvataggi e moduli.
 *
 * Le regole della schermata dei rinvii: permesso e nonce prima di tutto;
 * tutti i campi controllati prima di scrivere; un salvataggio alla volta;
 * prima il registro, poi il dato, che si rilegge dopo averlo scritto; un
 * cambio arrivato dopo l'apertura del modulo e un conflitto.
 */
final class SchermataCollegamenti {

	/**
	 * Azione del modulo e del nonce dei collegamenti.
	 */
	const AZIONE = 'trasparenza_pa_collegamenti';

	/**
	 * Azione del modulo e del nonce dei domini.
	 */
	const AZIONE_DOMINI = 'trasparenza_pa_domini_ente';

	/**
	 * Nome del campo che porta la voce di partenza.
	 */
	const CAMPO_VOCE = 'voce';

	/**
	 * Nome del campo che porta il collegamento, una coppia campo e valore.
	 */
	const CAMPO = 'collegamento';

	/**
	 * Nome del campo nascosto con il valore mostrato quando il modulo e stato aperto.
	 */
	const CAMPO_PARTENZA = 'partenza';

	/**
	 * Nome del campo che porta i domini, uno per riga.
	 */
	const CAMPO_DOMINI = 'domini';

	/**
	 * Operazione nel registro per un collegamento.
	 */
	const AZIONE_REGISTRO = 'collegamento_interno';

	/**
	 * Operazione nel registro per i domini.
	 */
	const AZIONE_REGISTRO_DOMINI = 'domini_ente';

	/**
	 * Prefisso del dato temporaneo che porta l'esito alla schermata.
	 */
	const ESITO = 'trasparenza_pa_esito_collegamenti_';

	/**
	 * Aggancia i salvataggi a WordPress.
	 */
	public static function aggancia(): void {
		add_action( 'admin_post_' . self::AZIONE, array( self::class, 'da_admin_post' ) );
		add_action( 'admin_post_' . self::AZIONE_DOMINI, array( self::class, 'da_admin_post_domini' ) );
	}

	/**
	 * Risposta al modulo di un collegamento.
	 */
	public static function da_admin_post(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- il nonce lo verifica salva(), prima di leggere qualunque altro campo.
		self::rispondi( self::salva( wp_unslash( $_POST ) ) );
	}

	/**
	 * Risposta al modulo dei domini.
	 */
	public static function da_admin_post_domini(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- il nonce lo verifica salva_domini(), prima di leggere qualunque altro campo.
		self::rispondi( self::salva_domini( wp_unslash( $_POST ) ) );
	}

	/**
	 * Porta l'esito alla schermata.
	 *
	 * @param array<string, mixed> $esito Esito.
	 */
	private static function rispondi( array $esito ): void {
		if ( in_array( $esito['codice'], array( 'permesso', 'nonce' ), true ) ) {
			wp_die( esc_html( (string) $esito['messaggio'] ), '', array( 'response' => 403 ) );
		}

		set_transient( self::ESITO . get_current_user_id(), $esito, MINUTE_IN_SECONDS );

		wp_safe_redirect( admin_url( 'admin.php?page=' . SchermataRinvii::PAGINA ) );
		exit;
	}

	/**
	 * Salva il collegamento di una voce.
	 *
	 * @param array<string, mixed> $richiesta Campi del modulo, gia senza barre inverse.
	 * @return array{codice: string, messaggio: string, voce: string, inviati: array<string, string>, partenza: array<string, string>|null}
	 */
	public static function salva( array $richiesta ): array {
		$negato = self::controlla_richiesta( $richiesta, self::AZIONE );

		if ( null !== $negato ) {
			return $negato;
		}

		$voce     = $richiesta[ self::CAMPO_VOCE ] ?? null;
		$inviati  = $richiesta[ self::CAMPO ] ?? null;
		$partenza = self::testuale( $richiesta[ self::CAMPO_PARTENZA ] ?? null );

		if ( ! is_string( $voce ) || ! is_array( $inviati ) ) {
			return self::esito( 'dati', __( 'Niente salvato: la richiesta non conteneva la voce e il collegamento.', 'trasparenza-pa' ) );
		}

		$rimostrare = self::testuale( $inviati, true ) ?? array();
		$albero     = PaginaPubblica::albero();

		if ( null === $albero ) {
			return self::esito( 'albero', __( 'Niente salvato: l\'albero delle voci non è disponibile.', 'trasparenza-pa' ), $voce, $rimostrare, $partenza );
		}

		$domini = Collegamenti::domini();

		if ( is_wp_error( $domini ) ) {
			return self::esito( 'lettura', __( 'Niente salvato: i domini dell\'ente non si sono potuti leggere dalla banca dati. Riprovare fra qualche minuto.', 'trasparenza-pa' ), $voce, $rimostrare, $partenza );
		}

		$dati = Collegamenti::controlla( $albero, $voce, $inviati, $domini );

		if ( is_wp_error( $dati ) ) {
			return self::esito( 'dati', __( 'Niente salvato.', 'trasparenza-pa' ) . ' ' . $dati->get_error_message(), $voce, $rimostrare, $partenza );
		}

		$avviso = '';
		$pagina = 0;

		if ( Collegamenti::vuoto() !== $dati ) {
			$verificato = Collegamenti::verifica( $albero, $voce, $dati );

			if ( 'guasto' === $verificato['esito'] ) {
				/* translators: %s: motivo. */
				return self::esito( 'lettura', sprintf( __( 'Niente salvato: %s. Riprovare fra qualche minuto.', 'trasparenza-pa' ), $verificato['motivo'] ), $voce, $dati, $partenza );
			}

			if ( 'non_valido' === $verificato['esito'] ) {
				/* translators: %s: motivo. */
				return self::esito( 'dati', sprintf( __( 'Niente salvato: %s.', 'trasparenza-pa' ), $verificato['motivo'] ), $voce, $dati, $partenza );
			}

			$avviso = $verificato['avviso'];
			$pagina = $verificato['pagina'];
		}

		if ( null === $partenza ) {
			return self::esito( 'dati', __( 'Niente salvato: la richiesta non diceva quale collegamento mostrava il modulo. Ricaricare la schermata e riprovare.', 'trasparenza-pa' ), $voce, $dati );
		}

		if ( ! Blocco::prendi() ) {
			return self::esito( 'occupato', __( 'Niente salvato: un altro salvataggio della sezione è in corso. Riprovare fra qualche secondo.', 'trasparenza-pa' ), $voce, $dati, $partenza );
		}

		try {
			$esito = self::scrivi( $voce, $dati, $partenza, $pagina );
		} finally {
			Blocco::rilascia();
		}

		if ( 'salvato' === $esito['codice'] && '' !== $avviso ) {
			$esito['codice']     = 'verifica';
			$esito['messaggio'] .= ' ' . $avviso;
		}

		return $esito;
	}

	/**
	 * Registra e scrive il collegamento controllato, con il blocco gia preso.
	 *
	 * @param string                $voce     Voce.
	 * @param array<string, string> $dati     Collegamento controllato.
	 * @param array<string, string> $partenza Collegamento mostrato dal modulo all'apertura.
	 * @param int                   $pagina   Numero della pagina di questo WordPress riconosciuta, 0 se nessuna.
	 * @return array{codice: string, messaggio: string, voce: string, inviati: array<string, string>, partenza: array<string, string>|null}
	 */
	private static function scrivi( string $voce, array $dati, array $partenza, int $pagina ): array {
		$conservati = Collegamenti::conservati();

		if ( is_wp_error( $conservati ) ) {
			return self::esito( 'lettura', __( 'Niente salvato: i collegamenti attuali non si sono potuti leggere dalla banca dati, e senza conoscerli il salvataggio cancellerebbe quelli delle altre voci. Riprovare fra qualche minuto.', 'trasparenza-pa' ), $voce, $dati, $partenza );
		}

		$vuoto   = Collegamenti::vuoto();
		$attuale = isset( $conservati[ $voce ] ) ? self::solo_campi( $conservati[ $voce ] ) : $vuoto;
		$prima   = isset( $conservati[ $voce ] ) ? (int) $conservati[ $voce ]['pagina'] : 0;

		/*
		 * Con i campi uguali puo cambiare la pagina riconosciuta: cancellata e
		 * rifatta allo stesso indirizzo, o un indirizzo che solo ora e una
		 * pagina di questo WordPress. Anche quello e un cambio, con la sua traccia.
		 */
		if ( $attuale === $dati && ( $vuoto === $dati || $prima === $pagina ) ) {
			return self::esito( 'salvato', __( 'Nessun cambio nel collegamento.', 'trasparenza-pa' ), $voce );
		}

		if ( $attuale !== $partenza ) {
			return self::esito( 'conflitto', __( 'Niente salvato: dopo l\'apertura di questa schermata qualcun altro ha cambiato il collegamento di questa voce. Ricaricare la schermata e riprovare.', 'trasparenza-pa' ), $voce, $dati, $partenza );
		}

		$dettagli = array(
			'voce'         => $voce,
			'pagina_prima' => $vuoto === $attuale ? null : $prima,
			'pagina_dopo'  => $vuoto === $dati ? null : $pagina,
		);

		foreach ( array(
			'prima' => $attuale,
			'dopo'  => $dati,
		) as $quando => $collegamento ) {
			foreach ( Collegamenti::CAMPI as $campo ) {
				$dettagli[ $campo . '_' . $quando ] = $vuoto === $collegamento ? null : $collegamento[ $campo ];
			}
		}

		$traccia = conformita_core_registra_voce(
			array(
				'sezione'  => SEZIONE,
				'azione'   => self::AZIONE_REGISTRO,
				'dettagli' => $dettagli,
			)
		);

		if ( is_wp_error( $traccia ) ) {
			/* translators: %s: motivo riportato dal registro. */
			return self::esito( 'registro', sprintf( __( 'Niente salvato: il registro delle modifiche non ha accettato il cambio, e un cambio senza traccia nel registro non si fa. Motivo: %s', 'trasparenza-pa' ), $traccia->get_error_message() ), $voce, $dati, $partenza );
		}

		$nuovi = $conservati;

		if ( $vuoto === $dati ) {
			unset( $nuovi[ $voce ] );
		} else {
			$nuovi[ $voce ] = $dati + array(
				'cambiato' => time(),
				'pagina'   => $pagina,
			);
		}

		update_option( Collegamenti::OPZIONE, $nuovi, false );

		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( Collegamenti::OPZIONE, 'options' );

		$riletti = Collegamenti::conservati();

		if ( is_wp_error( $riletti ) ) {
			return self::esito( 'scrittura', __( 'Il cambio non si è potuto confermare: la rilettura dalla banca dati non è riuscita, e non si sa se il collegamento è stato scritto. Ricaricare la schermata, che mostra quello conservato.', 'trasparenza-pa' ), $voce, $dati, $partenza );
		}

		$riletto = isset( $riletti[ $voce ] ) ? self::solo_campi( $riletti[ $voce ] ) : $vuoto;

		if ( $riletto !== $dati || ( $vuoto !== $dati && (int) $riletti[ $voce ]['pagina'] !== $pagina ) ) {
			return self::esito( 'scrittura', __( 'Il collegamento non si è potuto scrivere: resta quello di prima. Il registro delle modifiche contiene un cambio che non è avvenuto.', 'trasparenza-pa' ), $voce, $dati, $partenza );
		}

		$messaggio = $vuoto === $dati ? __( 'Collegamento tolto.', 'trasparenza-pa' ) : __( 'Collegamento salvato.', 'trasparenza-pa' );
		$affidato  = self::affida( $voce, $dati );

		if ( is_wp_error( $affidato ) ) {
			return self::esito(
				'verifica',
				$messaggio . ' ' . sprintf(
					/* translators: %s: motivo riportato dal verificatore. */
					__( 'Il cambio non si è potuto riportare nella verifica periodica dei collegamenti: si riprova alla prossima apertura di questa schermata. Motivo: %s', 'trasparenza-pa' ),
					$affidato->get_error_message()
				)
			);
		}

		return self::esito( 'salvato', $messaggio, $voce );
	}

	/**
	 * Salva gli altri domini dell'ente.
	 *
	 * @param array<string, mixed> $richiesta Campi del modulo, gia senza barre inverse.
	 * @return array{codice: string, messaggio: string, voce: string, inviati: array<string, string>, partenza: array<string, string>|null}
	 */
	public static function salva_domini( array $richiesta ): array {
		$negato = self::controlla_richiesta( $richiesta, self::AZIONE_DOMINI );

		if ( null !== $negato ) {
			return $negato;
		}

		$partenza = $richiesta[ self::CAMPO_PARTENZA ] ?? null;
		$domini   = Collegamenti::controlla_domini( $richiesta[ self::CAMPO_DOMINI ] ?? null );

		if ( is_wp_error( $domini ) ) {
			return self::esito( 'dati', __( 'Niente salvato.', 'trasparenza-pa' ) . ' ' . $domini->get_error_message() );
		}

		if ( ! is_string( $partenza ) ) {
			return self::esito( 'dati', __( 'Niente salvato: la richiesta non diceva quali domini mostrava il modulo. Ricaricare la schermata e riprovare.', 'trasparenza-pa' ) );
		}

		if ( ! Blocco::prendi() ) {
			return self::esito( 'occupato', __( 'Niente salvato: un altro salvataggio della sezione è in corso. Riprovare fra qualche secondo.', 'trasparenza-pa' ) );
		}

		try {
			return self::scrivi_domini( $domini, $partenza );
		} finally {
			Blocco::rilascia();
		}
	}

	/**
	 * Registra e scrive i domini, con il blocco gia preso.
	 *
	 * @param array<int, string> $domini   Domini controllati.
	 * @param string             $partenza Domini mostrati dal modulo all'apertura, uno per riga.
	 * @return array{codice: string, messaggio: string, voce: string, inviati: array<string, string>, partenza: array<string, string>|null}
	 */
	private static function scrivi_domini( array $domini, string $partenza ): array {
		$attuali = Collegamenti::domini();

		if ( is_wp_error( $attuali ) ) {
			return self::esito( 'lettura', __( 'Niente salvato: i domini attuali non si sono potuti leggere dalla banca dati. Riprovare fra qualche minuto.', 'trasparenza-pa' ) );
		}

		if ( $attuali === $domini ) {
			return self::esito( 'salvato', __( 'Nessun cambio nei domini.', 'trasparenza-pa' ) );
		}

		// Il browser manda gli a capo come CRLF anche nei campi nascosti.
		if ( implode( "\n", $attuali ) !== trim( (string) preg_replace( '/\R/', "\n", $partenza ) ) ) {
			return self::esito( 'conflitto', __( 'Niente salvato: dopo l\'apertura di questa schermata qualcun altro ha cambiato i domini. Ricaricare la schermata e riprovare.', 'trasparenza-pa' ) );
		}

		$traccia = conformita_core_registra_voce(
			array(
				'sezione'  => SEZIONE,
				'azione'   => self::AZIONE_REGISTRO_DOMINI,
				'dettagli' => array(
					'prima' => implode( ', ', $attuali ),
					'dopo'  => implode( ', ', $domini ),
				),
			)
		);

		if ( is_wp_error( $traccia ) ) {
			/* translators: %s: motivo riportato dal registro. */
			return self::esito( 'registro', sprintf( __( 'Niente salvato: il registro delle modifiche non ha accettato il cambio, e un cambio senza traccia nel registro non si fa. Motivo: %s', 'trasparenza-pa' ), $traccia->get_error_message() ) );
		}

		update_option( Collegamenti::OPZIONE_DOMINI, $domini, false );

		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( Collegamenti::OPZIONE_DOMINI, 'options' );

		$riletti = Collegamenti::domini();

		if ( is_wp_error( $riletti ) ) {
			return self::esito( 'scrittura', __( 'Il cambio non si è potuto confermare: la rilettura dalla banca dati non è riuscita, e non si sa se i domini sono stati scritti. Ricaricare la schermata, che mostra quelli conservati.', 'trasparenza-pa' ) );
		}

		if ( $riletti !== $domini ) {
			return self::esito( 'scrittura', __( 'I domini non si sono potuti scrivere: restano quelli di prima. Il registro delle modifiche contiene un cambio che non è avvenuto.', 'trasparenza-pa' ) );
		}

		return self::esito( 'salvato', __( 'Domini salvati.', 'trasparenza-pa' ) );
	}

	/**
	 * La chiave della voce presso il verificatore, diversa da quella del rinvio.
	 *
	 * @param string $voce Voce.
	 * @return string
	 */
	public static function chiave( string $voce ): string {
		return 'c-' . md5( $voce );
	}

	/**
	 * Affida al verificatore il collegamento a un indirizzo, o lo toglie.
	 *
	 * Un collegamento a un'altra voce non si affida: la si ricontrolla a ogni lettura.
	 *
	 * @param string                $voce         Voce.
	 * @param array<string, string> $collegamento Collegamento controllato, vuoto se tolto.
	 * @return true|WP_Error
	 */
	public static function affida( string $voce, array $collegamento ) {
		if ( '' === ( $collegamento['indirizzo'] ?? '' ) ) {
			return conformita_core_togli_collegamento( SEZIONE, self::chiave( $voce ) );
		}

		return conformita_core_registra_collegamento( SEZIONE, self::chiave( $voce ), $collegamento['indirizzo'], VerificaRinvii::INTERVALLO );
	}

	/**
	 * Rimette il verificatore in linea con i collegamenti conservati.
	 *
	 * @param Alberatura $albero Albero in vigore.
	 * @return true|WP_Error
	 */
	public static function riallinea( Alberatura $albero ) {
		if ( ! Blocco::prendi() ) {
			return new WP_Error( VerificaRinvii::OCCUPATO, __( 'Un salvataggio è in corso: la verifica periodica si riallinea alla prossima apertura di questa schermata.', 'trasparenza-pa' ) );
		}

		try {
			$conservati = Collegamenti::conservati();
			$domini     = Collegamenti::domini();

			if ( is_wp_error( $conservati ) || is_wp_error( $domini ) ) {
				return new WP_Error( Collegamenti::GUASTO, __( 'I collegamenti non si sono potuti leggere dalla banca dati.', 'trasparenza-pa' ) );
			}

			// Anche le voci senza collegamento: una rimozione non riuscita al salvataggio si ritenta qui.
			$voci = array_unique( array_merge( array_map( 'strval', array_keys( $conservati ) ), $albero->identificativi() ) );

			foreach ( $voci as $voce ) {
				$controllo = isset( $conservati[ $voce ] ) ? Collegamenti::controlla( $albero, $voce, $conservati[ $voce ], $domini ) : Collegamenti::vuoto();

				// Un guasto su una voce non ferma le altre.
				self::affida( $voce, is_wp_error( $controllo ) ? Collegamenti::vuoto() : $controllo );
			}

			return true;
		} finally {
			Blocco::rilascia();
		}
	}

	/**
	 * La parte della schermata: esito, domini, collegamenti da guardare, moduli.
	 *
	 * @param Alberatura $albero Albero in vigore.
	 * @return string
	 */
	public static function sezione( Alberatura $albero ): string {
		$html  = '<h2 id="collegamenti">' . esc_html__( 'Collegamenti a un\'altra parte del sito', 'trasparenza-pa' ) . '</h2>';
		$html .= '<p>' . esc_html__( 'Per evitare di pubblicare due volte lo stesso dato, una voce può collegarsi alla parte del sito in cui il dato si trova già (art. 9, c. 1, del d.lgs. 33/2013): una pagina di questo sito o di un dominio dell\'ente, o un\'altra voce della sezione. Il collegamento deve portare al dato, non a una pagina intermedia, e si ricontrolla a ogni lettura: se non vale più, il pubblico non lo vede.', 'trasparenza-pa' ) . '</p>';

		$chiave = self::ESITO . get_current_user_id();
		$esito  = get_transient( $chiave );

		if ( is_array( $esito ) && isset( $esito['codice'], $esito['messaggio'] ) ) {
			delete_transient( $chiave );

			$html .= sprintf(
				'<div class="notice %1$s inline"><p>%2$s</p></div>',
				'salvato' === $esito['codice'] ? 'notice-success' : ( 'verifica' === $esito['codice'] ? 'notice-warning' : 'notice-error' ),
				esc_html( (string) $esito['messaggio'] )
			);
		} else {
			$esito = array();
		}

		$riallineati = self::riallinea( $albero );

		if ( is_wp_error( $riallineati ) ) {
			$html .= '<div class="notice notice-info inline"><p>' . esc_html( $riallineati->get_error_message() ) . '</p></div>';
		}

		$conservati = Collegamenti::conservati();
		$domini     = Collegamenti::domini();

		if ( is_wp_error( $conservati ) || is_wp_error( $domini ) ) {
			return $html . '<div class="notice notice-error inline"><p>' . esc_html__( 'I collegamenti attuali non si sono potuti leggere dalla banca dati: non si possono mostrare né cambiare. Riprovare fra qualche minuto.', 'trasparenza-pa' ) . '</p></div>';
		}

		$html .= self::modulo_domini( $domini );

		$moduli      = '';
		$da_guardare = array();

		foreach ( $conservati as $voce => $conservato ) {
			$voce = (string) $voce;

			if ( null === $albero->voce( $voce ) ) {
				continue;
			}

			$stato  = Collegamenti::stato( $albero, $voce );
			$valori = self::solo_campi( $conservato );
			$inizio = $valori;

			if ( ( $esito['voce'] ?? null ) === $voce && 'salvato' !== $esito['codice'] ) {
				$valori = array_merge( $valori, self::testuale( $esito['inviati'] ?? null, true ) ?? array() );
				$inizio = self::testuale( $esito['partenza'] ?? null ) ?? $inizio;
			}

			$testo = self::descrivi( $voce, $valori, $stato );

			if ( '' !== $testo['da_guardare'] ) {
				$da_guardare[] = '<li><strong>' . esc_html( self::percorso( $albero, $voce ) ) . '</strong>: ' . esc_html( $testo['da_guardare'] ) . '</li>';
			}

			$moduli .= '<h3>' . esc_html( self::percorso( $albero, $voce ) ) . '</h3>';
			$moduli .= '<p class="trasparenza-pa-verifica">' . esc_html( $testo['testo'] ) . '</p>';
			$moduli .= self::modulo( $albero, $voce, $valori, $inizio );
		}

		if ( array() !== $da_guardare ) {
			$html .= '<div class="trasparenza-pa-collegamenti-da-guardare notice notice-error inline"><p><strong>' . esc_html__( 'Collegamenti da guardare', 'trasparenza-pa' ) . '</strong></p><ul>' . implode( '', $da_guardare ) . '</ul></div>';
		}

		$nuovo  = Collegamenti::vuoto();
		$scelta = '';

		if ( '' !== ( $esito['voce'] ?? '' ) && ! isset( $conservati[ $esito['voce'] ] ) && 'salvato' !== $esito['codice'] ) {
			$nuovo  = array_merge( $nuovo, self::testuale( $esito['inviati'] ?? null, true ) ?? array() );
			$scelta = (string) $esito['voce'];
		}

		$html .= $moduli;
		$html .= '<h3>' . esc_html__( 'Nuovo collegamento', 'trasparenza-pa' ) . '</h3>';

		return $html . self::modulo( $albero, $scelta, $nuovo, Collegamenti::vuoto(), true );
	}

	/**
	 * Testo dello stato di un collegamento, e cosa guardare.
	 *
	 * @param string                    $voce   Voce.
	 * @param array<string, string>     $valori Collegamento conservato.
	 * @param array<string, mixed>|null $stato  Esito della lettura.
	 * @return array{testo: string, da_guardare: string}
	 */
	private static function descrivi( string $voce, array $valori, ?array $stato ): array {
		if ( null === $stato || 'guasto' === $stato['esito'] ) {
			$testo = __( 'Non si è potuto controllare: una lettura dalla banca dati non è riuscita. Il pubblico vede l\'avviso dei contenuti non disponibili.', 'trasparenza-pa' );

			return array(
				'testo'       => $testo,
				'da_guardare' => $testo,
			);
		}

		if ( 'non_valido' === $stato['esito'] ) {
			/* translators: %s: motivo. */
			$testo = sprintf( __( 'Non vale più, e il pubblico non lo vede: %s.', 'trasparenza-pa' ), rtrim( (string) $stato['motivo'], '.' ) );

			return array(
				'testo'       => $testo,
				'da_guardare' => $testo,
			);
		}

		if ( '' === $valori['indirizzo'] ) {
			return array(
				'testo'       => __( 'Vale: la voce di arrivo ha contenuti propri. Si ricontrolla a ogni lettura.', 'trasparenza-pa' ),
				'da_guardare' => '',
			);
		}

		$verifica = VerificaRinvii::esito_per( self::chiave( $voce ), $valori['indirizzo'] );
		$avviso   = (string) $stato['avviso'];

		return array(
			'testo'       => trim( __( 'Verifica del collegamento:', 'trasparenza-pa' ) . ' ' . $verifica['testo'] . ' ' . $avviso ),
			'da_guardare' => trim( $verifica['da_guardare'] . ' ' . $avviso ),
		);
	}

	/**
	 * Il modulo dei domini.
	 *
	 * @param array<int, string> $domini Domini conservati.
	 * @return string
	 */
	private static function modulo_domini( array $domini ): string {
		$elenco = implode( "\n", $domini );

		$html  = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		$html .= '<input type="hidden" name="action" value="' . esc_attr( self::AZIONE_DOMINI ) . '">';
		$html .= wp_nonce_field( self::AZIONE_DOMINI, '_wpnonce', true, false );
		$html .= '<input type="hidden" name="' . esc_attr( self::CAMPO_PARTENZA ) . '" value="' . Testo::esatto( $elenco ) . '">';
		$html .= '<table class="form-table" role="presentation"><tbody><tr><th scope="row"><label for="trasparenza-pa-domini">' . esc_html__( 'Altri domini dell\'ente', 'trasparenza-pa' ) . '</label></th><td>';
		$html .= '<textarea id="trasparenza-pa-domini" name="' . esc_attr( self::CAMPO_DOMINI ) . '" rows="3" class="regular-text" aria-describedby="trasparenza-pa-domini-aiuto">' . esc_textarea( $elenco ) . '</textarea>';
		/* translators: 1: dominio di questo sito, 2: numero massimo. */
		$html .= '<p class="description" id="trasparenza-pa-domini-aiuto">' . esc_html( sprintf( __( 'Il dominio di questo sito, %1$s, vale già. Qui solo gli altri domini che sono dell\'ente, per esempio quello del sito istituzionale se la sezione sta presso un fornitore: uno per riga, al più %2$d, senza https:// e senza www.', 'trasparenza-pa' ), (string) wp_parse_url( (string) get_option( 'home' ), PHP_URL_HOST ), Collegamenti::DOMINI_MASSIMI ) ) . '</p>';
		$html .= '</td></tr></tbody></table>';
		$html .= get_submit_button( __( 'Salva i domini', 'trasparenza-pa' ), 'secondary', 'submit-domini' );

		return $html . '</form>';
	}

	/**
	 * Il modulo di un collegamento, con escaping di ogni valore.
	 *
	 * @param Alberatura            $albero   Albero in vigore.
	 * @param string                $voce     Voce di partenza, vuota nel modulo nuovo senza scelta.
	 * @param array<string, string> $valori   Valori da mostrare.
	 * @param array<string, string> $partenza Valori da portare come partenza.
	 * @param bool                  $nuovo    Vero per il modulo con la scelta della voce.
	 * @return string
	 */
	private static function modulo( Alberatura $albero, string $voce, array $valori, array $partenza, bool $nuovo = false ): string {
		$id   = 'trasparenza-pa-collegamento-' . ( $nuovo ? 'nuovo' : md5( $voce ) );
		$html = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';

		$html .= '<input type="hidden" name="action" value="' . esc_attr( self::AZIONE ) . '">';
		$html .= wp_nonce_field( self::AZIONE, '_wpnonce', true, false );

		foreach ( Collegamenti::CAMPI as $campo ) {
			$html .= '<input type="hidden" name="' . esc_attr( self::CAMPO_PARTENZA . '[' . $campo . ']' ) . '" value="' . Testo::esatto( $partenza[ $campo ] ) . '">';
		}

		$html .= '<table class="form-table" role="presentation"><tbody>';

		if ( $nuovo ) {
			$html .= '<tr><th scope="row"><label for="' . esc_attr( $id . '-voce' ) . '">' . esc_html__( 'Voce di partenza', 'trasparenza-pa' ) . '</label></th><td>';
			$html .= self::scelta_voce( $albero, self::CAMPO_VOCE, $id . '-voce', $voce, __( 'Scegliere la voce', 'trasparenza-pa' ) ) . '</td></tr>';
		} else {
			$html .= '<input type="hidden" name="' . esc_attr( self::CAMPO_VOCE ) . '" value="' . esc_attr( $voce ) . '">';
		}

		$html .= '<tr><th scope="row"><label for="' . esc_attr( $id . '-indirizzo' ) . '">' . esc_html__( 'Indirizzo della pagina', 'trasparenza-pa' ) . '</label></th>';
		$html .= '<td><input type="url" id="' . esc_attr( $id . '-indirizzo' ) . '" name="' . esc_attr( self::CAMPO . '[indirizzo]' ) . '" value="' . Testo::esatto( $valori['indirizzo'] ) . '" class="regular-text"></td></tr>';
		$html .= '<tr><th scope="row"><label for="' . esc_attr( $id . '-arrivo' ) . '">' . esc_html__( 'Oppure un\'altra voce della sezione', 'trasparenza-pa' ) . '</label></th><td>';
		$html .= self::scelta_voce( $albero, self::CAMPO . '[arrivo]', $id . '-arrivo', $valori['arrivo'], __( 'Nessuna', 'trasparenza-pa' ) ) . '</td></tr>';
		$html .= '<tr><th scope="row"><label for="' . esc_attr( $id . '-etichetta' ) . '">' . esc_html__( 'Cosa si trova dall\'altra parte', 'trasparenza-pa' ) . '</label></th>';
		$html .= '<td><input type="text" id="' . esc_attr( $id . '-etichetta' ) . '" name="' . esc_attr( self::CAMPO . '[etichetta]' ) . '" value="' . Testo::esatto( $valori['etichetta'] ) . '" class="regular-text"></td></tr>';
		$html .= '<tr><th scope="row"><label for="' . esc_attr( $id . '-data' ) . '">' . esc_html__( 'Collegamento in vigore dal', 'trasparenza-pa' ) . '</label></th>';
		$html .= '<td><input type="date" id="' . esc_attr( $id . '-data' ) . '" name="' . esc_attr( self::CAMPO . '[data]' ) . '" value="' . Testo::esatto( $valori['data'] ) . '"></td></tr>';
		$html .= '</tbody></table>';

		if ( ! $nuovo ) {
			$html .= '<p class="description">' . esc_html__( 'Per togliere il collegamento, svuotare tutti i campi e salvare.', 'trasparenza-pa' ) . '</p>';
		}

		$html .= get_submit_button( __( 'Salva il collegamento', 'trasparenza-pa' ), 'primary', 'submit-' . $id );

		return $html . '</form>';
	}

	/**
	 * Un elenco a discesa delle voci dell'albero, radice esclusa.
	 *
	 * @param Alberatura $albero  Albero.
	 * @param string     $nome    Nome del campo.
	 * @param string     $id      Identificativo del campo.
	 * @param string     $scelta  Voce scelta.
	 * @param string     $nessuna Testo della scelta vuota.
	 * @return string
	 */
	private static function scelta_voce( Alberatura $albero, string $nome, string $id, string $scelta, string $nessuna ): string {
		$html = '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $nome ) . '"><option value="">' . esc_html( $nessuna ) . '</option>';

		foreach ( $albero->identificativi() as $voce ) {
			if ( $voce === $albero->radice() ) {
				continue;
			}

			$html .= '<option value="' . esc_attr( $voce ) . '"' . ( $voce === $scelta ? ' selected' : '' ) . '>' . esc_html( self::percorso( $albero, $voce ) ) . '</option>';
		}

		return $html . '</select>';
	}

	/**
	 * Il percorso della voce, dal primo livello sotto la radice.
	 *
	 * @param Alberatura $albero Albero.
	 * @param string     $voce   Voce.
	 * @return string
	 */
	private static function percorso( Alberatura $albero, string $voce ): string {
		$nomi = array();

		foreach ( $albero->percorso( $voce ) as $passo ) {
			if ( $passo !== $albero->radice() ) {
				$nomi[] = (string) ( $albero->voce( $passo )['nome'] ?? '' );
			}
		}

		return implode( ' > ', $nomi );
	}

	/**
	 * Permesso e nonce, o l'esito del rifiuto.
	 *
	 * @param array<string, mixed> $richiesta Richiesta.
	 * @param string               $azione    Azione del nonce.
	 * @return array<string, mixed>|null
	 */
	private static function controlla_richiesta( array $richiesta, string $azione ): ?array {
		if ( ! current_user_can( Permessi::AMMINISTRAZIONE ) ) {
			return self::esito( 'permesso', __( 'Non avete il permesso di dichiarare i collegamenti della sezione.', 'trasparenza-pa' ) );
		}

		$nonce = $richiesta['_wpnonce'] ?? '';

		if ( ! is_string( $nonce ) || ! wp_verify_nonce( $nonce, $azione ) ) {
			return self::esito( 'nonce', __( 'La richiesta è scaduta o non viene da questa schermata: niente salvato. Ricaricare la schermata e riprovare.', 'trasparenza-pa' ) );
		}

		return null;
	}

	/**
	 * I soli campi del collegamento, senza l'istante del cambio.
	 *
	 * @param array<string, mixed> $collegamento Collegamento conservato.
	 * @return array<string, string>
	 */
	private static function solo_campi( array $collegamento ): array {
		$campi = array();

		foreach ( Collegamenti::CAMPI as $campo ) {
			$campi[ $campo ] = (string) ( $collegamento[ $campo ] ?? '' );
		}

		return $campi;
	}

	/**
	 * Un collegamento di soli testi, o nullo se non lo e.
	 *
	 * @param mixed $valore   Valore ricevuto.
	 * @param bool  $parziale Vero per tenere i soli campi testuali presenti.
	 * @return array<string, string>|null
	 */
	private static function testuale( $valore, bool $parziale = false ): ?array {
		if ( ! is_array( $valore ) ) {
			return null;
		}

		$campi = array();

		foreach ( Collegamenti::CAMPI as $campo ) {
			if ( isset( $valore[ $campo ] ) && is_string( $valore[ $campo ] ) ) {
				$campi[ $campo ] = $valore[ $campo ];
			} elseif ( ! $parziale ) {
				return null;
			}
		}

		return $campi;
	}

	/**
	 * Un esito, nella forma che la schermata legge.
	 *
	 * @param string                     $codice    Codice.
	 * @param string                     $messaggio Messaggio.
	 * @param string                     $voce      Voce.
	 * @param array<string, string>      $inviati   Valori da rimostrare.
	 * @param array<string, string>|null $partenza  Partenza della richiesta.
	 * @return array{codice: string, messaggio: string, voce: string, inviati: array<string, string>, partenza: array<string, string>|null}
	 */
	private static function esito( string $codice, string $messaggio, string $voce = '', array $inviati = array(), ?array $partenza = null ): array {
		return array(
			'codice'    => $codice,
			'messaggio' => $messaggio,
			'voce'      => $voce,
			'inviati'   => $inviati,
			'partenza'  => $partenza,
		);
	}
}
