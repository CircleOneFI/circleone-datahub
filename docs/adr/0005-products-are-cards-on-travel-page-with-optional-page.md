# Kohteella ei ole omaa sivua: se on kortti matkailusivulla, ja toimittaja voi liittää siihen tavallisen sivun

Korvaa ADR-0003:n ja muuttaa ADR-0001:stä sen osan, että jokaisella kohteella on oma sivu.

Kohteet näytetään kohdekortteina matkailusivulla, ja vain hyvin pieni osa niistä saa toimitetun sivun. Kohteen omalla sivulla olisi ollut sama sisältö kuin kortissa, ja Säkylän 49 kohdetta matkailusivun alasivuina olisivat täyttäneet osion navigaation. Kohteella ei siksi ole omaa julkista sivua. Jokainen linkki kohteeseen (`get_permalink()`, eli sivuston haku, teeman lohko tai valikko) vie kohteen sivulle, jos sellainen on, ja muuten kohteen korttiin sen kielen matkailusivulla. Kortin ankkuri on `#kohde-<slug>`, ja teema saa saman arvon funktiosta `vfd_product_anchor()`. Jos kielellä ei ole julkaistua matkailusivua, linkki vie kielen etusivulle. Pyyntö kohteen omaan osoitteeseen (`?vfd_product=<slug>`) ohjataan pysyvästi (301) samaan paikkaan.

Kohteen sivu on tavallinen WordPress-sivu, jonka toimittaja liittää kohteeseen kentällä `vfd_page`. Se on sivu eikä kohde itse kolmesta syystä: DataHub-kohteen nimi ja kuvaus ovat lukittuja, samalle teemasivulle voi osoittaa usea kohde, ja navigaatio, murupolku ja käännökset toimivat tavallisella sivulla ilman lisäosan koodia. Kenttä on paikallinen kenttä ja yhteinen kieliversioille. Jokaiseen versioon tallennetaan valittu sivu sellaisenaan, ja kieli ratkaistaan lukuhetkellä (`Vfd_Page::of()`). Kohteella on siis sivu tietyllä kielellä vain, jos sivusta on julkaistu käännös sillä kielellä.

Sisältötyyppi pysyy julkisena ja katseltavana (`is_post_type_viewable()`), vaikka omaa sivua ei ole. Vaihtoehto oli ottaa sisältötyypiltä pois `public` ja `publicly_queryable`. Sitä ei valittu, koska matkailusivun listaus rakennetaan GenerateBlocksilla: sen hakulohko tarjoaa editorissa vain katseltavat sisältötyypit, eivätkä sen dynaamiset tagit lue ei-katseltavan sisältötyypin metaa. Oma sivu poistetaan siis ohjaamalla, ei piilottamalla sisältötyyppiä.

## Consequences

- Kohteet eivät ole sivupuussa. Niillä ei ole `post_parent`ia eikä omia uudelleenkirjoitussääntöjä, ja asetus Sivupuu poistui. Päivitys versiosta 0.8.2 nollaa vanhat arvot ja säännöt (`Vfd_Upgrade`).
- Asetus Matkailusivu ja sen kieliversioiden kiinnitys säilyvät, koska korttilinkki tarvitsee kielen matkailusivun.
- Kohteet eivät ole WordPressin eivätkä The SEO Frameworkin sivukartassa.
- Kohteet pysyvät sivuston haun tuloksissa, ja tuloksen linkki vie kohteen sivulle tai korttiin. Tämä on oletus eikä päätös. Jos haku löytää kohteet matkailusivun sisällöstä (esimerkiksi Relevanssi), kohteet voi ottaa pois hakutuloksista sisältötyypin asetuksella `exclude_from_search`.
- Kortin `id` on teeman vastuulla. Jos teema ei tulosta sitä funktiolla `vfd_product_anchor()`, linkki vie matkailusivun alkuun.
- Lisäosa ei enää lisää kenttiä kohteen Markdown-vastaukseen eikä konekäännösmerkintää kohteen sisältöön, koska kumpaakaan ei näytetä missään. Kortit ovat matkailusivun sisällössä, ja teema näyttää konekäännösmerkinnän metasta `vfd_machine_translated`.
- Versioiden 0.8.2 ja vanhempien kohdeosoitteita (`/matkailu/<kohde>/`) ei ohjata, koska yhtään sivustoa ei ollut tuotannossa.
