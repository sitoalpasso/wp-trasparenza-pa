# La sottosezione Accessibilità

Scheda dei requisiti, 23 dicembre 2026, scritta prima delle prove e del codice. Secondo
passo del punto 3 del [piano](piano-requisiti-aperti.md): TRASP-18. Righe nuove da T-223.

## 1. Il problema, in parole semplici

Ogni sito pubblico deve dire quanto è accessibile alle persone con disabilità. Lo fa con
una "dichiarazione di accessibilità", che non si scrive a mano: si compila sul sito
dell'AgID (Agenzia per l'Italia digitale), che restituisce un collegamento da mettere sul
sito. La dichiarazione si rivede ogni anno entro il 23 settembre. Le pubbliche
amministrazioni in senso stretto devono anche pubblicare, entro il 31 marzo, gli
"obiettivi di accessibilità" dell'anno, cioè cosa intendono migliorare.

L'albero della sezione ha già la voce "Accessibilità e Catalogo dei dati, metadati e
banche dati", sotto Altri contenuti, e oggi il plugin lascia caricare lì un documento
come in ogni altra voce. Mancano tre cose:

- un posto dove mettere il collegamento alla dichiarazione, che non è un documento da
  caricare ma un indirizzo sul sito dell'AgID;
- un modo per distinguere, dentro una voce che contiene anche il catalogo dei dati, gli
  obiettivi di accessibilità dell'anno;
- un promemoria per le due scadenze, il 31 marzo e il 23 settembre.

Il plugin non compila la dichiarazione e non controlla se il sito è accessibile: deve
permettere di pubblicare dichiarazione e obiettivi nel posto giusto e ricordare quando
mancano.

## 2. Requisiti e vincoli

### Requisiti

| # | Requisito | Fonte | Come è stata letta | Obbligo o consiglio |
|---|---|---|---|---|
| R1 | I soggetti erogatori forniscono e aggiornano periodicamente una dichiarazione di accessibilità dei loro siti, pubblicata sul sito | l. 4/2004, art. 3-quater, cc. 1 e 4 | riletta su Normattiva il 23/12/2026 | obbligo |
| R2 | Il modello della dichiarazione è quello delle linee guida AgID | l. 4/2004, art. 3-quater, c. 3 | riletta su Normattiva il 23/12/2026 | obbligo |
| R3 | La dichiarazione si redige e si pubblica solo con l'applicazione https://form.agid.gov.it; il collegamento che l'applicazione restituisce va nel piè di pagina del sito | pagina AgID "Dichiarazione di accessibilità" (aggiornata il 29/05/2023) | riletta sul sito AgID il 23/12/2026; confermata dalle linee guida in PDF (par. 4.1), rilette il 23/12/2026 | obbligo secondo AgID |
| R4 | Entro il 23 settembre di ogni anno la dichiarazione si riesamina e, se serve, si aggiorna; vale dal 24 settembre al 23 settembre dell'anno dopo | stessa pagina AgID | riletta il 23/12/2026 | obbligo secondo AgID |
| R5 | Entro il 31 marzo di ogni anno le pubbliche amministrazioni dell'art. 1, c. 2, del d.lgs. 165/2001 pubblicano sul sito gli obiettivi di accessibilità dell'anno e lo stato di attuazione del piano per il telelavoro | d.l. 179/2012 conv. l. 221/2012, art. 9, c. 7 | riletta su Normattiva il 23/12/2026 | obbligo, solo per quelle amministrazioni |
| R5-bis | Per definire e pubblicare gli obiettivi l'AgID mette a disposizione la stessa applicazione Form AGID; molti enti quindi pubblicano un collegamento e non un documento | pagina AgID "Obiettivi di accessibilità" (aggiornata il 29/05/2023) | riletta il 23/12/2026: l'applicazione è "disponibile" a supporto, non obbligatoria | consiglio |
| R6 | La mancata pubblicazione degli obiettivi pesa sulla valutazione dei dirigenti responsabili | d.l. 179/2012, art. 9, c. 7, ultimo periodo; l. 4/2004, art. 9 | riletti su Normattiva il 23/12/2026 | effetto, non un requisito del plugin |
| R7 | Nella sezione, la voce che ospita questi contenuti è "Accessibilità e Catalogo dei dati, metadati e banche dati", sotto Altri contenuti | albero ufficiale nel file dell'albero in vigore (2026-12-23), modello urlmap 2.0 (chiave `accessibilita_e_catalogo_dati`) | letti dai file del repository il 23/12/2026 | obbligo |

### Vincoli

- **Nessun valore predefinito che possa essere sbagliato.** Il plugin non sa se l'ente è
  un'amministrazione dell'art. 1, c. 2, del d.lgs. 165/2001 (R5 vale solo per loro), né
  qual è l'indirizzo della sua dichiarazione: lo dichiara l'ente.
- **Le date nel fuso del sito**, con `wp_timezone()`; nessuna data cablata nel PHP che non
  venga dalla norma citata accanto.
- **Schermate**: permesso dedicato, nonce, controllo del conflitto, blocco dei
  salvataggi, traccia nel registro con prima e dopo, come la schermata del PIAO.
- **Lettura fallita**: se una lettura non riesce, sul sito non si mostra niente di
  inventato e in bacheca si dice che la lettura è fallita.
- **I nomi dei campi degli schemi ANAC non entrano nel PHP** (riga T-32).
- **Escaping** di ogni indirizzo e testo in uscita; l'indirizzo della dichiarazione si
  accetta solo in HTTPS.

## 3. Le scelte

- **S1. Schermata "Accessibilità"** (vincoli: nessun predefinito, schermate). Quattro campi
  obbligatori e due facoltativi:
  - se l'ente è un'amministrazione dell'art. 1, c. 2, del d.lgs. 165/2001, cioè se deve
    pubblicare gli obiettivi (sì, no, nessuna scelta preselezionata);
  - l'indirizzo della dichiarazione di accessibilità (R1, R3);
  - la data dell'ultimo riesame della dichiarazione (R4). Una data futura, nel fuso del
    sito, si rifiuta;
  - a quale scadenza annuale si riferisce quel riesame: "riesame per il 2026 (scadenza 23
    settembre 2026)". Serve perché una data sola non lo dice: un riesame fatto in ritardo
    il 1° ottobre 2025 vale per la scadenza del 23 settembre 2025, uno fatto in anticipo
    lo stesso giorno varrebbe per quella del 2026. Si sceglie fra il millesimo della data
    e quello dopo, senza scelta preselezionata;
  - facoltativi: l'indirizzo degli obiettivi pubblicati con Form AGID e il millesimo a cui
    si riferiscono (R5-bis), solo HTTPS.
- **S2. Indirizzo della dichiarazione** (R3). Si accetta qualsiasi indirizzo HTTPS. Se non
  è su form.agid.gov.it, la schermata salva ma avvisa che secondo l'AgID la dichiarazione
  si pubblica solo da lì. Non lo rifiuta: l'AgID potrebbe cambiare indirizzo, e un rifiuto
  bloccherebbe l'ente.
- **S3. Sulla pagina pubblica della voce** (R1, R7). Se l'indirizzo è dichiarato, in cima
  alla voce compare "Dichiarazione di accessibilità" con il collegamento e la data
  dell'ultimo riesame. Senza indirizzo, o se la lettura fallisce, non compare niente.
  Il collegamento nel piè di pagina del sito resta al tema (R3): il plugin non lo scrive.
- **S4. Obiettivi riconoscibili** (R5, R5-bis). Gli obiettivi possono essere in due posti:
  - un documento: nel riquadro di un contenuto della voce compare la casella "Obiettivi
    di accessibilità", che vale per il millesimo della data di pubblicazione nel fuso del
    sito;
  - un collegamento a Form AGID: i due campi facoltativi di S1.
  Sulla pagina pubblica, sotto il titolo "Obiettivi di accessibilità", compaiono il
  collegamento (con il millesimo) e i contenuti con la casella; gli altri contenuti
  restano dove sono.
- **S5. Promemoria in bacheca** (R4, R5), solo a chi amministra la sezione, mai sul sito,
  con lo stesso dato temporaneo del promemoria del PIAO:
  - se una delle risposte obbligatorie di S1 manca, un avviso chiede di darla;
  - obiettivi: dal 1° aprile al 31 dicembre, se l'ente ha risposto sì e per il millesimo
    in corso non c'è né un contenuto con la casella né il collegamento di S1. Il testo
    ricorda anche il piano per il telelavoro, che sta nello stesso comma (R5) ma non ha
    una voce sua nell'albero;
  - dichiarazione: una regola che vale tutti i giorni dell'anno, nel fuso del sito (R4).
    L'ultima scadenza passata è il 23 settembre di quest'anno se oggi è il 24 settembre o
    dopo, altrimenti quella dell'anno prima. L'avviso compare se la scadenza dichiarata
    in S1 è di un anno precedente all'ultima scadenza passata. Casi di prova:
    - riesame del 1° ottobre 2025 dichiarato per la scadenza 2025: il 23 settembre 2026
      niente; dal 24 settembre 2026 l'avviso, perché manca quello per il 2026;
    - stesso riesame dichiarato per la scadenza 2026: niente fino al 23 settembre 2027;
    - il 10 marzo 2027, con l'ultimo riesame dichiarato per il 2025: l'avviso.

### Decisioni che spettano ad Andrea

1. **S1, prima domanda**: chiedere all'ente se è un'amministrazione dell'art. 1, c. 2.
   L'alternativa è ricavarlo dalla dichiarazione del PIAO, ma non basta: le scuole sono
   amministrazioni dell'art. 1, c. 2, e sono escluse dal PIAO (d.l. 80/2021, art. 6,
   c. 1).
2. **S2**: avvisare e non rifiutare un indirizzo fuori da form.agid.gov.it.
3. **S4**: gli obiettivi riconosciuti in due modi, la casella sul contenuto per chi
   pubblica un documento e il collegamento a Form AGID in S1 per chi li compila lì.
   L'alternativa più semplice è contare qualsiasi contenuto della voce pubblicato
   nell'anno. Così però il catalogo dei dati, che sta nella stessa voce, farebbe sparire
   il promemoria, e chi usa Form AGID non avrebbe nessun contenuto da contare.
4. **S5, il telelavoro**: solo una riga nel promemoria. Il piano per il telelavoro non è
   fra i piani assorbiti dal PIAO (d.P.R. 81/2022, art. 1, c. 1, che nomina il piano del
   lavoro agile dell'art. 14 della l. 124/2015, un obbligo diverso), quindi il promemoria
   non può dire che sta nel PIAO. Il comma lo chiede insieme agli
   obiettivi, ma TRASP-18 parla solo di accessibilità. Una voce o una casella apposta
   sarebbe una modifica del perimetro.

## 4. Cosa resta fuori

- Compilare la dichiarazione o controllare l'accessibilità del sito.
- Il collegamento nel piè di pagina del sito: è del tema.
- Il catalogo dei dati, dei metadati e delle banche dati (d.lgs. 82/2005, art. 53,
  c. 1-bis, riletto su Normattiva il 23/12/2026), che sta nella stessa voce: si carica
  come oggi, come contenuto normale.
- Le dichiarazioni delle applicazioni mobili (l. 4/2004, art. 3-quater, c. 5): si
  pubblicano nel sito, ma il plugin non ha un posto apposta.

## 5. Norma e fonti

- l. 4/2004, artt. 3-bis, 3-quater e 9: riletti su Normattiva il 23/12/2026.
- d.l. 179/2012 conv. l. 221/2012, art. 9, c. 7: riletto su Normattiva il 23/12/2026.
- d.lgs. 82/2005, art. 53, c. 1-bis: riletto su Normattiva il 23/12/2026.
- d.P.R. 81/2022, art. 1: riletto su Normattiva il 23/12/2026. Il piano per il telelavoro
  del d.l. 179/2012, art. 9, c. 7 non è fra i piani assorbiti dal PIAO; c'è il piano
  organizzativo del lavoro agile (l. 124/2015, art. 14, c. 1), che è un altro piano.
- d.l. 80/2021, art. 6, c. 1 (esclusione delle scuole): riletto su Normattiva il
  23/12/2026.
- AgID, pagine "Dichiarazione di accessibilità" e "Obiettivi di accessibilità",
  aggiornate il 29/05/2023: rilette il 23/12/2026.
- AgID, Linee guida sull'accessibilità degli strumenti informatici, versione rettificata
  del 21/12/2022, parr. 4.1 e 4.2: rilette in PDF il 23/12/2026.

## 6. Gap dichiarati

- Nessuno. Le Linee guida AgID sull'accessibilità degli strumenti informatici (versione
  rettificata del 21/12/2022) sono state rilette in PDF il 23/12/2026, dopo l'unione:
  il par. 4.1 conferma R3 e R4 (dichiarazione solo sulla piattaforma AgID, collegamento
  nel piè di pagina con la dicitura "Dichiarazione di accessibilità", riesame entro il 23
  settembre, validità dal 24 settembre al 23 settembre dopo) e il par. 4.2 conferma R5 e
  R5-bis (obiettivi e telelavoro entro il 31 marzo, solo per le amministrazioni dell'art.
  1, c. 2, del d.lgs. 165/2001; l'applicazione AgID come supporto). Nessuna modifica al
  codice.

## 7. Decisioni

Andrea, 23/12/2026, sulla scheda di decisione: tutte e quattro le scelte come proposte.

## 8. Com'è andata

- **Albero** versione 2026-12-24: la 2026-12-23 più la collocazione `accessibilita` verso
  "Accessibilità e Catalogo dei dati, metadati e banche dati", con la fonte, e due fonti
  nuove (l. 4/2004, art. 3-quater; d.l. 179/2012, art. 9). Niente blocco nuovo nel formato:
  basta la collocazione, come per il responsabile e l'accesso civico. La 2026-12-23 resta
  accanto.
- **Dove sta.** Classi `Accessibilita` (dato, pagina, etichette, avvisi),
  `SchermataAccessibilita` (sottomenu "Accessibilità") e `RiquadroObiettivi` (casella sul
  contenuto). Opzione `trasparenza_pa_accessibilita`, metadato
  `_trasparenza_pa_obiettivi_accessibilita`, voci di registro `accessibilita` e
  `obiettivi_accessibilita`. Il registro accetta solo valori semplici, quindi prima e dopo
  della schermata sono in JSON.
- **Due precisazioni rispetto a S4.**
  - Sulla pagina gli obiettivi non stanno sotto un titolo comune. Il collegamento a Form
    AGID compare accanto a quello della dichiarazione, "Obiettivi di accessibilità per il
    2027"; i contenuti con la casella vengono prima degli altri, ciascuno con la stessa
    etichetta. Il risultato per chi legge è lo stesso, senza cambiare la gerarchia dei
    titoli della pagina.
  - La casella non ha il controllo del conflitto: con due soli valori un modulo vecchio non
    può riportare indietro un cambio altrui. Il valore mostrato all'apertura dice solo se
    chi salva ha toccato la casella.
- **Promemoria**: lo stesso conteggio conservato per sei ore del PIAO, svuotato anche dal
  cambio della casella.
- **Prove**: righe T-223..T-228 (la T-228 dopo il rilievo di Codex: una lettura fallita della casella non vale come casella non spuntata). T-218 ora controlla la 2026-12-23 come file accanto.
- **Prove di rottura**: 26 rotture del codice nuovo, tutte prese; una dopo una prova in
  più (una casella rimasta su un contenuto spostato in un'altra voce non dà l'etichetta).
- **Versione** 0.9.0-alpha.
