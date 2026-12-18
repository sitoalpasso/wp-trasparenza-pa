<?php
/**
 * La segnalazione al responsabile della trasparenza nei due stati di difformità.
 *
 * Righe di collaudo T-182..T-186.
 *
 * @package TrasparenzaPa
 */

declare( strict_types = 1 );

namespace TrasparenzaPa;

use WP_Error;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Segnalazione: traccia nel registro, posta al responsabile, elenco in bacheca.
 *
 * Le istruzioni operative dell'Allegato 4 alla delibera ANAC 495/2024 vogliono
 * che il responsabile della validazione segnali al responsabile della
 * trasparenza il dato pubblicabile provvisoriamente o non pubblicabile. La
 * segnalazione nasce con il passaggio di stato (in `StatoDato`): si registra
 * prima dello stato, legata al passaggio; la posta parte dopo, fuori dal blocco
 * della sezione, e il suo esito si aggiunge al registro legato alla
 * segnalazione. La posta non porta nessun valore del dato.
 *
 * La bacheca ricava le voci difformi dallo stato letto e l'esito della posta
 * dalla segnalazione piu recente nata dallo stato di adesso.
 */
final class SegnalazioneResponsabile {

	/**
	 * Operazione della segnalazione nel registro.
	 */
	const AZIONE_REGISTRO = 'segnalazione_responsabile';

	/**
	 * Operazione dell'esito della posta nel registro.
	 */
	const AZIONE_INVIO = 'segnalazione_responsabile_invio';

	/**
	 * Posta consegnata al server di posta: il sito l'ha passata, non vuol dire che sia arrivata.
	 */
	const CONSEGNATA = 'consegnata';

	/**
	 * Posta non accettata dal server di posta.
	 */
	const NON_CONSEGNATA = 'non_consegnata';

	/**
	 * Responsabile non indicato, o senza indirizzo valido.
	 */
	const SENZA_INDIRIZZO = 'senza_indirizzo';

	/**
	 * Dati del responsabile non letti dalla banca dati.
	 */
	const INDIRIZZO_ILLEGGIBILE = 'indirizzo_illeggibile';

	/**
	 * I quattro esiti dell'invio.
	 */
	const ESITI = array( self::CONSEGNATA, self::NON_CONSEGNATA, self::SENZA_INDIRIZZO, self::INDIRIZZO_ILLEGGIBILE );

	/**
	 * Voci elencate al massimo nell'avviso; il conteggio le dice tutte.
	 */
	const ELENCO_MASSIMO = 20;

	/**
	 * Aggancia l'avviso della bacheca.
	 */
	public static function aggancia(): void {
		add_action( 'admin_notices', array( self::class, 'mostra_avviso' ) );
	}

	/**
	 * Registra la segnalazione, legata al passaggio di stato.
	 *
	 * @param int    $voce      Voce.
	 * @param int    $passaggio Voce del registro del passaggio.
	 * @param string $stato     Stato di difformità.
	 * @param string $motivo    Motivo.
	 * @param string $versione  Versione dello schema.
	 * @param string $firma     Firma dello stato che nasce.
	 * @return int|WP_Error Numero della voce del registro.
	 */
	public static function registra( int $voce, int $passaggio, string $stato, string $motivo, string $versione, string $firma ) {
		$numero = conformita_core_registra_voce(
			array(
				'sezione'     => SEZIONE,
				'contenuto'   => $voce,
				'azione'      => self::AZIONE_REGISTRO,
				'riferimento' => $passaggio,
				'dettagli'    => array(
					'stato'    => $stato,
					'motivo'   => $motivo,
					'versione' => $versione,
					'firma'    => $firma,
				),
			)
		);

		return is_wp_error( $numero ) ? $numero : (int) $numero;
	}

	/**
	 * Manda la posta al responsabile e ne registra l'esito.
	 *
	 * @param int    $voce         Voce.
	 * @param int    $segnalazione Voce del registro della segnalazione.
	 * @param string $stato        Stato di difformità.
	 * @param string $motivo       Motivo.
	 * @param string $versione     Versione dello schema, letta con lo stato.
	 * @return string Il messaggio per chi ha validato.
	 */
	public static function invia( int $voce, int $segnalazione, string $stato, string $motivo, string $versione ): string {
		$responsabile = Responsabile::conservati();

		if ( is_wp_error( $responsabile ) ) {
			$esito = self::INDIRIZZO_ILLEGGIBILE;
		} elseif ( null === $responsabile || ! is_email( $responsabile['email'] ) ) {
			$esito = self::SENZA_INDIRIZZO;
		} else {
			$post   = get_post( $voce );
			$titolo = $post instanceof WP_Post ? $post->post_title : '';
			$testo  = self::corpo( $voce, $titolo, $stato, $motivo, $versione );

			/*
			 * Testo semplice anche se un altro plugin del sito fa uscire la
			 * posta come HTML: motivo e titolo sono testo libero e non devono
			 * essere letti come marcatori. Il filtro vale solo per questa
			 * posta, con la priorita piu alta, e si toglie subito.
			 */
			$semplice = static function () {
				return 'text/plain';
			};

			add_filter( 'wp_mail_content_type', $semplice, PHP_INT_MAX );

			try {
				$esito = wp_mail( $responsabile['email'], self::titolo_posta( $titolo ), $testo, array( 'Content-Type: text/plain; charset=UTF-8' ) ) ? self::CONSEGNATA : self::NON_CONSEGNATA;
			} finally {
				remove_filter( 'wp_mail_content_type', $semplice, PHP_INT_MAX );
			}
		}

		$traccia = conformita_core_registra_voce(
			array(
				'sezione'     => SEZIONE,
				'contenuto'   => $voce,
				'azione'      => self::AZIONE_INVIO,
				'riferimento' => $segnalazione,
				'dettagli'    => array( 'esito' => $esito ),
			)
		);

		$messaggio = self::descrivi( $esito );

		if ( is_wp_error( $traccia ) ) {
			$messaggio .= ' ' . __( 'L\'esito dell\'invio non si è potuto aggiungere al registro: la bacheca lo mostra come sconosciuto.', 'trasparenza-pa' );
		}

		return $messaggio;
	}

	/**
	 * L'esito dell'invio detto a chi ha validato.
	 *
	 * @param string $esito Esito.
	 * @return string
	 */
	public static function descrivi( string $esito ): string {
		switch ( $esito ) {
			case self::CONSEGNATA:
				return __( 'La segnalazione al responsabile della trasparenza è registrata e la posta è stata consegnata al server di posta del sito.', 'trasparenza-pa' );
			case self::NON_CONSEGNATA:
				return __( 'La segnalazione al responsabile della trasparenza è registrata, ma il server di posta del sito non ha accettato il messaggio: avvisare il responsabile per un\'altra strada.', 'trasparenza-pa' );
			case self::SENZA_INDIRIZZO:
				return __( 'La segnalazione al responsabile della trasparenza è registrata, ma la posta non è partita: il responsabile non è indicato nella sezione, o non ha un indirizzo valido.', 'trasparenza-pa' );
			default:
				return __( 'La segnalazione al responsabile della trasparenza è registrata, ma la posta non è partita: i dati del responsabile non si sono potuti leggere dalla banca dati.', 'trasparenza-pa' );
		}
	}

	/**
	 * Il titolo della posta: testo fisso, nome del sito e della voce ripuliti, niente di libero.
	 *
	 * @param string $titolo Titolo della voce.
	 * @return string
	 */
	public static function titolo_posta( string $titolo ): string {
		return sprintf(
			/* translators: 1: nome del sito, 2: titolo della voce. */
			__( '[%1$s] Trasparenza: dato segnalato nella voce "%2$s"', 'trasparenza-pa' ),
			self::una_riga( (string) get_bloginfo( 'name' ), 80 ),
			self::una_riga( $titolo, 120 )
		);
	}

	/**
	 * Il corpo della posta, in testo semplice.
	 *
	 * @param int    $voce     Voce.
	 * @param string $titolo   Titolo della voce.
	 * @param string $stato    Stato.
	 * @param string $motivo   Motivo.
	 * @param string $versione Versione dello schema.
	 * @return string
	 */
	private static function corpo( int $voce, string $titolo, string $stato, string $motivo, string $versione ): string {
		$utente = wp_get_current_user();
		$righe  = array(
			__( 'Il responsabile della validazione ha segnalato un dato della sezione "Amministrazione trasparente".', 'trasparenza-pa' ),
			'',
			/* translators: %s: titolo della voce. */
			sprintf( __( 'Voce: %s', 'trasparenza-pa' ), self::una_riga( $titolo, 200 ) ),
			/* translators: %s: stato del dato. */
			sprintf( __( 'Stato: %s', 'trasparenza-pa' ), StatoDato::nome( $stato ) ),
			/* translators: %s: motivo scritto da chi ha validato. */
			sprintf( __( 'Motivo: %s', 'trasparenza-pa' ), $motivo ),
			/* translators: %s: nome di chi ha validato. */
			sprintf( __( 'Segnalato da: %s', 'trasparenza-pa' ), self::una_riga( (string) $utente->display_name, 200 ) ),
			/* translators: %s: data e ora. */
			sprintf( __( 'Quando: %s', 'trasparenza-pa' ), wp_date( 'd/m/Y H:i', null, wp_timezone() ) ),
			/* translators: %s: codice della versione dello schema. */
			sprintf( __( 'Versione dello schema: %s', 'trasparenza-pa' ), self::una_riga( $versione, 80 ) ),
			/* translators: %s: indirizzo della voce nel pannello. */
			sprintf( __( 'Apri la voce: %s', 'trasparenza-pa' ), admin_url( 'post.php?post=' . $voce . '&action=edit' ) ),
			'',
			__( 'Il messaggio non contiene i valori del dato. Stato, motivo e segnalazione restano nel registro delle modifiche della sezione.', 'trasparenza-pa' ),
		);

		return implode( "\n", $righe ) . "\n";
	}

	/**
	 * Un testo su una riga sola, senza marcatori, tagliato alla lunghezza data.
	 *
	 * @param string $testo   Testo.
	 * @param int    $massimo Caratteri al massimo.
	 * @return string
	 */
	private static function una_riga( string $testo, int $massimo ): string {
		$testo = trim( (string) preg_replace( '/[\s\x00-\x1F\x7F]+/u', ' ', wp_strip_all_tags( wp_specialchars_decode( $testo, ENT_QUOTES ) ) ) );

		return mb_substr( $testo, 0, $massimo, 'UTF-8' );
	}

	/**
	 * Le voci oggi in uno dei due stati di difformità, con l'esito della posta.
	 *
	 * Ogni voce ha `voce`, `stato` (vuoto se illeggibile) e `posta`: uno dei
	 * quattro esiti, `senza_esito` se la segnalazione dello stato di adesso non
	 * ha un esito registrato, `nessuna` se per lo stato di adesso non c'e una
	 * segnalazione, `illeggibile` se lo stato o il registro non si leggono.
	 *
	 * @return array<int, array{voce: int, stato: string, posta: string}>|WP_Error
	 */
	public static function elenco() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- serve sapere se la lettura e fallita, cosa che WP_Query non dice.
		$voci = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID WHERE m.meta_key = %s AND p.post_type = %s AND p.post_status NOT IN ('trash', 'auto-draft') ORDER BY p.ID", StatoDato::META, TIPO_VOCE ) );

		if ( '' !== $wpdb->last_error ) {
			return new WP_Error( 'trasparenza_lettura_fallita', __( 'Le voci con uno stato del dato non si sono potute leggere dalla banca dati.', 'trasparenza-pa' ) );
		}

		$elenco = array();

		foreach ( array_map( 'intval', $voci ) as $voce ) {
			$stato = StatoDato::stato( $voce );

			if ( is_wp_error( $stato ) ) {
				$elenco[] = array(
					'voce'  => $voce,
					'stato' => '',
					'posta' => 'illeggibile',
				);

				continue;
			}

			if ( ! in_array( $stato['stato'], StatoDato::CON_MOTIVO, true ) ) {
				continue;
			}

			$elenco[] = array(
				'voce'  => $voce,
				'stato' => $stato['stato'],
				'posta' => self::posta( $voce, $stato['firma'] ),
			);
		}

		return $elenco;
	}

	/**
	 * L'esito della posta per lo stato di adesso.
	 *
	 * @param int    $voce  Voce.
	 * @param string $firma Firma dello stato letto adesso.
	 * @return string
	 */
	private static function posta( int $voce, string $firma ): string {
		global $wpdb;

		$segnalazioni = conformita_core_voci_registro(
			array(
				'sezione'   => SEZIONE,
				'contenuto' => $voce,
				'azione'    => self::AZIONE_REGISTRO,
				'ordine'    => 'decrescente',
			)
		);

		// Il componente comune restituisce un elenco vuoto anche quando la lettura fallisce: si guarda l'errore della banca dati.
		if ( is_wp_error( $segnalazioni ) || '' !== $wpdb->last_error ) {
			return 'illeggibile';
		}

		/*
		 * La piu recente nata dallo stato di adesso. Una segnalazione piu
		 * nuova con un'altra firma e di uno stato che non si e potuto
		 * scrivere: non dice niente della posta di questo.
		 */
		$ultima = null;

		foreach ( $segnalazioni as $segnalazione ) {
			if ( is_string( $segnalazione['dettagli']['firma'] ?? null ) && hash_equals( $firma, $segnalazione['dettagli']['firma'] ) ) {
				$ultima = $segnalazione;

				break;
			}
		}

		if ( null === $ultima ) {
			return 'nessuna';
		}

		$invii = conformita_core_voci_registro(
			array(
				'sezione'     => SEZIONE,
				'contenuto'   => $voce,
				'azione'      => self::AZIONE_INVIO,
				'riferimento' => (int) $ultima['id'],
				'ordine'      => 'decrescente',
				'per_pagina'  => 1,
			)
		);

		if ( is_wp_error( $invii ) || '' !== $wpdb->last_error ) {
			return 'illeggibile';
		}

		$esito = $invii[0]['dettagli']['esito'] ?? null;

		return in_array( $esito, self::ESITI, true ) ? $esito : 'senza_esito';
	}

	/**
	 * L'avviso per chi amministra la sezione, in HTML; vuoto se non c'e niente da dire.
	 *
	 * @return string
	 */
	public static function avviso(): string {
		if ( ! current_user_can( Permessi::AMMINISTRAZIONE ) ) {
			return '';
		}

		$elenco = self::elenco();

		if ( is_wp_error( $elenco ) ) {
			return '<div class="notice notice-error trasparenza-segnalazioni trasparenza-segnalazioni-illeggibili"><p>' . esc_html__( 'Le segnalazioni al responsabile della trasparenza non si sono potute leggere dalla banca dati: non si sa se ci sono dati difformi. Ricaricare la schermata; se l\'avviso torna, serve un controllo della banca dati.', 'trasparenza-pa' ) . '</p></div>';
		}

		if ( array() === $elenco ) {
			return '';
		}

		$righe         = '';
		$senza_persona = false;

		foreach ( array_slice( $elenco, 0, self::ELENCO_MASSIMO ) as $riga ) {
			$titolo = get_the_title( $riga['voce'] );
			$nome   = '' === $riga['stato'] ? __( 'stato non leggibile', 'trasparenza-pa' ) : StatoDato::nome( $riga['stato'] );

			$senza_persona = $senza_persona || self::SENZA_INDIRIZZO === $riga['posta'];

			$righe .= sprintf(
				'<li class="trasparenza-segnalazione trasparenza-posta-%1$s"><a href="%2$s">%3$s</a>: %4$s. %5$s</li>',
				esc_attr( $riga['posta'] ),
				esc_url( admin_url( 'post.php?post=' . $riga['voce'] . '&action=edit' ) ),
				esc_html( '' === $titolo ? __( '(senza titolo)', 'trasparenza-pa' ) : $titolo ),
				esc_html( $nome ),
				esc_html( self::posta_a_parole( $riga['posta'] ) )
			);
		}

		$html = '<div class="notice notice-warning trasparenza-segnalazioni"><p>' . esc_html(
			sprintf(
				/* translators: %d: numero di voci. */
				_n( '%d voce ha un dato segnalato al responsabile della trasparenza come pubblicabile provvisoriamente o non pubblicabile.', '%d voci hanno un dato segnalato al responsabile della trasparenza come pubblicabile provvisoriamente o non pubblicabile.', count( $elenco ), 'trasparenza-pa' ),
				count( $elenco )
			)
		) . '</p><ul>' . $righe . '</ul>';

		if ( $senza_persona ) {
			$html .= '<p><a href="' . esc_url( admin_url( 'admin.php?page=' . SchermataResponsabile::PAGINA ) ) . '">' . esc_html__( 'Indicare il responsabile della trasparenza, così le prossime segnalazioni gli arrivano per posta.', 'trasparenza-pa' ) . '</a></p>';
		}

		return $html . '</div>';
	}

	/**
	 * L'esito della posta detto in breve, per l'elenco.
	 *
	 * @param string $posta Esito.
	 * @return string
	 */
	private static function posta_a_parole( string $posta ): string {
		switch ( $posta ) {
			case self::CONSEGNATA:
				return __( 'Posta consegnata al server di posta.', 'trasparenza-pa' );
			case self::NON_CONSEGNATA:
				return __( 'Posta non consegnata al server di posta.', 'trasparenza-pa' );
			case self::SENZA_INDIRIZZO:
				return __( 'Posta non partita: responsabile senza indirizzo.', 'trasparenza-pa' );
			case self::INDIRIZZO_ILLEGGIBILE:
				return __( 'Posta non partita: dati del responsabile illeggibili.', 'trasparenza-pa' );
			case 'senza_esito':
				return __( 'Esito della posta non registrato.', 'trasparenza-pa' );
			case 'nessuna':
				return __( 'Nessuna segnalazione registrata per lo stato di adesso.', 'trasparenza-pa' );
			default:
				return __( 'Segnalazione non leggibile dalla banca dati.', 'trasparenza-pa' );
		}
	}

	/**
	 * Mostra l'avviso sulla bacheca e nell'elenco delle voci.
	 */
	public static function mostra_avviso(): void {
		$schermata = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		if ( null === $schermata || ! in_array( $schermata->id, array( 'dashboard', 'edit-' . TIPO_VOCE ), true ) ) {
			return;
		}

		echo self::avviso(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- costruito con escaping in avviso().
	}
}
