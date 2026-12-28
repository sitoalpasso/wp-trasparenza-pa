<?php
/**
 * Voci dichiarate applicabili che al cittadino appaiono vuote.
 *
 * @package TrasparenzaPa
 */

declare( strict_types = 1 );

namespace TrasparenzaPa;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Un obbligo che vale e una voce senza niente: o qualcuno se ne e
 * dimenticato, o non c'e niente da pubblicare e la voce deve dirlo (ANAC, FAQ
 * in materia di trasparenza, quesiti di natura generale, n. 9). Il plugin non
 * sa quale delle due: segnala la voce a chi gestisce la sezione e basta. Non
 * blocca niente e non scrive niente sul sito. Scheda:
 * `docs/implementazione/voci-senza-niente.md`.
 */
final class VociVuote {

	/**
	 * Il modulo della voce e sospeso per un difetto del catalogo degli schemi.
	 */
	const MODULO_SOSPESO = 'modulo_sospeso';

	/**
	 * Sulla voce si vede solo il dato di un'altra voce dello stesso modulo.
	 */
	const DATO_DI_ALTRA_VOCE = 'dato_di_altra_voce';

	/**
	 * Le voci applicabili senza niente, nell'ordine dell'albero, con il motivo in piu se c'e.
	 *
	 * Si parte solo da letture che distinguono il guasto dall'assenza: se una
	 * non riesce il risultato e l'errore, mai un elenco incompleto. Le voci che
	 * contengono altre voci non si guardano.
	 *
	 * @param Alberatura $albero Albero in vigore.
	 * @return array<string, string>|WP_Error Motivo per voce, vuoto se non c'e altro da dire.
	 */
	public static function elenco( Alberatura $albero ) {
		$stati = StatiObbligo::conservati();

		if ( is_wp_error( $stati ) ) {
			return $stati;
		}

		$voci = array_values(
			array_filter(
				$albero->identificativi(),
				static function ( string $voce ) use ( $albero, $stati ): bool {
					return StatiObbligo::APPLICABILE === StatiObbligo::valido( $stati[ $voce ] ?? null ) && array() === $albero->figli( $voce );
				}
			)
		);

		if ( array() === $voci ) {
			return array();
		}

		$piene = self::piene( $albero, $voci );

		if ( is_wp_error( $piene ) ) {
			return $piene;
		}

		$moduli = self::moduli( $albero, array_values( array_diff( $voci, array_keys( $piene ) ) ) );

		if ( is_wp_error( $moduli ) ) {
			return $moduli;
		}

		$vuote = array();

		foreach ( $voci as $voce ) {
			if ( ! isset( $piene[ $voce ] ) && null !== $moduli[ $voce ] ) {
				$vuote[ $voce ] = $moduli[ $voce ];
			}
		}

		return $vuote;
	}

	/**
	 * Le voci con contenuti, rimandi o un dato mostrato dal plugin, moduli a parte.
	 *
	 * La frase del PIAO sulla sua voce non conta: dice che il piano e
	 * pubblicato li, e senza contenuti il piano non c'e. Neppure il registro
	 * degli accessi, che stampa qualcosa anche quando l'ente non ha compilato
	 * niente: contano le istruzioni per l'accesso civico.
	 *
	 * @param Alberatura         $albero Albero in vigore.
	 * @param array<int, string> $voci   Voci da guardare.
	 * @return array<string, true>|WP_Error
	 */
	private static function piene( Alberatura $albero, array $voci ) {
		$contenuti = ContenutiPubblici::visibili( $albero, $voci );

		if ( is_wp_error( $contenuti ) ) {
			return $contenuti;
		}

		$piene = array_fill_keys( array_column( $contenuti, 'voce' ), true );

		$rinvii       = Rinvii::visibili( $albero );
		$collegamenti = Collegamenti::visibili( $albero, $voci );
		$piano        = Piao::scelta();

		foreach ( array( $rinvii, $collegamenti, $piano ) as $letto ) {
			if ( is_wp_error( $letto ) ) {
				return $letto;
			}
		}

		$piene += array_fill_keys( $rinvii, true ) + array_fill_keys( $collegamenti, true );

		if ( Piao::con_piao( $piano ) ) {
			$piene += array_fill_keys( $albero->assorbite_dal_piao( (string) $piano ), true );
		}

		$dati = array(
			Responsabile::DATO  => Responsabile::conservati(),
			AccessoCivico::DATO => AccessoCivico::conservati(),
			Accessibilita::DATO => Accessibilita::dati(),
		);

		foreach ( $dati as $dato => $valore ) {
			if ( is_wp_error( $valore ) ) {
				return $valore;
			}

			$voce = $albero->collocazione( $dato );

			if ( null !== $voce && null !== $valore ) {
				$piene[ $voce ] = true;
			}
		}

		return $piene;
	}

	/**
	 * Per ogni voce, nullo se ha un dato su modulo suo, altrimenti il motivo da dire, anche vuoto.
	 *
	 * Conta quello che la pagina mostra: il dato di adesso e le versioni gia
	 * pubblicate.
	 *
	 * @param Alberatura         $albero Albero in vigore.
	 * @param array<int, string> $voci   Voci da guardare.
	 * @return array<string, string|null>|WP_Error
	 */
	private static function moduli( Alberatura $albero, array $voci ) {
		$esiti = array();
		$letti = array();

		foreach ( $voci as $voce ) {
			$modulo         = $albero->modulo( $voce );
			$esiti[ $voce ] = '';

			if ( null === $modulo ) {
				continue;
			}

			$obbligo = $modulo['obbligo'];
			$motore  = SchedaVoce::motore();

			if ( is_wp_error( $motore ) ) {
				return $motore;
			}

			if ( null !== $motore->catalogo()->sospeso( $obbligo ) ) {
				$esiti[ $voce ] = self::MODULO_SOSPESO;
				continue;
			}

			$letti[ $obbligo ] = $letti[ $obbligo ] ?? FilePubblici::elenco( $obbligo );

			if ( is_wp_error( $letti[ $obbligo ] ) ) {
				return $letti[ $obbligo ];
			}

			foreach ( $letti[ $obbligo ] as $file ) {
				$altra = self::di_altra_voce( $file, $voce );

				if ( is_wp_error( $altra ) ) {
					return $altra;
				}

				if ( ! $altra ) {
					$esiti[ $voce ] = null;
					break;
				}

				$esiti[ $voce ] = self::DATO_DI_ALTRA_VOCE;
			}
		}

		return $esiti;
	}

	/**
	 * Il dato appartiene a un'altra voce coperta dallo stesso modulo.
	 *
	 * Lo schema e uno per articolo, e la pagina mostra il dato intero in ogni
	 * voce che copre: gli atti dell'organismo di valutazione compaiono anche
	 * sotto la Corte dei conti, che resta senza niente di suo. A quale voce
	 * appartiene lo dicono i modelli CSV dell'Autorita, che per l'art. 31 sono
	 * uno per voce. Un file delle regole che non si legge e un guasto. Un solo
	 * modello spento per un suo difetto, che la bacheca segnala, lascia invece
	 * il dubbio: nel dubbio il dato vale per la voce.
	 *
	 * @param array<string, mixed> $file Dato pubblico, con obbligo, versione e testo.
	 * @param string               $voce Voce.
	 * @return bool|WP_Error
	 */
	private static function di_altra_voce( array $file, string $voce ) {
		$regole = NomiFile::caricate();

		if ( is_wp_error( $regole ) ) {
			return $regole;
		}

		$guasto = ModelliCsv::caricati()->guasto();

		if ( null !== $guasto ) {
			return $guasto;
		}

		$altra = false;
		$sua   = false;

		foreach ( DatiPubblici::conversioni( $file ) as $modello => $testo ) {
			if ( $regole->voce_csv( $modello ) === $voce ) {
				// Senza righe il dato non parla di questa voce; un valore che non si converte invece c'e.
				if ( null !== $testo ) {
					return false;
				}

				$sua = true;
			} elseif ( null !== $testo ) {
				$altra = true;
			}
		}

		return $sua && $altra;
	}
}
