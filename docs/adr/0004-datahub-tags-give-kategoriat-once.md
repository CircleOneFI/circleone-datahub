# Synkronointi luo viisi kategoriaa ja liittää uuden DataHub-kohteen niihin kerran DataHub-tagien perusteella

DataHubissa on 138 tagia 12 ryhmässä sekä 9 kohdetyyppiä. Matkailusivun suodatukseen ne ovat liian monta, ja kunnan kohteita on vähän. Toimittajan ei kuitenkaan pidä joutua valitsemaan kategoriaa jokaiselle uudelle DataHub-kohteelle. Sivustolla on siksi viisi kategoriaa: Majoitus, Luonto ja ulkoilu, Kulttuuri ja nähtävyydet, Ruoka ja ostokset sekä Elämykset ja hyvinvointi. Synkronointi luo ne kaikille sivuston kielille Polylangin käännöksiksi ja tunnistaa ne termimetan avaimesta (`vfd_category_key`), jolloin toimittaja voi nimetä ne uudelleen. Uusi DataHub-kohde saa tagiensa kategoriat ja, jos yksikään tagi ei osu, kohdetyyppinsä kategorian. Ominaisuustagit (ryhmä other), tilat, liikenne ja vuokrauspalvelut eivät anna kategoriaa. Liitos tehdään kerran (merkintä `_vfd_categorized`), ja sen jälkeen kategoriat ovat paikallinen kenttä kuten ADR-0001:ssä. Vaihtoehtoina olivat kategorioiden jättäminen kokonaan toimittajalle, DataHubin 12 ryhmän käyttäminen sellaisenaan ja kategorioiden päivittäminen jokaisessa synkronoinnissa. Valitsimme kertaliitoksen, koska se antaa järkevän oletuksen ilman, että synkronointi kumoaa toimittajan valintoja.

## Consequences

- Tagien ja kategorioiden vastaavuus on koodissa (`Vfd_Categories::TAGS`). Jos DataHub lisää tageja, ne eivät anna kategoriaa ennen kuin taulukkoa päivitetään. Silloin kohde saa kategorian tyypistään tai päätyy "Ilman kategoriaa" -näkymään.
- Kun yritys myöhemmin muuttaa tagejaan DataHubissa, olemassa olevan kohteen kategoriat eivät muutu.
- Kohde, jolla on jo kategorioita (esimerkiksi DataHub-kohteeksi muutettu käsin lisätty kohde), pitää ne.
- Toimittajan kaikilta kieliltä poistamaa kategoriaa ei luoda uudelleen. Uusi sivuston kieli saa käännökset muille kategorioille, englanninkielisin nimin.
- Pluginin poisto jättää kategoriat ja niiden avaimet, joten uudelleenasennus ei luo kaksoiskappaleita.
