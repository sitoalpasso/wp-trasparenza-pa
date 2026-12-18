# Segnalazione al responsabile della trasparenza

Scheda dei requisiti, 18 dicembre 2026, scritta prima delle prove e del codice. Terzo
passo del punto 1 del [piano](piano-requisiti-aperti.md): TRASP-28 (segnalazione nei due
stati di difformità). Righe di collaudo da T-182. Gli stati sono arrivati con la
[scheda degli stati del dato](stati-del-dato.md).

## In parole semplici

Oggi chi valida può dire che un dato è "pubblicabile provvisoriamente" o "non
pubblicabile", con il motivo, e il registro lo conserva. Le istruzioni dell'Autorità
dicono che in quei due casi il responsabile della validazione **lo segnala al
responsabile della prevenzione della corruzione e della trasparenza** (RPCT). Con questo
passo la segnalazione parte da sola, nel momento stesso del passaggio di stato, in tre
modi:

- resta **nel registro**, legata al passaggio che l'ha fatta nascere;
- arriva **per posta** all'indirizzo del responsabile già indicato nella sezione;
- si vede **nella bacheca** di chi amministra la sezione, finché il dato resta in uno dei
  due stati.

Il plugin non decide se il dato è difforme: lo decide chi valida. Il plugin fa in modo che
la decisione arrivi a chi deve saperla e che ne resti traccia.

## I requisiti

1. **Quando nasce.** Ogni passaggio riuscito verso "pubblicabile provvisoriamente" o "non
   pubblicabile" fa nascere una segnalazione. Anche un cambio del solo motivo, restando
   nello stesso stato, ne fa nascere una nuova: il responsabile deve leggere il motivo
   attuale. Il ritorno in bozza o il passaggio a validato non fanno nascere segnalazioni.
2. **Prima la traccia.** La segnalazione si scrive nel registro del componente comune
   prima dello stato, con un riferimento alla voce del passaggio. Se il registro la
   rifiuta, lo stato non cambia: un dato difforme senza segnalazione registrata non si
   ammette.
3. **Cosa dice.** Voce, stato, motivo, chi ha validato e quando, la versione dello
   schema, il collegamento alla voce nel pannello. Nessun valore del dato compilato: la
   posta esce dal sito, e il dato può contenere informazioni che non si mandano in giro.
   Il riquadro avvisa chi scrive il motivo di non metterci dati personali. Il motivo
   va solo nel corpo, in testo semplice, mai nell'oggetto: l'oggetto è un testo fisso con
   il nome della voce ripulito, senza a capo, così niente di libero entra nelle intestazioni.
4. **La posta.** Va all'indirizzo del responsabile indicato nella schermata del
   responsabile (già nel plugin, art. 43), una volta per segnalazione, dopo che lo
   stato è scritto e riletto e **dopo aver lasciato il blocco** della sezione: un server di
   posta lento non deve fermare gli altri salvataggi. L'esito dell'invio si aggiunge al
   registro con un riferimento alla segnalazione, ed è uno di quattro: consegnata al
   server di posta (vuol dire che il sito l'ha passata, non che è arrivata), non
   consegnata, responsabile senza indirizzo, indirizzo illeggibile (lettura fallita: non
   vale come "senza indirizzo"). Una posta non consegnata non annulla lo stato: lo dice il
   registro e lo dice la bacheca.
5. **La bacheca.** Chi ha il permesso di amministrare la sezione vede, sulla bacheca e
   nell'elenco delle voci, quante voci sono oggi in uno dei due stati, con il collegamento
   a ciascuna e il segno di quelle la cui posta non è stata consegnata al server di posta.
   L'elenco si ricava dallo stato letto, non da un ricordo a parte: quando il dato torna in
   bozza o viene validato la voce esce da sola. Il segno sulla posta viene dal registro e
   vale solo per lo stato attuale: si guarda l'ultima segnalazione della voce, e il suo
   esito conta solo se la segnalazione porta la stessa firma dello stato letto adesso
   (stato, motivo, dato e versione). Un esito di una segnalazione più vecchia non resta
   appeso a uno stato nuovo. Una lettura fallita, dello stato o del registro, si dice,
   non si prende per "nessuna segnalazione" o per "posta consegnata".
6. **Responsabile non indicato.** Il passaggio si fa lo stesso (vedi la scelta qui sotto),
   la segnalazione si registra, l'esito dell'invio dice "responsabile senza indirizzo" e la
   bacheca invita a indicarlo.
7. **Esito a chi valida.** Dopo il salvataggio chi ha validato legge se la posta è
   partita, oppure perché no.

## Due scelte, confermate il 18/12/2026

- **Responsabile non indicato: passaggio ammesso o fermato?** Proposta: **ammesso**, con
  segnalazione registrata e avviso in bacheca. Fermarlo impedirebbe di dire "non
  pubblicabile" proprio quando serve, e il dato non uscirebbe comunque.
- **Posta anche quando la difformità si chiude** (ritorno in bozza o validato)? Proposta:
  **no** per ora. La bacheca toglie la voce da sola e il registro conserva il passaggio;
  una seconda posta si può aggiungere dopo, se l'ente la chiede.

## Fuori da questo passo

- Aprire la pubblicazione delle voci validate o provvisorie: PR 1d.
- Un pulsante per rimandare una posta non arrivata: la bacheca la segnala, e il
  responsabile si raggiunge anche per altre strade.
- Altri destinatari oltre al responsabile.
- Limite noto: l'avviso della bacheca legge stato e segnalazioni di tutte le voci con uno
  stato, a ogni apertura della bacheca e dell'elenco delle voci, e ne mostra al massimo
  venti. Con qualche centinaio di voci regge; se servisse, si conserva un riassunto.

## Norme e fonti

| Requisito | Fonte | Come è stata letta |
|---|---|---|
| Il responsabile della validazione segnala al RPCT nei due casi di difformità | delibera ANAC 495/2024, Allegato 4 "Istruzioni operative" | letta il 14/12/2026 nella riproduzione del Quaderno ANCI sulla trasparenza dei comuni (maggio 2025); l'Allegato sul sito dell'Autorità non è stato riaperto |
| Il RPCT controlla l'adempimento degli obblighi e la qualità dei dati | d.lgs. 33/2013 art. 43, c. 1 | a memoria |
| Il responsabile indicato nella sezione | d.lgs. 33/2013 art. 43; schermata del responsabile già nel plugin (T-56..T-58) | come già scritto in `docs/requisiti.md` |
| Niente dati del modulo nella posta | Regolamento (UE) 2016/679 art. 5, c. 1, lett. c (minimizzazione) | a memoria, non riletto |

## Com'è andata

Costruito come scritto sopra, prove prima del codice, nella classe
`SegnalazioneResponsabile` e nel passaggio di `StatoDato`. Le due scelte sono state
confermate come proposte. Tre dettagli decisi scrivendo il codice:

- La segnalazione porta la firma dello stato che nasce. La bacheca cerca la segnalazione
  più recente con la firma dello stato letto adesso: una segnalazione scritta per uno
  stato che poi non si è potuto scrivere non copre quella giusta.
- Il componente comune, quando la lettura del registro fallisce, restituisce un elenco
  vuoto e non un errore. La bacheca guarda quindi anche l'errore della banca dati dopo
  ogni lettura del registro. Conviene una piccola correzione nel componente comune, da
  proporre a parte.
- Il titolo della posta è "[sito] Trasparenza: dato segnalato nella voce ..."; nome del
  sito e titolo della voce sono ripuliti su una riga.
- La posta esce sempre in testo semplice, anche se un altro plugin del sito fa uscire la
  posta come HTML: il tipo si fissa solo per questa posta e si rimette subito dopo.
  Punto sollevato in revisione.

Le rotture volute, ciascuna da sola, con `SegnalazioneResponsabileTest` e
`StatoDatoTest`, tutte rosse:

| Rottura | Prova rossa |
|---|---|
| Segnalazione solo per il non pubblicabile | T-182 |
| Registro che rifiuta la segnalazione ignorato | T-183 |
| Firma dello stato non scritta nella segnalazione | T-182, T-185 |
| Posta mandata tenendo il blocco | T-184 |
| Segnalazione non legata al passaggio | T-182 |
| Lettura fallita del responsabile presa per "senza indirizzo" | T-184 |
| Titolo della voce non ripulito | T-184 |
| Dato del modulo nella posta | T-184 |
| Posta rifiutata presa per consegnata | T-184, T-185 |
| Esito dell'invio non legato alla segnalazione | T-184, T-185 |
| Lettura fallita delle voci ignorata | T-185 |
| Stato illeggibile saltato | T-185 |
| Voci validate nell'elenco | T-185 |
| Lettura fallita del registro presa per elenco vuoto | T-185 |
| Esito preso da una segnalazione di un altro stato | T-185 |
| Segnalazione più vecchia presa al posto della più recente | T-185 |
| Avviso a chi non amministra la sezione | T-185 |
| Nessun invito a indicare il responsabile | T-186 |
| Avviso su altre schermate | T-186 |
| Avviso mancante nella bacheca | T-186 |
| Esito della posta inventato | T-185 |
| Posta in HTML se un altro plugin lo chiede | T-184 |
| Versione non passata alla posta | T-184 |
| Messaggio di un esito scambiato con un altro | T-184 |
