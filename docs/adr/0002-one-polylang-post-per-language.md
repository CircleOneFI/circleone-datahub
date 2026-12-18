# Jokainen kieliversio on oma Polylang-postauksensa, ja DataHub on DataHub-kohteen tekstien ainoa totuus

Kohteet näytetään suomeksi, englanniksi ja ukrainaksi. DataHubissa ei ole ukrainaa lainkaan, ja osasta kohteita puuttuu suomi tai englanti. Toisin kuin wp-ptv-blocksissa, jossa konekäännökset tallennetaan metaan ja valitaan renderöinnissä, jokainen kieliversio on oma, Polylangilla linkitetty postauksensa. Näin jokaisella kielellä on oma URL, ja GenerateBlocks, haku sekä SEO-lisäosat toimivat ilman erikoiskäsittelyä. DataHub-kohteen kieliversiot luo ja ylikirjoittaa synkronointi joka kerta: teksti tulee DataHubista, jos sillä kielellä on teksti, ja muuten konekäännöksenä Polylang Pron DeepL-asiakkaalla. Sivustolla tehtyjä muokkauksia ei suojata, koska virheet korjataan DataHubissa. Konekäännös tehdään vain, kun lähdeteksti on muuttunut (tiiviste).

## Consequences

- Postauksia on kolme kertaa kohteiden määrä.
- Kielestä riippumattomat tiedot (kuvat, yhteystiedot, linkit, paikalliset kentät) pidetään samoina kaikissa kieliversioissa.
- Monikielisyys tuotannossa edellyttää Polylang Pro -lisenssiä ja DeepL-avainta.
