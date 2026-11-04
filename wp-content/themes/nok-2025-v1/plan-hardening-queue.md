# Hardening queue: supervised fixes

From the review pipeline of 2026-11-04. These were not applied because they can lock out editors, block patient registrations, remove live content, or encode a clinical decision, and PHP can't be run locally.

Do them one at a time on the server. Each item says what to change, how to test it, and how to back out.

`*.md` is excluded from the IDE's deployment, so this file stays local. Don't upload it: it describes open holes.

| Order | Item | Why this position |
|---|---|---|
| 1 | Q1 embed route permission | Anonymous disclosure and content injection, open now |
| 2 | Q0 quickscan rule | A patient group gets the wrong answer today; needs a clinical owner |
| 3 | Q2 registration validator | Registrations accepted for past or unpublished events |
| 4 | Q4 unpublished parts | Withdrawn content stays public |
| 5 | Q5, Q3 | Event status |
| 6 | Q6 onward | Hardening and polish |

---

## Q0. Quickscan clinical rules (needs a clinical owner)

**Blank rule.** In the published `inclusie-check` (post 142968), result `r_nokclinics`, first `all` group, the third rule has no question selected. A blank rule never matches, so that whole branch is dead.

| BMI | Comorbidity | Now | If the rule was meant as `q_bmi < 35` |
|---|---|---|---|
| 27 to 29.9 | yes | niet in aanmerking | NOK Clinics |
| 27 to 29.9 | no | niet in aanmerking | niet in aanmerking |
| 30 to 34.9 | either | NOK Clinics | NOK Clinics |

The intent is inferred from the shape of the rule. **Confirm it with whoever owns the criteria**, then set the question in the editor. The BMI calculator already advertises NOK Clinics from 27.

**Decisions needed:**
1. Does BMI 27 to 29.9 without comorbidity qualify for NOK Clinics? The calculator says yes, the quickscan says no.
2. Round before comparing or not? The quickscan rounds to one decimal first (`nok-vragenlijst.mjs`, `recalc`), so 34.975 counts as 35. The calculator compares unrounded, so the same person can get different answers on two pages.

**After the fix:** update `tests/fixtures/inclusie-check.published.json` and the `Q0` test in `tests/vragenlijst-engine.test.mjs`.

**Then prevent a repeat:** `sanitize_vragenlijst_config()` in `inc/PostTypes.php` doesn't walk condition trees. Add a walk that reports a blank `question`, an unknown question id, a blank `value`, and an empty group, as an admin notice first. `RuleBuilder.js` should show the same errors while editing. The engine already treats all of these as "no match".

---

## Q1. Embed route permission (do this first)

**Open now:** `/nok-2025-v1/v1/embed-page-part/{id}` is public. Anyone can read non-published page parts and any unsaved editor state from the last 5 minutes, and can put their own kses-filtered text and links on the clinic's domain. Script execution through this route is already closed by this branch.

**Why it's supervised:** the block editor iframe sends no nonce, so REST sees it as anonymous. Changing only the permission blanks every preview in the editor.

`inc/PageParts/RestEndpoints.php`, `register_rest_routes()`:
```php
'permission_callback' => function ( $request ) {
	return current_user_can( 'edit_post', (int) $request['id'] );
},
```

`src/blocks/embed-nok-page-part/index.js`, where the iframe URL is built (around line 385): add the nonce to the query string, for example `_wpnonce: window.wpApiSettings?.nonce`. First check in the editor console that `wpApiSettings.nonce` exists; if it doesn't, pass one with `wp_localize_script`. Then `npm run build`.

Also in `FieldContext::content()`: don't run `do_blocks()` on override content unless a block is really needed there. Key the transient per user: `preview_editor_state_{$post_id}_{$user_id}`, in `PreviewSystem` and `RestEndpoints`.

**Test:**
1. Upload the JS bundle first, then the PHP.
2. Page editor: embed block preview renders, and override edits update it.
3. Page part editor: the preview still works.
4. Logged out: the embed URL returns 401.
5. Leave an editor open past the nonce lifetime (12 to 24 hours), then reload the preview.

**Back out:** restore `'__return_true'`.

---

## Q2. Registration validator accepts past and unpublished events

`functions.php`, form 1 validation. It checks the status meta only, while the page uses status and date. A tab left open, or a crafted POST, registers for an event that has passed or isn't public, and the patient gets a success message.

```php
if ( ! ctype_digit( (string) $voorlichting_id ) ) { /* same failure path */ }
$post = get_post( (int) $voorlichting_id );
if ( ! $post || $post->post_type !== 'voorlichting' || $post->post_status !== 'publish' ) { /* failure */ }
if ( empty( Helpers::setup_hubspot_metadata( $post->ID )['open'] ) ) { /* failure */ }
```

**Also fix while here:** on `/aanmelden` the patient can't see why a registration was refused. The message sits on the Voorlichting ID field, which has hidden visibility, so it's invisible unless the form's validation summary is on. Check that setting in the GF admin, then set the reason through `gform_validation_message_1` or show it next to the selector.

**Test (real submits):** an open event on its page, an open event through `/aanmelden`, and an event set to `vol` while the tab is open. Check the entry and the HubSpot feed for the open case. A bug here blocks all registrations, so test straight after upload.

**Back out:** restore the old check.

---

## Q3. Evenement forms have no server-side closed check

Forms 9 and 10 only hide when closed. No `gform_validation` hook exists for them, and the theme passes no event id. **First check** in the GF admin whether these forms hold a hidden field identifying the event, such as `{embed_post:ID}`. Then add `gform_validation_9` and `_10` using the Q2 logic.

---

## Q4. Unpublished page parts stay on live pages

`src/blocks/embed-nok-page-part/render.php` has no status check, while the editor's warning says the block disappears.

```php
if ( get_post_status( $post ) !== 'publish' || post_password_required( $post ) ) {
	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		return '';
	}
}
```

**Audit first:** this removes every non-published part from live pages at once. List them in phpMyAdmin:
```sql
SELECT p.ID, p.post_title, p.post_status
FROM wp_posts p
WHERE p.post_type = 'page_part' AND p.post_status <> 'publish'
  AND EXISTS (SELECT 1 FROM wp_posts h
              WHERE h.post_status = 'publish'
                AND h.post_content LIKE CONCAT('%"postId":', p.ID, '%'));
```
The `LIKE` also matches `"postId":123` for ID 12, so check the hits. Publish whatever should stay. Then edit both `src/blocks/` and run the build, because `blocks/` is compiled from it.

**Related:** `MetaManager.php:623-627` has false negatives too. The usage warning skips vestiging, regio, template_layout and kennisbank, and can say "niet gebruikt" for a part that is in use. Reuse the RLIKE boundary from `PostTypes.php:1049-1058`.

---

## Q5. Missing status counts as open

`inc/Agenda.php`, `event_data()`: `$meta['inschrijvingsstatus'][0] ?? 'open'`. Change the default to `''`. **First list** evenementen with no status, because they will close:
```sql
SELECT p.ID, p.post_title FROM wp_posts p
LEFT JOIN wp_postmeta m ON m.post_id = p.ID AND m.meta_key = 'inschrijvingsstatus'
WHERE p.post_type = 'evenement' AND p.post_status = 'publish' AND m.meta_id IS NULL;
```

Related: `single-voorlichting.php:34-40` can offer past or cancelled events as alternatives. Filter on `setup_hubspot_metadata( $id )['open']`.

The agenda card for a cancelled evenement without a form still shows nothing, and a cancelled voorlichting's button text is dimmed to 30% opacity by `.disabled`. A proper status badge is a design decision.

---

## Q6. Frame protection

The live site can be framed: `do_extra_header_data()` has no callers, and its CSP branch tests `defined('is_admin')`, which is never true. Add this, then check that page part previews and the block editor still work:
```php
add_action( 'send_headers', function () {
	if ( ! is_admin() ) {
		header( 'X-Frame-Options: SAMEORIGIN' );
		header( "Content-Security-Policy: frame-ancestors 'self'" );
	}
} );
```
Don't simply enable the old function: its 20-year HSTS with `includeSubDomains` would bind `assets.` and `dev.` too. Delete it, along with `get_csp()` and `libs/hnl.cspGenerator.php`, if unused. The CSP report-only mu-plugin stays separate.

---

## Q7. Stored XSS from Author or Contributor roles

Only relevant if such accounts exist or might. Check Users first.

- `render.php:74-79`: block `overrides` reach templates with no sanitising, unlike the REST path. Apply `get_sanitize_callback()` and the `page_editable` check.
- `FieldValue::attr()`, `url()` and `link()` return placeholder markup with unencoded quotes. Only `html()` should return it. **Test** field placeholders in the editor preview, since those are what this branch exists for.

---

## Q8. `/downloads/` publishes every non-image upload

`Helpers::get_all_non_image_attachments()` lists CSV, ZIP, spreadsheets and Word files with a public link, whatever the parent's status. No patient data was seen; the current 34 items are PDFs. **Product decision:** an explicit opt-in flag, or at least PDF only with a published parent.

---

## Q9. Post picker search always returns nothing

`RestEndpoints.php:848-850` assumes `$search` ends in `)`, but core's value ends in a space, so the query has unbalanced parentheses. Confirmed by behaviour: `/posts/query?post_type=post&search=obesitas` returns `[]`. Fix with a `posts_search` callback that finds the closing paren with `strrpos`, for both the logged-in and anonymous forms. Check the PHP error log for existing SQL errors first.

---

## Q10. Bad HubSpot data gives a 500

`Helpers::setup_hubspot_metadata()`: a malformed date throws, and missing keys become warnings or "now". Wrap the parse in try/catch and return a closed `status => 'onbekend'` result. Used by the single page, Yoast and form submit, so test all three.

---

## Q11. Editor can silently lose edits

`src/nok-page-part-design-selector.js:640-645`: debounced writes spread a stale `meta`, so editing field A then B within 500 ms restores A's old value at save. Send only the changed key: `editPost({meta: {[fieldName]: value}})`. Flush timers on save and on unmount. **Test:** two fast edits, then save and reload.

After "Reset ongebruikt", local field state isn't reset, so the panel keeps showing removed values. Re-fetch the record.

Also: `nok-page-part-usage-warning.js:312-336` (unpublish confirm can never complete), `src/components/LinkField.js:172-186` (blur timer overwrites a chosen suggestion), and the id-rename problems in `src/vragenlijst-editor/` (`ResultEditor.js:64`, `QuestionEditor.js:60,151`).

---

## Q12. Accessibility that blocks a patient

Needs a real browser and keyboard.

- `nok-vragenlijst.mjs`, `onAnswerChange`: arrow keys on a radio select and auto-advance after 250 ms, so a keyboard user can record a wrong "nee" while exploring options. Auto-advance only after a pointer interaction.
- Popups: no focus move, no Escape, no dialog semantics (`nok-toggler.mjs`, `nok-header-main.php`). The quickscan lives in one.
- Desktop submenus can't be reached by keyboard (`desktop-menu-bar.php`).
- `post-parts/nok-bmi-calculator.php:15-18`: duplicate ids leave the visible calculator's inputs unlabelled.

---

## Q13. Smaller items

Details in order of value:

- `PostTypes.php:821-852`: a kennisbank article whose slug equals any category slug can't be opened; its permalink shows the category archive with a 200. No collision today (127 articles, 14 categories), but a one-word title such as "Voeding" is enough. Rewrite only when the URL's parent path matches `get_term_hierarchy_path( $term )`.
- GF form 1, fields 16 and 17: the label reads "Moet hoeveel personen kom je?", probably meant as "Met hoeveel". GF admin, not theme code.
- Questionnaire with a `select` question: pressing Enter now always goes to `advance()`. Check in Firefox that Enter on an open select still picks the option. The live quickscan has no select.
- `single-vestiging.php` and five sibling templates: a trashed layout gives a blank 200 page. `404.php:16-28` has the right pattern.
- `nok-bmi-calculator.mjs`: `calculate(1.75, 92)` reports BMI 300408 with "komt u in aanmerking" and no warning. Validate height and weight bounds. The quickscan now shows an error for this case; the calculator doesn't.
- `src/blocks/nok-chart/index.js:91-104`: pasting a table with a top-left header shifts values one column. These charts can show clinical outcomes.
- `RestEndpoints.php:105`: `?post_type[]=x` gives a TypeError from `validate_post_type(string)`.
- `BlockRenderers.php:457`, `TemplateRenderer.php:606,638`: `preg_*` returning null into `: string` is a fatal. Add `?? $content`.
- `src/blocks/embed-nok-video/render.php:52-60`: uncached oEmbed call during render.
- Self-embedding page part recurses until a fatal. Add a static stack in the render callback.
- `Agenda.php:32-35`: the evenement REST guard is case-sensitive; `/wp/v2/EVENEMENT` gets through.
- `Helpers.php:240`: `IntlDateFormatter` without a timezone uses UTC.
- `Helpers.php:997-1048`: the opening-hours summary omits days with different hours.
- `MenuIconFields.php:121-127`: saving a menu outside nav-menus.php deletes icons.
- `Customizer.php:58`: section id mismatch hides the accent colour control.
- `category-ervaringen.php:59-89`: curated excerpt unused, name unescaped, title can read "verhaal van ".
- `nok-portrait-carousel.php:44-57`: assigns random medical roles to named people. Not on a patient page today; retire it before anyone embeds it.
- `scripts/extract-atf-css.mjs:487-502`: the declaration count check can't fail with the current config.
- Strict type hints on hook callbacks (project rule): `YoastIntegration`, `Agenda.php:102-109`, `PostTypes` permalink filters, `BlockRenderers::*`.

Full evidence for every finding is in the pipeline's review report.
