# Voci dove non c'è niente da pubblicare, a partire dall'art. 31

Scheda dei requisiti, 28 dicembre 2026, scritta prima delle prove e del codice; scelte
approvate lo stesso giorno. Chiude l'ultima riga "da fare" di [collaudo.md](../collaudo.md),
quella dell'art. 31. Righe T-252..T-255, versione 0.14.0-alpha.

## 1. Il problema, in parole semplici

L'art. 31 chiede di pubblicare i controlli fatti sull'ente: gli atti dell'organismo di
valutazione, le relazioni dei revisori, i rilievi della Corte dei conti. Può capitare che
non ci sia niente da pubblicare, per due motivi diversi:

- **l'obbligo non riguarda l'ente**: per esempio non ha un organismo di valutazione né un
  altro organismo che ne fa le veci;
- **l'obbligo riguarda l'ente, ma non è successo niente**: la Corte dei conti può fare
  rilievi, e finora non ne ha fatti.

Il primo caso è già risolto: la voce si dichiara "non applicabile" e la pagina stampa la
frase prevista. Il secondo no. La voce resta "applicabile" e vuota: il cittadino vede il
titolo e poi niente, senza sapere se non ci sono rilievi o se qualcuno si è dimenticato, e
nessuno avvisa l'ente. Vale per qualunque voce della sezione, non solo per l'art. 31.

In più la nostra riga di collaudo prometteva una cosa sbagliata: che un modulo con l'elenco
dei rilievi vuoto fosse valido. Lo schema dell'Autorità lo rifiuta.

## 2. Requisiti e vincoli

### Requisiti

| # | Requisito | Fonte | Come è stata letta | Obbligo o consiglio |
|---|---|---|---|---|
| R1 | Si pubblicano gli atti degli organismi indipendenti di valutazione o nuclei di valutazione, la relazione degli organi di revisione e tutti i rilievi della Corte dei conti, ancorché non recepiti | d.lgs. 33/2013, art. 31, c. 1 | riletto su Normattiva il 28/12/2026 | obbligo |
| R2 | Il modulo contiene uno solo dei tre gruppi (valutazione, revisione, controllo). I rilievi della Corte dei conti, se si compila quel modulo, sono almeno uno | schema ANAC art. 31, versione 1.0 (`oneOf`; `minItems: 1`) | riscaricato il 28/12/2026, identico a quello in `schemas/`; provato con il motore del plugin | obbligo per chi compila il modulo |
| R3 | Quando un obbligo non è applicabile la sottosezione lo dice: "L'obbligo di pubblicazione non è applicabile all'amministrazione" | PNA 2025, parte speciale trasparenza, par. 2.5.2 (delibera ANAC 19 del 28/01/2026) | riletto in PDF il 28/12/2026 | raccomandazione dell'Autorità; già fatto (TRASP-27) |
| R4 | Fra gli esempi di sezione non strutturata bene c'è la "presenza di sottosezioni non compilate" | stesso paragrafo | riletto il 28/12/2026 | indicazione dell'Autorità. Gli esempi che fa riguardano l'obbligo che non trova attuazione o non è compatibile con l'ente |
| R5 | Se l'ente non ha svolto l'attività a cui si riferiscono i dati, "per ciascuna categoria di dati non pubblicati, espliciti le ragioni, nella pertinente sottosezione", per esempio "nel corso dell'anno 2024 non sono stati conferiti incarichi" | ANAC, FAQ in materia di trasparenza, "Quesiti di natura generale", n. 9 (aggiornate al 7/2/2024). La n. 10 è il caso dell'obbligo non applicabile, come R3 | consultata sul sito dell'Autorità il 28/12/2026 | indicazione dell'Autorità |

### Vincoli

- **La FAQ non nomina i rilievi della Corte dei conti.** Gli esempi di R5 sono incarichi,
  concorsi e gare. Applicare la stessa regola ai rilievi, che non sono un'attività dell'ente
  ma di chi lo controlla, è una nostra lettura.
- **"Non applicabile" non è la risposta giusta** a "nessun rilievo": sarebbe una
  dichiarazione falsa, perché l'obbligo c'è.
- **Il plugin non può sapere se i rilievi ci sono.** Lo può dichiarare solo l'ente: nessuna
  frase stampata da sola.
- I nomi dei campi degli schemi non compaiono nel PHP (T-32).
- Una lettura fallita non vale mai come "voce vuota".

## 3. Le scelte

- **S1. La riga di collaudo si corregge.** Senza niente da pubblicare il modulo non si
  compila, e la voce lo dice in un altro modo: "non applicabile" se l'obbligo non riguarda
  l'ente, un testo dell'ente se l'obbligo vale ma non c'è niente.
- **S2. La frase la scrive l'ente**, come normale contenuto della voce, sul
  modello di R5: "Nel corso dell'anno 2026 non sono pervenuti rilievi della Corte dei conti".
  Il periodo va scritto, perché la frase è vera solo per quel periodo. Si può già fare oggi: ha una
  data di aggiornamento, un autore nel registro e una fine della pubblicazione. Nessun
  quarto stato e nessuna frase automatica: gli stati previsti dalle fonti sono tre.
- **S3. Il modulo spiega.** Oggi chi salva il modulo dei rilievi senza rilievi legge tre
  volte "Manca un campo obbligatorio", una per ciascun gruppo: il gruppo rimasto vuoto non
  entra nel dato e lo schema ne vuole uno. Quando il dato non è conforme, sotto il
  messaggio del riquadro si aggiunge una frase: se non c'è niente da pubblicare il modulo
  non va compilato, e come si dichiara. La frase è una sola, uguale per ogni schema.
- **S4. Un avviso per le voci vuote.** Nella schermata "Stato delle voci", sotto l'elenco
  delle voci senza stato, un secondo elenco: le voci dichiarate "applicabili" che al
  cittadino appaiono vuote, con le due strade per rimediare. Solo un avviso all'ente: non
  blocca niente e non si vede sul sito.

  Non contano come vuote:
  - le voci che contengono altre voci;
  - quelle con contenuti pubblicati, dati su modulo che il cittadino vede, un rinvio o un
    collegamento che si vede;
  - la voce del responsabile e quella dell'accessibilità, se il dato è compilato;
  - la voce dell'accesso civico, se le istruzioni sono compilate. Il registro degli accessi
    stampa sempre qualcosa, quindi da solo non basta;
  - le voci dei piani assorbiti dal PIAO, che rimandano alla voce del PIAO.

  Contano come vuote, anche se sulla pagina una riga c'è:
  - la voce del PIAO con la sola frase "pubblicato in questa voce" e nessun contenuto;
  - la voce il cui modulo è sospeso per un difetto del catalogo degli schemi, se non ha
    altro: il cittadino vede solo un avviso. Accanto al nome si dice il motivo;
  - la voce che mostra solo il dato di un altro organo. Il modulo dell'art. 31 è uno per tre
    voci, e la pagina mostra il dato intero in ciascuna: gli atti dell'organismo di
    valutazione compaiono anche sotto la Corte dei conti, che di suo non ha niente. A quale
    voce appartiene il dato lo dicono i modelli CSV dell'Autorità, uno per voce; nel dubbio
    il dato vale. Se i file che lo dicono non si leggono, vale la regola dei guasti qui sotto. Anche qui si dice il motivo. Aggiunto scrivendo il codice, perché senza
    questo il caso da cui parte la scheda non sarebbe stato segnalato.

  Contano anche le versioni già pubblicate di un dato tornato in bozza, perché la pagina le
  mostra.

  **Guasti.** L'elenco parte dalle letture che distinguono il guasto dall'assenza (stati,
  rinvii, collegamenti, piano, responsabile, accesso civico, accessibilità, contenuti e
  dati), non da quelle usate per la pagina pubblica, che davanti a un guasto rispondono
  "niente". Se una sola fallisce, la schermata dice che non si è potuto controllare e non
  mostra l'elenco. Contenuti e dati si leggono una volta per tutte le voci insieme.

## 4. Come si prova

Righe T-252..T-255 di [collaudo.md](../collaudo.md), con le letture guastate una per una.

## 5. Decisioni

Approvate il 28/12/2026: S4, l'avviso per le voci applicabili ma vuote, e S2, la frase scritta
dall'ente invece di una frase pronta del plugin.

## 6. File toccati

`src/class-voci-vuote.php` (nuovo), `src/class-schermata-stati.php` (elenco),
`src/class-scheda-voce.php` (spiegazione), `src/class-rinvii.php` e
`src/class-collegamenti.php` (le voci in cui il rimando si vede), prove in
`tests/VociVuoteTest.php`, `tests/PubblicazioneVociTest.php` e `tests/ModuloTest.php`.

## 7. Gap

- Un gruppo della valutazione del tutto vuoto passa la validazione dello schema. Dal
  riquadro non può nascere, perché un gruppo senza valori non entra nel dato.
- Per i revisori lo schema chiede sempre la relazione al bilancio di previsione, mentre la
  tabella della pagina ANAC la segna come opzionale. Vale lo schema, che è ciò con cui si
  valida: chi ha solo la relazione al consuntivo usa un contenuto della voce.
- L'elenco si calcola quando si apre la schermata: non parte nessun avviso in bacheca o per
  posta.
