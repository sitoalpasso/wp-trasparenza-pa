# Il PIAO nella sezione

Scheda dei requisiti, 21 dicembre 2026, scritta prima delle prove e del codice. Primo
passo del punto 3 del [piano](piano-requisiti-aperti.md): TRASP-14. Righe nuove da T-218.

## 1. Il problema, in parole semplici

Dal 2022 le pubbliche amministrazioni con più di cinquanta dipendenti non scrivono più
un piano anticorruzione a sé: lo scrivono come una parte di un piano unico, il PIAO
(Piano integrato di attività e organizzazione). Nello stesso piano unico sono finiti anche
il piano della performance e altri piani. Quelle con meno di cinquanta dipendenti fanno un
PIAO ridotto. Chi non è una pubblica amministrazione in senso stretto (per esempio una
società controllata) il PIAO non lo fa, e continua con il suo piano anticorruzione.

L'albero ufficiale della sezione invece ha ancora le voci dei piani di prima: "Piano
triennale per la prevenzione della corruzione e della trasparenza" sotto Disposizioni
generali, "Piano della Performance" sotto Performance, "Prevenzione della Corruzione"
sotto Altri contenuti. Oggi il plugin lascia caricare un documento in ognuna, ma:

- la pagina non dice a chi legge che, per quell'ente, il piano anticorruzione è una parte
  del PIAO, e chi cerca "il piano anticorruzione" non sa che deve aprire il PIAO;
- le voci dei piani assorbiti restano vuote, e sembrano un obbligo mancato, oppure l'ente
  carica lo stesso file due o tre volte, con il rischio che le copie non coincidano;
- niente ricorda che il PIAO si aggiorna ogni anno entro il 31 gennaio.

Il plugin non scrive il PIAO e non decide se l'ente è tenuto a farlo: deve permettere di
pubblicarlo nel posto giusto e farlo trovare da tutte le voci che lo chiedono.

## 2. Requisiti e vincoli

### Requisiti (da dove vengono)

| # | Requisito | Fonte | Come è stata letta | Obbligo o consiglio |
|---|---|---|---|---|
| R1 | Le pubbliche amministrazioni dell'art. 1, c. 2, d.lgs. 165/2001 con più di cinquanta dipendenti, escluse le scuole, adottano il PIAO entro il 31 gennaio di ogni anno; dura tre anni e si aggiorna ogni anno | d.l. 80/2021 conv. l. 113/2021, art. 6, cc. 1-2 | riletto su Normattiva il 21/12/2026 | obbligo, per chi è tenuto |
| R2 | Il PIAO e i suoi aggiornamenti si pubblicano entro il 31 gennaio sul sito istituzionale e si mandano al Dipartimento della funzione pubblica | stesso articolo, c. 4 | riletto su Normattiva il 21/12/2026 | obbligo, per chi è tenuto |
| R3 | Il PIAO è solo in formato digitale ed è pubblicato sul sito del Dipartimento e su quello di ciascuna amministrazione; se il termine per il bilancio di previsione è rinviato, il termine del PIAO slitta a trenta giorni dopo l'approvazione del bilancio | d.m. 30 giugno 2022, n. 132, artt. 7 e 8, c. 2 | riletti su Normattiva il 21/12/2026 | obbligo |
| R4 | Le amministrazioni con meno di cinquanta dipendenti fanno un PIAO semplificato | d.m. 132/2022, art. 6; d.l. 80/2021, art. 6, c. 6 | riletti su Normattiva il 21/12/2026 | obbligo, in forma ridotta |
| R5 | Per chi è tenuto al PIAO, il piano anticorruzione, il piano della performance, il piano dei fabbisogni, il lavoro agile e le azioni positive sono assorbiti nelle sezioni del PIAO, e ogni richiamo a quei piani vale come richiamo alla sezione del PIAO | d.P.R. 24 giugno 2022, n. 81, art. 1, cc. 1-2 | riletto su Normattiva il 21/12/2026 | obbligo |
| R6 | Nella sezione si pubblicano il piano anticorruzione (lett. a) e il piano della performance (lett. b) | d.lgs. 33/2013, art. 10, c. 8 | riletto su Normattiva il 21/12/2026 | obbligo |
| R7 | Nel modello ufficiale della mappa dei link la voce del piano anticorruzione sotto Disposizioni generali si chiama `piao_yyyy`: il PIAO sta lì | Guida ANAC, modello urlmap 2.0 (18/09/2026) | riletto il 20/12/2026 per la mappa dei link | indicazione ANAC più recente: vale lei (regola di Andrea del 20/12/2026) |
| R8 | Il Piano nazionale anticorruzione orienta i piani anticorruzione delle pubbliche amministrazioni dell'art. 1, c. 2, d.lgs. 165/2001 e, per gli altri soggetti dell'art. 2-bis, c. 2, d.lgs. 33/2013, misure anticorruzione che integrano quelle del d.lgs. 231/2001: questi soggetti non fanno il PIAO | l. 190/2012, art. 1, c. 2-bis | riletto su Normattiva il 21/12/2026 | obbligo, per quei soggetti |
| R9 | Ogni PIAO resta pubblicato cinque anni dal 1° gennaio dell'anno dopo, quindi i PIAO degli anni passati restano | d.lgs. 33/2013, art. 8, c. 3 | riletto per la PR #42 | obbligo (il plugin lo fa già per ogni contenuto) |

Cercata anche una regola ANAC su dove mettere il PIAO dentro la sezione: non c'è un
testo vincolante oltre al modello della mappa (R7). Alcune guide di terzi indicano "Atti
generali"; il modello ANAC più recente indica la voce del piano anticorruzione, e quello
si segue.

### Vincoli

- **Non tutti fanno il PIAO.** Il plugin serve tutti i soggetti dell'art. 2-bis: non può
  dare per scontato che l'ente abbia il PIAO, e un valore predefinito sbagliato
  scriverebbe sul sito una cosa falsa. Quindi nessun valore predefinito.
- **L'albero è un dato ufficiale.** I nomi delle voci non si cambiano: si aggiunge una
  spiegazione, non si rinomina.
- **Il termine del 31 gennaio non è sicuro.** Può slittare con il bilancio (R3). Un
  promemoria sì, un errore pubblico no.
- **Il contenuto è dell'ente.** Cosa c'è nel PIAO, e se è aggiornato, lo decide e ne
  risponde l'ente.
- **Regole del repository**: nessun nome di campo degli schemi nel codice, nonce e
  permesso su ogni salvataggio, registro di ogni cambio, lettura dalla banca dati che
  distingue "assente" da "lettura fallita".

## 3. Le scelte

### Già decise dal piano

- **S1. Il PIAO è un contenuto come gli altri**, messo nella voce "Piano triennale per la
  prevenzione della corruzione e della trasparenza": documenti protetti dal componente
  comune, avvisi sui PDF, data di aggiornamento, cinque anni di pubblicazione, PIAO degli
  anni passati che restano. Il piano parlava di "indirizzo e data di adozione" come campi a
  sé: non servono, perché il contenuto ha già documenti e data, e un indirizzo esterno
  (il portale del Dipartimento) non basta, visto che la legge chiede la pubblicazione sul
  sito dell'ente (R2).

### Proposte (da confermare)

- **P1. L'ente dice quale piano adotta.** Nelle impostazioni della sezione una scelta fra
  tre, senza valore predefinito: "PIAO"; "PIAO semplificato (meno di cinquanta
  dipendenti)"; "Piano anticorruzione o misure integrative (soggetti non tenuti al PIAO)".
  Finché non si sceglie, la bacheca lo chiede, e sul sito non compare nessuna frase sul
  PIAO. Ogni cambio va nel registro.
- **P2. Una frase sulla voce del piano.** Se l'ente ha scelto il PIAO (anche semplificato),
  sotto il titolo della voce del piano anticorruzione compare: "Il piano anticorruzione è
  la sezione «Rischi corruttivi e trasparenza» del PIAO (art. 6 d.l. 80/2021; d.P.R.
  81/2022, art. 1, c. 2)". Con la terza scelta non compare niente.
- **P3. Un collegamento dalle voci dei piani assorbiti.** Se l'ente ha scelto il PIAO,
  nelle voci "Piano della Performance" e "Prevenzione della Corruzione" compare una riga
  "Contenuto nel PIAO" con il collegamento alla voce del piano anticorruzione, sopra i
  contenuti che l'ente ci mette comunque (per esempio la relazione del responsabile).
  Così la voce non sembra vuota e il file si carica una volta sola. Quali voci sono
  "assorbite", con la fonte, sta nel file dell'albero (versione nuova), non nel codice.
  La "Relazione sulla Performance" non è assorbita e resta com'è.
- **P4. Un promemoria in bacheca, non sul sito.** Se l'ente ha scelto il PIAO e, dopo il
  31 gennaio, nella voce del piano non c'è un contenuto pubblicato o aggiornato
  nell'anno, la bacheca lo ricorda, dicendo che il termine può slittare con il bilancio.
  Sul sito pubblico nessun avviso.
- **P5. La mappa dei link non cambia**: `piao_yyyy` punta già alla voce del piano.

## 4. Cosa resta fuori

- Scrivere il PIAO, controllarne le sezioni o mandarlo al portale del Dipartimento.
- Decidere se l'ente è tenuto al PIAO: lo dichiara l'ente (P1).
- Le misure integrative del modello 231 come voce a sé: chi le adotta le carica nella
  stessa voce, come piano anticorruzione.

## 5. Norma e fonti

- d.l. 9 giugno 2021, n. 80, conv. l. 6 agosto 2021, n. 113, art. 6: riletto su Normattiva
  il 21/12/2026.
- d.P.R. 24 giugno 2022, n. 81, art. 1: riletto su Normattiva il 21/12/2026.
- d.m. 30 giugno 2022, n. 132, artt. 6, 7, 8 e 11: riletti su Normattiva il 21/12/2026.
- d.lgs. 33/2013, art. 10: riletto su Normattiva il 21/12/2026; art. 8, c. 3: riletto per
  la PR #42.
- Guida ANAC, modello urlmap 2.0: riletto il 20/12/2026 per la mappa dei link.
- l. 190/2012, art. 1, c. 2-bis: riletto su Normattiva il 21/12/2026.

## 6. Decisioni

Andrea, 23/12/2026: tutte le scelte come proposte. Sulla dichiarazione (P1): "Possiamo
creare il plugin che vada bene sia per pa che hanno il piao sia per quelle che non lo
hanno?", cioè l'ente dichiara il piano e il plugin si adatta, senza valore predefinito.

## 7. Com'è andata

- **Albero** versione 2026-12-23: la 2026-10-30-2 più il blocco `piao` e tre fonti
  (d.l. 80/2021 art. 6, d.P.R. 81/2022 art. 1, d.m. 132/2022). Formato in
  [alberatura.md](alberatura.md). La 2026-10-30-2 resta accanto.
- **Una precisazione rispetto a P3, presa dalla norma riletta.** Il PIAO semplificato
  comprende la parte sui rischi corruttivi ma non la sottosezione della performance (d.m.
  132/2022, art. 6, cc. 1, 3 e 4). Con il PIAO semplificato quindi rimanda alla voce del
  PIAO solo "Prevenzione della Corruzione", non "Piano della Performance". Le voci
  assorbite stanno nel file dell'albero per ciascun piano, con la fonte.
- **Frase sulla voce del PIAO**: cita la sottosezione «Rischi corruttivi e trasparenza»
  (d.m. 132/2022, art. 3, c. 1, lett. c), con la norma diversa per il PIAO intero e per
  quello semplificato.
- **Dove sta.** Classi `Piao` (dichiarazione, frase, collegamenti, avvisi) e
  `SchermataPiao` (sottomenu "Piano anticorruzione e PIAO"); opzione
  `trasparenza_pa_piano_adottato`, voce di registro `piano_adottato` con prima e dopo.
- **Promemoria**: dal 1° febbraio, nel fuso del sito, se la voce del PIAO non ha un
  contenuto pubblicato o aggiornato dal 1° gennaio. Solo in bacheca, a chi amministra la
  sezione.
- **Prove**: righe T-218..T-222; T-99 ora controlla la 2026-10-30-2 come file accanto,
  non più come versione in vigore.
- **Prove di rottura**: 14 rotture del codice nuovo, tutte prese; una dopo una prova in
  più (chi non amministra non vede l'avviso che chiede la dichiarazione).
- **Versione** 0.8.0-alpha.

### Dopo la prima revisione

- **Cinquanta dipendenti esatti.** Il d.l. 80/2021 dice "più di cinquanta" per il PIAO
  (art. 6, c. 1) e "meno di cinquanta" per quello semplificato (art. 6, c. 6). Con
  esattamente cinquanta la norma non dice: la schermata lo scrive e lascia la scelta
  all'ente.
- **Risultato conservato** (riga T-222). Il promemoria compare su ogni pagina della
  bacheca, quindi il conto degli aggiornamenti della voce del PIAO si conserva per sei
  ore. Lo svuotano ogni salvataggio, cestinamento o cambio di voce di un contenuto della
  sezione; una lettura fallita non si conserva.
- **Limite noto: il PIAO pubblicato a dicembre.** Se l'ente pubblica a dicembre il PIAO
  dell'anno dopo e poi non lo tocca più, a febbraio il promemoria compare lo stesso,
  perché l'aggiornamento risulta dell'anno prima. È solo un promemoria in bacheca: basta
  ignorarlo, o aggiornare il contenuto.
