# Scheda di implementazione: convivenza con l'albo pretorio

Scheda scritta prima delle prove e completata a lavoro finito. Serve TRASP-17 per la parte che
riguarda le politiche opposte e i cicli di vita indipendenti; la parte sullo stesso documento
pubblicato in tutte e due le sezioni resta fuori (vedi sezione 7).

## In parole semplici

**Cosa dice la norma.** La sezione "Amministrazione trasparente" deve essere raggiungibile dai
motori di ricerca: l'art. 9 del d.lgs. 33/2013 vieta di impedirne l'indicizzazione. L'albo
pretorio ha la regola opposta, perché pubblica atti con dati personali per un tempo limitato e i
provvedimenti del Garante chiedono che non finiscano negli indici dei motori. Sullo stesso sito
le due regole devono valere insieme, ciascuna sulle sue pagine.

**Cosa costruiamo.** Nessuna funzione nuova: un modo di provare i due plugin accesi insieme, con
il componente comune, come saranno sul sito vero. Oggi ogni plugin si prova da solo, e un errore
che nasce solo dalla convivenza (un plugin che toglie dai motori anche le pagine dell'altro, o
che cambia il comportamento dell'altro) non lo vede nessuno.

**Come si prova.** Una suite separata carica componente comune, albo e trasparenza. Fa due cose:

1. rilancia tutte le prove della trasparenza con l'albo acceso, così ogni comportamento già
   provato (scadenze, file, pagina pubblica, permessi, importazione) si riprova in convivenza;
2. aggiunge le prove proprie della convivenza: avvio congiunto, indicizzazione invertita sulle
   pagine, mappa del sito.

## 1. File toccati

- `bin/installa-albo.sh` (nuovo): procura l'albo pretorio a una revisione fissata del suo
  repository pubblico, come `bin/installa-core.sh` fa con il componente comune.
- `tests/avvio-comune.php`: un parametro in più per caricare l'albo fra il componente comune e
  la trasparenza.
- `tests/bootstrap-con-albo.php`, `phpunit-con-albo.xml.dist`, `phpunit-con-albo-tutte.xml.dist`
  (nuovi): la suite della convivenza, in due avvii.
- `tests/ConAlboTest.php` (nuovo): le prove proprie.
- `phpunit.xml.dist`: esclude `ConAlboTest.php` dalla suite normale, dove l'albo non c'è.
- `composer.json`: comando `test:con-albo`.
- `.github/workflows/ci.yml`: un passo in più.
- `docs/collaudo.md`, `docs/requisiti.md`, questa scheda.

Nessun file in `src/`.

## 2. Requisiti serviti

| Requisito | Cosa copre questa unità |
|---|---|
| TRASP-17 | politiche di indicizzazione opposte, ciascuna sulle sue pagine; cicli di vita indipendenti |
| TRASP-03 | solo il lato della convivenza: l'albo non toglie dai motori le pagine della sezione |

## 3. La revisione dell'albo

L'albo si prende dal repository pubblico, alla revisione `97e566b` di `main` (versione
0.8.0-alpha, interfaccia del componente comune richiesta 1.14.0, la stessa che la trasparenza
prova con `bin/installa-core.sh`). La prima versione di questa scheda fissava `74e9b8f`
(interfaccia 1.11.0); l'aggiornamento porta nelle prove i lucchetti comuni, la defissione,
l'oscuramento e lo storico pubblico dell'albo. Una revisione fissa, e non un ramo, per la stessa ragione del
componente comune: un cambiamento dell'albo entra in queste prove con una modifica leggibile di
`bin/installa-albo.sh`, non da solo fra due esecuzioni.

## 4. Cosa provano le righe

- **T-148, avvio congiunto.** Le tre sezioni (albo, storico pubblico dell'albo, trasparenza)
  sono registrate, ciascuna con la sua politica: albo e storico con indicizzazione vietata e
  scaduti irraggiungibili, trasparenza con indicizzazione consentita e scaduti in archivio. Ogni
  tipo di contenuto sta nella sua sezione. Né la trasparenza né il componente comune lasciano
  avvisi in bacheca (quelli dell'albo sulla sua configurazione sono suoi).
- **T-149, indicizzazione invertita.** La pagina con il codice breve dell'albo porta il divieto
  ai motori, nel sorgente (`noindex`) e nell'intestazione (`X-Robots-Tag`). La pagina della
  sezione, anche aperta su una voce, non porta nessun divieto. Una pagina che contiene tutti e
  due i codici brevi porta il divieto: vince l'albo (sezione 6).
- **T-150, mappa del sito.** La pagina della sezione è nella mappa del sito delle pagine, quella
  dell'albo no.
- **T-151, cicli di vita indipendenti.** Con l'albo registrato accanto, un contenuto della
  trasparenza con la fine della pubblicazione nel futuro compare negli elenchi; con la fine a
  ieri risulta scaduto e sparisce, e la sua politica resta quella della trasparenza. Il
  componente comune governa la scadenza per tipo di contenuto, quindi un atto dell'albo e un
  contenuto della trasparenza scadono ciascuno con la sua data e la sua regola.

**In più, un controllo largo ma più debole.** Tutte le prove della suite normale girano anche con
il codice dell'albo caricato (`phpunit-con-albo-tutte.xml.dist`), tranne quelle dell'avvio
(`AvvioTest`), che controllano che la bacheca resti vuota e troverebbero gli avvisi di
configurazione dell'albo. Qui l'albo è presente con i suoi agganci a WordPress (interrogazioni,
contenuti, motori, mappe, salvataggi), che restano attaccati per tutto l'avvio, ma **non sempre
con le sue registrazioni nel componente comune**: molte prove azzerano le sezioni e i tipi
registrati e riavviano solo la trasparenza, e da lì in poi l'albo non risulta più registrato.
Riaccenderlo dopo ogni azzeramento vorrebbe dire ripetere nelle prove della trasparenza la
procedura interna d'avvio dell'albo, che non è un'interfaccia pubblica. Per questo la convivenza
con le registrazioni di tutti e due la provano solo T-148..T-151, nel loro avvio.

## 5. Modi di guasto

| Guasto | Comportamento |
|---|---|
| Albo non procurato | la suite della convivenza si ferma subito con il messaggio "eseguire bin/installa-albo.sh" |
| Albo a una revisione che chiede un'altra interfaccia del componente comune | l'albo non si avvia e T-148 è rossa |

## 6. Dubbi annotati

**Una pagina con tutti e due i codici brevi.** Il divieto dell'albo vale per tutta la pagina,
quindi anche la sezione della trasparenza esce dagli indici. Le due regole qui si scontrano; la
lettura scelta è la più prudente, perché il divieto dell'albo protegge dati personali e non si
indebolisce per far posto all'altra regola. La soluzione è tenere le due sezioni su pagine
diverse. Un avviso nella schermata della trasparenza che lo segnali è possibile, ma è una
funzione nuova e la decide l'utente.

## 7. Cosa deliberatamente non fa

- **Lo stesso documento in tutte e due le sezioni senza duplicare il file** (seconda parte di
  TRASP-17). Oggi il componente comune lega ogni file depositato a un solo contenuto e lo sposta
  nella cartella protetta: per condividerlo serve un meccanismo nuovo nel componente comune.
  TRASP-17 resta quindi "in corso".
- Non prova l'albo con la trasparenza accesa: è il lavoro del repository dell'albo.
- Non cambia nessun comportamento dei due plugin.

## 8. Lo stesso documento in tutte e due le sezioni: una copia per sezione (T-168, T-169)

Parte aggiunta dopo la prima unità, scritta prima delle prove.

**In parole semplici.** Capita che lo stesso documento debba stare sia all'albo (per il tempo
della pubblicità legale) sia in "Amministrazione trasparente" (per gli anni che chiede il d.lgs.
33/2013). La scelta fatta per l'albo il 31 ottobre 2026 (riga ALBO-15 del suo collaudo) è di
caricarlo **due volte, una copia per sezione**, ciascuna con la sua vita: quando l'atto lascia
l'albo la sua copia non si scarica più, mentre quella della trasparenza resta; se si oscura la
copia dell'albo, quella della trasparenza non cambia. Il prezzo è dichiarato: per oscurare il
documento ovunque si oscurano tutte e due le copie.

Le due righe dell'albo si provano qui, nella suite della convivenza, d'accordo con il
repository dell'albo, che le segna come provate da queste righe e non le scrive una seconda
volta.

**Cosa si prova.**

- **T-168.** Lo stesso contenuto di file si carica come documento principale di un atto
  dell'albo, pubblicato con il passaggio vero, e come documento di un contenuto della
  trasparenza mostrato in una voce. Sono due documenti distinti, con file distinti sul disco.
  Prima, tutti e due si scaricano da un visitatore anonimo, e il file è quello caricato
  (impronta calcolata dalla prova, non dal componente). Poi l'atto si toglie dall'albo
  (defissione): nello stesso istante la copia dell'albo non esce più dal punto pubblico di
  consegna, la pagina dell'albo non la elenca, e la copia della trasparenza si scarica ancora,
  identica. Lo stesso con un secondo atto lasciato scadere, con l'orologio oltre la fine e il
  compito pianificato mai eseguito.
- **T-169.** Con le due copie, si oscura quella dell'albo con la sostituzione per oscuramento:
  l'albo consegna la versione oscurata e non più quella uscente; nello stesso istante la copia
  della trasparenza si scarica ancora ed è identica a prima, il suo file sul disco non è
  cambiato e il contenuto della trasparenza ha ancora lo stesso documento.

**Le strade dell'albo.** Che un atto fermo o scaduto non si raggiunga da nessuna strada
dell'albo lo provano una per una le prove dell'albo nel suo repository. Qui si guarda il punto
pubblico di consegna, che è la strada da cui un file esce davvero, e la pagina dell'albo, per
tutte e due le copie nello stesso istante: è la parte che solo una prova con i due plugin
accesi insieme può vedere.

**Come si costruisce l'atto.** Con le funzioni pubbliche dell'albo (durata del tipo, anno del
repertorio, scelta sui festivi, pubblicazione, defissione, oscuramento), senza i suoi aiuti di
prova: quelli azzerano le registrazioni del componente comune, compresa la sezione della
trasparenza. Le prove stanno in un file loro, `tests/ConAlboDocumentiTest.php`, nello stesso
avvio di T-148..T-151 e dopo di loro.

**Rotture previste.** L'albo che consegna ancora i documenti di un atto defisso; il componente
comune che non guarda la fine di un atto scaduto; il componente comune che applica a ogni
documento la regola della sezione dell'albo; l'oscuramento che riscrive anche le altre copie
dello stesso file; la prova che carica un solo documento per tutte e due le sezioni.

**Com'è andata.** Le prove sono verdi alla prima esecuzione: i due plugin tengono già separate
le due copie, e questa parte non cambia niente in `src/`. Suite della convivenza: 7 prove
(T-148..T-151 più tre per T-168..T-169), controllo largo 379 prove; suite normale 392 prove;
PHPCS e T-32 puliti.

Rotture volute, una per volta, nelle copie di albo e componente comune dell'ambiente di prova
(mai nei loro repository) o nella prova stessa. Tutte rosse, sull'asserzione attesa.

| Rottura | Dove | Prova rossa |
|---|---|---|
| Documenti di un atto defisso consegnati: tolti insieme il controllo dello stato e quello della fine nel componente comune e quello dello stato nell'albo | componente comune e albo | T-168, defissione |
| Fine dell'atto non guardata alla consegna | componente comune | T-168, scadenza |
| Condizione dei documenti dell'albo applicata a ogni documento | componente comune | T-168 e T-169, "prima" della copia della trasparenza |
| Versione uscente ancora consegnata dopo l'oscuramento | albo | T-169 |
| Oscuramento che riscrive anche il file della copia della trasparenza | prova | T-169 |
| Un solo documento per le due sezioni | prova | T-168 e T-169 |

**Equivalenza dichiarata.** Togliere uno solo dei tre controlli sull'atto defisso lascia la prova
verde: la defissione cambia lo stato e porta la fine al giorno prima, e il componente comune e
l'albo guardano tutti e due lo stato, quindi ogni controllo da solo basta a fermare la copia. La
rottura che conta li toglie insieme.

**Non provato qui.** Le altre strade dell'albo (elenco, storico pubblico, consultazione riservata
degli scaduti) per un atto fermo o scaduto: le provano le prove dell'albo nel suo repository.

## Com'è andata

Le prove della convivenza sono verdi alla prima esecuzione: oggi i due plugin convivono come
devono, e questa unità non cambia niente in `src/`. Due cose venute dal lavoro:

- la convivenza gira in **due avvii** e non in uno: molte prove della suite normale azzerano le
  sezioni del componente comune e riavviano solo la trasparenza, quindi dopo di loro l'albo non
  risulta più registrato. Le righe T-148..T-151 girano in un avvio loro, prima di qualunque
  azzeramento; il controllo largo è l'altro avvio, con il limite dichiarato in sezione 4 (rilievo
  della rilettura: in una prima versione T-151 era il controllo largo, e prometteva più di quanto
  provasse);
- il divieto ai motori del componente comune vale per tipo di contenuto, e le pagine con i codici
  brevi sono pagine di WordPress: per questo T-149 non vede una trasparenza dichiarata "vietata",
  che resta compito di T-148. Il divieto sulla pagina dell'albo lo mette l'albo stesso.

Suite in locale: 366 prove verdi nella suite normale, più le due separate; convivenza 4 prove
(T-148..T-151) più 353 del controllo largo (le 366 senza le 13 dell'avvio). PHPCS e T-32 puliti. GitHub
Actions è fermo per la fatturazione, quindi la verifica in CI manca, compreso il nuovo passo.

**Rotture volute**, una per volta, in tutti e tre i componenti (quelle sull'albo e sul componente
comune nella copia dell'ambiente di prova, mai nei loro repository). Tutte rosse.

| Rottura | Dove | Prova rossa |
|---|---|---|
| Trasparenza dichiarata con indicizzazione vietata | trasparenza | T-148 |
| Un avviso in bacheca all'avvio della trasparenza | trasparenza | T-148 |
| Albo senza divieto nel sorgente della sua pagina | albo | T-149 |
| Albo che mette il divieto su ogni pagina | albo | T-149 |
| Pagina dell'albo nella mappa del sito | albo | T-150 |
| Albo che toglie dalla mappa tutte le pagine | albo | T-150 |
| Componente comune che vieta ogni richiesta | componente comune | T-149 |
| Albo che nasconde i contenuti della trasparenza dagli elenchi | albo | controllo largo |
| Contenuto scaduto della trasparenza ancora negli elenchi | componente comune | T-151 |
| Albo che nasconde i contenuti della trasparenza solo quando è registrato | albo | T-151 |
| Suite della convivenza senza l'albo caricato | prove | T-148..T-150 (errore) |

## Norme e fonti

| Regola | Norma | Fonte, e se è verificata |
|---|---|---|
| La sezione si lascia indicizzare | d.lgs. 33/2013, art. 9 (TRASP-03) | `docs/requisiti.md` di questo repository |
| Albo e trasparenza convivono con politiche opposte | d.lgs. 33/2013 (TRASP-17) | `docs/requisiti.md` |
| Lo stesso documento si carica una volta per sezione, ciascuna copia con la sua vita | finalità e durate diverse fra pubblicità legale e trasparenza (ALBO-15 dell'albo, TRASP-17) | `docs/collaudo.md` del repository dell'albo, due righe di ALBO-15 rilette per questa unità; la scelta della copia per sezione è del 31 ottobre 2026 |
| L'albo vieta l'indicizzazione | indicazioni del Garante, che raccomanda i metatag (ALBO-06 dell'albo) | `docs/requisiti.md` del repository dell'albo, riga ALBO-06, riletta per questa unità; il provvedimento del Garante non è riletto |
