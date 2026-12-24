<?php
/**
 * Gli istanti di cambio dei riquadri che la pagina pubblica compone dalle impostazioni.
 *
 * Righe di collaudo T-242..T-245. Scheda: `docs/implementazione/chiusura-in-corso.md`, S5.
 *
 * @package TrasparenzaPa
 */

declare( strict_types = 1 );

namespace TrasparenzaPa;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Quando e cambiato per l'ultima volta ogni riquadro composto dalle impostazioni.
 *
 * Il responsabile, le istruzioni dell'accesso civico, la dichiarazione di
 * accessibilita, la frase del piano adottato e i rinvii alle banche dati non
 * sono contenuti con una data loro: l'istante del cambio si conserva qui a ogni
 * salvataggio che cambia qualcosa, PRIMA di scrivere l'impostazione, insieme
 * all'impronta del valore nuovo e, per il valore di prima, all'istante e
 * all'impronta che aveva. In lettura l'istante vale solo per il valore che
 * l'impostazione ha davvero: se la scrittura dell'impostazione e fallita, vale
 * quello di prima; se e fallita la scrittura dell'istante, il salvataggio non
 * si e fatto. Il registro delle operazioni non serve: la sua riga si scrive
 * prima dell'impostazione e c'e anche per un cambio non avvenuto. Le
 * impostazioni salvate prima che l'istante esistesse non hanno data, e la
 * bacheca chiede di salvarle di nuovo.
 *
 * Le condizioni di riutilizzo restano fuori: sono una nota sulle condizioni
 * d'uso dei dati, la stessa su ogni dato, non un'informazione pubblicata in
 * una voce.
 */
final class Istanti {

	/**
	 * Opzione con gli istanti, per chiave del riquadro.
	 */
	const OPZIONE = 'trasparenza_pa_istanti';

	/**
	 * Istanti gia trovati nella richiesta: la pagina li chiede per ogni voce sopra.
	 *
	 * @var array<string, int|null|WP_Error>
	 */
	private static $trovati = array();

	/**
	 * Valori delle impostazioni gia letti nel calcolo: la pagina della sezione li chiede per ogni voce sotto.
	 *
	 * Si dimenticano a ogni scrittura di un'opzione, perche un salvataggio
	 * nella stessa richiesta non mostri il valore di prima.
	 *
	 * @var array<string, mixed>
	 */
	private static $letti = array();

	/**
	 * Aggancia l'avviso in bacheca.
	 */
	public static function aggancia(): void {
		add_action( 'admin_notices', array( self::class, 'mostra_avviso' ) );

		foreach ( array( 'added_option', 'updated_option', 'deleted_option' ) as $azione ) {
			add_action( $azione, array( self::class, 'azzera' ) );
		}
	}

	/**
	 * La chiave del rinvio di una voce.
	 *
	 * @param string $voce Voce.
	 * @return string
	 */
	public static function rinvio( string $voce ): string {
		return 'rinvio:' . $voce;
	}

	/**
	 * Dimentica gli istanti trovati nella richiesta.
	 */
	public static function azzera(): void {
		self::$trovati = array();
		self::$letti   = array();
	}

	/**
	 * L'impronta di un valore conservato.
	 *
	 * @param mixed $valore Valore, nullo se non c'e.
	 * @return string
	 */
	private static function impronta( $valore ): string {
		return md5( serialize( $valore ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- serve solo a confrontare due valori.
	}

	/**
	 * Un valore nella forma che si confronta: il rinvio vuoto e il piano non dichiarato valgono come assenti.
	 *
	 * @param string $chiave Chiave del riquadro.
	 * @param mixed  $valore Valore.
	 * @return mixed
	 */
	private static function forma( string $chiave, $valore ) {
		if ( 0 === strpos( $chiave, 'rinvio:' ) && Rinvii::vuoto() === $valore ) {
			return null;
		}

		return '' === $valore ? null : $valore;
	}

	/**
	 * Il valore che l'impostazione ha adesso, letto dalla banca dati: nullo se non c'e, errore se la lettura fallisce.
	 *
	 * @param string $chiave Chiave del riquadro.
	 * @return mixed|null|WP_Error
	 */
	public static function valore( string $chiave ) {
		$origine = 0 === strpos( $chiave, 'rinvio:' ) ? 'rinvii' : $chiave;

		if ( ! array_key_exists( $origine, self::$letti ) ) {
			self::$letti[ $origine ] = self::leggi( $origine );
		}

		$letto = self::$letti[ $origine ];

		if ( 'rinvii' === $origine ) {
			return is_wp_error( $letto ) ? $letto : self::forma( $chiave, $letto[ substr( $chiave, 7 ) ] ?? null );
		}

		return $letto;
	}

	/**
	 * Legge un'impostazione dalla banca dati.
	 *
	 * @param string $origine Chiave del riquadro, o 'rinvii' per tutti i rinvii.
	 * @return mixed|null|WP_Error
	 */
	private static function leggi( string $origine ) {
		if ( 'rinvii' === $origine ) {
			$rinvii = Rinvii::conservati();

			return is_wp_error( $rinvii ) || is_array( $rinvii ) ? $rinvii : array();
		}

		switch ( $origine ) {
			case 'responsabile':
				return Responsabile::conservati();
			case 'accesso_civico':
				return AccessoCivico::conservati();
			case 'accessibilita':
				return Accessibilita::dati();
			case 'piano':
				return Piao::scelta();
		}

		return null;
	}

	/**
	 * Prima di scrivere un'impostazione cambiata: conserva l'istante di adesso per il valore nuovo, e quello che valeva per il valore di prima.
	 *
	 * Se non riesce, il salvataggio non deve scrivere l'impostazione: un
	 * valore nuovo senza il suo istante terrebbe la data di prima.
	 *
	 * @param string $chiave Chiave del riquadro.
	 * @param mixed  $nuovo  Valore che si sta per scrivere.
	 * @param mixed  $prima  Valore che l'impostazione ha adesso.
	 * @return true|WP_Error
	 */
	public static function prepara( string $chiave, $nuovo, $prima ) {
		self::azzera();
		$conservati = Opzione::leggi( self::OPZIONE );

		if ( is_wp_error( $conservati ) ) {
			return self::non_scritto();
		}

		$istanti = is_array( $conservati ) ? $conservati : array();
		$prima   = self::forma( $chiave, $prima );
		$voce    = array(
			'istante'        => time(),
			'impronta'       => self::impronta( self::forma( $chiave, $nuovo ) ),
			'prima'          => self::per_valore( $istanti[ $chiave ] ?? null, $prima ),
			'impronta_prima' => self::impronta( $prima ),
		);

		$istanti[ $chiave ] = $voce;

		update_option( self::OPZIONE, $istanti, false );

		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( self::OPZIONE, 'options' );

		$riletti = Opzione::leggi( self::OPZIONE );

		if ( ! is_array( $riletti ) || ( $riletti[ $chiave ] ?? null ) !== $voce ) {
			return self::non_scritto();
		}

		return true;
	}

	/**
	 * L'errore dell'istante non scritto, per il messaggio di chi salva.
	 *
	 * @return WP_Error
	 */
	private static function non_scritto(): WP_Error {
		return new WP_Error( 'trasparenza_istante_non_scritto', __( 'Niente salvato: il giorno del cambio, che la pagina pubblica mostra come data di ultimo aggiornamento, non si è potuto registrare. Il registro delle modifiche contiene un cambio che non è avvenuto. Riprovare fra qualche minuto.', 'trasparenza-pa' ) );
	}

	/**
	 * L'istante che una voce dell'opzione da a un valore: nullo se non e il suo.
	 *
	 * @param mixed $voce   Voce conservata per la chiave.
	 * @param mixed $valore Valore attuale, nella forma che si confronta.
	 * @return int|null
	 */
	private static function per_valore( $voce, $valore ): ?int {
		if ( ! is_array( $voce ) || null === $valore ) {
			return null;
		}

		$impronta = self::impronta( $valore );

		if ( ( $voce['impronta'] ?? null ) === $impronta ) {
			return is_int( $voce['istante'] ?? null ) && $voce['istante'] > 0 ? $voce['istante'] : null;
		}

		if ( ( $voce['impronta_prima'] ?? null ) === $impronta ) {
			return is_int( $voce['prima'] ?? null ) && $voce['prima'] > 0 ? $voce['prima'] : null;
		}

		return null;
	}

	/**
	 * Dopo un salvataggio senza cambi: se il riquadro c'e e non ha ancora una data, la prende adesso.
	 *
	 * E il rimedio che l'avviso in bacheca indica per le impostazioni salvate
	 * prima che il componente ne conservasse il giorno. Una data che c'e gia
	 * non si sposta: un salvataggio senza cambi non e un aggiornamento.
	 *
	 * @param string $chiave Chiave del riquadro.
	 * @return string Frase da aggiungere al messaggio, vuota se non serve.
	 */
	public static function se_manca( string $chiave ): string {
		$valore = self::valore( $chiave );

		if ( is_wp_error( $valore ) ) {
			return ' ' . $valore->get_error_message();
		}

		if ( null === $valore ) {
			return '';
		}

		$istante = self::istante( $chiave );

		if ( is_wp_error( $istante ) ) {
			return ' ' . $istante->get_error_message();
		}

		if ( null !== $istante ) {
			return '';
		}

		$preparato = self::prepara( $chiave, $valore, $valore );

		return is_wp_error( $preparato )
			? ' ' . __( 'La data del riquadro sulla pagina pubblica non si è potuta registrare: riprovare fra qualche minuto.', 'trasparenza-pa' )
			: ' ' . __( 'Il riquadro sulla pagina pubblica ha ora la data di oggi.', 'trasparenza-pa' );
	}

	/**
	 * L'istante dell'ultimo cambio di un riquadro, per il valore che ha adesso: nullo se non si sa, errore se una lettura fallisce.
	 *
	 * @param string $chiave Chiave del riquadro.
	 * @return int|null|WP_Error Secondi dall'epoca.
	 */
	public static function istante( string $chiave ) {
		if ( array_key_exists( $chiave, self::$trovati ) ) {
			return self::$trovati[ $chiave ];
		}

		self::$trovati[ $chiave ] = self::cerca( $chiave );

		return self::$trovati[ $chiave ];
	}

	/**
	 * L'istante dall'opzione, confrontato con il valore attuale.
	 *
	 * @param string $chiave Chiave del riquadro.
	 * @return int|null|WP_Error
	 */
	private static function cerca( string $chiave ) {
		$valore = self::valore( $chiave );

		if ( is_wp_error( $valore ) ) {
			return $valore;
		}

		if ( ! array_key_exists( 'istanti', self::$letti ) ) {
			self::$letti['istanti'] = Opzione::leggi( self::OPZIONE );
		}

		$conservati = self::$letti['istanti'];

		if ( is_wp_error( $conservati ) ) {
			return $conservati;
		}

		return self::per_valore( is_array( $conservati ) ? ( $conservati[ $chiave ] ?? null ) : null, $valore );
	}

	/**
	 * I riquadri che una voce mostra, con il loro istante.
	 *
	 * Conta un riquadro solo se si vede; un'impostazione che non si legge e un
	 * errore, non un riquadro assente. Il riquadro dell'accesso civico riporta
	 * i recapiti del responsabile: cambia anche quando cambia lui. Il registro
	 * degli accessi ha la sua data e la passa.
	 *
	 * @param Alberatura $albero Albero in vigore.
	 * @param string     $voce   Voce.
	 * @param string     $base   Indirizzo della pagina della sezione.
	 * @return array<string, int|null|WP_Error> Istante per riquadro.
	 */
	public static function della_voce( Alberatura $albero, string $voce, string $base ): array {
		$riquadri = array();

		if ( $albero->collocazione( Responsabile::DATO ) === $voce ) {
			$valore = self::valore( 'responsabile' );

			if ( is_wp_error( $valore ) || ( null !== $valore && '' !== Responsabile::html() ) ) {
				$riquadri['responsabile'] = is_wp_error( $valore ) ? $valore : self::istante( 'responsabile' );
			}
		}

		if ( $albero->collocazione( AccessoCivico::DATO ) === $voce ) {
			$valore       = self::valore( 'accesso_civico' );
			$responsabile = self::valore( 'responsabile' );

			if ( is_wp_error( $valore ) || is_wp_error( $responsabile ) ) {
				$riquadri['accesso_civico'] = is_wp_error( $valore ) ? $valore : $responsabile;
			} elseif ( null !== $valore && '' !== AccessoCivico::html() ) {
				$riquadri['accesso_civico'] = self::piu_recente( self::istante( 'accesso_civico' ), null === $responsabile ? null : self::istante( 'responsabile' ) );
			}

			$registro = RegistroAccessi::conservato();

			$riquadri['registro_accessi'] = is_wp_error( $registro ) ? $registro : $registro['aggiornato'];
		}

		if ( Accessibilita::voce( $albero ) === $voce ) {
			$valore = self::valore( 'accessibilita' );

			if ( is_wp_error( $valore ) || ( null !== $valore && '' !== Accessibilita::html( $albero, $voce ) ) ) {
				$riquadri['accessibilita'] = is_wp_error( $valore ) ? $valore : self::istante( 'accessibilita' );
			}
		}

		// Il piano tocca solo la sua voce e quelle che assorbe: le altre non lo leggono.
		$tocca = $albero->voce_piao() === $voce || in_array( $voce, $albero->assorbite_dal_piao( Piao::COMPLETO ), true ) || in_array( $voce, $albero->assorbite_dal_piao( Piao::SEMPLIFICATO ), true );
		$piano = $tocca ? self::valore( 'piano' ) : null;

		if ( is_wp_error( $piano ) ) {
			$riquadri['piano'] = $piano;
		} elseif ( null !== $piano && '' !== Piao::html( $albero, $voce, $base ) ) {
			$riquadri['piano'] = self::istante( 'piano' );
		}

		if ( array() !== $albero->rinvii( $voce ) ) {
			$valore = self::valore( self::rinvio( $voce ) );

			if ( is_wp_error( $valore ) || ( null !== $valore && '' !== Rinvii::html( $albero, $voce ) ) ) {
				$riquadri['rinvio'] = is_wp_error( $valore ) ? $valore : self::istante( self::rinvio( $voce ) );
			}
		}

		return $riquadri;
	}

	/**
	 * Il cambio piu recente fra i riquadri delle voci indicate: nullo se nessuno ha una data, errore se una lettura fallisce.
	 *
	 * @param Alberatura         $albero Albero in vigore.
	 * @param array<int, string> $voci   Voci, di solito una voce e quelle sotto.
	 * @param string             $base   Indirizzo della pagina della sezione.
	 * @return int|null|WP_Error
	 */
	public static function aggiornato_in( Alberatura $albero, array $voci, string $base ) {
		$ultimo = null;

		foreach ( $voci as $voce ) {
			foreach ( self::della_voce( $albero, $voce, $base ) as $istante ) {
				if ( is_wp_error( $istante ) ) {
					return $istante;
				}

				$ultimo = self::piu_recente( $ultimo, $istante );
			}
		}

		return $ultimo;
	}

	/**
	 * La riga con la data sotto un riquadro: vuota se la data non si sa o non si e letta.
	 *
	 * Una lettura fallita non lascia la voce con una data falsa: l'avviso dei
	 * contenuti non disponibili lo mostra la voce.
	 *
	 * @param int|null|WP_Error $istante Istante del riquadro.
	 * @return string
	 */
	public static function riga( $istante ): string {
		if ( ! is_int( $istante ) ) {
			return '';
		}

		/* translators: %s: data. */
		return '<p class="trasparenza-pa-aggiornamento">' . esc_html( sprintf( __( 'Aggiornato il %s', 'trasparenza-pa' ), ContenutiPubblici::giorno( $istante ) ) ) . '</p>';
	}

	/**
	 * Il piu recente di due istanti, contando l'errore.
	 *
	 * @param int|null|WP_Error $a Primo.
	 * @param int|null|WP_Error $b Secondo.
	 * @return int|null|WP_Error
	 */
	private static function piu_recente( $a, $b ) {
		if ( is_wp_error( $a ) ) {
			return $a;
		}

		if ( is_wp_error( $b ) ) {
			return $b;
		}

		if ( null === $a ) {
			return $b;
		}

		return null === $b ? $a : max( $a, $b );
	}

	/**
	 * Le impostazioni presenti senza una data: chiave e nome, per l'avviso; errore se una lettura fallisce.
	 *
	 * @return array<string, string>|WP_Error
	 */
	public static function senza_data() {
		$rinvii = Rinvii::conservati();

		if ( is_wp_error( $rinvii ) ) {
			return $rinvii;
		}

		$nomi = array(
			'responsabile'   => __( 'responsabile della trasparenza', 'trasparenza-pa' ),
			'accesso_civico' => __( 'accesso civico', 'trasparenza-pa' ),
			'accessibilita'  => __( 'accessibilità', 'trasparenza-pa' ),
			'piano'          => __( 'piano adottato', 'trasparenza-pa' ),
		);

		foreach ( array_keys( $rinvii ) as $voce ) {
			/* translators: %s: identificativo della voce. */
			$nomi[ self::rinvio( (string) $voce ) ] = sprintf( __( 'rinvio della voce %s', 'trasparenza-pa' ), (string) $voce );
		}

		$senza = array();

		foreach ( $nomi as $chiave => $nome ) {
			$valore = self::valore( $chiave );

			if ( is_wp_error( $valore ) ) {
				return $valore;
			}

			if ( null === $valore ) {
				continue;
			}

			$istante = self::istante( $chiave );

			if ( is_wp_error( $istante ) ) {
				return $istante;
			}

			if ( null === $istante ) {
				$senza[ $chiave ] = $nome;
			}
		}

		return $senza;
	}

	/**
	 * Avviso in bacheca: le impostazioni senza data restano senza finche non si salvano di nuovo.
	 */
	public static function mostra_avviso(): void {
		if ( ! current_user_can( Permessi::AMMINISTRAZIONE ) || ! Avvio::registrata() ) {
			return;
		}

		$senza = self::senza_data();

		if ( is_wp_error( $senza ) ) {
			printf(
				'<div class="notice notice-error"><p>%s</p></div>',
				esc_html(
					sprintf(
						/* translators: %s: nome del componente. */
						__( '%s: non si è potuto controllare se le impostazioni della sezione hanno la loro data di ultimo aggiornamento, perché la banca dati non ha risposto. Riprovare fra qualche minuto.', 'trasparenza-pa' ),
						NOME
					)
				)
			);

			return;
		}

		if ( array() === $senza ) {
			return;
		}

		printf(
			'<div class="notice notice-warning"><p>%s</p></div>',
			esc_html(
				sprintf(
					/* translators: 1: nome del componente, 2: elenco delle impostazioni. */
					__( '%1$s: queste impostazioni sono state salvate prima che il componente ne conservasse il giorno, e sulla pagina pubblica non hanno una data di ultimo aggiornamento, che la sottosezione deve riportare: %2$s. Salvarle di nuovo, anche senza cambiarle, nella loro schermata.', 'trasparenza-pa' ),
					NOME,
					implode( ', ', $senza )
				)
			)
		);
	}
}
