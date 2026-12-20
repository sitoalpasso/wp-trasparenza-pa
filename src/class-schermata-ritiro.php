<?php
/**
 * La schermata delle versioni pubblicate, da cui chi valida ne ritira una con un motivo.
 *
 * Righe di collaudo T-201.
 *
 * @package TrasparenzaPa
 */

declare( strict_types = 1 );

namespace TrasparenzaPa;

use WP_Error;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Ritiro di una versione: la copia si cancella davvero, il registro tiene la traccia.
 *
 * Serve quando una versione gia pubblicata conteneva per errore, per
 * esempio, un dato personale: la minimizzazione chiede di togliere, non di
 * nascondere. Lo fa chi ha il permesso di validare e puo modificare la voce,
 * con un motivo obbligatorio. Nel registro restano voce, obbligo, versione
 * dello schema, date del nome, motivo, chi e quando; mai il contenuto. Le
 * regole delle altre schermate: nonce legato alla copia, un salvataggio alla
 * volta, prima il registro poi la cancellazione, cancellazione verificata.
 */
final class SchermataRitiro {

	/**
	 * Identificativo della schermata.
	 */
	const PAGINA = 'trasparenza-pa-versioni';

	/**
	 * Azione del modulo.
	 */
	const AZIONE = 'trasparenza_pa_ritiro';

	/**
	 * Campo con la copia.
	 */
	const CAMPO_COPIA = 'copia';

	/**
	 * Campo con il motivo.
	 */
	const CAMPO_MOTIVO = 'motivo';

	/**
	 * Nome dell'operazione nel registro delle modifiche.
	 */
	const AZIONE_REGISTRO = 'ritiro_versione';

	/**
	 * Prefisso del dato temporaneo che porta l'esito alla schermata.
	 */
	const ESITO = 'trasparenza_pa_esito_ritiro_';

	/**
	 * Aggancia schermata, modulo e riquadro della voce.
	 */
	public static function aggancia(): void {
		add_action( 'admin_menu', array( self::class, 'da_admin_menu' ), 11 );
		add_action( 'admin_post_' . self::AZIONE, array( self::class, 'da_admin_post' ) );
		add_action( 'add_meta_boxes_' . TIPO_VOCE, array( self::class, 'aggiungi_riquadro' ) );
	}

	/**
	 * Azione del nonce, legata alla copia.
	 *
	 * @param int $copia Copia.
	 * @return string
	 */
	public static function azione_nonce( int $copia ): string {
		return self::AZIONE . '_' . $copia;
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
			__( 'Versioni pubblicate', 'trasparenza-pa' ),
			__( 'Versioni pubblicate', 'trasparenza-pa' ),
			RuoliRedazione::VALIDAZIONE,
			self::PAGINA,
			array( self::class, 'mostra' )
		);
	}

	/**
	 * Risposta al modulo.
	 */
	public static function da_admin_post(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- il nonce lo verifica ritira(), prima di agire.
		$esito = self::ritira( wp_unslash( $_POST ) );

		if ( in_array( $esito['codice'], array( 'permesso', 'nonce' ), true ) ) {
			wp_die( esc_html( $esito['messaggio'] ), '', array( 'response' => 403 ) );
		}

		set_transient( self::ESITO . get_current_user_id(), $esito, MINUTE_IN_SECONDS );

		wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGINA ) );
		exit;
	}

	/**
	 * Ritira una versione.
	 *
	 * @param array<string, mixed> $richiesta Campi del modulo, gia senza barre inverse.
	 * @return array{codice: string, messaggio: string}
	 */
	public static function ritira( array $richiesta ): array {
		if ( ! current_user_can( RuoliRedazione::VALIDAZIONE ) ) {
			return self::esito( 'permesso', __( 'Ritirare una versione pubblicata spetta a chi ha il permesso di validare i dati.', 'trasparenza-pa' ) );
		}

		$copia = $richiesta[ self::CAMPO_COPIA ] ?? '';
		$nonce = $richiesta['_wpnonce'] ?? '';

		if ( ! is_string( $copia ) || 1 !== preg_match( '/\A[1-9][0-9]{0,18}\z/', $copia ) || ! is_string( $nonce ) || ! wp_verify_nonce( $nonce, self::azione_nonce( (int) $copia ) ) ) {
			return self::esito( 'nonce', __( 'La richiesta è scaduta o non viene da questa schermata: niente ritirato. Ricaricare la schermata e riprovare.', 'trasparenza-pa' ) );
		}

		$motivo = $richiesta[ self::CAMPO_MOTIVO ] ?? '';
		$motivo = is_string( $motivo ) ? trim( sanitize_textarea_field( $motivo ) ) : '';

		if ( '' === $motivo ) {
			return self::esito( 'motivo', __( 'Niente ritirato: serve il motivo, che resta nel registro delle modifiche.', 'trasparenza-pa' ) );
		}

		if ( mb_strlen( $motivo, 'UTF-8' ) > StatoDato::MOTIVO_MASSIMO ) {
			/* translators: %d: numero massimo di caratteri. */
			return self::esito( 'motivo', sprintf( __( 'Niente ritirato: il motivo supera i %d caratteri.', 'trasparenza-pa' ), StatoDato::MOTIVO_MASSIMO ) );
		}

		if ( ! Blocco::prendi() ) {
			return self::esito( 'occupato', __( 'Niente ritirato: un altro salvataggio della sezione è in corso. Riprovare fra qualche secondo.', 'trasparenza-pa' ) );
		}

		try {
			return self::scrivi( (int) $copia, $motivo );
		} finally {
			Blocco::rilascia();
		}
	}

	/**
	 * Registra il ritiro e cancella la copia, con il blocco gia preso.
	 *
	 * @param int    $id     Copia.
	 * @param string $motivo Motivo, gia ripulito.
	 * @return array{codice: string, messaggio: string}
	 */
	private static function scrivi( int $id, string $motivo ): array {
		$copia = Copie::una( $id );

		if ( is_wp_error( $copia ) ) {
			return self::esito( 'lettura', __( 'Niente ritirato: la versione non si è potuta leggere dalla banca dati. Riprovare fra qualche minuto.', 'trasparenza-pa' ) );
		}

		if ( null === $copia ) {
			return self::esito( 'mancante', __( 'Niente ritirato: la versione non c\'è più, forse l\'ha già ritirata qualcun altro.', 'trasparenza-pa' ) );
		}

		// La versione pubblicata adesso resterebbe servita dal dato della voce: prima si toglie quello.
		$adesso = self::di_adesso( $copia );

		if ( is_wp_error( $adesso ) ) {
			return self::esito( 'lettura', __( 'Niente ritirato: il dato di adesso della voce non si è potuto leggere dalla banca dati. Riprovare fra qualche minuto.', 'trasparenza-pa' ) );
		}

		if ( $adesso ) {
			return self::esito( 'adesso', __( 'Niente ritirato: questa è la versione pubblicata adesso. Rimettere il dato in bozza o correggerlo, poi ritirare questa versione.', 'trasparenza-pa' ) );
		}

		if ( ! current_user_can( 'edit_post', $copia['voce'] ) ) {
			return self::esito( 'permesso', __( 'Ritirare una versione spetta a chi può modificare la sua voce e ha il permesso di validare i dati.', 'trasparenza-pa' ) );
		}

		$traccia = conformita_core_registra_voce(
			array(
				'sezione'   => SEZIONE,
				'contenuto' => $copia['voce'],
				'azione'    => self::AZIONE_REGISTRO,
				'dettagli'  => array(
					'copia'    => $copia['id'],
					'obbligo'  => $copia['obbligo'],
					'versione' => $copia['versione'],
					'prima'    => $copia['prima'],
					'ultima'   => $copia['ultima'],
					'motivo'   => $motivo,
				),
			)
		);

		if ( is_wp_error( $traccia ) ) {
			return self::esito(
				'registro',
				/* translators: %s: motivo riportato dal registro. */
				sprintf( __( 'Niente ritirato: il registro delle modifiche non ha accettato il ritiro, e un ritiro senza traccia nel registro non si fa. Motivo: %s', 'trasparenza-pa' ), $traccia->get_error_message() )
			);
		}

		if ( ! Copie::togli( $id ) ) {
			return self::esito( 'scrittura', __( 'La versione non si è potuta cancellare: resta pubblicata. Il registro delle modifiche contiene un ritiro che non è avvenuto. Riprovare fra qualche minuto.', 'trasparenza-pa' ) );
		}

		return self::esito( 'salvato', __( 'Versione ritirata: non si scarica più e non compare più nella pagina.', 'trasparenza-pa' ) );
	}

	/**
	 * Se una copia ha lo stesso contenuto del dato visibile adesso della sua voce.
	 *
	 * Lo stesso confronto con cui l'elenco dei file non la ripete.
	 *
	 * @param array<string, mixed> $copia Copia.
	 * @return bool|WP_Error
	 */
	private static function di_adesso( array $copia ) {
		$esame = DatiPubblici::esame( $copia['voce'] );

		if ( is_wp_error( $esame ) ) {
			return $esame;
		}

		return 'visibile' === $esame['codice'] && SchedaVoce::impronta( $esame['testo'] ) === $copia['impronta'] && $esame['versione'] === $copia['versione'];
	}

	/**
	 * Aggiunge alla voce il riquadro con le versioni conservate.
	 */
	public static function aggiungi_riquadro(): void {
		add_meta_box( 'trasparenza-pa-versioni', __( 'Versioni pubblicate', 'trasparenza-pa' ), array( self::class, 'disegna_riquadro' ), TIPO_VOCE, 'side', 'default' );
	}

	/**
	 * Stampa il riquadro della voce.
	 *
	 * @param WP_Post $voce Voce.
	 */
	public static function disegna_riquadro( WP_Post $voce ): void {
		$copie = Copie::della_voce( $voce->ID );

		if ( is_wp_error( $copie ) ) {
			echo '<p>' . esc_html( $copie->get_error_message() ) . '</p>';
			return;
		}

		/* translators: %d: numero di versioni. */
		echo '<p>' . esc_html( sprintf( _n( '%d versione conservata.', '%d versioni conservate.', count( $copie ), 'trasparenza-pa' ), count( $copie ) ) ) . '</p>';

		if ( array() !== $copie && current_user_can( RuoliRedazione::VALIDAZIONE ) ) {
			echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=' . self::PAGINA . '&voce=' . $voce->ID ) ) . '">' . esc_html__( 'Vedere o ritirare le versioni', 'trasparenza-pa' ) . '</a></p>';
		}
	}

	/**
	 * Disegna la schermata.
	 */
	public static function mostra(): void {
		echo self::schermata(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- costruita con escaping in schermata().
	}

	/**
	 * La schermata come testo.
	 *
	 * @return string
	 */
	public static function schermata(): string {
		if ( ! current_user_can( RuoliRedazione::VALIDAZIONE ) ) {
			return '<div class="wrap"><p>' . esc_html__( 'Ritirare una versione pubblicata spetta a chi ha il permesso di validare i dati.', 'trasparenza-pa' ) . '</p></div>';
		}

		$html   = '<div class="wrap"><h1>' . esc_html__( 'Versioni pubblicate', 'trasparenza-pa' ) . '</h1>';
		$chiave = self::ESITO . get_current_user_id();
		$esito  = get_transient( $chiave );

		if ( is_array( $esito ) && isset( $esito['codice'], $esito['messaggio'] ) ) {
			delete_transient( $chiave );

			$html .= '<div class="notice ' . ( 'salvato' === $esito['codice'] ? 'notice-success' : 'notice-error' ) . '"><p>' . esc_html( (string) $esito['messaggio'] ) . '</p></div>';
		}

		$html .= '<p>' . esc_html__( 'Ogni validazione conserva una copia del dato, che resta scaricabile come versione precedente finché la voce è pubblicata. Una versione si ritira solo se non deve restare pubblica, per esempio perché conteneva per errore un dato personale: la copia si cancella e nel registro restano il motivo, le date e chi l\'ha ritirata, mai il contenuto.', 'trasparenza-pa' ) . '</p>';

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- filtro di sola lettura.
		$filtro = isset( $_GET['voce'] ) ? absint( wp_unslash( $_GET['voce'] ) ) : 0;
		$voci   = 0 < $filtro ? array( $filtro ) : Copie::voci();

		if ( is_wp_error( $voci ) ) {
			return $html . self::guasto( $voci ) . '</div>';
		}

		foreach ( $voci as $voce ) {
			if ( ! current_user_can( 'edit_post', $voce ) ) {
				continue;
			}

			$copie = Copie::della_voce( $voce );

			if ( is_wp_error( $copie ) ) {
				return $html . self::guasto( $copie ) . '</div>';
			}

			if ( array() === $copie ) {
				continue;
			}

			$html .= '<h2>' . esc_html( get_the_title( $voce ) ) . '</h2><ul>';

			foreach ( $copie as $copia ) {
				if ( true === self::di_adesso( $copia ) ) {
					/* translators: 1: data di ultima modifica, 2: data di prima pubblicazione. */
					$html .= '<li><p>' . esc_html( sprintf( __( 'Versione del %1$s (prima pubblicazione %2$s): è quella pubblicata adesso. Per ritirarla, rimettere prima il dato in bozza o correggerlo.', 'trasparenza-pa' ), FilePubblici::giorno( $copia['ultima'] ), FilePubblici::giorno( $copia['prima'] ) ) ) . '</p></li>';
					continue;
				}

				$html .= '<li><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
				/* translators: 1: data di ultima modifica, 2: data di prima pubblicazione, 3: data e ora della validazione. */
				$html .= '<p>' . esc_html( sprintf( __( 'Versione del %1$s (prima pubblicazione %2$s), validata il %3$s', 'trasparenza-pa' ), FilePubblici::giorno( $copia['ultima'] ), FilePubblici::giorno( $copia['prima'] ), wp_date( 'd/m/Y H:i', $copia['istante'] ) ) ) . '</p>';
				$html .= '<input type="hidden" name="action" value="' . esc_attr( self::AZIONE ) . '">';
				$html .= '<input type="hidden" name="' . esc_attr( self::CAMPO_COPIA ) . '" value="' . esc_attr( (string) $copia['id'] ) . '">';
				$html .= wp_nonce_field( self::azione_nonce( $copia['id'] ), '_wpnonce', true, false );
				$html .= '<p><label for="trasparenza-pa-ritiro-' . esc_attr( (string) $copia['id'] ) . '">' . esc_html__( 'Motivo del ritiro', 'trasparenza-pa' ) . '</label><br><textarea id="trasparenza-pa-ritiro-' . esc_attr( (string) $copia['id'] ) . '" name="' . esc_attr( self::CAMPO_MOTIVO ) . '" rows="2" cols="60" maxlength="' . esc_attr( (string) StatoDato::MOTIVO_MASSIMO ) . '" required></textarea></p>';
				$html .= '<p class="description">' . esc_html__( 'Il motivo resta nel registro delle modifiche: non scriverci dati personali.', 'trasparenza-pa' ) . '</p>';
				$html .= get_submit_button( __( 'Ritira questa versione', 'trasparenza-pa' ), 'delete', 'submit', false );
				$html .= '</form></li>';
			}

			$html .= '</ul>';
		}

		return $html . '</div>';
	}

	/**
	 * L'avviso per una lettura delle copie fallita: nessun elenco, per non confonderla con "nessuna versione".
	 *
	 * @param WP_Error $errore Errore della lettura.
	 * @return string
	 */
	private static function guasto( WP_Error $errore ): string {
		return '<div class="notice notice-error trasparenza-pa-versioni-guasto" role="alert"><p>' . esc_html( $errore->get_error_message() ) . ' ' . esc_html__( 'L\'elenco non si mostra finché la lettura non riesce: riprovare più tardi.', 'trasparenza-pa' ) . '</p></div>';
	}

	/**
	 * Un esito, nella forma che la schermata legge.
	 *
	 * @param string $codice    Codice dell'esito.
	 * @param string $messaggio Messaggio per chi ha agito.
	 * @return array{codice: string, messaggio: string}
	 */
	private static function esito( string $codice, string $messaggio ): array {
		return array(
			'codice'    => $codice,
			'messaggio' => $messaggio,
		);
	}
}
