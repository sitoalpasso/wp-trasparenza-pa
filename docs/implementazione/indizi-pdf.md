# Avvisi sui PDF caricati: scansioni e struttura per l'accessibilità

Scheda dei requisiti, 20 dicembre 2026, scritta prima delle prove e del codice. Quinto e
ultimo passo del punto 2 del [piano](piano-requisiti-aperti.md): TRASP-20 e TRASP-15.
Righe nuove da T-214.

## 1. Il problema, in parole semplici

Nella sezione si caricano molti PDF: delibere, bilanci, curriculum, relazioni. Spesso sono
fogli stampati, firmati e poi passati allo scanner. Quel PDF è una fotografia: il testo
non si può cercare, copiare né leggere con un lettore di schermo, e un motore di ricerca
non lo capisce. La Guida dell'Autorità dice che un PDF della sezione non deve contenere
pagine fatte così, neanche una.

Anche un PDF nato dal computer può essere poco leggibile da chi usa le tecnologie
assistive, se è stato salvato senza la "struttura" (titoli, paragrafi, ordine di lettura),
senza titolo o senza la lingua.

Il sito non può rifare il documento: dipende da come l'ufficio lo produce. Oggi però chi
carica il file non riceve nessun segnale. Il plugin dell'albo questi segnali li dà già
(ALBO-13); la trasparenza no.

## 2. Requisiti e vincoli

### Requisiti (da dove vengono)

| # | Requisito | Fonte | Come è stata letta | Obbligo o consiglio |
|---|---|---|---|---|
| R1 | "I documenti PDF non devono contenere (neanche in parte) pagine ricavate tramite scansione di documenti cartacei" | Guida ANAC, pagina "Amministrazione trasparente" (aggiornata al 18/09/2026), parte sui formati | riletta il 20/12/2026 | obbligo, scritto come divieto |
| R2 | Il PDF è ammesso per i documenti testuali, "con PDF/UA consigliato per garantire accessibilità" (PDF/UA è il PDF con la struttura per le tecnologie assistive) | stessa pagina e stessa parte | riletta il 20/12/2026 | consiglio |
| R3 | Dati pubblicati in formato aperto, cioè "un formato di dati reso pubblico, documentato esaustivamente e neutro rispetto agli strumenti tecnologici" | d.lgs. 82/2005 (CAD), art. 1, c. 1, lett. l-bis), richiamato dalla Guida; d.lgs. 33/2013, art. 7 | CAD riletto su Normattiva il 20/12/2026; art. 7 riletto il 18/12/2026 | obbligo (il PDF ci rientra; una scansione no, perché il testo non c'è) |
| R4 | Accessibilità: informazioni "fruibili, senza discriminazioni, anche da parte di coloro che a causa di disabilità necessitano di tecnologie assistive" | l. 4/2004, art. 2, c. 1, lett. a) | riletta su Normattiva il 20/12/2026 | obbligo per il sito; per il singolo PDF il dettaglio sta nelle linee guida AgID, non rilette in questo passo |

### Vincoli

- **Il plugin non può rendere accessibile un PDF.** Può solo leggerlo e accorgersi dei
  difetti più frequenti. Quello che trova è un **indizio**, non una verifica: un PDF con
  la struttura può averla sbagliata, una scansione con il testo riconosciuto può restare
  poco leggibile.
- **Nessun blocco.** Il piano approvato dice "avvisi dichiarati come indizi": un indizio
  sbagliato non deve fermare una pubblicazione dovuta per legge.
- **Una sola copia del codice.** La stessa lettura esiste già nell'albo. Due copie vanno
  tenute uguali a mano, e prima o poi divergono (rischio scritto nel piano).
- **Limiti di lavoro.** Un PDF può essere grande o fatto apposta per essere pesante: la
  lettura ha un tetto di dimensione e di blocchi aperti, come nell'albo.
- **Niente dati nuovi da proteggere.** Si legge il file; si salva al più l'esito (quali
  indizi), mai il contenuto.

## 3. Le scelte

### Già decise (dal piano approvato)

- **S1. Due avvisi, come indizi, senza blocco**: "sembra una scansione" (TRASP-20) e
  "manca la struttura per l'accessibilità" (TRASP-15), con una frase che dice come
  rimediare e che la pubblicazione resta possibile.

### Proposte (da confermare)

- **P1. Dove sta la lettura dei PDF: nel componente comune.** Si sposta nel componente
  comune la lettura che oggi è nell'albo, con una PR sul componente prima di questa; la
  trasparenza la usa da lì, e l'albo passa a usarla con una PR piccola dopo. Costa un
  giorno in più e obbliga la trasparenza a chiedere la versione nuova del componente
  comune (oggi ne chiede una vecchia, la 1.14.0: è anche l'occasione per togliere i
  controlli fatti a mano sulle letture del registro, che il componente fa da solo dalla
  1.19.0). In alternativa la trasparenza ne tiene una copia sua. **Decisione chiesta ad
  Andrea.**
- **P2. Quattro indizi, non due.** La stessa lettura dà anche "senza titolo" e "senza
  lingua", che servono ai lettori di schermo e costano niente in più. Si mostrano tutti e
  quattro, come nell'albo.
- **P3. Quando si legge: una volta, al caricamento.** L'esito si salva con l'allegato,
  così il riquadro non rilegge i file a ogni apertura. I documenti caricati prima di
  questa versione si leggono la prima volta che il riquadro li mostra, e l'esito si salva.
  Vale per i file caricati dal riquadro e per quelli portati dall'importazione dalle
  pagine, che passano dallo stesso deposito.
- **P4. Dove si vede.** Nel messaggio che conferma il caricamento ("allegato aggiunto,
  ma sembra una scansione...") e nel riquadro dei documenti, sotto il nome di ogni PDF, a
  chi può modificare il contenuto. Non sulla pagina pubblica: un indizio non è un fatto
  da dichiarare ai cittadini.

## 4. Cosa resta fuori

- La verifica vera di accessibilità del PDF: si fa con uno strumento apposito, e la frase
  dell'avviso lo dice.
- Un elenco di tutti i PDF con indizi della sezione, per esempio dopo un'importazione
  grande: unità a parte, se serve.
- I file firmati in busta (`.p7m`) e gli altri formati: risultano "non controllati".

## 5. Prove previste (righe T-214 e seguenti)

- PDF piccoli scritti nella prova, ciascuno con un solo difetto, uno senza difetti, uno
  con i segni dentro un blocco compresso: l'esito giusto per ciascuno.
- Caricamento dal riquadro e dall'importazione: l'esito si salva una volta; un documento
  caricato prima si legge alla prima apertura e poi non più.
- Il riquadro mostra gli indizi con la frase di rimedio e dice che la pubblicazione resta
  possibile; la pubblicazione con indizi riesce.
- Il messaggio dopo il caricamento porta gli indizi; la pagina pubblica no.
- File troppo grande, cifrato, non PDF: "non controllato", con il motivo.

## 6. Com'è andata

- **Decisioni di Andrea, 20/12/2026.** Lettura dei PDF nel componente comune; le altre
  scelte come proposte.
- **Componente comune.** PR del componente comune, interfaccia 1.20.0:
  `conformita_core_indizi_pdf()` e le frasi di indizi e motivi. La trasparenza chiede
  ora la 1.20.0 e la prova con quella revisione (`bin/installa-core.sh`). I controlli
  fatti a mano sulle letture del registro restano: toglierli è una pulizia a parte.
- **Dove sta.** Classe `IndiziPdf`: legge al deposito dal riquadro, subito dopo aver
  lasciato il blocco della sezione, così chi salva in parallelo non aspetta la lettura
  (scelta della revisione). L'importazione tiene il blocco per tutti i file: legge i PDF
  copiati dopo averlo lasciato e mette l'avviso nella riga del rapporto, che la schermata
  mostra accanto a "copiato". L'esito si conserva nel metadato
  `_trasparenza_pa_indizi_pdf` dell'allegato; il riquadro lo legge da lì, e per gli
  allegati di prima legge il file alla prima apertura. Un file che non è PDF, per tipo e
  per nome, non ha avvisi.
- **Prove.** Le prove di compatibilità con il componente comune ora si calcolano dalla
  versione richiesta, invece di numeri scritti a mano.
- **Versione** 0.7.0-alpha.
- **Prove di rottura.** 11 rotture del codice nuovo, tutte prese, una dopo una prova in
  più (esito conservato senza la chiave "controllato"). In revisione anche il componente
  comune di `.wp-env.json`, fissato alla stessa revisione delle prove.
