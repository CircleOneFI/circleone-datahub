=== CircleOne DataHub-matkailukohteet ===
Contributors: teemujonkkari
Tags: visit finland, datahub, matkailu, kohteet
Requires at least: 7.2
Tested up to: 7.2
Requires PHP: 8.4
Stable tag: 0.9.1
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Tuo kunnan matkailukohteet Visit Finland DataHubista sivustolle matkailusivun kohdekorteiksi.

== Description ==

* Synkronoi kunnan (kuntakoodi) ja "tuo aina" -listan DataHub-kohteet: muutossynkronointi kahdesti päivässä, täysi synkronointi viikoittain ja napista. Tapahtumia ei tuoda.
* Käsin lisätyt kohteet samoilla ACF-kentillä. DataHub-id:n antaminen tekee käsin lisätystä kohteesta DataHub-kohteen.
* Kuvat mediakirjastoon, pääkuva artikkelikuvaksi.
* Kieliversiot Polylang-postauksina, puuttuvat kielet Polylang Pron konekäännöksellä (DeepL).
* Kohteet ovat kortteja matkailusivulla. Kohteella ei ole omaa sivua: linkki kohteeseen vie sen korttiin tai sivulle, jonka toimittaja on liittänyt kohteeseen kentällä Kohteen sivu.

Vaatii Advanced Custom Fields Pron. Polylang Pro on valinnainen.

== WP-CLI ==

    wp vfd sync [--incremental] [--async]
    wp vfd status
    wp vfd ping
    wp vfd translate [--dry-run] [--budget=<merkit>]
    wp vfd reset-names [--dry-run]
    wp vfd relink-images [--dry-run]
    wp vfd log [--lines=<n>]

== Teemalle ==

* `vfd_get_travel_products( $lang = null )` palauttaa julkaistut kohteet nykyisellä kielellä.
* `vfd_product_anchor( $kohde_id )` palauttaa kohdekortin id:n (`kohde-<slug>`), johon linkki kohteeseen päättyy.
* `Vfd_Page::of( $kohde_id )` palauttaa kohteen sivun kieliversion kielellä tai nollan.
* Metakenttä `vfd_machine_translated` kertoo, että kieliversion teksti on konekäännetty.
* Toimintokoukku `vfd_sync_finished` ajetaan onnistuneen synkronoinnin lopussa.
* Kenttien nimet (esim. `vfd_phone`, `vfd_prices`) ovat postauksen metakenttiä ja näkyvät GenerateBlocksin dynaamisissa tageissa.

Lisäosa ei ole Visit Finlandin eikä Business Finlandin virallinen tuote.

== Changelog ==

= 0.9.1 =
* The field "Kohteen sivu" takes from a logged-in user only a published page or a page they may read, and the column "Sivu" in the list of kohteet shows "julkaisematon sivu" instead of the name of an unpublished page to a user who may not read it. In 0.9.0 a user who could edit a kohde could learn the name of another user's draft or private page by sending its id in the form.

= 0.9.0 =
* A kohde no longer has a page of its own. It is a card on the matkailusivu, and every link to a kohde leads to its card (`#kohde-<slug>`) or, when an editor has attached one, to its page. Without a published matkailusivu in the language the link leads to the front page of the language.
* New field "Kohteen sivu" in the sidebar: an ordinary page attached to a kohde. The choice is shared by the language versions, and each language uses the published translation of the page. The list of kohteet shows it in the column "Sivu".
* For themes: `Vfd_Page::of( $kohde_id )` returns the page of a kohde in the language of the version (0 without one), and `vfd_product_anchor( $kohde_id )` returns the id to print on the card.
* A request for the own address of a kohde is redirected (301) to where its link leads. Kohteet are no longer in the sitemap of WordPress or The SEO Framework. They stay in the site search.
* Removed: the page tree and the setting "Sivupuu", the address of a kohde under the matkailusivu, the fields in the Markdown response of a kohde, and the notice "Tämä teksti on konekäännetty." in the content with its filter `vfd_machine_translation_notice`. The meta `vfd_machine_translated` stays, and the theme shows the notice.
* The update clears the parent page of every kohde, the stored paths and the old rewrite rules by itself. Old addresses of the form `/matkailu/<kohde>/` are not redirected.
* `vfd_get_travel_products()` no longer needs a matkailusivu to be chosen.

= 0.8.2 =
* An update is offered with a "circleone-signed:" address that only this plugin's own signature check can download. If the plugin is not loaded when the update is installed (deactivated, not network active on a site of a network, wp --skip-plugins), the update fails instead of being installed unchecked.

= 0.8.1 =
* Updates are installed only when their zip carries the maintainer's signature for that release, checked over the downloaded file before WordPress installs it. A release without a signature is not offered, and the zip of an older release attached to a newer one is refused. Write access to the repository alone can no longer publish an update to the sites.
* 0.8.0 was not released: its signature did not name the release.

= 0.7.8 =
* Restoring an autosave no longer changes the DataHub fields of a DataHub-kohde, nor the source or DataHub-id of any kohde unless a toimittaja restores it: the restore copied the fields past the editor's checks.
* Control characters (ESC, U+009B and others) are removed from DataHub names, texts and descriptions, and from every table and warning wp vfd prints, so a name cannot clear or rewrite the operator's terminal. Every DataHub-kohde is rewritten once in the next sync.
* The matkailusivu of another language is taken only when an administrator saves the settings, never from a Polylang link at the first lookup. The settings page shows what the next save takes. After adding a translation of the matkailusivu, save the settings once.

= 0.7.7 =
* A password protected käsin lisätty kohde gets no machine translated versions: a new version is public and has no password.
* Whether a käsin lisätty kohde may get new versions is read from the database again, and checked once more just before a version is created, so a kohde withdrawn while its texts are translated gets none.

= 0.7.6 =
* An editor's save of a kohde writes only to that kohde's own language versions: for a DataHub-kohde the versions the sync made, for a käsin lisätty kohde those of the same author, its source and the versions translated from it. A post another user linked with Polylang no longer gets its shared fields, kategoriat, piilotus or DataHub-id.
* "Käännä uudelleen" translates the source only when its text is public or the user may edit it, and never from the trash.
* A käsin lisätty kohde moved to the trash, unpublished or hidden while a sync runs gets no new language versions.

= 0.7.5 =
* A language version machine translated for a käsin lisätty kohde belongs to the author of its source version, who may then correct and hide it. Before, versions created by cron had no author, so only a toimittaja could change them. Versions of DataHub-kohteet still belong to no user.

= 0.7.4 =
* The Custom Fields box cannot write a field of a kohde through one of its revisions or autosaves either. WordPress writes a revision's custom fields to its post but checked the revision, so a user who may edit a kohde could set its DataHub-id or source that way.
* The README has a section on permissions: who may do what, and why the plugin does not trust Polylang links.

= 0.7.3 =
* "Käännä uudelleen" respects Polylang Pro's machine translation capability: on a site that restricts machine translation by role (`PLL_ENABLE_MACHINE_TRANSLATION_CAPABILITIES`), a user without `machine_translate` sees no button and is refused.
* An address field of a kohde, repeater rows included, keeps only an http or https address whoever writes it; the form says why another address is refused.
* WordPress's Custom Fields box never writes a field of a kohde, whatever the ACF Pro version.

= 0.7.2 =
* Product pages are fetched by the last id of the previous page, not by an offset, so a product that leaves or arrives during a run no longer pushes another product past a page and makes it poistunut.
* A full run that would make at least 10 and over half of the DataHub-kohteet poistunut at once holds its cleanup; the next full run marks them if DataHub still lacks them.
* A worker refreshes the run lock and stores its progress, characters sent included, after each step. It stops without saving when it lost the lock or when an admin started a new run during its tick.
* The log and the short log of a run contain no control characters, so `wp vfd log` and `wp vfd status` print DataHub values as text.

= 0.7.1 =
* The Markdown of a kohde gets its fields only when the kohde is published, has no password and is not hidden, whatever the Markdown plugin decides to serve.
* Underscores, tildes and list, heading and heading underline markers at the start of a line of lisätietoa stay text in the Markdown.
* "Käännä uudelleen" refuses a version of a DataHub-kohde, whose translation the sync renews.
* The notice after "Käännä uudelleen" no longer shows text from the address: the error of a failed translation waits for the user's next screen on the server.

= 0.7.0 =
* Images are downloaded only from DataHub's image service (https://cdn-datahub.visitfinland.com). An image at any other address is skipped and logged. The filter `vfd_image_hosts` can add hosts.
* The error DataHub gives when it refuses a new API key is shown as text on the settings page.

= 0.6.9 =
* With Polylang's media translation, only a row of the same file is a language version of an image. An image someone links into the Polylang group of a plugin image is not shown on DataHub-kohteet, gets no copyright, caption, alt text or parent from the sync, and is never deleted with the plugin's image.

= 0.6.8 =
* The matkailusivu of each language is pinned when it is first found. Relinking its Polylang translations no longer moves the kohteet, URLs and rewrite rules of a language; saving the settings takes the language versions again. A version that is not a page, or is in the trash, is never the matkailusivu.
* Machine translation output is cleaned before it is saved: the name, excerpt and link titles of a käsin lisätty kohde are plain text, and its content and lisätietoa, as well as the translated lisätietoa of a DataHub-kohde, go through wp_kses_post().

= 0.6.7 =
* "Käännä uudelleen" translates only the language version it was clicked on, and only while that version is still linked to the Finnish version it was translated from. Before, it wrote to whichever post was linked to the Finnish version in that language.
* A translation started by a logged-in user does not overwrite a language version that user may not edit.

= 0.6.6 =
* An update is installed only from the plugin zip of this plugin's own GitHub release. Before, a zip anywhere on github.com was accepted.
* Releases are built only from commits on the main branch, and the step that publishes a release runs no code from the repository.

= 0.6.5 =
* A field named like the DataHub-id or the source in other letter case, added in the Custom Fields box, no longer counts as that field. Before, it could give a kohde a DataHub-id past the rule that only a toimittaja sets it.

= 0.6.4 =
* Only a toimittaja (a user who may edit other users' posts) can give a kohde its DataHub-id or change its source: in the edit screen, where the field is read-only for others, over the REST API and when Polylang copies fields to a new translation.
* When WordPress publishes a scheduled language version, its save reaches only the versions the author of that version may edit. Before, it acted as the site and could lift piilotus or change kategoriat and shared fields of the other versions.

= 0.6.3 =
* The sync finds the language versions of a DataHub-kohde only from kohteet that carry its DataHub-id. A Polylang translation link to another post no longer makes the sync write to that post, and a kohde that gets the DataHub-id of an already imported product does not replace one of its language versions.
* A DataHub-id given to a käsin lisätty kohde is copied to the language versions the user may edit, so the next sync makes them all versions of the DataHub-kohde.

= 0.6.2 =
* WordPress's Updates page and the "View details" window now show which WordPress and PHP the plugin requires and which WordPress it is tested with.

= 0.6.1 =
* Kohteet are left out of CircleOne Polylang-uudelleenkäännös (version 2.2.0 or newer). Its "Re-translate" section translated a kohde straight through Polylang, past the plugin's own rules: names that are not translated, DataHub's own language versions and contact details that are never sent. A changed käsin lisätty kohde is still translated again with the plugin's own "Käännä uudelleen".

= 0.6.0 =
* An alt text written on the site wins over DataHub. The plugin keeps the alt text DataHub last gave in the meta `_vfd_alt` and writes the alt text of an image only when it is empty or still that value. Until now every sync replaced the alt text of a DataHub image with the one from DataHub.
* On a site synced by an older version the meta does not exist yet: an alt text that differs from the one in DataHub is taken as local and is not replaced.
* An image of a kohde without an alt text gets one for readers: the name of the kohde for the featured image and "Perhemökki, kuva 2/13" for a gallery image, in the language of the language version. The text is not stored, and wp-admin still shows the alt text as empty.

= 0.5.0 =
* Works with Polylang's media translation, where an image has one media library row per language. Each language version of a kohde uses the image row of its own language as featured image and in the gallery, so a translated alt text is shown.
* An image downloaded from DataHub gets its missing language versions from the plugin: no new file, the alt text and the photographer are copied. A changed DataHub alt text reaches the language versions that still had the old one; a translated alt text stays.
* The language versions of a DataHub image are deleted with it when the image leaves DataHub or the plugin is removed. Until now they would have stayed in the media library.
* New command `wp vfd relink-images [--dry-run]` for a site where media translation was turned on after the kohteet were made: it points every language version to the images of its own language.
* Polylang's synchronisation setting "Custom fields" no longer applies to the fields of a kohde. With it the language specific links of a DataHub-kohde were overwritten by another language version, and the konekäännös flag was copied to versions that are not machine translated.
* Without media translation nothing changes: every language version uses the same image.

= 0.4.0 =
* The name of a kohde is no longer machine translated. A machine translated language version gets the name of the version it was translated from, because the names of companies and places came out wrong. A name DataHub has in the language is used as before. DataHub-kohteet get their source names back in the next sync; nothing is sent to DeepL for that.
* New setting "Käännä myös kohteen nimi" (off by default) translates names as before.
* New command `wp vfd reset-names [--dry-run]` gives every machine translated version, käsin lisätyt kohteet included, the name of its source version.
* "Käännä uudelleen" leaves the name of a version alone unless the setting is on.

= 0.3.0 =
* Kohteet opt in to the CircleOne Markdown-vastaukset plugin (post type support `accept-markdown`). When that plugin is active, a request whose Accept header prefers text/markdown gets a published kohde as Markdown: its name and description, followed by its fields as sections (lisätietoa, details such as kohdetyyppi, prices and group size, opening hours and their exceptions, contact details, links).
* Headings and labels of the fields are in the language of the kohde: Finnish, English or Ukrainian, English for other languages. Field values are escaped so that they are read as text, and only http and https addresses become links.

= 0.2.1 =
* Security: saving one language version of a kohde changes the other versions (piilotus, kategoriat, shared fields) only when the user may edit them. Until now a user who could edit one version could hide or change a version of another user.
* Security: lifting piilotus publishes a kohde again only for a user who may publish it. For others the kohde is left pending review.

= 0.2.0 =
* Renamed to CircleOne DataHub-matkailukohteet. The plugin folder and main file are now circleone-datahub, so a site that has 0.1.0 installs this version as a new plugin: deactivate the old plugin, install and activate this one, then remove the old folder with `wp plugin delete wp-visitfinland-datahub`. Do not use the Delete link in wp-admin for the old plugin: it runs the old uninstall routine, which deletes the DataHub kohteet. Settings, kohteet and schedules stay as they are.
* Security: values from DataHub are cleaned before they are saved. Names, text fields and image texts are stored as plain text, and links only when they are web addresses (http or https). Unchanged kohteet are rewritten once with the cleaned values.
* Updates from GitHub releases.
* Requires WordPress 7.2.

= 0.1.0 =
* Initial release.
