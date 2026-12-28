<?php
/**
 * Plugin Name:       Trasparenza PA
 * Plugin URI:        https://github.com/sitoalpasso/wp-trasparenza-pa
 * Description:       Obblighi di pubblicazione della sezione Amministrazione trasparente come dati strutturati conformi agli schemi standard.
 * Version:           0.14.0-alpha
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Requires Plugins:  conformita-core
 * Author:            sitoalpasso
 * Author URI:        https://github.com/sitoalpasso
 * License:           GPL-3.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain:       trasparenza-pa
 * Domain Path:       /languages
 *
 * @package TrasparenzaPa
 */

declare( strict_types = 1 );

namespace TrasparenzaPa;

defined( 'ABSPATH' ) || exit;

/**
 * Versione del componente.
 */
const VERSIONE = '0.14.0-alpha';

/**
 * Versione minima di WordPress dichiarata.
 */
const WORDPRESS_MINIMO = '6.5';

/**
 * Versione minima di PHP dichiarata.
 */
const PHP_MINIMO = '8.1';

/**
 * Versione dell'interfaccia di conformita-core richiesta.
 *
 * La riga `Requires Plugins` dell'header garantisce la presenza del componente
 * comune e non la sua versione, perche accetta slug e non vincoli di versione:
 * il vincolo di versione vive qui e si verifica a ogni avvio.
 */
const CORE_API_RICHIESTA = '1.20.0';

/**
 * Nome visibile del componente, come compare negli avvisi della bacheca.
 */
const NOME = 'Trasparenza PA';

/**
 * Nome visibile del componente comune da cui questo dipende.
 *
 * E un dato e non una frase: gli avvisi lo ricevono come parametro, e le prove
 * verificano che l'avviso nomini il componente da installare senza dipendere da
 * come la frase e scritta.
 */
const CORE_NOME = 'Conformita Core';

/**
 * Identificativo della sezione dichiarata al meccanismo comune.
 *
 * Lettere minuscole, cifre e trattino basso: e l'insieme di caratteri che il
 * registro delle sezioni ammette.
 */
const SEZIONE = 'amministrazione_trasparente';

/**
 * Politica di indicizzazione della sezione.
 *
 * Consentita, e non configurabile. L'art. 9 del d.lgs. 33/2013 vieta filtri e
 * soluzioni tecniche che impediscano ai motori di ricerca di indicizzare la
 * sezione: un'opzione che permettesse di spegnere l'indicizzazione sarebbe uno
 * strumento per violare la norma. E l'opposto della politica della pubblicita
 * legale, ed e il motivo per cui il meccanismo comune non ha un valore
 * predefinito.
 */
const INDICIZZAZIONE = 'consentita';

/**
 * Politica di scadenza della sezione.
 *
 * Archivio: alla scadenza dell'obbligo il dato esce dalla sezione ma non si
 * cancella, e resta ottenibile con l'accesso civico (art. 8 c. 3 del d.lgs.
 * 33/2013).
 */
const SCADENZA = 'archivio';

/**
 * Percorso del file principale del plugin.
 */
const FILE_PRINCIPALE = __FILE__;

/**
 * File dell'albero delle voci della sezione.
 *
 * E un dato normativo versionato, non codice. Ogni versione e un file a se,
 * con la data della versione nel nome; una versione nuova si aggiunge accanto
 * alle vecchie, che restano come erano, e questa costante passa alla nuova.
 * Finche manca, la sezione non si mostra e chi amministra il sito vede un
 * avviso.
 */
const FILE_ALBERATURA = __DIR__ . '/dati/alberatura/2026-12-24.json';

/**
 * Identificativo del tipo di contenuto della voce di trasparenza.
 */
const TIPO_VOCE = 'trasparenza_voce';

/**
 * Identificativo del tipo di contenuto libero: testo e documenti in una voce.
 */
const TIPO_CONTENUTO = 'trasparenza_testo';

/**
 * Opzione che memorizza la versione installata, per riassegnare i permessi.
 */
const OPZIONE_VERSIONE = 'trasparenza_pa_versione_installata';

/**
 * Catalogo degli schemi ANAC distribuiti con il componente.
 */
const FILE_CATALOGO_SCHEMI = __DIR__ . '/schemas/catalogo.json';

/**
 * Corrispondenze fra i modelli CSV dell'Autorita e i campi dei moduli.
 */
const FILE_CORRISPONDENZE_CSV = __DIR__ . '/schemas/csv/corrispondenze.json';

/**
 * Regole dei nomi e degli indirizzi dei file dei dati.
 */
const FILE_NOMI = __DIR__ . '/dati/nomi-file.json';

/**
 * Corrispondenza fra le voci del modello della mappa dei link dell'Autorita e le voci dell'albero.
 */
const FILE_AT_MAP = __DIR__ . '/dati/at-map/at-map.json';

/*
 * La libreria di validazione, nella copia con i nomi prefissati. Se manca, il
 * motore degli schemi lo dice al primo uso invece di fermare il sito.
 */
if ( is_readable( __DIR__ . '/vendor-prefixed/autoload.php' ) ) {
	require_once __DIR__ . '/vendor-prefixed/autoload.php';
}

require_once __DIR__ . '/src/class-testo.php';
require_once __DIR__ . '/src/class-avvio.php';
require_once __DIR__ . '/src/class-alberatura.php';
require_once __DIR__ . '/src/class-opzione.php';
require_once __DIR__ . '/src/class-stati-obbligo.php';
require_once __DIR__ . '/src/class-pagina-pubblica.php';
require_once __DIR__ . '/src/class-catalogo-schemi.php';
require_once __DIR__ . '/src/class-motore-schemi.php';
require_once __DIR__ . '/src/class-modelli-csv.php';
require_once __DIR__ . '/src/class-tipo-voce.php';
require_once __DIR__ . '/src/class-tipo-contenuto.php';
require_once __DIR__ . '/src/class-metadato.php';
require_once __DIR__ . '/src/class-permessi.php';
require_once __DIR__ . '/src/class-ruoli-redazione.php';
require_once __DIR__ . '/src/class-installazione.php';
require_once __DIR__ . '/src/class-chiusura-pubblicazione.php';
require_once __DIR__ . '/src/class-modulo-schema.php';
require_once __DIR__ . '/src/class-scheda-voce.php';
require_once __DIR__ . '/src/class-stato-dato.php';
require_once __DIR__ . '/src/class-segnalazione-responsabile.php';
require_once __DIR__ . '/src/class-blocco.php';
require_once __DIR__ . '/src/class-responsabile.php';
require_once __DIR__ . '/src/class-schermata-responsabile.php';
require_once __DIR__ . '/src/class-riutilizzo.php';
require_once __DIR__ . '/src/class-schermata-riutilizzo.php';
require_once __DIR__ . '/src/class-piao.php';
require_once __DIR__ . '/src/class-schermata-piao.php';
require_once __DIR__ . '/src/class-accessibilita.php';
require_once __DIR__ . '/src/class-schermata-accessibilita.php';
require_once __DIR__ . '/src/class-riquadro-obiettivi.php';
require_once __DIR__ . '/src/class-rinvii.php';
require_once __DIR__ . '/src/class-verifica-rinvii.php';
require_once __DIR__ . '/src/class-schermata-rinvii.php';
require_once __DIR__ . '/src/class-collegamenti.php';
require_once __DIR__ . '/src/class-schermata-collegamenti.php';
require_once __DIR__ . '/src/class-accesso-civico.php';
require_once __DIR__ . '/src/class-schermata-accesso-civico.php';
require_once __DIR__ . '/src/class-registro-accessi.php';
require_once __DIR__ . '/src/class-schermata-registro-accessi.php';
require_once __DIR__ . '/src/class-importazione-pagine.php';
require_once __DIR__ . '/src/class-schermata-importazione.php';
require_once __DIR__ . '/src/class-vecchi-indirizzi.php';
require_once __DIR__ . '/src/class-indicizzazione-voci.php';
require_once __DIR__ . '/src/class-mappa-voci.php';
require_once __DIR__ . '/src/class-controllo-robots.php';
require_once __DIR__ . '/src/class-schermata-stati.php';
require_once __DIR__ . '/src/class-scheda-contenuto.php';
require_once __DIR__ . '/src/class-scheda-pubblicazione.php';
require_once __DIR__ . '/src/class-scheda-documenti.php';
require_once __DIR__ . '/src/class-contenuti-pubblici.php';
require_once __DIR__ . '/src/class-dati-pubblici.php';
require_once __DIR__ . '/src/class-nomi-file.php';
require_once __DIR__ . '/src/class-copie.php';
require_once __DIR__ . '/src/class-file-pubblici.php';
require_once __DIR__ . '/src/class-indirizzi-file.php';
require_once __DIR__ . '/src/class-schermata-ritiro.php';
require_once __DIR__ . '/src/class-cartella-sito.php';
require_once __DIR__ . '/src/class-at-map.php';
require_once __DIR__ . '/src/class-schermata-mappa-link.php';
require_once __DIR__ . '/src/class-controllo-accesso.php';
require_once __DIR__ . '/src/class-pagina-iniziale.php';
require_once __DIR__ . '/src/class-indizi-pdf.php';
require_once __DIR__ . '/src/class-conservazione-scaduti.php';
require_once __DIR__ . '/src/class-controllo-preventivo.php';
require_once __DIR__ . '/src/class-istanti.php';
require_once __DIR__ . '/src/class-voci-vuote.php';
require_once __DIR__ . '/src/funzioni-pubbliche.php';

add_action( 'plugins_loaded', array( Avvio::class, 'da_plugins_loaded' ) );
register_deactivation_hook( __FILE__, array( ControlloAccesso::class, 'da_disattivazione' ) );
add_action( 'init', array( TipoVoce::class, 'da_init' ), 5 );
add_action( 'init', array( TipoContenuto::class, 'da_init' ), 5 );
add_action( 'init', array( Installazione::class, 'da_init' ), 6 );
add_action( 'admin_notices', array( Installazione::class, 'mostra_avviso' ) );

ChiusuraPubblicazione::aggancia();
SchedaVoce::aggancia();
StatoDato::aggancia();
SegnalazioneResponsabile::aggancia();

PaginaPubblica::aggancia();
SchermataStati::aggancia();
SchermataResponsabile::aggancia();
SchermataRiutilizzo::aggancia();
SchermataPiao::aggancia();
SchermataAccessibilita::aggancia();
RiquadroObiettivi::aggancia();
Accessibilita::aggancia();
Piao::aggancia();
SchermataRinvii::aggancia();
SchermataCollegamenti::aggancia();
Istanti::aggancia();
SchermataAccessoCivico::aggancia();
SchermataRegistroAccessi::aggancia();
SchermataImportazione::aggancia();
VecchiIndirizzi::aggancia();
IndicizzazioneVoci::aggancia();
ControlloRobots::aggancia();
SchedaContenuto::aggancia();
SchedaPubblicazione::aggancia();
SchedaDocumenti::aggancia();
ConservazioneScaduti::aggancia();
DatiPubblici::aggancia();
IndirizziFile::aggancia();
SchermataRitiro::aggancia();
AtMap::aggancia();
SchermataMappaLink::aggancia();
ControlloAccesso::aggancia();
PaginaIniziale::aggancia();
ControlloPreventivo::aggancia();

add_action( 'init', array( Permessi::class, 'da_init' ) );
add_action( 'admin_notices', array( Permessi::class, 'mostra_avviso' ) );
add_action( 'admin_notices', array( RuoliRedazione::class, 'mostra_avviso' ) );
add_action( 'admin_init', array( RuoliRedazione::class, 'da_admin_init' ) );
