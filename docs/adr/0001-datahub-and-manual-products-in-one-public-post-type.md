# DataHub-kohteet ja käsin lisätyt kohteet ovat samassa julkisessa sisältötyypissä ja samoissa ACF-kentissä

Toisin kuin circleone-ptv-lisäosan piilotetut ja vain luku -tilassa olevat sisältötyypit, kohteet tallennetaan yhteen julkiseen sisältötyyppiin, jonka jokaisella kohteella on oma sivunsa (`/matkailu/<kohde>/`). Listaus ja suodatus tehdään erillisellä matkailusivulla, eikä kategorioilla ole omia arkistosivuja. Sekä DataHub-kohteet että käsin lisätyt kohteet käyttävät samoja PHP:ssä rekisteröityjä ACF-kenttiä. DataHub-kohde tunnistetaan DataHubin tuote-id:stä. Sen DataHub-kentät ovat sivustolla lukittuja ja synkronointi ylikirjoittaa ne, kun taas paikalliset kentät (kategoria, piilotus, lisätietoa) ovat toimittajan. Vaihtoehtoina olivat erilliset sisältötyypit kummallekin lähteelle ja pelkkä JSON-meta kuten wp-ptv-blocksissa. Valitsimme yhden sisältötyypin ja oikeat kentät, koska sivut ja listaukset rakennetaan GenerateBlocksilla, joka lukee vain tavallisia kenttiä, ja koska yksi Query Loop ja yksi kohdesivupohja palvelevat silloin molempia lähteitä.

**Muutettu ADR-0005:ssä:** kohteella ei enää ole omaa sivua (`/matkailu/<kohde>/`) eikä kohdesivupohjaa. Kohde on kortti matkailusivulla, ja toimittaja voi liittää siihen tavallisen sivun. Yksi julkinen sisältötyyppi ja yksi kenttäjoukko molemmille lähteille ovat voimassa.

## Consequences

- Yksittäistä DataHub-kenttää ei voi korjata sivustolla. Virheet korjataan DataHubissa, ja asiaton kohde piilotetaan.
- DataHubin raakadata tallennetaan lisäksi piilotettuun JSON-kenttään, jotta kentät voidaan purkaa uudelleen ilman uutta hakua.
- Käsin lisätyn kohteen voi myöhemmin linkittää DataHub-id:llä, jolloin siitä tulee DataHub-kohde ja sen DataHub-kentät ylikirjoitetaan.
