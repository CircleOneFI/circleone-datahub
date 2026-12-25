# Kohteet näytetään matkailusivun alasivuina sivupuussa, vaikka ne ovat oman sisältötyyppinsä postauksia

**Korvattu: ADR-0005.** Kohteella ei enää ole omaa sivua, joten sivupuu, kohteen `post_parent` ja osoite matkailusivun alla on poistettu. Teksti alla on historiaa.

Kuntasivustojen osionavigaatio ja murupolku rakentuvat sivuhierarkiasta, ja kohteiden pitää näkyä niissä matkailusivun alasivuina ilman käsityötä. Kohteet ovat kuitenkin oman sisältötyyppinsä postauksia (ADR-0001), eivät sivuja. Plugin asettaa jokaisen kohteen `post_parent`iksi saman kielen matkailusivun, muodostaa kohteen URL:n matkailusivun polun alle ja lisää julkisella puolella kohteet `get_pages`-hakujen tuloksiin matkailusivun lapsiksi. Vaihtoehtoina olivat kohteiden tallentaminen oikeiksi sivuiksi, jolloin DataHub-kohteet sekoittuisivat toimittajien sivuihin, ja kohteiden lisääminen WordPressin valikkoihin, mikä ei toimi sivupuusta rakennetuissa navigaatioissa. Valitsimme sivupuuhun lisäämisen, koska se toimii teemasta riippumatta Page List -blokin, `wp_list_pages`in ja esivanhempia seuraavien murupolkujen kanssa.

## Consequences

- `get_pages`-suodatin rajataan julkiselle puolelle ja hakuihin, joissa matkailusivu on mukana, jotta kohteet eivät näy esimerkiksi adminin yläsivuvalinnassa. Sen voi kytkeä pois asetuksista.
- Matkailusivun siirtäminen tai nimeäminen uudelleen muuttaa kaikkien kohteiden URL:t, joten uudelleenohjaukset on hoidettava.
- Navigaatiot, jotka eivät käytä `get_pages`ia, saavat kohteet pluginin tarjoamalla funktiolla.
