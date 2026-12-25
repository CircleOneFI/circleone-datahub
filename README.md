# CircleOne DataHub-matkailukohteet

WordPress-lisäosa, joka tuo yhden kunnan matkailukohteet Visit Finland DataHubista kunnan sivustolle. Kohteet näytetään kohdekortteina matkailusivulla. Kohteella ei ole omaa sivua, mutta toimittaja voi liittää siihen tavallisen sivun. Toimittaja voi myös lisätä käsin kohteet, joita DataHubissa ei ole. Kohteet näytetään suomeksi, englanniksi ja ukrainaksi: puuttuvat kieliversiot konekäännetään Polylang Pron DeepL-palvelulla.

Lisäosa on kehitetty Säkylän kunnalle (kuntakoodi 783) ja on yleiskäyttöinen: kunta valitaan asetuksista. Lisäosa ei tee lohkoja. Matkailusivu, kohdekortit ja suodatus rakennetaan Gutenbergillä tai GenerateBlocksilla kohteen kentistä.

## Sisällys

- [Yleiskuva](#yleiskuva)
- [Vaatimukset](#vaatimukset)
- [Käyttöönotto](#käyttöönotto)
- [Sivujen rakentaminen](#sivujen-rakentaminen)
- [Kohteet](#kohteet)
- [Oikeudet](#oikeudet)
- [Synkronointi](#synkronointi)
- [Kielet ja konekäännös](#kielet-ja-konekäännös)
- [Matkailusivu ja kohteen osoite](#matkailusivu-ja-kohteen-osoite)
- [Ylläpito ja valvonta](#ylläpito-ja-valvonta)
- [Viite](#viite)
- [Kehitys](#kehitys)
- [Vianetsintä](#vianetsintä)
- [Poisto](#poisto)
- [Lisenssi](#lisenssi)

## Yleiskuva

Sivun lataus ei kutsu DataHubia. Synkronointi hakee kohteet ja kuvat tietokantaan ja mediakirjastoon, joten sivusto toimii, vaikka DataHub ei vastaisi.

```mermaid
flowchart LR
    DH[("Visit Finland DataHub<br>GraphQL<br>api.businessfinland.fi")]
    DeepL[("DeepL<br>Polylang Pron kautta")]

    subgraph WP["WordPress"]
        Cron["WP-Cron<br>2x/vrk muutossynkronointi<br>1x/vko täysi"]
        Sync["Vfd_Sync<br>tilakone"]
        Store[("Kohteet<br>vfd_product<br>ACF-kentät")]
        Media[("Mediakirjasto")]
        Tr["Konekäännös"]
        Pages["Matkailusivun kohdekortit<br>Gutenberg / GenerateBlocks"]
        Editor["Toimittaja<br>käsin lisätyt kohteet,<br>kategoriat, piilotus"]
    end

    Cron --> Sync
    Sync -- "ocp-apim-subscription-key" --> DH
    Sync --> Store
    Sync --> Media
    Sync --> Tr --> DeepL
    Tr --> Store
    Editor --> Store
    Store --> Pages
```

Keskeiset käsitteet (tarkemmin [GLOSSARY.md](GLOSSARY.md), päätökset [docs/adr](docs/adr)):

| Termi | DataHubin nimi | Merkitys |
|---|---|---|
| Kohde | `Product` | Majoitus, nähtävyys, elämys, ravintola tai muu kokonaisuus, joka näytetään kohdekorttina matkailusivulla |
| DataHub-kohde | | Kohde, jonka tiedot tulevat DataHubista ja päivittyvät synkronoinnissa |
| Käsin lisätty kohde | | Kohde, jota ei ole DataHubissa ja jonka toimittaja ylläpitää sivustolla |
| Kohdetyyppi | `type` | DataHubin luokitus: accommodation, attraction, experience, restaurant, shop, rental_service, venue, transportation. Tapahtumia (`event`) ei tuoda. |
| DataHub-kenttä | | DataHubista tuleva tieto, jota ei muokata sivustolla |
| Paikallinen kenttä | | Sivuston oma tieto, johon synkronointi ei koske: kategoriat, lisätietoa, kohteen sivu, piilotus (DataHub-kohteen lisätietoa konekäännetään suomesta muihin kieliversioihin) |
| Kategoria | | Sivuston oma luokittelu matkailusivun suodatusta varten |
| Matkailusivu | | Sivu, jolla kohteet listataan kohdekortteina. Jokaisella kielellä oma. |
| Kohdekortti | | Kohteen esitys matkailusivulla. Linkki kohteeseen, jolla ei ole kohteen sivua, vie sen korttiin. |
| Kohteen sivu | | Tavallinen sivu, jonka toimittaja liittää kohteeseen. Useimmilla kohteilla sitä ei ole. |
| Täysi synkronointi | | Hakee kaikki kohteet ja tunnistaa poistuneet |
| Muutossynkronointi | | Hakee vain edellisen onnistuneen ajon jälkeen muuttuneet |

## Vaatimukset

| Vaatimus | Versio tai huomio |
|---|---|
| WordPress | 7.2 tai uudempi |
| PHP | 8.4 tai uudempi (testattu myös 8.5) |
| Advanced Custom Fields Pro | Pakollinen. Ilman sitä lisäosa näyttää vain ilmoituksen. |
| Polylang Pro | Valinnainen. Ilman sitä lisäosa toimii yhdellä kielellä eikä käännä mitään. Konekäännös vaatii Polylang Pron konekäännöspalvelun (DeepL-avain). |
| DataHub-avain | Business Finlandin DataHub-tilauksen avain |
| WP-Cron | Ajastettu synkronointi käyttää WP-Cronia. Tuotannossa kannattaa ajaa cron palvelimen ajastuksesta. |
| Teema | Teema rakentaa matkailusivun kohdekortit. Lisäosa antaa kentät, linkit ja kortin ankkurin. |

## Käyttöönotto

### 1. Hanki API-avain

Rekisteröidy Visit Finland DataHubin rajapinnan käyttäjäksi ja tilaa avain Business Finlandin API-portaalista. Lisäosa käyttää GraphQL-rajapintaa osoitteessa `https://api.businessfinland.fi/traveldatahub` otsakkeella `ocp-apim-subscription-key`.

### 2. Asenna ja aktivoi

Asenna ACF Pro ja tarvittaessa Polylang Pro. Lataa `circleone-datahub.zip` [uusimmasta julkaisusta](https://github.com/CircleOneFI/circleone-datahub/releases/latest), asenna se kohdasta Lisäosat > Lisää lisäosa > Lataa lisäosa ja aktivoi se. Aktivointi ajastaa synkronoinnit.

Jatkossa uudet versiot näkyvät WordPressin päivityksissä. Tarkistus kysyy GitHubilta uusinta julkaisua enintään kerran tunnissa, ja ”Tarkista uudelleen” kysyy heti. Repo on julkinen, joten lisäosa ei tarvitse eikä sisällä tunnistetta.

#### Siirtyminen versiosta 0.1.0

Versio 0.1.0 oli nimellä Visit Finland DataHub kansiossa `wp-visitfinland-datahub`. Uusi versio asentuu sen rinnalle uutena lisäosana. Asetukset, kohteet ja ajastukset säilyvät, koska sisäiset nimet (`vfd_`) eivät muuttuneet.

1. Poista vanha lisäosa käytöstä.
2. Asenna ja aktivoi tämä lisäosa.
3. Poista vanhan lisäosan kansio WP-CLI:llä tai tiedostoina:

```bash
wp plugin delete wp-visitfinland-datahub
```

Älä poista vanhaa lisäosaa hallintapaneelin Poista-linkillä. Linkki ajaa vanhan lisäosan poistorutiinin (`uninstall.php`), joka poistaa DataHub-kohteet, niiden kuvat ja asetukset. `wp plugin delete` poistaa vain tiedostot.

### 3. Määritä asetukset

**Matkailukohteet > Asetukset** (vaatii `manage_options`):

| Asetus | Selitys |
|---|---|
| API-avain | Testataan tallennettaessa. Hylätty avain jää tallentamatta. Tallennettua avainta ei näytetä lomakkeella. |
| Kuntakoodi | Tilastokeskuksen kuntakoodi, esimerkiksi `783`. Tuodaan kohteet, joiden osoitteen postinumeroalue kuuluu kuntaan. |
| Tuo aina | DataHubin tuote-id:t, jotka tuodaan kunnasta riippumatta. Esimerkiksi Harjureitti (`98fe6ef7-57df-43ba-ba54-94792e524129`) on merkitty Huittisten postinumerolle. |
| Älä tuo | Tuote-id:t, joita ei koskaan tuoda. Jo tuotu kohde piilotetaan kuin poistunut kohde. |
| Automaattinen synkronointi | Muutossynkronointi kahdesti päivässä ja täysi synkronointi viikoittain |
| Ilmoitukset | Sähköposti epäonnistumisesta ja toipumisesta. Tyhjä = sivuston ylläpitäjän osoite. |
| Matkailusivu | Oletuskielen sivu, jolla kohteet listataan. Linkki kohteeseen, jolla ei ole omaa sivua, vie sen korttiin tällä sivulla. Muilla kielillä käytetään sivun Polylang-käännöstä, joka otetaan käyttöön asetusten tallennuksessa. |
| Konekäännös | Käännä puuttuvat kieliversiot Polylang Pron konekäännöksellä |
| Kohteen nimi | Käännä myös kohteen nimi. Oletuksena pois päältä: konekäännetty kieliversio saa lähdekielen nimen sellaisenaan. |
| Merkkibudjetti | DeepL-merkkien enimmäismäärä yhtä synkronointia kohden. Oletus 50 000, 0 = rajaton. |

Avaimen voi antaa myös `wp-config.php`:ssa, jolloin sitä ei tallenneta tietokantaan:

```php
define( 'VFD_API_KEY', '...' );
```

### 4. Aja ensimmäinen synkronointi

**Matkailukohteet > Synkronointi > Synkkaa nyt** käynnistää täyden synkronoinnin. Se tekee niin paljon kuin ehtii pyynnön aikana ja jatkaa sitten taustalla. Komentoriviltä:

```bash
wp vfd ping
wp vfd sync
wp vfd status
```

### 5. Luokittele kohteet

Kategorioita on viisi: **Majoitus**, **Luonto ja ulkoilu**, **Kulttuuri ja nähtävyydet**, **Ruoka ja ostokset** sekä **Elämykset ja hyvinvointi**. Synkronointi luo ne suomeksi, englanniksi ja ukrainaksi (muille kielille englanninkielinen nimi), ja niitä voi nimetä uudelleen kohdassa **Matkailukohteet > Kategoriat**. Poistettua kategoriaa ei luoda uudelleen. Kun sivustolle lisätään kieli, kategoriat saavat käännöksen sille kielelle.

Uusi DataHub-kohde julkaistaan heti ja liitetään kategorioihin DataHub-tagiensa perusteella, esimerkiksi `cottages_villas` Majoitukseen ja `fishing_hunting` Luontoon ja ulkoiluun. Jos mikään tagi ei osu, kategoria tulee kohdetyypistä (nähtävyys, elämys, majoitus, ravintola, kauppa). Kohde voi kuulua useaan kategoriaan. Liitos tehdään vain kerran: sen jälkeen toimittaja voi muuttaa kategorioita, eikä synkronointi koske niihin. Myös ennen tätä ominaisuutta tuodut kohteet, joilla ei ole kategorioita, saavat ne kerran seuraavassa täydessä synkronoinnissa. Jos sivustolla on jo saman niminen kategoria, se otetaan käyttöön eikä uutta luoda. Tilat, liikenne ja vuokrauspalvelut jäävät ilman kategoriaa, ja kohdelistan näkymä **Ilman kategoriaa** näyttää ne. Käsin lisätylle kohteelle kategoriat valitaan itse.

## Sivujen rakentaminen

### Kentät

Jokaisen kohteen tiedot ovat ACF-kentissä, joiden nimet ovat postauksen metakenttiä. GenerateBlocksin dynaamiset tagit, ACF:n omat lohkot ja Query Loop lukevat ne suoraan. Sama kenttäjoukko on käytössä sekä DataHub-kohteilla että käsin lisätyillä kohteilla, joten yksi korttipohja riittää. Kaikki kentät ovat [Viite](#acf-kentät)-osiossa.

Nimi on otsikko, kuvaus on sisältö (kappalelohkoina), pääkuva on artikkelikuva ja muut kuvat ovat kentässä `vfd_gallery`.

### Matkailusivu ja kohdekortit

Matkailusivu on tavallinen sivu. Kohdelistaus tehdään Query Loopilla (tai GenerateBlocksin Query-lohkolla), jonka sisältötyyppi on **Kohteet** (`vfd_product`). Kategoriasuodatus käyttää taksonomiaa `vfd_category`. Lähteen mukaan voi suodattaa metakentällä `vfd_source` (`datahub` tai `manual`), esimerkiksi Visit Finlandin kohteiden merkintää varten.

Jokainen kohde on listassa yksi kohdekortti. Näytä kortissa vain kohdetyypille olennaiset tiedot kentän `vfd_product_type` perusteella: esimerkiksi kesto ja ryhmäkoko ovat elämyksillä, mutta majoituksilla ne ovat tyhjiä. Teema tekee kortissa kaksi asiaa lisäosan funktioilla:

```php
// Kortin id. Linkki kohteeseen, jolla ei ole omaa sivua, päättyy samaan arvoon.
printf( '<article id="%s">', esc_attr( vfd_product_anchor( $kohde_id ) ) );

// Nimi on linkki vain, kun kohteella on julkaistu sivu tällä kielellä.
$sivu = Vfd_Page::of( $kohde_id );
echo $sivu
	? sprintf( '<a href="%s">%s</a>', esc_url( get_permalink( $sivu ) ), esc_html( get_the_title( $kohde_id ) ) )
	: esc_html( get_the_title( $kohde_id ) );
```

Metakenttä `vfd_machine_translated` (`1`) kertoo, että kieliversion teksti on konekäännetty. Lisäosa ei lisää merkintää sisältöön, joten teema näyttää sen itse, esimerkiksi kerran listauksen yläpuolella.

Sisältötyyppi on julkinen ja katseltava, koska GenerateBlocksin hakulohko tarjoaa vain katseltavat sisältötyypit ja sen dynaamiset tagit lukevat vain niiden metaa. Kohteilla ja kategorioilla ei silti ole omia sivuja eikä arkistosivuja (ks. [Matkailusivu ja kohteen osoite](#matkailusivu-ja-kohteen-osoite)).

### Kohteen sivu

Toimittaja voi liittää kohteeseen tavallisen sivun kohteen muokkausnäkymän sivupalkin kentällä **Kohteen sivu**. Sivun sisältö, paikka sivupuussa ja käännökset tehdään kuten minkä tahansa sivun. Samalle sivulle voi osoittaa usea kohde.

Valinta koskee kaikkia kieliversioita. Kullakin kielellä käytetään sivun julkaistua käännöstä, joten kohteella on sivu englanniksi vain, jos sivusta on julkaistu englanninkielinen käännös. Muilla kielillä kohde on kortti ilman linkkiä. Kohdelistan sarake **Sivu** näyttää jokaisen kieliversion sivun.

### Kohteet Markdownina

Kohteella ei ole omaa osoitetta, joten sillä ei ole omaa Markdown-vastausta. Kortit ovat matkailusivun sisällössä, ja [CircleOne Markdown-vastaukset](https://github.com/CircleOneFI/circleone-accept-markdown) palauttaa ne matkailusivun Markdownissa ilman lisäosan koodia.

### Oma kohdelista

Kohteet eivät ole sivupuussa, joten Page List -lohko ja `wp_list_pages()` eivät näytä niitä. Omaa listaa varten `vfd_get_travel_products()` palauttaa kielen julkaistut, piilottamattomat kohteet aakkosjärjestyksessä:

```php
foreach ( vfd_get_travel_products() as $kohde ) {
	printf( '<a href="%s">%s</a>', esc_url( get_permalink( $kohde ) ), esc_html( get_the_title( $kohde ) ) );
}
```

## Kohteet

### DataHub-kohteet

DataHub-kohteen tiedot tulevat aina DataHubista: yritykset ylläpitävät ne itse ja Visit Finland tarkistaa ne. Adminissa nimi, kuvaus ja DataHub-kentät ovat lukittuja, ja muokkausnäkymä kertoo, että virheet korjataan DataHubissa. Toimittaja päättää vain paikallisista kentistä:

- **Kategoriat**: synkronointi asettaa ne uudelle DataHub-kohteelle kerran, ei sen jälkeen.
- **Lisätietoa**: sivuston oma lisäteksti.
- **Kohteen sivu**: tavallinen sivu, jolle linkit kohteeseen vievät.
- **Piilota sivustolta**: asiaton tai keskeneräinen kohde piilotetaan, kunnes se on korjattu DataHubissa.

DataHubin raakadata tallennetaan lisäksi kokonaisena piilotettuun metakenttään `_vfd_raw_data`.

### DataHubin datan puhdistus

Lisäosa puhdistaa DataHubista tulevat arvot ennen kuin se tallentaa ne. Yritykset kirjoittavat DataHubin tekstit itse, joten lisäosa ei luota niihin sellaisenaan.

- **Nimi ja tekstikentät** tallennetaan pelkkänä tekstinä: HTML-merkkaus ja skriptit poistetaan. Sama koskee kuvien vaihtoehtoista tekstiä ja tekijänoikeustekstiä.
- **Ohjausmerkit**, esimerkiksi ESC ja U+009B, poistetaan nimistä, tekstikentistä ja kuvauksesta. WordPressin oma puhdistus jättää ne, ja pääte voisi toimia niiden mukaan, kun WP-CLI tulostaa kohteen nimen. Rivinvaihdot säilyvät.
- **Linkit** tallennetaan vain, jos ne ovat http- tai https-osoitteita. Muu osoite, esimerkiksi `javascript:`-alkuinen, jää tyhjäksi, ja some- tai videorivi jätetään kokonaan pois.
- **Kuvaus** tallennetaan kappaleiksi niin, että merkkaus näkyy sivulla tekstinä eikä toimi koodina.

Piilotetun metakentän `_vfd_raw_data` raakadata on poikkeus: se säilytetään muuttamattomana eikä sitä näytetä sivustolla. Kun puhdistussäännöt muuttuvat, seuraava synkronointi kirjoittaa kaikki DataHub-kohteet kerran uudelleen.

### Käsin lisätyt kohteet

Toimittaja lisää kohteen kohdassa **Matkailukohteet > Lisää kohde** samoilla oikeuksilla kuin artikkelin. Kaikki kentät ovat muokattavia, ja lisäksi on vapaita lisälinkkejä (otsikko ja URL). Uusi kohde merkitään käsin lisätyksi.

Kun yritys lisää kohteen myöhemmin DataHubiin, toimittaja liittää DataHubin tuote-id:n kohteen kenttään **DataHub-id**. Muille käyttäjille kenttä on vain luku (ks. [Oikeudet](#oikeudet)). Seuraava synkronointi tekee kohteesta DataHub-kohteen: DataHub-kentät ylikirjoitetaan, mutta kategoriat, lisätietoa, kohteen sivu ja piilotus säilyvät, eikä sivustolle synny kaksoiskappaletta. Kaksoiskappaleita ei tunnisteta automaattisesti nimen tai osoitteen perusteella.

### Oikeudet ja kieliversiot

Tallennus vie piilotuksen, kohteen sivun, kategoriat ja käsin lisätyn kohteen yhteiset kentät muihin kieliversioihin, mutta vain niihin, joita käyttäjä saa muokata. Kaikki oikeussäännöt ovat osiossa [Oikeudet](#oikeudet).

### Poistuneet, piilotetut ja roskakorissa olevat kohteet

| Tilanne | Mitä tapahtuu |
|---|---|
| Kohde ei enää löydy DataHubista | Täysi synkronointi siirtää kohteen kaikki kieliversiot luonnokseksi ja merkitsee ne poistuneiksi. Mitään ei poisteta. |
| Poistunut kohde palaa DataHubiin | Kohde julkaistaan uudelleen, ellei se ole piilotettu. |
| Toimittaja piilottaa kohteen | Kaikki kieliversiot siirtyvät luonnokseksi. Synkronointi ei julkaise piilotettua kohdetta. Piilotuksen poisto palauttaa aiemman tilan. |
| Kohde siirretään roskakoriin | Synkronointi ei palauta eikä luo sitä uudelleen, niin kauan kuin se on roskakorissa. Pysyvästi poistettu kohde palaa seuraavassa synkronoinnissa; käytä silloin älä tuo -listaa. |
| Kohde lisätään älä tuo -listalle | Kohdetta ei tuoda. Jo tuotu kohde käsitellään kuin poistunut. |

Muutossynkronointi ei koskaan merkitse kohteita poistuneiksi, koska DataHub ei kerro poistoista.

### Kuvat

DataHubin kuvat ladataan mediakirjastoon (DataHubin 1920 px -koko). DataHubin pääkuva (`coverPhoto`) on artikkelikuva ja muut ovat galleriassa DataHubin järjestyksessä. Alt-teksti tallennetaan kuvan vaihtoehtoiseksi tekstiksi ja kuvaaja kuvatekstiksi sekä metakenttään `vfd_copyright`. Jo ladattu kuva tunnistetaan alkuperäisestä URL:stä eikä sitä ladata uudelleen. Kohteelta poistunut kuva poistetaan mediakirjastosta, jos mikään muu kohde ei käytä sitä. Kuvan latausvirhe kirjataan lokiin, eikä se keskeytä synkronointia; seuraava ajo yrittää uudelleen. Kaikilla kieliversioilla on samat kuvat.

#### Alt-tekstit

Sivustolla kirjoitettu alt-teksti voittaa DataHubin alt-tekstin.

- Lisäosa tallentaa DataHubin viimeksi antaman alt-tekstin kuvan metakenttään `_vfd_alt`. Kuvan alt-tekstiksi se kirjoitetaan vain, kun nykyinen alt-teksti on tyhjä tai sama kuin DataHubin viimeksi antama. Toimittajan kirjoittama tai kääntämä alt-teksti säilyy siis synkronoinnissa. Tyhjennetty alt-teksti saa taas DataHubin tekstin.
- Versiota 0.6.0 vanhemmalla lisäosalla synkronoidulla sivustolla metakenttää ei vielä ole. Silloin DataHubin arvosta poikkeava alt-teksti tulkitaan paikalliseksi, eikä sitä korvata.
- Jos kohteen kuvalla ei ole alt-tekstiä, lukija saa varatekstin: pääkuvalle kohteen nimen ja gallerian kuvalle muodon ”Perhemökki, kuva 2/13” kieliversion kielellä (suomi, englanti, ukraina, muilla kielillä englanti). Pääkuva on kohteen ensimmäinen kuva ja galleria jatkaa siitä. Varatekstiä ei tallenneta: hallintapaneeli näyttää alt-tekstin edelleen tyhjänä, jotta puuttuvat tekstit löytyvät.

Varateksti annetaan samasta metakentästä, josta WordPress, GenerateBlocks ja ACF lukevat alt-tekstin, joten se toimii teeman kuvissa ja lohkojen dynaamisissa tageissa ilman muutoksia pohjaan. Kuva saa varatekstin vain, kun se on näytettävän kohteen oma kuva tai liitetty julkaistuun kohteeseen. Luonnoksen, piilotetun tai yksityisen kohteen nimeä ei kerrota muilla sivuilla.

#### Kuvien kieliversiot

Kun Polylangin mediatuki (mediatiedostojen kääntäminen) on päällä, kuvalla on yksi tiedosto ja yksi mediakirjaston rivi kutakin kieltä kohden. Näin alt-tekstin ja kuvatekstin voi kääntää. Lisäosa toimii silloin näin:

- Jokainen kohteen kieliversio käyttää oman kielensä kuvariviä pääkuvana ja galleriassa.
- DataHubista ladattu kuva saa kohteen kielen, ja lisäosa luo sille puuttuvat kieliversiot itse. Tiedostoa ei ladata eikä kopioida uudelleen. Uusi rivi saa alkuperäisen alt-tekstin ja kuvaajan.
- DataHubissa muuttunut alt-teksti päivittyy vain niihin kuvariveihin, joissa alt-teksti on tyhjä tai vielä DataHubin edellinen teksti. Paikallinen tai käännetty alt-teksti säilyy. Lisäosa ei konekäännä alt-tekstejä.
- Kun kuva poistuu DataHubista tai lisäosa poistetaan, kuvan kaikki kieliversiot poistetaan. Jos jokin muu kohde käyttää kuvaa millä tahansa kielellä, kaikki rivit säilyvät.
- Toimittajan lataamalle kuvalle lisäosa ei luo rivejä. Käsin lisätyn kohteen kieliversio käyttää kuvan omaa kieliversiota, jos sellainen on, ja muuten alkuperäistä kuvaa.

Jos mediatuki otetaan käyttöön sivustolla, jolla on jo kohteita, DataHub-kohteet korjautuvat seuraavassa synkronoinnissa. Käsin lisättyjen kohteiden kieliversiot saa osoittamaan oman kielensä kuviin kerralla:

```bash
wp vfd relink-images --dry-run
wp vfd relink-images
```

Ilman mediatukea kaikki kieliversiot käyttävät samaa kuvariviä kuten ennenkin.

#### Polylangin synkronointiasetukset

Polylangin asetus **Synkronointi > Mukautetut kentät** ei koske kohteiden kenttiä. Lisäosa kopioi yhteiset kentät kieliversioiden välillä itse, ja osa kentistä on kielikohtaisia (DataHub-kohteen verkkosivu- ja verkkokauppalinkki), joten Polylangin synkronointi sotkisi ne. Lisäosa kertoo Polylang Prolle, että kohteen kentät kopioidaan vain kerran, ja estää konekäännösmerkinnän `vfd_machine_translated` kopioitumisen kieliversiosta toiseen. **Artikkelikuva**-synkronointi voi olla päällä: se tekee saman kuin lisäosa.

#### CircleOne Polylang-uudelleenkäännös

Jos sivustolla on lisäosa [CircleOne Polylang-uudelleenkäännös](https://github.com/CircleOneFI/circleone-polylang-retranslate), sen Uudelleenkäännä-osio ei näy kohteiden muokkausnäkymässä. Se kääntäisi kohteen suoraan Polylangilla ja ohittaisi tämän lisäosan käännössäännöt: nimeä ei käännetä, DataHubin oma kieliversio voittaa, eikä yhteystietoja lähetetä DeepL:lle. Lisäksi seuraava synkronointi voisi korvata tuloksen. Rajaus vaatii uudelleenkäännöslisäosan version 2.2.0 tai uudemman. Käsin lisätyn kohteen muuttuneet käännökset päivitetään tämän lisäosan omalla **Käännä uudelleen** -toiminnolla.

## Oikeudet

Kohteet noudattavat WordPressin artikkelioikeuksia: jos käyttäjä saa muokata artikkelia, hän saa muokata samassa tilassa olevaa kohdetta. Lisäosa tiukentaa näitä oikeuksia muutamassa kohdassa, koska synkronointi kirjoittaa kohteisiin sivuston nimissä ja Polylangin kieliversiolinkkejä voi muuttaa kuka tahansa muokkausoikeuden haltija. Tässä osiossa *toimittaja* tarkoittaa käyttäjää, joka saa muokata muiden artikkeleita (WordPressin roolit Päätoimittaja ja Ylläpitäjä).

### Kuka saa tehdä mitä

| Toiminto | Kuka |
|---|---|
| Asetukset, synkronoinnin käynnistys ja peruminen, älä tuo -lista | Ylläpitäjä (`manage_options`) |
| Käsin lisätyn kohteen luonti ja muokkaus | Kuten artikkelissa: avustaja omia luonnoksiaan, kirjoittaja omia kohteitaan, toimittaja kaikkia |
| Kohteen julkaisu ja piilotuksen poisto julkaistuksi | Julkaisuoikeuden haltija. Muilla piilotuksen poisto jättää kohteen odottamaan tarkistusta. |
| DataHub-kohteen paikalliset kentät (kategoriat, lisätietoa, kohteen sivu, piilotus) | Toimittaja: DataHub-kohteella ei ole kirjoittajaa, joten muokkaus vaatii oikeuden muiden artikkeleihin |
| DataHub-kohteen nimi, kuvaus ja DataHub-kentät | Ei kukaan adminissa: synkronointi kirjoittaa ne, ja virheet korjataan DataHubissa |
| Kentät **DataHub-id** ja **Lähde** | Toimittaja ja sivusto itse |
| **Käännä uudelleen** | Käyttäjä, joka saa muokata kyseistä kieliversiota, vain käsin lisätyille kohteille ja vain konekäännösoikeudella (ks. alla) |

### Kohteen tunniste

DataHub-id ja lähde ratkaisevat, mihin DataHubin tuotteeseen synkronointi kohteen yhdistää. Siksi vain toimittaja tai sivusto itse saa muuttaa niitä. Sääntö pätee kaikkiin reitteihin: ACF-lomakkeessa kenttä on muille vain luku, eikä arvo muutu myöskään REST-rajapinnan tai Mukautetut kentät -laatikon kautta. Kun Polylang luo uuden käännöksen, se kopioi tunnisteen vain toimittajan luomaan versioon. Konekäännösmerkintä (`vfd_machine_translated`) noudattaa samaa sääntöä.

### Kieliversiot

Kohteen kieliversiot ovat yksi kohde, joten tallennus vie piilotuksen, kohteen sivun, kategoriat ja käsin lisätyn kohteen yhteiset kentät muihin kieliversioihin. Tallennus muuttaa kuitenkin vain niitä versioita, joita käyttäjä saa muokata. Esimerkiksi avustaja voi piilottaa oman luonnoksensa, mutta toisen käyttäjän julkaisema kieliversio pysyy julkaistuna.

Tallennus koskee vain kohteen omia kieliversioita. DataHub-kohteessa ne ovat synkronoinnin luomat versiot. Käsin lisätyssä kohteessa omia ovat saman kirjoittajan versiot, lähdeversio ja siitä konekäännetyt versiot. Avustaja voi Polylangissa linkittää oman kohteensa toisen kohteen kieliversioksi, mutta kun toimittaja tallentaa tai julkaisee avustajan kohteen, tallennus ei kopioi mitään siihen vieraaseen versioon, ei myöskään DataHub-id:tä. Toisen käyttäjän käsin tekemä kieliversio jää siksi tallennuksen ulkopuolelle, ja toimittaja päivittää sen itse. Kun ajastettu kieliversio julkaistaan, lisäosa toimii version kirjoittajan oikeuksin. Synkronointi luo puuttuvia kieliversioita vain julkaistulle, piilottamattomalle kohteelle, jolla ei ole salasanaa, ja tarkistaa tämän uudelleen ennen käännöstä ja juuri ennen version luontia. Synkronoinnin aikana roskakoriin siirretty kohde ei siksi saa uusia versioita, eikä salasanalla suojatun kohteen teksti päädy salasanattomaan kieliversioon.

Käsin lisätyn kohteen konekäännetyt kieliversiot saavat kirjoittajaksi suomenkielisen version kirjoittajan, joten hän voi korjata ja piilottaa ne itse. Ennen versiota 0.7.5 luoduilla versioilla ei ole kirjoittajaa, joten niitä voi muokata vain toimittaja. Kirjoittajan voi vaihtaa kohdelistan pikamuokkauksella. DataHub-kohteilla ja niiden kieliversioilla ei ole kirjoittajaa, koska synkronointi omistaa ne.

### Polylangin linkit eivät ole omistusta

Polylangissa kuka tahansa, joka saa muokata postausta, voi linkittää sen toisen postauksen kieliversioksi. Lisäosa ei siksi päättele mitään pelkästä linkistä:

- **Kohteet**: DataHub-kohteen kieliversioita ovat vain postaukset, joissa on itsessään kohteen DataHub-id ja joihin synkronointi on kirjoittanut. Kohteeseen linkitetty vieras postaus ei saa kohteen tietoja eikä tule synkronoinnin ylikirjoittamaksi.
- **Kuvat**: kuvan kieliversio on Polylang-ryhmän rivi, jolla on sama tiedosto kuin alkuperäisellä. Ryhmään linkitettyä vierasta kuvaa ei käytetä eikä poisteta.
- **Matkailusivu**: asetuksissa valitaan oletuskielen matkailusivu. Muiden kielten sivut otetaan käyttöön ja vaihtuvat vain, kun ylläpitäjä tallentaa asetukset. Silloin lisäosa ottaa ne matkailusivun Polylang-ryhmästä sellaisena kuin se on tallennushetkellä. Asetussivu näyttää ennen tallennusta, minkä kielen sivun tallennus ottaa käyttöön tai poistaa. Kun lisäät tai vaihdat matkailusivun kieliversion, tallenna asetukset.
- **Käännä uudelleen** kirjoittaa vain siihen kieliversioon, jossa painiketta painettiin, ja vain jos se on yhä lähdeversion kieliversio. Se kääntää lähdeversion vain, jos lähde on julkaistu ilman salasanaa tai käyttäjä saa muokata sitä. Näin version entinen omistaja ei saa toisen käyttäjän julkaisematonta tekstiä, jos toimittaja on vaihtanut lähteen kirjoittajan.

### Konekäännös

Synkronointi ja käsin lisätyn kohteen julkaisu konekääntävät puuttuvat kieliversiot sivuston nimissä, kun ylläpitäjä on ottanut konekäännöksen käyttöön asetuksista. Käyttäjä voi käynnistää käännöksen itse vain **Käännä uudelleen** -painikkeella:

- Painike on vain käsin lisätyillä kohteilla. DataHub-kohteen käännös uusitaan synkronoinnissa, ja lisäosa torjuu myös muokatun pyynnön.
- Käännös korvaa vain sen kieliversion, jota käyttäjä saa muokata.
- Polylang Pro 3.8 ja uudemmat voivat rajata konekäännöksen rooleittain (`define( 'PLL_ENABLE_MACHINE_TRANSLATION_CAPABILITIES', true );` wp-config.php:ssä). Silloin painike näkyy vain käyttäjälle, jolla on oikeus `machine_translate`, ja ylläpitäjälle. Ilman vakiota oikeus on kaikilla.
- Epäonnistuneen käännöksen virheilmoitus näytetään käyttäjälle palvelimelta, ei osoiteriviltä, joten linkki ei voi tuoda ilmoitukseen omaa tekstiään.

### Kentät ja osoitteet

- Kohteen kentät muokataan ACF-lomakkeella. WordPressin oma Mukautetut kentät -laatikko ei kirjoita kohteen `vfd_`-kenttiin kenellekään, ei myöskään kohteen revision tai automaattisen tallennuksen kautta. ACF Pro 6.8.11 ja uudemmat estävät saman ACF-kentille, mutta lisäosan este ei riipu ACF:n versiosta.
- Automaattisen tallennuksen palautus (wp-admin/revision.php) ei muuta DataHub-kohteen DataHub-kenttiä. Muuten kuin toimittajan palauttamana se ei muuta minkään kohteen DataHub-id:tä eikä lähdettä. Palautus kopioi kentät ohi ACF-lomakkeen tarkistusten, joten lisäosa tarkistaa kopion erikseen.
- Osoitekenttiin tallentuu vain http- tai https-osoite, kirjoittipa sen toimittaja, synkronointi tai jokin muu ACF-tallennus. Sama koskee toistuvien rivien osoitteita, kuten lisälinkkejä ja somelinkkejä. Lomake kertoo, miksi esimerkiksi `javascript:`-alkuinen osoite ei kelpaa.
- Kenttään Kohteen sivu tallentuu vain sivun tunniste. Linkki syntyy vain, kun sivu on julkaistu. Käyttäjä voi valita julkaisemattoman sivun vain, jos hän saa lukea sen, eikä kohdelista näytä muille sen nimeä.

### Julkinen näkyvyys

Vain julkaistulla kohteella on julkinen osoite: linkki vie kohteen sivulle tai korttiin, ja pyyntö kohteen omaan osoitteeseen ohjataan samaan paikkaan. Muussa tilassa olevan kohteen näkee vain käyttäjä, joka saa lukea sen, kuten WordPressissä muutenkin. Kohteet eivät ole sivukartassa.

### Sivusto, cron ja WP-CLI

Synkronointi, cron-tehtävät ja WP-CLI ilman `--user`-valitsinta toimivat sivuston nimissä, eivätkä yllä kuvatut käyttäjärajoitukset koske niitä. WP-CLI `--user`-valitsimella toimii kyseisen käyttäjän oikeuksin.

WP-CLI-komennot poistavat kohteiden nimistä ja virheilmoituksista ohjausmerkit ennen tulostusta. Toimittajan kirjoittamassa nimessä voi olla merkkejä, jotka WordPress jättää paikalleen ja joiden mukaan pääte voisi esimerkiksi tyhjentää näytön.

### Tunnetut rajoitukset

- Polylang Pro 3.9.3 näyttää tarkistavan kieliversiolinkkien tallennuksessa vain yleisen muokkausoikeuden. Asiaa ei ole vielä vahvistettu toimivalla sivustolla. Lisäosa ei luota linkkeihin millään yllä kuvatulla reitillä, mutta asia koskisi sivuston muita postauksia, joten se raportoidaan Polylangin kehittäjälle vahvistuksen jälkeen.

## Synkronointi

### Tilat

| Tila | Ajastus | Mitä haetaan |
|---|---|---|
| Muutossynkronointi | Kahdesti päivässä | Kohteet, joiden `updatedAt` (tai tekstien tai keston `updatedAt`) on myöhempi kuin edellisen onnistuneen ajon alku miinus tunti |
| Täysi synkronointi | Kerran viikossa ja **Synkkaa nyt** | Kaikki kunnan ja tuo aina -listan kohteet. Lopuksi tunnistetaan poistuneet kohteet ajotunnisteella. |

Muutossynkronointi ajetaan täytenä, jos täyttä synkronointia ei ole vielä onnistunut. Tapahtumat (`type` = `event`) suodatetaan pois jo DataHubin kyselyssä.

DataHubin tuotteen oma `updatedAt` ei aina päivity, kun vain teksti tai kesto muuttuu (tarkistettu 3000 tuotteesta 2026-11-02), joten muutossynkronointi tarkistaa myös niiden aikaleimat. Kuvilla ei ole aikaleimaa: pelkät kuvamuutokset tulevat viikoittaisessa täydessä synkronoinnissa.

### Vaiheet

Synkronointi on tilakone, joka kestää PHP:n aikarajat: tila tallennetaan optioon, ja jokainen WP-Cron-tapahtuma tekee rajatun määrän pyyntöjä ja ajastaa seuraavan.

1. **Kohteet**: haetaan 50 kohteen sivuina ja kirjoitetaan kohteiksi. Muuttumattomat kohteet ohitetaan tiivisteen perusteella.
2. **Kuvat**: ladataan uudet kuvat ja siivotaan poistuneet.
3. **Konekäännös**: puuttuvat kieliversiot merkkibudjetin rajoissa.
4. **Poistuneet** (vain täysi synkronointi): ajossa näkymättömät DataHub-kohteet merkitään poistuneiksi.

Kaksi synkronointia ei voi olla käynnissä yhtä aikaa: lukko estää rinnakkaisen workerin ja vanhenee 10 minuutissa, jos worker kuolee kesken.

### Virheet

- Virheellinen pyyntö yritetään uudelleen. Viides virhe tai yksikin 401/403 keskeyttää ajon.
- Keskeytynyt ajo ei piilota eikä merkitse mitään poistuneeksi. Sivusto näyttää viimeksi onnistuneesti haetut kohteet.
- Jos DataHub vastaa onnistuneesti mutta ei palauta yhtään kohdetta, poistuneita ei merkitä: se on todennäköisemmin vika kuin kaikkien kohteiden katoaminen.
- Epäonnistumisesta lähtee yksi sähköposti ja admin-ilmoitus, toipumisesta toinen sähköposti.
- Jos onnistunutta synkronointia ei ole yli kahteen päivään, adminissa näkyy varoitus pysähtyneestä WP-Cronista.

## Kielet ja konekäännös

Jokainen kieliversio on oma Polylang-postauksensa, ja versiot on linkitetty Polylangilla. Näin jokaisella kielellä on oma URL, ja GenerateBlocks, haku ja SEO-lisäosat toimivat tavalliseen tapaan (ADR-0002).

### DataHub-kohteet

- Kielellä, jolla DataHubissa on teksti, käytetään aina DataHubin tekstiä.
- Muut sivuston kielet konekäännetään: suomesta, tai englannista, jos suomi puuttuu. Ukrainaa ei ole DataHubissa lainkaan, joten ukrainankielinen versio on aina konekäännös.
- Käännös uusitaan vain, kun lähdeteksti muuttuu. Tiiviste lasketaan erikseen nimelle ja kuvaukselle, joten nimen muutos ei käännä kuvausta uudelleen.
- Nimeä ei oletuksena käännetä (ks. [Kohteen nimi](#kohteen-nimi)). Kun DataHubin nimi muuttuu, uusi nimi kopioidaan konekäännettyihin versioihin ilman käännöspyyntöä.
- Jos DataHubiin myöhemmin tulee teksti konekäännetylle kielelle, DataHubin teksti korvaa käännöksen samassa postauksessa.
- Sivustolla tehtyjä muutoksia konekäännöksiin ei suojata: virheet korjataan DataHubissa.
- **Lisätietoa** kirjoitetaan suomenkieliseen versioon, ja synkronointi konekääntää sen muihin kieliversioihin, myös niihin, joilla on DataHubin oma teksti. Muutos käännetään seuraavassa synkronoinnissa, ja tyhjennetty teksti tyhjentää käännökset. Jos toimittaja kirjoittaa johonkin kieliversioon oman lisätiedon, sitä ei käännetä päälle.

### Käsin lisätyt kohteet

- Kun käsin lisätty kohde julkaistaan, sen puuttuvat kieliversiot konekäännetään noin puolen minuutin kuluttua (ja viimeistään seuraavassa synkronoinnissa). Luonnoksia ei käännetä.
- Käännös luo vain puuttuvan version. Sen jälkeen toimittaja ylläpitää versiota itse, eikä synkronointi ylikirjoita sitä.
- Kun suomenkielinen versio muuttuu, käännetyn version muokkausnäkymä ja kohdelista näyttävät merkinnän "Suomenkielinen versio on muuttunut". **Käännä uudelleen** korvaa version kuvauksen, otteen, lisätietoa ja lisälinkkien otsikot. Version nimen se korvaa vain, kun asetus ”Käännä myös kohteen nimi” on päällä. Muuten toimittajan kieliversiolle antama nimi säilyy.
- Kielestä riippumattomat kentät (yhteystiedot, osoite, linkit, kuvat) kopioidaan suomenkielisestä versiosta aina, kun se tallennetaan.

### Kohteen nimi

Kohteen nimeä ei oletuksena konekäännetä. Konekäännetty kieliversio saa sen version nimen, josta se käännettiin: yleensä suomenkielisen, tai englanninkielisen, jos suomi puuttuu. Useimmat nimet ovat yritysten ja paikkojen nimiä, ja ne kääntyvät väärin: ”Tuiskulan Kotikolo” muuttui muotoon ”Tuiskula’s Home Corner”, ja ukrainaksi Säkylä translitteroitiin neljällä eri tavalla.

- Kielellä, jolla DataHubissa on oma nimi, käytetään aina DataHubin nimeä.
- Kuvailevat nimet (”Säkylän uimarannat”) jäävät lähdekielelle. Käsin lisätyn kohteen kieliversion nimen voi kääntää itse version muokkausnäkymässä, eikä synkronointi koske siihen.
- Asetus **Käännä myös kohteen nimi** palauttaa nimen käännöksen. DataHub-kohteissa muutos tulee voimaan seuraavassa synkronoinnissa kumpaankin suuntaan: nimet käännetään tai palautetaan lähdekielen nimiksi. Käsin lisätyissä kohteissa asetus koskee vain uusia kieliversioita ja **Käännä uudelleen** -toimintoa.

Jos sivuston nimet on konekäännetty ennen versiota 0.4.0, ne saa palautettua kerralla:

```bash
wp vfd reset-names --dry-run
wp vfd reset-names
```

Komento antaa jokaiselle konekäännetylle kieliversiolle sen lähdeversion nimen. Tekstit jäävät ennalleen, eikä DeepL:lle lähetetä mitään. Komento korvaa myös nimen, jonka toimittaja on korjannut konekäännettyyn versioon käsin, joten tarkista lista ensin kuivaharjoituksella.

### Mitä käännetään

Käännetään kuvaus, ote, lisätietoa ja lisälinkkien otsikot, ja nimi vain asetuksen ollessa päällä. Osoitteita, puhelinnumeroita, sähköposteja ja URL-osoitteita ei lähetetä DeepL:lle. Konekäännetty versio käyttää lähdeversion slugia, joten ukrainankielinen URL pysyy luettavana (Polylang Pro sallii saman slugin eri kielillä).

Kategoriat (käännettyinä termeinä) ja piilotus ovat samat kaikissa kieliversioissa. Lisätietoa on kielikohtainen: jokaisella kieliversiolla on oma tekstinsä.

### Kulut

Merkkibudjetti rajaa yhden synkronoinnin DeepL-merkit. Budjetin ylittävät kieliversiot odottavat seuraavaa ajoa. Kuivaharjoitus näyttää jonon ja hinnan:

```bash
wp vfd translate --dry-run
```

Säkylän kuudesta kohteesta ensimmäinen käännös maksoi 3219 merkkiä. Sen jälkeen käännetään vain muuttuneet tekstit.

## Matkailusivu ja kohteen osoite

Kohteella ei ole omaa julkista sivua (ADR-0005). Jokainen linkki kohteeseen, eli kaikki mitä `get_permalink()` palauttaa sivuston haulle, teeman lohkolle tai valikolle, vie johonkin näistä:

1. Kohteen sivulle, jos kohteelle on valittu sivu ja siitä on julkaistu käännös kohteen kieliversion kielellä.
2. Muuten kohteen korttiin kielen matkailusivulla, esimerkiksi `/kulttuuri-ja-vapaa-aika/matkailu/#kohde-sup-lautojen-vuokraus` ja `/en/culture-and-leisure/tourism/#kohde-rent-a-sup-board`.
3. Kielen etusivulle, jos kielellä ei ole julkaistua matkailusivua.

Ankkuri on `kohde-` ja kohteen slug. Teema tulostaa saman arvon kortin `id`-määritteeksi funktiolla `vfd_product_anchor()`, joten linkki ja kortti eivät voi erota toisistaan.

Pyyntö kohteen omaan osoitteeseen (`/?vfd_product=<slug>`) ohjataan pysyvästi (301) samaan paikkaan. Esikatselu ja julkaisematon kohde toimivat kuten WordPressissä muutenkin: toimittaja näkee luonnoksensa, eikä sitä ohjata. Kohteet eivät ole WordPressin eivätkä The SEO Frameworkin sivukartassa. Sivuston haussa ne ovat mukana, ja hakutuloksen linkki vie kohteen sivulle tai korttiin.

Asetuksissa valitaan oletuskielen matkailusivu. Muiden kielten matkailusivu on sen Polylang-käännös sellaisena kuin se oli, kun ylläpitäjä viimeksi tallensi asetukset. Kun lisäät tai vaihdat matkailusivun käännöksen, tallenna asetukset uudelleen. Asetussivu näyttää, mitä seuraava tallennus ottaa käyttöön.

Kohteet eivät ole sivupuussa: niillä ei ole yläsivua, eivätkä ne näy sivulistoissa, osionavigaatiossa tai murupolussa. Päivitys versiosta 0.8.2 tai vanhemmasta poistaa kohteilta yläsivun, vanhat osoitesäännöt ja asetuksen Sivupuu ensimmäisellä sivulatauksella. Vanhoja osoitteita muotoa `/matkailu/<kohde>/` ei ohjata.

## Ylläpito ja valvonta

**Matkailukohteet > Synkronointi** näyttää tilan, vaiheen, kohde-, kuva- ja käännösmäärät, viimeisimmän onnistuneen ajon, seuraavat ajastukset ja lyhyen lokin. Sivu päivittyy itsestään ajon aikana. Käynnissä olevan ajon voi perua.

Kohdelistassa sarake **Lähde** kertoo, onko kohde DataHubista vai käsin lisätty, sekä onko se poistunut, piilotettu tai konekäännetty.

Koko loki kirjoitetaan tiedostoon:

1. vakion `VFD_LOG_FILE` osoittamaan tiedostoon (tyhjä merkkijono poistaa tiedoston käytöstä)
2. Seravossa tiedostoon `/data/log/vfd-sync.log`
3. muuten PHP:n `error_log()`iin

```bash
wp vfd log --lines=100
```

## Viite

### WP-CLI

| Komento | Selitys |
|---|---|
| `wp vfd sync` | Täysi synkronointi synkronisesti |
| `wp vfd sync --incremental` | Muutossynkronointi |
| `wp vfd sync --async` | Käynnistä ja jätä WP-Cronin ajettavaksi |
| `wp vfd status [--format=json]` | Tila, laskurit, ajastukset ja loki |
| `wp vfd ping` | Testaa avain ja yhteys |
| `wp vfd translate [--dry-run] [--budget=<merkit>]` | Konekäännä puuttuvat kieliversiot ilman synkronointia; kuivaharjoitus näyttää jonon |
| `wp vfd reset-names [--dry-run]` | Palauta konekäännettyjen kieliversioiden nimet lähdeversion nimiksi; kuivaharjoitus näyttää muutokset |
| `wp vfd relink-images [--dry-run]` | Osoita jokaisen kieliversion pääkuva ja galleria oman kielensä kuvariveihin (Polylangin mediatuki); kuivaharjoitus näyttää muutokset |
| `wp vfd log [--lines=<n>]` | Lokitiedoston loppu |

### Vakiot (wp-config.php)

| Vakio | Selitys |
|---|---|
| `VFD_API_KEY` | DataHub-avain. Ohittaa asetuksen. |
| `VFD_API_URL` | Rajapinnan osoite. Oletus `https://api.businessfinland.fi/traveldatahub`. |
| `VFD_LOG_FILE` | Lokitiedoston polku, tyhjä = `error_log()` |

### Funktiot ja koukut

| Nimi | Tyyppi | Selitys |
|---|---|---|
| `vfd_get_travel_products( ?string $lang = null ): WP_Post[]` | funktio | Kielen julkaistut, piilottamattomat kohteet aakkosjärjestyksessä, oletuksena nykyisellä kielellä |
| `vfd_product_anchor( int $kohde_id ): string` | funktio | Kohdekortin `id`, `kohde-<slug>`. Tyhjä, jos tunniste ei ole kohde. |
| `Vfd_Page::of( int $kohde_id ): int` | metodi | Kohteen sivu kieliversion kielellä, 0 jos julkaistua sivua ei ole |
| `vfd_get_travel_page_id( ?string $lang = null ): int` | funktio | Kielen matkailusivu |
| `vfd_sync_finished` | toiminto | Onnistuneen synkronoinnin lopussa, argumenttina ajon tila |
| `vfd_log_file` | suodatin | Lokitiedoston polku |

### Sisältötyyppi ja taksonomia

| Nimi | Selitys |
|---|---|
| `vfd_product` | Kohteet. Julkinen ja katseltava, REST `wp/v2/vfd-products`, ei arkistoa eikä omaa sivua (oma osoite ohjataan), mukana sivuston haussa, oikeudet kuten artikkeleilla. |
| `vfd_category` | Kategoriat. Monivalinta, REST päällä, ei arkistosivuja. Viisi kategoriaa luodaan synkronoinnissa, avain termimetassa `vfd_category_key`. |

### ACF-kentät

Kentän nimi on myös metakentän nimi. D = DataHub-kenttä (lukittu DataHub-kohteessa), P = paikallinen kenttä, K = vain käsin lisätyillä kohteilla.

| Kenttä | Tyyppi | | DataHubin lähde |
|---|---|---|---|
| `vfd_phone` | teksti | D | `contactDetails.phone` |
| `vfd_email` | sähköposti | D | `contactDetails.email` |
| `vfd_street_address`, `vfd_postal_code`, `vfd_city` | teksti | D | `postalAddresses` |
| `vfd_latitude`, `vfd_longitude` | teksti | D | `postalAddresses.location` |
| `vfd_website_url` | URL, kielikohtainen | D | `productInformations.url` |
| `vfd_webshop_url` | URL, kielikohtainen | D | `productInformations.webshopUrl` |
| `vfd_social_links` | toistin: `type`, `url` | D | `socialMedia.socialMediaLinks` |
| `vfd_company_name`, `vfd_company_website` | teksti, URL | D | `company.businessName` (tai `officialName`), `company.websiteUrl` |
| `vfd_prices` | toistin: `type` (chargeable, free, unknown), `from`, `to`, `unit` (person, hour, day, week) | D | `productPricings` |
| `vfd_product_type` | valinta | D | `type` |
| `vfd_datahub_tags` | teksti, pilkuin eroteltu | D | `productTags` |
| `vfd_opening_hours` | toistin: `weekday`, `open`, `opens`, `closes` | D | `businessHours.default` |
| `vfd_hours_exceptions` | toistin: `start`, `end`, `date`, `weekday`, `open`, `opens`, `closes` | D | `businessHours.exceptions` |
| `vfd_available_months` | valintaruudut (january ... december) | D | `productAvailableMonths` |
| `vfd_duration` | teksti, kielikohtainen ("1 t 30 min") | D | `productDuration` |
| `vfd_duration_minutes` | numero | D | `productDuration` |
| `vfd_capacity_min`, `vfd_capacity_max` | numero | D | `productCapacities` |
| `vfd_service_languages` | teksti, kielikoodit | D | `productAvailabilityLanguages` |
| `vfd_certificates` | toistin: `name`, `description`, `logo_url`, `website_url` | D | `productCertificates` |
| `vfd_accessible` | valinta: `yes`, `no`, tyhjä | D | `accessible` |
| `vfd_videos` | toistin: `title`, `url` | D | `productVideos` |
| `vfd_gallery` | galleria | D | `productImages` (muut kuin pääkuva) |
| `vfd_source` | valinta: `datahub`, `manual` | | |
| `vfd_datahub_id` | teksti | | `id` |
| `vfd_extra_info` | WYSIWYG, kielikohtainen | P | |
| `vfd_hide` | kyllä/ei | P | |
| `vfd_page` | sivun valinta, sama arvo kaikissa kieliversioissa | P | |
| `vfd_extra_links` | toistin: `title`, `url` | K | |

Vanhentuneita DataHub-kenttiä (`urlPrimary`, `webshopUrlPrimary`, `openingHours`, `duration`, `durationType`) ei käytetä.

### Muut metakentät

| Metakenttä | Selitys |
|---|---|
| `vfd_machine_translated` | `1`, kun version teksti on konekäännetty (julkinen, REST) |
| `_vfd_raw_data` | DataHubin raakadata JSONina |
| `_vfd_run` | Viimeisin ajo, joka näki kohteen |
| `_vfd_departed` | Aika, jolloin kohde merkittiin poistuneeksi |
| `_vfd_hidden_from` | Tila ennen piilotusta |
| `_vfd_hash` | Tiiviste datasta, josta versio viimeksi kirjoitettiin |
| `_vfd_mt` | Konekäännöksen lähdekieli, kenttäkohtaiset lähdetiivisteet ja aika |
| `_vfd_mt_extra_info` | DataHub-kohteen lisätiedon konekäännös: lähdetiiviste, käännöksen tiiviste ja aika |
| `_vfd_categorized` | Kategoriat on liitetty DataHub-tageista, synkronointi ei enää koske niihin |
| `_vfd_source_url` (liite) | Kuvan alkuperäinen DataHub-URL |
| `_vfd_alt` (liite) | DataHubin viimeksi antama alt-teksti |
| `vfd_copyright` (liite) | Kuvaaja |

### Optiot

| Optio | Selitys |
|---|---|
| `vfd_settings` | Asetukset (ei autoloadia) |
| `vfd_sync_state` | Käynnissä olevan tai viimeisimmän ajon tila ja loki |
| `vfd_last_sync` | Viimeisin onnistunut ajo |
| `vfd_sync_failing` | Aika, josta synkronointi on epäonnistunut |
| `vfd_sync_lock` | Workerin lukko |
| `vfd_travel_versions` | Matkailusivun kieliversiot, jotka asetusten tallennus otti käyttöön |
| `vfd_db_version` | Tallennetun datan versio, jonka mukaan päivitys ajaa muutokset kerran |
| `vfd_categories` | Kielet ja kategoriat, joille kategoriat on luotu |
| `vfd_configured_at` | Aika, jolloin lisäosa ensi kerran määritettiin (vanhentumisvaroitusta varten) |

WP-Cron-tapahtumat: `vfd_sync_incremental`, `vfd_sync_full`, `vfd_sync_tick` ja `vfd_translate_manual`.

## Kehitys

### Rakenne

```
circleone-datahub.php         pääkehystiedosto, tiedostojen lataus ja koukut
uninstall.php                 poisto
includes/
  class-vfd-client.php        DataHubin GraphQL-asiakas
  class-vfd-sync.php          synkronoinnin tilakone
  class-vfd-store.php         kohteet: upsert, kieliversiot, poistuneet, piilotus
  class-vfd-fields.php        ACF-kentät ja DataHub-tuotteen purku kenttiin
  class-vfd-images.php        kuvat mediakirjastoon
  class-vfd-translator.php    DeepL Polylang Pron kautta, budjetti
  class-vfd-translations.php  mitä käännetään ja milloin
  class-vfd-travel-page.php   matkailusivu kielittäin ja vfd_get_travel_products()
  class-vfd-page.php          kohteen sivu, kohteen osoite, ohjaus ja sivukartat
  class-vfd-upgrade.php       tallennetun datan muutokset päivityksessä
  class-vfd-editor.php        lukitukset, lähdesarake, käännä uudelleen
  class-vfd-admin.php         asetukset, tilasivu, ilmoitukset
  class-vfd-cli.php           wp vfd
  class-vfd-updater.php       päivitykset GitHub-julkaisuista
tests/                        testit, muistinvarainen WordPress, fixturet
docs/adr/                     arkkitehtuuripäätökset
```

Käytännöt: PHP 8.4, WordPressin muotoilutyyli, ei Composeria pluginissa eikä nimiavaruuksia, `final class Vfd_*`, käsin ladattavat tiedostot, enumit tiloille ja vaiheille, paluutyypit kaikissa metodeissa, suomi admin-tekstien lähdekielenä. Lisää [CLAUDE.md](CLAUDE.md):ssä.

### Testit

```bash
npm run test:php     # tai: php tests/run.php
```

Testit eivät tarvitse asennuksia eivätkä lisenssejä. `tests/bootstrap.php` korvaa WordPressin, ACF Pron, Polylangin ja kuvien latauksen muistinvaraisilla stubeilla, ja mikä tahansa PHP:n huomautus tai deprekaatio kaataa testin. Seameja on kaksi: `Vfd_Sync::$client_factory` (valeasiakas palauttaa Säkylän ja Harjureitin oikeista DataHub-vastauksista tehdyt fixturet tiedostoista `tests/fixtures/*.json`) ja `Vfd_Sync::$translator_factory` (valekääntäjä kirjaa lähetetyt tekstit ja laskee kulut oikealla budjettilogiikalla). Testit ajavat synkronoinnin alusta loppuun ja tarkistavat lopputuloksen: mitä kohteita on, millä kielillä, missä tilassa, millä kentillä ja kuvilla ja mitä sivupuussa näkyy.

Työtapa on TDD: yksi epäonnistuva testi, sitten pienin korjaus.

### Lintti

```bash
composer install     # kerran: PHPCS ja WordPress Coding Standards kansioon vendor/
composer lint        # tai: vendor/bin/phpcs
composer lint:fix    # korjaa muotoilun automaattisesti (phpcbf)
```

Säännöt ovat tiedostossa `phpcs.xml.dist`. Kaikki PHP muotoillaan WordPressin tyyliin (WordPress-Core). Pluginin koodiin sovelletaan lisäksi WPCS:n tietoturva-, tietokanta-, i18n- ja WordPress-rajapintasäännöt. Testeistä tarkistetaan vain muotoilu, koska ne korvaavat WordPressin funktiot tarkoituksella. Yoda-ehdot ja `?:` ovat sallittuja, eikä jokaiselle funktiolle vaadita docblockia (WordPress-Docs). Perustelut ovat säännöstössä. Tarkoitukselliset poikkeukset (lukon SQL, lokitiedoston käsittely) on merkitty riville `phpcs:ignore <sniff> -- <syy>`. Composer on vain kehitystyökalu, eikä plugin lataa siitä mitään.

### Paikallinen sivusto

Oikea ACF Pro ja Polylang Pro testataan käsin. Local-sivustolle `ptv.local` (sama kuin circleone-ptv-lisäosalla):

```bash
scripts/local-wp.sh vfd sync
scripts/local-wp.sh vfd translate --dry-run
```

Tai wp-envillä (PHP 8.4):

```bash
npm install
npm run env:start
npm run env:cli -- vfd sync
```

DataHubin yhteyden voi testata myös ilman WordPressiä: `scripts/smoke-test.sh [kuntakoodi]` lukee avaimen tiedostosta `.env.dev` (mallina `.env.example`).

### Jatkuva integraatio

GitHub Actions ajaa testit PHP-versioilla 8.4 ja 8.5 sekä PHPCS-tarkistuksen jokaisesta `main`-haaran muutoksesta ja pull requestista. Se rakentaa myös asennettavan zip-paketin, jonka voi ladata ajon artifaktina. Dependabot ehdottaa Composer- ja GitHub Actions -riippuvuuksien päivityksiä viikoittain, aikaisintaan kaksi päivää version julkaisun jälkeen.

### Uuden version julkaisu

1. Vaihda versionumero neljään paikkaan: `circleone-datahub.php` (rivi `Version` ja vakio `VFD_VERSION`), `readme.txt` (rivi `Stable tag`) ja `package.json`.
2. Kirjaa muutokset `readme.txt`-tiedoston Changelog-osioon uuden version otsikon alle. Niistä tulee julkaisun kuvaus.
3. Tee commit ja työnnä versiotagi:

```bash
git tag v0.2.0
git push origin main v0.2.0
```

4. Kun Release-työnkulku on valmis, allekirjoita ja julkaise:

```bash
bin/sign-release.sh v0.2.0
```

Tagi käynnistää julkaisun. Työnkulku tarkistaa, että tagi vastaa kaikkia neljää versionumeroa, ajaa testit, rakentaa zip-paketin (`bin/build-zip.sh`) ja tekee siitä GitHub-julkaisun luonnoksen. Skripti rakentaa zipin tagista omalla koneella ja tarkistaa, että luonnoksen zip sisältää samat tiedostot. Se allekirjoittaa oman zipinsä samalla avaimella, jolla git allekirjoittaa commitit, korvaa luonnoksen zipin sillä, liittää allekirjoituksen ja julkaisee julkaisun. Asennetut lisäosat löytävät uuden version seuraavassa päivitystarkistuksessa.

Lisäosa asentaa päivityksen vain, jos zipin allekirjoitus on tehty juuri tälle julkaisulle avaimella, jonka julkinen osa on `Vfd_Updater::RELEASE_KEYS`-listassa. Vanhan version zipiä ei siis voi liittää uuteen julkaisuun. Allekirjoitus tarkistetaan ladatusta zipistä ennen asennusta. Päivityksen latausosoite on muotoa `circleone-signed:…`, jota vain lisäosan oma tarkistus osaa ladata: jos lisäosa ei ole asennushetkellä käytössä, päivitys epäonnistuu eikä asennu tarkistamatta. Pelkkä kirjoitusoikeus repoon ei siis riitä päivityksen julkaisemiseen sivustoille. Julkaisutagin voi luoda vain ylläpitäjä, eikä tagia tai julkaistua julkaisua voi muuttaa jälkikäteen.

Paketti tehdään `git archive` -komennolla, ja siihen tulevat vain lisäosan tiedostot: päätiedosto, `uninstall.php`, `includes/`, `readme.txt` ja `LICENSE`. Kehitystiedostot on merkitty pois tiedostossa `.gitattributes`. Lisäosassa ei ole käännettävää koodia eikä ulkopuolisia kirjastoja.

## Vianetsintä

| Oire | Syy ja korjaus |
|---|---|
| "API-avain tai kuntakoodi puuttuu" | Anna avain ja kuntakoodi asetuksissa tai avain vakiona. |
| API-avainta ei tallennettu | DataHub hylkäsi avaimen. Tarkista avain ja `wp vfd ping`. |
| Synkronointi keskeytyy 401/403-virheeseen | Avain on vanhentunut tai väärä. Mitään ei piilotettu. |
| "Ei ole onnistunut yli kahteen päivään" | WP-Cron ei pyöri. Aja `wp cron event run --due-now` palvelimen ajastuksesta tai tarkista `DISABLE_WP_CRON`. |
| Linkki kohteeseen vie etusivulle | Kielellä ei ole julkaistua matkailusivua. Valitse matkailusivu asetuksista, tai tallenna asetukset uudelleen, jos lisäsit matkailusivulle käännöksen. |
| Linkki vie matkailusivun alkuun eikä korttiin | Teema ei tulosta kortille `id`-määritettä funktiolla `vfd_product_anchor()`. |
| Kohteen nimi ei ole linkki kortissa | Kohteelle ei ole valittu sivua, sivu ei ole julkaistu tai siitä ei ole käännöstä kohteen kielelle. Kohdelistan sarake **Sivu** näyttää tilanteen. |
| Ukrainankielisiä versioita ei synny | Polylang Pron konekäännös ei ole käytössä, asetus on pois päältä tai merkkibudjetti loppui. `wp vfd translate --dry-run` näyttää jonon. |
| Kohteella ei ole kuvaa | Kuvan lataus epäonnistui. Katso loki; seuraava ajo yrittää uudelleen. |
| Kuvamuutos ei päivity | Kuvilla ei ole DataHubissa aikaleimaa. Täysi synkronointi (viikoittain tai Synkkaa nyt) päivittää kuvat. |
| Väärän kunnan postinumerolle merkitty kohde puuttuu | Lisää tuote-id tuo aina -listalle. |

## Poisto

Lisäosan poistaminen wp-administa poistaa DataHub-kohteet kaikilla kielillä, niiden ladatut kuvat kieliversioineen (paitsi kuvat, joita käsin lisätty kohde käyttää), asetukset, tilan, ajastukset ja transientit. Käsin lisätyt kohteet ja kategoriat säilyvät. Poistaminen käytöstä (deaktivointi) vain pysäyttää ajastukset.

## Lisenssi

GPL-2.0-or-later, katso [LICENSE](LICENSE).

Copyright (C) 2026 CircleOne / Teemu Jönkkäri

Lisäosa ei ole Visit Finlandin eikä Business Finlandin virallinen tuote.
