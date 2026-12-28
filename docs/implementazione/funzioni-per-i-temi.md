# Funzioni per i temi: gli indirizzi del piè di pagina

Righe di collaudo T-249..T-251 (T-251 anche senza il componente comune). Versione 0.13.0-alpha.

## 1. Il problema

Due collegamenti stanno su ogni pagina del sito: la dichiarazione di accessibilità e la
sezione "Amministrazione trasparente". Il componente conosce già i due indirizzi (il primo
nella schermata Accessibilità, il secondo come pagina della sezione), ma un tema non ha un
modo stabile per chiederli: dovrebbe leggere le opzioni interne del componente, che possono
cambiare forma, oppure chiedere all'ente di scrivere l'indirizzo una seconda volta.

## 2. Requisiti

| Requisito | Fonte | Come è stata letta | Obbligo o consiglio |
|---|---|---|---|
| La dichiarazione di accessibilità è pubblicata sul sito del soggetto erogatore | l. 4/2004, art. 3-quater, c. 4 | riletta su Normattiva il 28/12/2026 | obbligo |
| Il collegamento ricevuto da AgID si espone nel piè di pagina con la dicitura «Dichiarazione di accessibilità» | linee guida AgID sull'accessibilità degli strumenti informatici, PA, par. 4.1 | riletto nel PDF del sito AgID il 28/12/2026 | obbligo secondo AgID |
| Nella pagina iniziale c'è una sezione denominata «Amministrazione trasparente» | d.lgs. 33/2013, art. 9, c. 1 (TRASP-01) | riletto su Normattiva il 28/12/2026 | obbligo per la pagina iniziale; il piè di pagina è un consiglio |

Vincoli:

- un indirizzo si scrive una volta sola;
- mai un collegamento che non si apre: niente indirizzo se manca, se non è valido o se
  la pagina non è pubblica;
- un guasto di lettura non dà mai un indirizzo vecchio o inventato;
- nessuna opzione interna del componente fuori dal componente.

## 3. Le scelte

- **Due funzioni nello spazio globale**, `trasparenza_pa_indirizzo_dichiarazione()` e
  `trasparenza_pa_indirizzo_sezione()`, che restituiscono sempre una stringa, vuota quando
  non c'è niente da mostrare. Il tema le chiama dietro `function_exists()`.
- **La dichiarazione** è quella dichiarata nella schermata Accessibilità, già validata in
  HTTPS. Vale anche se il componente non si è avviato: è un indirizzo esterno, e il sito
  deve continuare a mostrarlo.
- **La sezione** è la pagina scelta come pagina della sezione, solo se pubblicata, senza
  password e con il codice breve della sezione (stesse condizioni del codice breve della
  pagina iniziale, TRASP-01). Vuota se il componente non si è avviato, perché la sezione
  allora non funziona.
- Nessuna impostazione nuova, nessun testo nuovo: i nomi dei collegamenti li scrive il tema,
  con le diciture fissate dalle fonti: «Dichiarazione di accessibilità» (AgID, par. 4.1) e
  «Amministrazione trasparente» (art. 9, c. 1). Il README le riporta.

## 4. Gap

- Il controllo della pagina iniziale (TRASP-01) legge il collegamento dove il tema lo
  scrive: non serve un passo in più, ma la prova è nel tema.
