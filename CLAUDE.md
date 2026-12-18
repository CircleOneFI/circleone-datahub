# circleone-datahub

WordPress plugin that syncs the Visit Finland DataHub products of one municipality (first target: Säkylä, cityCode 783) into the public post type `vfd_product`, lets editors add käsin lisätyt kohteet, machine translates missing language versions through Polylang Pro and shows kohteet as child pages of the matkailusivu. No blocks: pages are built with Gutenberg or GenerateBlocks from the ACF fields. PHP in `includes/`, spec in GitHub issue #1, decisions in `docs/adr/`, vocabulary in `GLOSSARY.md`.

## Rules that come from the design (ADR-0001..0004)

- One post type and one ACF field set for both sources. A DataHub-kohde is found by `vfd_datahub_id` (post meta, lower case UUID) on any of its language versions plus their Polylang translations (`Vfd_Store::group()`). The spec asked for an indexed column as well; `post_name` is the public slug, so only meta is used.
- The sync writes DataHub-kentät only (`Vfd_Fields::DATAHUB_FIELDS`, title, content, images). Paikalliset kentät (`vfd_hide`, `vfd_extra_info`, kategoriat) and the status of existing posts belong to the editor. Three exceptions: a new DataHub-kohde gets its kategoriat once (below), a poistunut kohde is drafted and marked `_vfd_departed` (and gets back its old status from `_vfd_departed_from` when it returns), and piilotus drafts every version and remembers the old status in `_vfd_hidden_from`.
- Kategoriat are five fixed terms (`Vfd_Categories::NAMES`), found by term meta `vfd_category_key` and created by `Vfd_Categories::ensure()` on the first products page of each sync (under the lock) for every site language, with `pll_insert_term()`; an editor's own term of the same name is adopted. A kategoria created earlier gets only newly added site languages, so one the editor deleted stays deleted. A DataHub-kohde gets the kategoriat of its tags (`Vfd_Categories::TAGS`, kohdetyyppi as fallback) once, marked `_vfd_categorized`; a kohde that already has kategoriat keeps them, and one without kategoriat and without the mark (created before ADR-0004) gets them on its next upsert. After that they are a paikallinen kenttä.
- Trash is respected: a trashed version is never updated, restored or recreated.
- Lisätietoa (`vfd_extra_info`) is per language version: `propagate_local()` and `create_version()` copy only `Vfd_Fields::LOCAL_FIELDS` (piilotus). For a DataHub-kohde the translate step carries the default language version's lisätietoa to the other versions (`Vfd_Translations::translate_extra_info()`, hashes in `_vfd_mt_extra_info`) unless the editor wrote that version's own text; a käsin lisätty kohde gets it only with its missing versions.
- Every language version is its own Polylang post. DataHub text wins whenever DataHub has the language; other site languages are machine translated from fi (en when fi is missing, and en for the fi version itself). DataHub versions are retranslated field by field when the source hash in `_vfd_mt` changes; käsin lisätyt kohteet get only their missing versions, then `Vfd_Translations::source_changed()` and "Käännä uudelleen" handle changes.
- The name of a kohde is not machine translated unless the setting `translate_names` is on (`Vfd_Settings::translate_names()`, off by default): most names are proper names and DeepL mangles them. A machine translated version gets the name of its source version. For a DataHub-kohde the setting is part of the title hash, so changing it renames the versions in the next sync (a copy sends nothing and is not counted as translated). For a käsin lisätty kohde `manual_texts()` leaves the name out, a new version gets the Finnish name and "Käännä uudelleen" does not touch the name of the version. `Vfd_Translations::reset_names()` (`wp vfd reset-names [--dry-run]`) gives every machine translated version the name of its source; it cannot tell a name an editor typed from a translated one.
- Machine translated versions reuse the source version's slug (Polylang Pro shares slugs across languages), set again after the language is assigned.
- Kohde `post_parent` is the matkailusivu of its language; URLs and rewrite rules come from `vfd_travel_paths`, refreshed only when settings (`update_option_` and, for the first save, `add_option_vfd_settings`) or the matkailusivu (or an ancestor) are saved. A path change sets `vfd_flush_rewrite`, and the next request flushes after registering only the new rules; flushing in the same request would keep the old path's rule. `Vfd_Tree` appends kohteet to public `get_pages()` results that contain the matkailusivu or ask for its children; never in wp-admin or REST.
- DataHub `updatedAt` does not always change when only texts (`productInformations`) or duration change (checked 2026-11-02 over 3000 products), so muutossynkronointi also filters on their `updatedAt`. Images have no timestamp: the weekly täysi synkronointi catches image-only changes.
- The DeepL client of Polylang Pro sends HTML (`tag_handling=html`): DataHub plain text is escaped before and decoded after translation; block comments of käsin lisätyt kohteet are kept out of the strings.

## Sync

`Vfd_Sync` is the wp-ptv-blocks state machine: state in `vfd_sync_state`, lock in `vfd_sync_lock` written with plain SQL (`INSERT IGNORE`, value `<time>:<token>`, stale after 10 minutes and taken over with a compare-and-swap `UPDATE`, released only by its owner). `add_option()` is `INSERT ... ON DUPLICATE KEY UPDATE` and is not a lock. A worker re-reads the stored status each step and at the end, so "Peru synkronointi" during a tick wins; one cron event per tick, `start($mode, $schedule)`, `tick()`, `run_to_completion()`. Steps (`Vfd_Sync_Step`): products (pages of 50, one GraphQL request each) -> images -> translate -> cleanup (full only). Five errors or one 401/403 abort the run; an aborted run never marks anything poistunut, and cleanup is skipped when DataHub returned no products at all. Failure and recovery send one Finnish email each (`vfd_sync_failing`). `Vfd_Sync::is_stale()` warns after two days without success. The character budget is per run.

## Logging

`Vfd_Logger::log()` appends to `/data/log/vfd-sync.log` on Seravo (or `VFD_LOG_FILE`), otherwise PHP `error_log()`. `wp vfd log` reads it; the short log of the last run is in the state option.

## Data from DataHub is cleaned before it is saved

Companies type the DataHub values themselves, so `Vfd_Fields::text()` (one line, `sanitize_text_field()`), `lines()` (`sanitize_textarea_field()`) and `url()` (`esc_url_raw()`, http and https only) clean every value on its way to a post title, a field or an image text. A less-than sign that opens no tag is stored as `&lt;`, as WordPress does for every text field. A link that is not a web address is left empty, and a repeater row that needs one (social link, video) is dropped. The description is the exception: `Vfd_Store::paragraphs()` escapes it with `esc_html()`. A machine translated title is cleaned again after DeepL. When the mapping changes, bump `Vfd_Fields::MAPPING_VERSION`: it is part of the hash, so unchanged kohteet are rewritten once. `tests/test-sanitize.php` covers this through `run_sync()`.

## An editor's save reaches only the versions its user may edit

`Vfd_Store::after_editor_save()` copies piilotus, kategoriat and a käsin lisätty kohde's shared fields to the other language versions. A logged-in user changes only the versions they have `edit_post` for, and lifting piilotus restores a public status only with `publish_post`; without it the kohde becomes `pending`. No user (cron, WP-CLI without `--user`) means the site itself and is not limited. `tests/test-permissions.php` covers this with `log_in( $role )` and `written_by()`.

## Markdown

The post type supports `accept-markdown`, the opt-in of the CircleOne Markdown-vastaukset plugin (`CircleOneFI/circleone-accept-markdown`). That plugin renders `the_content`, so on its own the Markdown of a kohde is its name and description: the theme prints the ACF fields outside the content area. `Vfd_Markdown::append_fields()` adds them through that plugin's `accept_markdown/output` filter as sections after the description (lisätietoa, details, opening hours with their exceptions, contact details, links), with headings and labels from `Vfd_Markdown::LABELS` in the language of the kohde (fi, en, uk, otherwise en).

Rules: an empty field or section is left out. Every field value goes through `text()` (one line, Markdown and HTML characters escaped) and every address through `link()` (http and https only), so a value is never read as Markdown. Repeater rows are read with `sub()`, because ACF returns raw rows keyed by field key while the sync writes them keyed by name. The seam is the filter: tests call `markdown_of()` and read a section with `markdown_section()` (`tests/fixtures.php`).

## Updates and releases

`Vfd_Updater` answers WordPress's update check (`update_plugins_github.com`, matched through the `Update URI` header) with the latest release of the public repo `CircleOneFI/circleone-datahub`; no token, one hour cache, cleared by "Check again". Its seam is `check()`, `details()` and `forget()`, tested with queued `wp_remote_get()` responses (`$GLOBALS['vfd_test_http']`). A release is a pushed tag `vX.Y.Z`: `.github/workflows/release.yml` refuses a tag that differs from any of the four version numbers (plugin header, `VFD_VERSION`, `readme.txt` stable tag, `package.json`), runs the tests, builds `circleone-datahub.zip` with `bin/build-zip.sh` (`git archive`; development files are `export-ignore` in `.gitattributes`) and takes the release notes from the `readme.txt` changelog. `ci.yml` runs the tests on PHP 8.4 and 8.5, `composer lint` and the zip build. The plugin ships no third-party code, so there is no SBOM.

The plugin was `wp-visitfinland-datahub` 0.1.0 before the rename. Its `uninstall.php` deletes DataHub-kohteet, so the old folder is removed with `wp plugin delete` (files only), never with the Delete link in wp-admin.

## Testing

`php tests/run.php` (`npm run test:php`) runs dependency-free tests. `tests/bootstrap.php` is an in-memory WordPress: posts, meta, terms, options, cron, mail, hooks, ACF (`get_field`/`update_field` by key or name), Polylang (`pll_*`, slugs unique per language like Polylang Pro) and `media_sideload_image` (records downloads, `fail_urls` fail). The stubs follow WordPress where it bit us: `update_option()`/`add_option()` run `sanitize_option_{$option}` (twice on a first save) and fire `update_option_`/`add_option_` actions, `wp_clear_scheduled_hook()` only clears events with the same args, ACF knows a field key only after its field group is registered (`sync_setup()` registers it, uninstall tests clear it), and `$wpdb` understands the lock and transient SQL. Any PHP notice or deprecation fails the run. The two seams are `Vfd_Sync::$client_factory` (`Fake_Client` serves `tests/fixtures/*.json`, real DataHub responses of Säkylä and Harjureitti, filtered like DataHub would) and `Vfd_Sync::$translator_factory` (`Fake_Translator` keeps the real budget logic and replaces only `machine_translate()` with `<TARGET>:<text>`). Hooks run in priority order. Test through `run_sync()`, public functions and the resulting posts; `editor_saves()` stands in for an editor's save in WordPress's order (`save_post_vfd_product`, then `save_post`, where ACF writes the form's fields at priority 10, so `Vfd_Editor::on_save()` runs on `save_post` at 20 and never on `save_post_vfd_product`). `uninstall.php` loads its classes by hand: a test runs it in a fresh process with only the WordPress stubs (`VFD_TEST_WORDPRESS_ONLY`). Work TDD style: one failing test, then the smallest change.

Real ACF Pro and Polylang Pro are checked by hand on the Local site `ptv.local` (shared with circleone-ptv): `scripts/local-wp.sh vfd sync`, `vfd status`, `vfd translate --dry-run`.

## Conventions

- PHP 8.4 minimum, WordPress 7.2 minimum; tests must pass on 8.4 and 8.5 without deprecations. No Composer in the plugin (`composer.json` holds only the dev tool PHPCS), no namespaces, `final class Vfd_*` except the two seams `Vfd_Client` and `Vfd_Translator`, which the fakes extend, files loaded by hand in `circleone-datahub.php`, enums for modes, steps and sources, return types on every method, ABSPATH guard. WordPress formatting (tabs, spaces inside parentheses, braces on the same line); `composer lint:fix` (phpcbf) applies it. `composer lint` must pass: PHPCS with WordPress-Core formatting for all PHP, and security, database, i18n and WordPress API rules for the plugin code (tests stub WordPress, so only their formatting is checked). A deliberate exception gets `phpcs:ignore <sniff> -- <reason>`. Yoda conditions and the short ternary `?:` are allowed, WordPress-Docs (a docblock on every function) is not used, and test stubs may keep WordPress's function names and several classes per file; the reasons are in `phpcs.xml.dist`. Parameters never use reserved words (`$new`, `$list`, `$class`, ...), and assignments stay out of conditions.
- Admin texts are Finnish source strings, text domain `circleone-datahub`, prefix `vfd`. Code and API names use DataHub's English terms, domain words follow `GLOSSARY.md`.
- Settings in the non-autoloaded `vfd_settings` option; `VFD_API_KEY` and `VFD_API_URL` constants override.
- Code that runs from `uninstall.php` reads post meta, not `get_field()`: the ACF field group is not registered there.
- ACF Pro is required (notice and nothing else without it); Polylang Pro is optional (one language, no translation without it).
- No em dashes in text. No commit attribution lines. Never commit without explicit approval.

## Agent skills

### Issue tracker

Issues live in GitHub Issues (`CircleOneFI/circleone-datahub`), via the `gh` CLI. See `docs/agents/issue-tracker.md`.

### Triage labels

Default five-role vocabulary (needs-triage, needs-info, ready-for-agent, ready-for-human, wontfix). See `docs/agents/triage-labels.md`.

### Domain docs

Single-context: root `GLOSSARY.md` + `docs/adr/`. See `docs/agents/domain.md`.
