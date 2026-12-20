<?php
/**
 * Lo stato del dato compilato sul modulo: bozza, validato, provvisorio, non pubblicabile.
 *
 * Righe di collaudo T-177..T-181.
 *
 * @package TrasparenzaPa
 */

declare( strict_types = 1 );

namespace TrasparenzaPa;

use WP_Error;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Stato del dato di una voce, deciso da chi ha il permesso di validare.
 *
 * I quattro stati seguono le istruzioni operative dell'Allegato 4 alla delibera
 * ANAC 495/2024: il responsabile della validazione dice se il dato e
 * pubblicabile, pubblicabile provvisoriamente, o non pubblicabile.
 *
 * Lo stato vale per il dato e per la versione dello schema da cui e nato:
 * porta con se l'impronta dell'uno e il codice dell'altra, e se uno dei due
 * cambia lo stato letto torna bozza, per qualunque strada sia cambiato. Il
 * salvataggio dal modulo che cambia un dato non in bozza scrive prima il
 * ritorno nel registro (in `SchedaVoce`).
 *
 * Le regole delle altre schermate della sezione: nonce legato alla voce,
 * permesso dedicato, partenza mostrata all'apertura per riconoscere un cambio
 * fatto da altri, un salvataggio alla volta, prima il registro poi il dato, e
 * il dato riletto. Una lettura fallita non vale mai come bozza.
 */
final class StatoDato {

	const BOZZA            = 'bozza';
	const VALIDATO         = 'validato';
	const PROVVISORIO      = 'provvisorio';
	const NON_PUBBLICABILE = 'non_pubblicabile';

	/**
	 * Tutti gli stati, nell'ordine in cui si mostrano.
	 */
	const STATI = array( self::BOZZA, self::VALIDATO, self::PROVVISORIO, self::NON_PUBBLICABILE );

	/**
	 * Stati che chiedono un dato conforme allo schema.
	 */
	const CONFORMI = array( self::VALIDATO, self::PROVVISORIO );

	/**
	 * Stati che chiedono un motivo.
	 */
	const CON_MOTIVO = array( self::PROVVISORIO, self::NON_PUBBLICABILE );

	/**
	 * Metadato con lo stato, in JSON: stato, motivo, impronta del dato, versione dello schema.
	 */
	const META = '_trasparenza_pa_stato_dato';

	/**
	 * Campo del modulo con lo stato scelto.
	 */
	const CAMPO = 'trasparenza_pa_stato_dato';

	/**
	 * Campo del modulo con il motivo.
	 */
	const CAMPO_MOTIVO = 'trasparenza_pa_stato_motivo';

	/**
	 * Campo nascosto con la firma dello stato mostrato all'apertura.
	 */
	const CAMPO_PARTENZA = 'trasparenza_pa_stato_partenza';

	/**
	 * Campo nascosto con lo stato mostrato all'apertura.
	 */
	const CAMPO_MOSTRATO = 'trasparenza_pa_stato_mostrato';

	/**
	 * Campo nascosto con il motivo mostrato all'apertura.
	 */
	const CAMPO_MOTIVO_MOSTRATO = 'trasparenza_pa_stato_motivo_mostrato';

	/**
	 * Campo del nonce.
	 */
	const CAMPO_NONCE = 'trasparenza_pa_nonce_stato';

	/**
	 * Nome dell'operazione nel registro delle modifiche.
	 */
	const AZIONE_REGISTRO = 'stato_dato';

	/**
	 * Lunghezza massima del motivo, in caratteri.
	 */
	const MOTIVO_MASSIMO = 500;

	/**
	 * Colonna nell'elenco delle voci.
	 */
	const COLONNA = 'trasparenza_stato_dato';

	/**
	 * Prefisso del dato temporaneo che porta l'esito alla schermata; seguono utente e voce.
	 */
	const ESITO = 'trasparenza_pa_esito_stato_';

	/**
	 * Identificativo del riquadro.
	 */
	const ID_RIQUADRO = 'trasparenza-pa-stato-dato';

	/**
	 * Aggancia riquadro, salvataggio, esito e colonna.
	 */
	public static function aggancia(): void {
		add_action( 'add_meta_boxes_' . TIPO_VOCE, array( self::class, 'aggiungi_riquadro' ) );
		add_action( 'save_post_' . TIPO_VOCE, array( self::class, 'da_save_post' ), 20, 2 );
		add_action( 'admin_notices', array( self::class, 'mostra_esito' ) );
		add_filter( 'manage_' . TIPO_VOCE . '_posts_columns', array( self::class, 'colonne' ) );
		add_action( 'manage_' . TIPO_VOCE . '_posts_custom_column', array( self::class, 'cella' ), 10, 2 );
	}

	/**
	 * Azione del nonce, legata alla voce.
	 *
	 * @param int $voce Voce.
	 * @return string
	 */
	public static function azione_nonce( int $voce ): string {
		return 'trasparenza_pa_stato_dato_' . $voce;
	}

	/**
	 * Il nome dello stato, detto a parole.
	 *
	 * @param string $stato Stato.
	 * @return string
	 */
	public static function nome( string $stato ): string {
		switch ( $stato ) {
			case self::VALIDATO:
				return __( 'Validato', 'trasparenza-pa' );
			case self::PROVVISORIO:
				return __( 'Pubblicabile provvisoriamente', 'trasparenza-pa' );
			case self::NON_PUBBLICABILE:
				return __( 'Non pubblicabile', 'trasparenza-pa' );
			default:
				return __( 'Bozza', 'trasparenza-pa' );
		}
	}

	/**
	 * Lo stato del dato attuale della voce, letto dalla banca dati.
	 *
	 * Uno stato conservato che non si capisce, o nato da un altro dato o da
	 * un'altra versione dello schema, vale bozza. Una lettura fallita, o un
	 * valore registrato piu volte, e un errore: non si sa quale sia lo stato.
	 * La firma riassume quello che la schermata mostra, per riconoscere un
	 * cambio fatto da altri dopo l'apertura.
	 *
	 * @param int $voce Voce.
	 * @return array{stato: string, motivo: string, firma: string}|WP_Error
	 */
	public static function stato( int $voce ) {
		$letti = array();

		foreach ( array( self::META, SchedaVoce::META_DATO, SchedaVoce::META_VERSIONE ) as $chiave ) {
			$valore = self::unico( $voce, $chiave );

			if ( is_wp_error( $valore ) ) {
				return $valore;
			}

			$letti[ $chiave ] = $valore;
		}

		$impronta   = SchedaVoce::impronta( $letti[ SchedaVoce::META_DATO ] );
		$versione   = $letti[ SchedaVoce::META_VERSIONE ];
		$stato      = self::BOZZA;
		$motivo     = '';
		$conservato = json_decode( $letti[ self::META ], true );

		if (
			is_array( $conservato )
			&& in_array( $conservato['stato'] ?? null, self::STATI, true )
			&& is_string( $conservato['impronta'] ?? null ) && hash_equals( $impronta, $conservato['impronta'] )
			&& ( $conservato['versione'] ?? null ) === $versione
		) {
			$stato  = $conservato['stato'];
			$motivo = is_string( $conservato['motivo'] ?? null ) ? $conservato['motivo'] : '';
		}

		return array(
			'stato'  => $stato,
			'motivo' => $motivo,
			'firma'  => self::firma( $stato, $motivo, $impronta, $versione ),
		);
	}

	/**
	 * La firma di uno stato: riassume stato, motivo, dato e versione dello schema.
	 *
	 * @param string $stato    Stato.
	 * @param string $motivo   Motivo.
	 * @param string $impronta Impronta del dato.
	 * @param string $versione Versione dello schema.
	 * @return string
	 */
	public static function firma( string $stato, string $motivo, string $impronta, string $versione ): string {
		return hash( 'sha256', (string) wp_json_encode( array( $stato, $motivo, $impronta, $versione ) ) );
	}

	/**
	 * Aggancio a `save_post`: applica la scelta se la richiesta viene dal riquadro.
	 *
	 * @param int     $id   Voce.
	 * @param WP_Post $voce Voce.
	 */
	public static function da_save_post( int $id, WP_Post $voce ): void {
		unset( $voce );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- il nonce lo verifica applica(), prima di leggere qualunque altro campo.
		if ( ! isset( $_POST[ self::CAMPO_NONCE ] ) || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $id ) || wp_is_post_autosave( $id ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- come sopra.
		$esito = self::applica( $id, wp_unslash( $_POST ) );

		if ( 'invariato' !== $esito['codice'] ) {
			set_transient( self::chiave_esito( $id ), $esito, MINUTE_IN_SECONDS );
		}
	}

	/**
	 * Chiave del dato temporaneo dell'esito, per l'utente corrente e una voce.
	 *
	 * @param int $voce Voce.
	 * @return string
	 */
	public static function chiave_esito( int $voce ): string {
		return self::ESITO . get_current_user_id() . '_' . $voce;
	}

	/**
	 * Applica lo stato scelto a una voce.
	 *
	 * @param int                  $id        Voce.
	 * @param array<string, mixed> $richiesta Campi del modulo, gia senza barre inverse.
	 * @return array{codice: string, messaggio: string}
	 */
	public static function applica( int $id, array $richiesta ): array {
		$nonce = $richiesta[ self::CAMPO_NONCE ] ?? '';

		if ( ! is_string( $nonce ) || ! wp_verify_nonce( $nonce, self::azione_nonce( $id ) ) ) {
			return self::esito( 'nonce', __( 'Stato del dato non salvato: la richiesta è scaduta o non viene da questa voce. Ricaricare la schermata e riprovare.', 'trasparenza-pa' ) );
		}

		$voce = get_post( $id );

		if ( ! $voce instanceof WP_Post || TIPO_VOCE !== $voce->post_type || ! current_user_can( 'edit_post', $id ) || ! current_user_can( RuoliRedazione::VALIDAZIONE ) ) {
			return self::esito( 'permesso', __( 'Stato del dato non salvato: cambiare lo stato spetta a chi ha il permesso di validare i dati.', 'trasparenza-pa' ) );
		}

		$scelto   = $richiesta[ self::CAMPO ] ?? null;
		$partenza = $richiesta[ self::CAMPO_PARTENZA ] ?? null;
		$motivo   = $richiesta[ self::CAMPO_MOTIVO ] ?? '';
		$mostrato = $richiesta[ self::CAMPO_MOSTRATO ] ?? null;
		$motivo_m = $richiesta[ self::CAMPO_MOTIVO_MOSTRATO ] ?? '';

		if ( ! is_string( $scelto ) || ! in_array( $scelto, self::STATI, true ) || ! is_string( $partenza ) || ! is_string( $motivo ) || ! is_string( $mostrato ) || ! is_string( $motivo_m ) ) {
			return self::esito( 'dati', __( 'Stato del dato non salvato: la richiesta non diceva in modo valido quale stato era scelto e quale era mostrato. Ricaricare la schermata e riprovare.', 'trasparenza-pa' ) );
		}

		$motivo = trim( sanitize_textarea_field( $motivo ) );

		/*
		 * Stato e motivo come li mostrava la schermata: chi ha salvato non ha
		 * chiesto un passaggio. Succede a ogni salvataggio della voce, anche
		 * quando chi valida corregge il dato e lo stato torna bozza da solo:
		 * quello non e un conflitto.
		 */
		if ( $scelto === $mostrato && trim( sanitize_textarea_field( $motivo_m ) ) === $motivo ) {
			return self::esito( 'invariato', '' );
		}

		if ( '' === $motivo && in_array( $scelto, self::CON_MOTIVO, true ) ) {
			return self::esito( 'motivo', __( 'Stato del dato non salvato: per un dato pubblicabile provvisoriamente o non pubblicabile serve il motivo, che resta nel registro.', 'trasparenza-pa' ) );
		}

		if ( mb_strlen( $motivo, 'UTF-8' ) > self::MOTIVO_MASSIMO ) {
			/* translators: %d: numero massimo di caratteri. */
			return self::esito( 'motivo', sprintf( __( 'Stato del dato non salvato: il motivo supera i %d caratteri.', 'trasparenza-pa' ), self::MOTIVO_MASSIMO ) );
		}

		if ( ! Blocco::prendi() ) {
			return self::esito( 'occupato', __( 'Stato del dato non salvato: un altro salvataggio della sezione è in corso. Riprovare fra qualche secondo.', 'trasparenza-pa' ) );
		}

		try {
			$esito = self::scrivi( $id, $scelto, $motivo, $partenza );
		} finally {
			Blocco::rilascia();
		}

		// La posta parte fuori dal blocco: un server di posta lento non ferma gli altri salvataggi.
		if ( isset( $esito['segnalazione'] ) ) {
			$posta = SegnalazioneResponsabile::invia( $id, (int) $esito['segnalazione'], $scelto, $motivo, (string) $esito['versione'] );

			unset( $esito['segnalazione'], $esito['versione'] );
			$esito['messaggio'] .= ' ' . $posta;
		}

		return $esito;
	}

	/**
	 * Registra e scrive lo stato, con il blocco gia preso.
	 *
	 * @param int    $id       Voce.
	 * @param string $scelto   Stato scelto, gia controllato.
	 * @param string $motivo   Motivo, gia ripulito.
	 * @param string $partenza Firma dello stato mostrato all'apertura.
	 * @return array{codice: string, messaggio: string, segnalazione?: int, versione?: string}
	 */
	private static function scrivi( int $id, string $scelto, string $motivo, string $partenza ): array {
		$attuale = self::stato( $id );

		if ( is_wp_error( $attuale ) ) {
			return self::lettura_fallita();
		}

		if ( $attuale['stato'] === $scelto && $attuale['motivo'] === $motivo ) {
			return self::esito( 'invariato', '' );
		}

		if ( ! hash_equals( $attuale['firma'], $partenza ) ) {
			return self::esito( 'conflitto', __( 'Stato del dato non salvato: dopo l\'apertura di questa schermata il dato o il suo stato sono cambiati. Ricaricare la schermata, che mostra quelli attuali, e riprovare.', 'trasparenza-pa' ) );
		}

		$testo    = self::unico( $id, SchedaVoce::META_DATO );
		$versione = self::unico( $id, SchedaVoce::META_VERSIONE );

		if ( is_wp_error( $testo ) || is_wp_error( $versione ) ) {
			return self::lettura_fallita();
		}

		$impronta  = SchedaVoce::impronta( $testo );
		$preparata = null;

		if ( in_array( $scelto, self::CONFORMI, true ) ) {
			$conforme = self::conforme( $id, $testo, $impronta );

			if ( is_wp_error( $conforme ) ) {
				return self::lettura_fallita();
			}

			if ( ! $conforme ) {
				return self::esito( 'difforme', __( 'Stato del dato non salvato: un dato validato o pubblicabile provvisoriamente deve rispettare lo schema, e questo dato non lo rispetta o non è ancora stato controllato. Correggerlo e salvarlo, poi riprovare.', 'trasparenza-pa' ) );
			}

			// La versione che si pubblica si conserva: prima si controlla che il suo nome non sia gia usato.
			$obbligo = self::unico( $id, SchedaVoce::META_OBBLIGO );

			if ( is_wp_error( $obbligo ) ) {
				return self::lettura_fallita();
			}

			$preparata = FilePubblici::prepara( $id, $obbligo, $versione, $testo );

			if ( is_wp_error( $preparata ) && 'trasparenza_nome_doppio' === $preparata->get_error_code() ) {
				/* translators: %s: motivo. */
				return self::esito( 'nome', sprintf( __( 'Stato del dato non salvato: %s', 'trasparenza-pa' ), $preparata->get_error_message() ) );
			}

			if ( is_wp_error( $preparata ) ) {
				return self::lettura_fallita();
			}
		}

		$dettagli   = array(
			'prima'    => $attuale['stato'],
			'dopo'     => $scelto,
			'motivo'   => $motivo,
			'versione' => $versione,
			// La firma dello stato che nasce: la data di aggiornamento del dato pubblicato si cerca con questa.
			'firma'    => self::firma( $scelto, $motivo, $impronta, $versione ),
		);
		$sostituita = $preparata['sostituita'] ?? null;

		if ( null !== $sostituita ) {
			// La versione di oggi che la correzione sostituisce: nel registro restano le sue date, mai il contenuto.
			$dettagli['sostituita']          = $sostituita['id'];
			$dettagli['sostituita_versione'] = $sostituita['versione'];
			$dettagli['sostituita_prima']    = $sostituita['prima'];
			$dettagli['sostituita_ultima']   = $sostituita['ultima'];
			$dettagli['sostituita_impronta'] = $sostituita['impronta'];
		}

		$traccia = conformita_core_registra_voce(
			array(
				'sezione'   => SEZIONE,
				'contenuto' => $id,
				'azione'    => self::AZIONE_REGISTRO,
				'dettagli'  => $dettagli,
			)
		);

		if ( is_wp_error( $traccia ) ) {
			return self::esito(
				'registro',
				/* translators: %s: motivo riportato dal registro. */
				sprintf( __( 'Stato del dato non salvato: il registro delle modifiche non ha accettato il cambio, e un cambio senza traccia nel registro non si fa. Motivo: %s', 'trasparenza-pa' ), $traccia->get_error_message() )
			);
		}

		$segnalazione = null;

		if ( in_array( $scelto, self::CON_MOTIVO, true ) ) {
			$segnalazione = SegnalazioneResponsabile::registra( $id, (int) $traccia, $scelto, $motivo, $versione, self::firma( $scelto, $motivo, $impronta, $versione ) );

			if ( is_wp_error( $segnalazione ) ) {
				return self::esito(
					'registro',
					/* translators: %s: motivo riportato dal registro. */
					sprintf( __( 'Stato del dato non salvato: il registro delle modifiche non ha accettato la segnalazione al responsabile della trasparenza, e un dato difforme senza segnalazione registrata non si ammette. Il registro contiene un cambio che non è avvenuto. Motivo: %s', 'trasparenza-pa' ), $segnalazione->get_error_message() )
				);
			}
		}

		$copia = null;

		if ( isset( $preparata['copia'] ) ) {
			$copia = Copie::aggiungi(
				array_merge(
					$preparata['copia'],
					array(
						'stato' => $scelto,
						'firma' => self::firma( $scelto, $motivo, $impronta, $versione ),
					)
				)
			);

			if ( is_wp_error( $copia ) ) {
				return self::esito( 'copia', __( 'Stato del dato non salvato: la copia del dato da conservare fra le versioni pubblicate non si è potuta scrivere, e una versione pubblicata senza copia si perderebbe al prossimo aggiornamento. Il registro delle modifiche contiene un cambio che non è avvenuto. Riprovare fra qualche minuto.', 'trasparenza-pa' ) );
			}
		}

		$valore = (string) wp_json_encode(
			array(
				'stato'    => $scelto,
				'motivo'   => $motivo,
				'impronta' => $impronta,
				'versione' => $versione,
			),
			JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
		);

		update_post_meta( $id, self::META, wp_slash( $valore ) );

		if ( Metadato::leggi( $id, self::META ) !== array( $valore ) ) {
			// La copia di un passaggio non avvenuto non deve uscire come versione pubblicata.
			if ( is_int( $copia ) ) {
				Copie::togli( $copia );
			}

			return self::esito( 'scrittura', __( 'Lo stato del dato non si è potuto scrivere: resta quello di prima. Il registro delle modifiche contiene un cambio che non è avvenuto.', 'trasparenza-pa' ) );
		}

		$avvisi = $preparata['avvisi'] ?? array();

		if ( null !== $sostituita ) {
			$avvisi[] = Copie::togli( $sostituita['id'] )
				? __( 'La versione validata oggi con lo stesso nome è stata sostituita da questa.', 'trasparenza-pa' )
				: __( 'Attenzione: la versione validata oggi con lo stesso nome non si è potuta togliere, e finché resta il nome con le date non porta a nessuno dei due file. Ritirarla da "Versioni pubblicate".', 'trasparenza-pa' );
		}

		$esito = self::esito( 'salvato', trim( __( 'Stato del dato salvato.', 'trasparenza-pa' ) . ' ' . implode( ' ', $avvisi ) ) );

		if ( null !== $segnalazione ) {
			$esito['segnalazione'] = $segnalazione;
			$esito['versione']     = $versione;
		}

		return $esito;
	}

	/**
	 * Se il dato attuale e stato controllato e rispetta lo schema.
	 *
	 * @param int    $id       Voce.
	 * @param string $testo    Dato attuale.
	 * @param string $impronta Impronta del dato attuale.
	 * @return bool|WP_Error
	 */
	private static function conforme( int $id, string $testo, string $impronta ) {
		$esito = self::unico( $id, SchedaVoce::META_ESITO );

		if ( is_wp_error( $esito ) ) {
			return $esito;
		}

		if ( '' === $testo || '' === $esito ) {
			return false;
		}

		$esito = maybe_unserialize( $esito );

		return is_array( $esito )
			&& is_string( $esito['impronta'] ?? null )
			&& hash_equals( $impronta, $esito['impronta'] )
			&& true === ( $esito['conforme'] ?? null );
	}

	/**
	 * Aggiunge il riquadro alla schermata della voce.
	 */
	public static function aggiungi_riquadro(): void {
		add_meta_box( self::ID_RIQUADRO, __( 'Stato del dato', 'trasparenza-pa' ), array( self::class, 'disegna' ), TIPO_VOCE, 'side', 'high' );
	}

	/**
	 * Stampa il riquadro.
	 *
	 * @param WP_Post $voce Voce.
	 */
	public static function disegna( WP_Post $voce ): void {
		echo self::riquadro( $voce ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- costruito con escaping in riquadro().
	}

	/**
	 * Il riquadro come testo: lo stato a chi modifica la voce, i passaggi a chi valida.
	 *
	 * @param WP_Post $voce Voce.
	 * @return string
	 */
	public static function riquadro( WP_Post $voce ): string {
		$attuale = self::stato( $voce->ID );

		if ( is_wp_error( $attuale ) ) {
			return '<div class="notice notice-error inline trasparenza-stato-illeggibile"><p>' . esc_html__( 'Lo stato del dato non si è potuto leggere dalla banca dati, o è registrato più volte: non si mostra e non si cambia da qui. Ricaricare la schermata; se l\'avviso torna, serve un controllo della banca dati.', 'trasparenza-pa' ) . '</p></div>';
		}

		$html = '<p class="trasparenza-stato-dato">' . esc_html( self::nome( $attuale['stato'] ) ) . '</p>';

		if ( '' !== $attuale['motivo'] ) {
			$html .= '<p class="trasparenza-stato-motivo">' . esc_html( $attuale['motivo'] ) . '</p>';
		}

		if ( ! current_user_can( RuoliRedazione::VALIDAZIONE ) || ! current_user_can( 'edit_post', $voce->ID ) ) {
			return $html;
		}

		$opzioni = '';

		foreach ( self::STATI as $stato ) {
			$opzioni .= '<option value="' . esc_attr( $stato ) . '"' . selected( $attuale['stato'], $stato, false ) . '>' . esc_html( self::nome( $stato ) ) . '</option>';
		}

		$html .= wp_nonce_field( self::azione_nonce( $voce->ID ), self::CAMPO_NONCE, false, false );
		$html .= '<input type="hidden" name="' . esc_attr( self::CAMPO_PARTENZA ) . '" value="' . esc_attr( $attuale['firma'] ) . '">';
		$html .= '<input type="hidden" name="' . esc_attr( self::CAMPO_MOSTRATO ) . '" value="' . esc_attr( $attuale['stato'] ) . '">';
		$html .= '<input type="hidden" name="' . esc_attr( self::CAMPO_MOTIVO_MOSTRATO ) . '" value="' . esc_attr( $attuale['motivo'] ) . '">';
		$html .= '<p><label for="trasparenza-pa-stato-scelta">' . esc_html__( 'Cambia lo stato', 'trasparenza-pa' ) . '</label><br><select id="trasparenza-pa-stato-scelta" name="' . esc_attr( self::CAMPO ) . '" class="widefat">' . $opzioni . '</select></p>';
		$html .= '<p><label for="trasparenza-pa-stato-motivo">' . esc_html__( 'Motivo', 'trasparenza-pa' ) . '</label><br><textarea id="trasparenza-pa-stato-motivo" name="' . esc_attr( self::CAMPO_MOTIVO ) . '" class="widefat" rows="3" maxlength="' . esc_attr( (string) self::MOTIVO_MASSIMO ) . '">' . esc_textarea( $attuale['motivo'] ) . '</textarea></p>';
		$html .= '<p class="description">' . esc_html__( 'Il motivo serve per un dato pubblicabile provvisoriamente o non pubblicabile. Validato e pubblicabile provvisoriamente chiedono un dato che rispetta lo schema. Se il dato cambia, lo stato torna bozza. Negli stati di difformità il motivo arriva per posta al responsabile della trasparenza: non scriverci dati personali. Prima di validare, controllare i dati personali del dato: un dato validato o pubblicabile provvisoriamente si può pubblicare così com\'è.', 'trasparenza-pa' ) . '</p>';

		return $html;
	}

	/**
	 * Aggiunge la colonna dello stato all'elenco delle voci.
	 *
	 * @param array<string, string> $colonne Colonne.
	 * @return array<string, string>
	 */
	public static function colonne( $colonne ): array {
		$colonne = is_array( $colonne ) ? $colonne : array();

		$colonne[ self::COLONNA ] = __( 'Stato del dato', 'trasparenza-pa' );

		return $colonne;
	}

	/**
	 * Stampa la cella dello stato.
	 *
	 * @param string $colonna Colonna.
	 * @param int    $voce    Voce.
	 */
	public static function cella( $colonna, $voce ): void {
		if ( self::COLONNA !== $colonna ) {
			return;
		}

		$attuale = self::stato( (int) $voce );

		echo esc_html( is_wp_error( $attuale ) ? __( 'Non leggibile', 'trasparenza-pa' ) : self::nome( $attuale['stato'] ) );
	}

	/**
	 * Mostra l'esito una volta, a chi ha salvato, sulla schermata di quella voce.
	 */
	public static function mostra_esito(): void {
		$schermata = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$voce      = get_post();

		if ( null === $schermata || 'post' !== $schermata->base || TIPO_VOCE !== $schermata->post_type || ! $voce instanceof WP_Post || TIPO_VOCE !== $voce->post_type ) {
			return;
		}

		$chiave = self::chiave_esito( $voce->ID );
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
	 * Il valore di un metadato letto dalla banca dati: vuoto se manca, errore se la lettura fallisce o i valori sono piu di uno.
	 *
	 * @param int    $voce   Voce.
	 * @param string $chiave Chiave del metadato.
	 * @return string|WP_Error
	 */
	private static function unico( int $voce, string $chiave ) {
		$valori = Metadato::leggi( $voce, $chiave );

		if ( is_wp_error( $valori ) ) {
			return $valori;
		}

		if ( count( $valori ) > 1 ) {
			/* translators: %s: chiave del metadato. */
			return new WP_Error( 'trasparenza_dato_doppio', sprintf( __( 'Il dato %s è registrato più volte.', 'trasparenza-pa' ), $chiave ) );
		}

		return array() === $valori ? '' : $valori[0];
	}

	/**
	 * L'esito di una lettura fallita.
	 *
	 * @return array{codice: string, messaggio: string}
	 */
	private static function lettura_fallita(): array {
		return self::esito( 'lettura', __( 'Stato del dato non salvato: lo stato o il dato attuali non si sono potuti leggere dalla banca dati, e senza conoscerli il registro direbbe cambiato quello che non lo è. Riprovare fra qualche minuto.', 'trasparenza-pa' ) );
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
