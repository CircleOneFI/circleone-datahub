# CircleOne DataHub-matkailukohteet

WordPress-lisäosa, joka tuo yhden kunnan matkailukohteet Visit Finland DataHubista sivustolle ja sallii lisäksi käsin lisätyt kohteet. Koodissa ja rajapinnassa käytetään DataHubin englanninkielisiä nimiä, jotka on merkitty kunkin termin perään.

## Kohteet

**Kohde** (`Product`):
Matkailijalle tarjottava yritys, palvelu, nähtävyys, majoitus, tapahtuma tai muu kokonaisuus, joka näytetään sivustolla kohdekorttina matkailusivulla. Kohteella ei ole omaa sivua. Kohde on joko DataHub-kohde tai käsin lisätty kohde.
_Avoid_: tuote, palvelu, matkailukohde, paikka

**DataHub-kohde**:
Kohde, jonka lähde on DataHub ja joka tunnistetaan DataHubin tuote-id:llä. Sen DataHubista tulevat tiedot päivittyvät synkronoinnissa.
_Avoid_: synkattu kohde, tuotu kohde

**Käsin lisätty kohde**:
Kohde, jota ei ole DataHubissa ja jonka toimittaja ylläpitää kokonaan sivustolla.
_Avoid_: manuaalinen kohde, oma kohde

**Kohdetyyppi** (`type`):
DataHubin luokitus kohteen luonteelle: majoitus, nähtävyys, elämys, ravintola, kauppa, vuokrauspalvelu, tila tai liikenne. Tapahtumat (`event`) eivät ole kohteita, vaan niitä käsitellään toisessa palvelussa. Vain DataHub-kohteilla on kohdetyyppi.
_Avoid_: tyyppi yksinään, kategoria

**Yritys** (`Company`):
DataHubissa kohteen omistava organisaatio, jolla on markkinointinimi ja virallinen nimi.
_Avoid_: organisaatio, toimija

**Kunta** (`City`, tunniste `cityCode`):
Tilastokeskuksen kuntakoodilla tunnistettu kunta, jonka alueen kohteet DataHubista tuodaan.
_Avoid_: kaupunki, alue

**Poistunut kohde**:
DataHub-kohde, jota ei enää löydy DataHubista kunnan alueelta eikä "tuo aina" -listalta. Se piilotetaan sivustolta mutta säilytetään, ja se palaa näkyviin, jos kohde palaa DataHubiin.
_Avoid_: poistettu kohde, vanhentunut kohde

**Piilotettu kohde**:
Kohde, jonka toimittaja on piilottanut sivustolta, koska se ei ole asiallinen tai kunnossa. Synkronointi ei tuo piilotettua kohdetta takaisin näkyviin.
_Avoid_: poistettu kohde, luonnos

## Valinta

**Tuo aina -lista**:
DataHubin tuote-id:t, jotka tuodaan sivustolle kunnasta riippumatta.
_Avoid_: whitelist, lisälista

**Älä tuo -lista**:
DataHubin tuote-id:t, joita ei tuoda sivustolle, vaikka ne kuuluisivat kunnan alueelle.
_Avoid_: blacklist, estolista

## Tiedot

**DataHub-kenttä**:
DataHub-kohteen tieto, jonka lähde on DataHub ja jota toimittaja ei voi muuttaa sivustolla, esimerkiksi nimi, kuvaus, kuvat, yhteystiedot ja hinnat.
_Avoid_: synkattu kenttä, lukittu kenttä

**Paikallinen kenttä**:
Kohteen tieto, jota ylläpidetään vain sivustolla ja johon synkronointi ei koske, esimerkiksi kategoria, kohteen sivu ja julkaisutila. Poikkeus: uusi DataHub-kohde saa kategoriansa kerran synkronoinnissa. Lisätietoa on paikallinen kenttä, mutta jokaisella kieliversiolla on oma: DataHub-kohteen suomenkielinen lisätietoa konekäännetään muihin kieliversioihin.
_Avoid_: oma kenttä, lisäkenttä

**Kategoria**:
Sivuston oma luokittelu, jonka mukaan kohteita suodatetaan matkailusivulla. Kategorioita on viisi (Majoitus, Luonto ja ulkoilu, Kulttuuri ja nähtävyydet, Ruoka ja ostokset, Elämykset ja hyvinvointi), ja kohde kuuluu yhteen tai useampaan. Uusi DataHub-kohde saa kategoriansa kerran DataHub-tageistaan, sen jälkeen ne ovat toimittajan. Käsin lisätylle kohteelle toimittaja valitsee ne itse.
_Avoid_: luokka, aihe, kohdetyyppi

**Matkailusivu**:
Sivuston sivu, jolla kohteet listataan kohdekortteina ja niitä voi suodattaa kategorian mukaan. Jokaisella kielellä on oma matkailusivunsa.
_Avoid_: arkisto, kohdelistaus

**Kohdekortti**:
Kohteen esitys matkailusivulla: nimi, kuva ja kentät yhdessä kortissa. Teema rakentaa kortin, lisäosa antaa sen ankkurin (`kohde-<slug>`). Linkki kohteeseen, jolla ei ole kohteen sivua, vie sen korttiin.
_Avoid_: kohdesivu, listausrivi

**Kohteen sivu** (`vfd_page`):
Tavallinen sivu, jonka toimittaja on liittänyt kohteeseen. Kun sivu on julkaistu kohteen kieliversion kielellä, kortissa kohteen nimi on linkki sille ja kaikki linkit kohteeseen vievät sille. Useimmilla kohteilla sivua ei ole. Samalle sivulle voi osoittaa usea kohde.
_Avoid_: kohdesivu, alasivu, kohteen oma sivu

**DataHub-tagi** (`tag`):
DataHubin oma, valmiiksi määritelty luokittelu (esim. `cottages_villas`), joita kohteella voi olla useita ja jotka kuuluvat DataHubin kategoriaryhmiin. Uuden DataHub-kohteen kategoriat johdetaan sen tageista.
_Avoid_: kategoria, avainsana

## Synkronointi

**Täysi synkronointi**:
Synkronointi, joka hakee kaikki valittavat kohteet DataHubista ja tunnistaa poistuneet kohteet.
_Avoid_: full sync, kokonaishaku

**Muutossynkronointi**:
Synkronointi, joka hakee vain edellisen onnistuneen synkronoinnin jälkeen muuttuneet kohteet. Se ei tunnista poistuneita kohteita.
_Avoid_: delta, inkrementaalinen haku

**Konekäännös**:
Automaattisesti tehty kieliversio kohteen tekstistä kielelle, jolla kohteen lähteessä ei ole tekstiä. DataHub-kohteen konekäännökset uusitaan aina lähdetekstin muuttuessa, ja virheet korjataan DataHubissa. Käsin lisätyn kohteen konekäännös tehdään vain puuttuvalle kieliversiolle, minkä jälkeen toimittaja ylläpitää sitä.
_Avoid_: automaattikäännös, AI-käännös
