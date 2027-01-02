# v9.2.20
## 01/02/2027

1. [](#bugfix)
    * A form shown from another page, for example with `forms({ route: '/forms/contact' })`, no longer disappears in the default language of a multi-language site when `sitemap.xml` is the first page requested after the cache was cleared. Thanks [@filippomasoni](https://github.com/filippomasoni) [#670](https://github.com/getgrav/grav-plugin-form/issues/670)

# v9.2.19
## 01/01/2027

1. [](#improved)
    * The invisible Cap captcha starts solving when the visitor first touches the form, not when the page opens. A page with a form that is only read, such as one with a newsletter form in the footer, no longer uses the visitor's processor or asks the server for a challenge, and Lighthouse no longer reports a console error there. A form sent before it is solved waits for it, as before

# v9.2.18
## 12/30/2026

1. [](#bugfix)
    * The plugin loads on PHP 7.3 again, which Grav 1.7 still supports. Since 9.2.7 it stopped the whole site there with a parse error
    * Tabs, the `array` field and `keep_alive` work on themes that don't load jQuery themselves, such as Quark 2. Before, a form's tabs only switched if it also had a `file` field, which was the only one to load jQuery [#669](https://github.com/getgrav/grav-plugin-form/issues/669)
    * The `call` process action only runs a function or method whose first parameter is the form, typed as `Form` or `FormInterface` or named `$form`. If your own handler calls it something else, rename the parameter. Thanks [@SlayerSam](https://github.com/SlayerSam)
    * A `display` field's `file` follows the page rules of Grav 2.2.49: a file of another page that is unpublished or has access rules is not shown. Thanks [@SlayerSam](https://github.com/SlayerSam)
    * A failed form submission goes back to the page the visitor was given, so on a page that needs a login it now shows the login form (or the "unauthorized" page) instead of the page behind it. That also covers a session that ran out while the form was open
    * The `display` form action checks the access rules of the page it opens. A visitor who can't open that page is sent to its URL once the other actions have run, and gets the login form or the "unauthorized" page there. If your thank-you page has `access` rules only to stop direct visits, remove them, or visitors will be asked to log in after submitting the form. Thanks [@SlayerSam](https://github.com/SlayerSam)
    * A form that is found on another page by its name follows that page's own `login: parent_acl` setting too, not only the one in the Login plugin's settings

# v9.2.17
## 12/16/2026

1. [](#bugfix)
    * File field uploads into `cache://` or `tmp://` now only go in their `form-uploads` folder, such as `cache://form-uploads/applications` or `tmp://form-uploads`. The rest of those folders is where Grav and plugins keep their own cached data, locks and saved state, and a form with any other `cache://` or `tmp://` destination now refuses uploads with "Destination not allowed". Move such a form to `cache://form-uploads/...`, or to `user-data://` if its uploads should be kept

# v9.2.16
## 12/10/2026

1. [](#bugfix)
    * A form upload no longer replaces a file that is already in its destination folder, such as the page's own images or an earlier visitor's upload. A name that is taken now always gets the date prefix that `avoid_overwriting: true` used to add, so `avoid_overwriting` no longer has any effect

# v9.2.15
## 12/09/2026

1. [](#bugfix)
    * A `conditional` field's condition is now also checked when the form is submitted. Fields inside a conditional that is false are skipped by validation and left out of the submitted data, so a required field the visitor was never shown no longer blocks the form, and a value posted for it by hand never reaches the process actions. A condition that reads the query string (`uri.query`) is false on submit, because the form posts without it [#668](https://github.com/getgrav/grav-plugin-form/issues/668)

# v9.2.14
## 12/08/2026

1. [](#new)
    * New `message_position` option (`top`, `before_buttons` or `bottom`) sets where a form's status message appears, per form or as a plugin default. The default stays `top` [#667](https://github.com/getgrav/grav-plugin-form/issues/667)
1. [](#improved)
    * A form's status message now sits in an always-present `aria-live` region, and after a submit (normal or `xhr_submit`) it is focused and scrolled into view, so screen readers read it out and it isn't missed above a long form [#667](https://github.com/getgrav/grav-plugin-form/issues/667)

# v9.2.13
## 12/05/2026

1. [](#improved)
    * The bundled Cap widget is updated to 0.1.65, still served from your own site
    * Cap's browser check is updated to cap-php 1.3.0 (capjs-core 0.1.23): fewer false positives on Brave, DuckDuckGo, Helium, Vivo, phones in desktop mode and Firefox on Linux, and its DevTools check now logs a plain "[cap] ... safe to ignore" message instead of an error [#666](https://github.com/getgrav/grav-plugin-form/issues/666)

# v9.2.12
## 12/04/2026

1. [](#bugfix)
    * A form set to `disabled: true` is no longer processed when a submission for it arrives anyway. It already rendered read-only, without its buttons. Thanks @akinerkisa

# v9.2.11
## 12/03/2026

1. [](#bugfix)
    * A plugin that rejects a submission by throwing a plain `RuntimeException` from `onFormValidationProcessed` shows its message on the form again, instead of ending the request with a fatal error

# v9.2.10
## 11/30/2026

1. [](#bugfix)
    * Uploaded files are saved to their destination only once the captcha has passed. Before, a submission the captcha refused still left its files in the upload folder, so anyone could put files there without solving it
    * The reCAPTCHA and Turnstile scripts find their own form even when a theme gives a wrapper element the form's id. reCAPTCHA v3 used to take the wrapper, call `submit()` on it and throw `form.submit is not a function`, so the first click on the submit button did nothing and visitors had to click twice

# v9.2.9
## 11/30/2026

1. [](#bugfix)
    * File field uploads can go to `cache://` and `tmp://` folders again, as well as `user/`. Since 9.2.4 a form with a destination such as `cache://applications` refused every upload with "Destination not allowed". Grav's own `compiled`, `twig` and `doctrine` cache folders and the `tmp/forms` folder that holds form state are still refused
    * A file field whose destination is a `user://` stream, such as `user://data/applications`, no longer fails when the form is sent. The upload worked, but saving the file at submit went through the read-only `user://` stream and stopped with "mkdir() not allowed", so the visitor got an error page and no email went out. Files are now saved to the real folder the stream points to
    * A refused file upload now shows the server's reason, such as "Unable to upload file resume.pdf: Destination not allowed", instead of `[object Object]`

# v9.2.8
## 11/27/2026

1. [](#bugfix)
    * A form placed with the `[form]` shortcode shows its success message and validation errors after it is submitted

# v9.2.7
## 11/25/2026

1. [](#new)
    * New `[form]` shortcode (needs Shortcode Core) puts a form in page content: `[form /]` for the page's own form, `[form name="contact" /]` or `[form]contact[/form]` for a named one, or `[form route="/forms/contact" /]` for a form defined on another page, with an optional `class` for a wrapper. The form is added fresh on every request, after the page content comes out of the cache, so its security token, file uploads, captcha and AJAX submit all work without turning off caching or using Twig in content [shortcode-core#137](https://github.com/getgrav/grav-plugin-shortcode-core/issues/137)
2. [](#bugfix)
    * A form with `xhr_submit` that appears more than once on a page now submits over XHR from every copy, and the result shows only in the copy that was submitted. Before, only the first copy used XHR and the others reloaded the page with the message in every copy [#665](https://github.com/getgrav/grav-plugin-form/issues/665)

# v9.2.6
## 11/24/2026

1. [](#bugfix)
    * File field uploads are also refused in the `user/config`, `user/env` and `user/accounts` folders, and in the `user/themes`, `user/plugins` and `user/blueprints` folders, with all their subfolders. A form whose destination points into one of them now refuses the upload

# v9.2.5
## 11/24/2026

1. [](#bugfix)
    * FilePond upload fields work again. The check added in 9.1.38 that refuses uploads for fields a form doesn't declare only counted `file` fields, so every FilePond upload failed with "Unknown upload field"
    * A FilePond field's value is no longer run through the text filter, which turned its uploaded file list into an empty string. FilePond fields now get the same field type defaults as `file` fields

# v9.2.4
## 11/24/2026

1. [](#bugfix)
    * File field uploads are only stored inside `user/`, and never in a theme or plugin `templates` folder or another folder Twig loads templates from. A form whose destination points outside `user/` or into one of those folders now refuses the upload

# v9.2.3
## 11/20/2026

1. [](#improved)
    * Added PHP 8.6 compatibility (while keeping PHP 7.3+ support): a posted `__unique_form_id__` or remembered-state URL id containing a NUL byte is now ignored instead of reaching the form flash path, where PHP 8.6 filesystem functions throw a `ValueError`; `addForm()` no longer uses a null route as an array offset; the basic captcha casts its drawing coordinates to integers and only calls `imagedestroy()` on PHP before 8.0; and the `case 'errors';` statement in `Form::get()` now ends with a colon

# v9.2.2
## 11/18/2026

1. [](#bugfix)
    * Attribute names from a form's or field's `attributes` and `datasets` are checked the same way as core's media `attribute()` before they're printed, so only plain attribute names are output. Thanks @arpitjain099

# v9.2.1
## 11/13/2026

1. [](#bugfix)
    * A basic captcha field now works under any field name, not only `basic-captcha`, so it can also be added as `type: captcha` with `provider: basic-captcha`
    * A form with the `cap` process action but no Cap field now refuses submissions and logs an error, instead of accepting them all
    * With inline errors on, the message above the form no longer reads just "Validation failed:" with nothing after it; it now asks the visitor to check the highlighted fields
    * A required file upload no longer stops the browser from sending the form after the file has been uploaded; the server now refuses the form when no file was sent, for every upload field including ones inside steps, columns and fieldsets

# v9.2.0
## 11/09/2026

1. [](#new)
    * Cap runs a browser check with every challenge and refuses headless and automated browsers, so scripts that only solve the proof of work no longer get through. It can be switched off, or set to log instead of block, in the Cap settings
    * Experimental behavior and AI agent checks for Cap, off by default, that can report or refuse forms sent by scripts
    * Cap gets harder for floods: once one IP address has sent 10 submissions in 10 minutes, each further one doubles the work, up to 256 times the normal cost
    * A Cap token now only works on the form that asked for it
    * A form with Cap has to be on the page for 3 seconds before it can be sent, since bots usually send at once
1. [](#improved)
    * A form with a captcha field but no `captcha: true` process action now checks the captcha anyway and logs a warning, instead of letting every submission through
    * The bundled Cap widget is updated to 0.1.61 and the Cap server library to 1.2.0, both still served from your own site
1. [](#bugfix)
    * A Cap token can no longer be used on several submissions sent at the same moment. Cap now keeps one file per record in `tmp/cap` by default, and the Grav cache option only takes effect with a Redis or Memcached cache
    * A captcha placed inside columns, a fieldset or tabs is now checked on submit; before, it was only checked when it sat at the top level of the form

# v9.1.40
## 11/05/2026

1. [](#bugfix)
    * [security] File uploads are checked as SVG by every extension in their name, not only the last, and a file under an extension Grav doesn't recognise is refused when it holds HTML or XML markup

# v9.1.39
## 11/01/2026

1. [](#improved)
    * Form runs on PHP 7.3 and newer again, so Grav 1.7 sites on older PHP get updates; only the Cap captcha needs PHP 8.1 [#662](https://github.com/getgrav/grav-plugin-form/issues/662)
1. [](#bugfix)
    * A form using the Cap captcha on PHP older than 8.1 is now refused instead of skipping the captcha

# v9.1.38
## 10/31/2026

1. [](#bugfix)
    * [security] The security fixes below were found by Anthropic's OSS Scanner
    * [security] A file upload is now accepted only for a file field the form declares, or one a plugin has set up through `onFormUploadSettings`
    * [security] A form that holds too much data, or nests it too deeply, to keep between steps now answers with an error message instead of failing
    * [security] An SVG upload that can't be cleaned is now refused and removed, instead of being kept as it was sent

# v9.1.37
## 10/30/2026

1. [](#bugfix)
    * An SVG upload that can't be read as SVG markup is refused with an error, instead of the sanitizer quietly saving it as an empty file

# v9.1.36
## 10/26/2026

1. [](#bugfix)
    * A form included from Twig in page content gets the real site settings again, so its script no longer breaks and file and honeypot fields render [#661](https://github.com/getgrav/grav-plugin-form/issues/661)

# v9.1.35
## 10/13/2026

1. [](#improved)
    * The Spanish translation covers the Cap widget and the Turnstile and reCAPTCHA settings. Thanks @pmoreno-rodriguez [#660](https://github.com/getgrav/grav-plugin-form/pull/660)

# v9.1.34
## 10/09/2026

1. [](#improved)
    * The Cap and Debug settings in the Form plugin's configuration can now be translated, and the Spanish translation is more complete. Thanks @pmoreno-rodriguez [#659](https://github.com/getgrav/grav-plugin-form/pull/659)

# v9.1.33
## 10/07/2026

1. [](#improved)
    * The Cap checkbox widget's labels can now be translated, and a site can change them in its own language files without overriding the template. Thanks @bago [#657](https://github.com/getgrav/grav-plugin-form/pull/657)
1. [](#bugfix)
    * A page with a Cap captcha no longer crashes Safari 17 and older. The widget solves on one worker per CPU core and hands them all the same compiled solver, and Safari 17.6 kills the page when several workers run it at once, so a page with an invisible Cap form reloaded in a loop and ended on "A problem repeatedly occurred". Safari 17 and older, and every browser on iOS 17 and older, now solve on a single worker, which takes a second or two

# v9.1.32
## 09/28/2026

1. [](#bugfix)
    * An invisible Cap captcha no longer fails on a page that was left open for a while. The widget solved once when the page loaded and posted that token whenever the form was sent, but the server only keeps a token for 20 minutes and each one works once, so a login or signup form that sat open, or was sent a second time without a page reload, came back with a captcha error. The token is now solved again before sending when it is older than 15 minutes or was already used, and that new solve starts as soon as the visitor clicks into the form
    * A form with an invisible Cap captcha no longer does nothing when the solve fails, for example on a network error. The form is sent anyway, so the visitor sees the server's captcha error instead of a button that does not respond
    * A field's inline error message is now escaped, so a submitted value quoted back in it shows as text. Thanks @ma4ter

# v9.1.31
## 09/26/2026

1. [](#bugfix)
    * Forms defined on another page, such as a signup form included in a theme footer, stayed unknown after a cache clear. The pages rebuild saved the forms cache before Grav settled its final pages cache id, so from the second request on the form rendered with no name and its XHR submit came back as the whole page. The forms are now saved again under the final id

# v9.1.30
## 09/24/2026

1. [](#bugfix)
    * Pages with a Cap captcha no longer fail the Lighthouse "Links are not crawlable" SEO check. The widget adds a hidden troubleshooting link with no address until a solve fails, and it now carries the troubleshooting URL from the start

# v9.1.29
## 09/22/2026

1. [](#improved)
    * The FilePond upload field no longer pulls in jQuery, because nothing it loads uses it
    * The Object.assign polyfill for Internet Explorer is gone, along with the browser check that loaded it. Grav 2 does not support a browser that needs it

1. [](#bugfix)
    * The File upload field works again on themes that write their scripts into the page head. The jQuery library it depends on was registered for the head, which those themes have already written out by the time a form field renders, so the uploader never started. It now loads with the rest of the form's scripts, and a theme that loads jQuery itself keeps its own copy where it was. Thanks @onetrev [#656](https://github.com/getgrav/grav-plugin-form/issues/656)

# v9.1.28
## 09/15/2026

1. [](#bugfix)
    * The FilePond uploader is no longer unstyled on some themes. Its two stylesheets were registered for the page head, which on a theme that writes its stylesheets out without deferring them has already been written by the time a form field renders, so they never reached the page at all. They now go out with the field [#653](https://github.com/getgrav/grav-plugin-form/issues/653)

# v9.1.27
## 09/15/2026

1. [](#improved)
    * **The Cap captcha checkbox no longer trips accessibility checks.** The widget put the whole box in a button role with its credit and troubleshooting links inside it, which auditing tools flag as serious and which reads to a screen reader as a button containing links. The bundled widget is updated to 0.1.57, where the box is a group, the part you click is its own button, and both links sit beside it rather than inside. Thanks @onetrev [#655](https://github.com/getgrav/grav-plugin-form/issues/655)
    * The Cap captcha stays fully self-hosted on older browsers. The updated widget falls back to a compression library when the browser has none built in, which Safari before 16.4 and Firefox before 113 do not, and it would have fetched that from a CDN. It is bundled alongside the widget and served from your own site, like the rest of Cap

# v9.1.26
## 09/14/2026

1. [](#bugfix)
    * **Form emails work again on Grav 1.7.** A change in 9.1.25 that made page variables available inside the form data template stopped that template rendering at all on the older Twig that Grav 1.7 ships, so form emails went out as the raw include tag instead of the submission. Grav 2 sites were unaffected [#654](https://github.com/getgrav/grav-plugin-form/issues/654)
    * The Turnstile field's script now loads with the rest of the form's scripts, so the widget appears on themes that write their scripts into the page head [#653](https://github.com/getgrav/grav-plugin-form/issues/653)
    * The Basic Captcha refresh button works on those same themes, for the same reason

# v9.1.25
## 09/13/2026

1. [](#bugfix)
    * The Cloudflare Turnstile settings now show their own labels instead of reCAPTCHA's, completing the fix started in 9.1.24 [#590](https://github.com/getgrav/grav-plugin-form/issues/590)
    * A failed CAPTCHA now highlights the field and shows the error next to it, rather than only at the top of the form [#627](https://github.com/getgrav/grav-plugin-form/issues/627)
    * Custom checkbox templates can once again add content before and after the checkbox [#565](https://github.com/getgrav/grav-plugin-form/issues/565)
    * A field holding several values now lists them readably in Flex listings instead of showing raw JSON [#606](https://github.com/getgrav/grav-plugin-form/issues/606)
    * Values passed in to the form data template, such as the site URL, are available again inside field output [#569](https://github.com/getgrav/grav-plugin-form/issues/569)
    * Files written by the save action keep submitted text exactly as entered, instead of turning characters like `&` into HTML entities. Email bodies are unaffected and still escape. A form that sets an explicit `body` on its save action keeps the old output until that line is removed or repointed, and the readme says how [#556](https://github.com/getgrav/grav-plugin-form/issues/556)
    * A placeholder set to `0` now shows, instead of being treated as no placeholder at all, on text, textarea, number, select and key fields [#511](https://github.com/getgrav/grav-plugin-form/issues/511)

1. [](#improved)
    * The reCAPTCHA v3 score threshold is now a setting in the plugin's Admin configuration, and the readme explains how to use it [#600](https://github.com/getgrav/grav-plugin-form/issues/600)
    * The readme now shows how a plugin handles its own form process action, which does not need a built-in action alongside it [#3879](https://github.com/getgrav/grav/issues/3879)

# v9.1.24
## 08/27/2026

1. [](#bugfix)
    * The Cloudflare Turnstile site key and secret key settings now link to Cloudflare's documentation instead of Google's reCAPTCHA docs [#641](https://github.com/getgrav/grav-plugin-form/issues/641)

# v9.1.23
## 08/22/2026

1. [](#improved)
    * The base field template no longer wraps the whole file in a condition, so forms keep working on the next major version of Twig, which only allows a template to say what it extends at the very top

# v9.1.22
## 08/21/2026

1. [](#bugfix)
    * [security] A form defined on a page restricted by an `access:` rule, or on an unpublished page, can no longer be submitted from a different page by someone who could not reach that page in the first place ([GHSA-33m4-m988-5fvh](https://github.com/getgrav/grav-plugin-form/security/advisories/GHSA-33m4-m988-5fvh)).

# v9.1.21
## 08/15/2026

1. [](#bugfix)
    * Fixed a single form submission firing multiple XHR requests when `xhr_submit` is enabled. `setupListener()` deleted the "listener already attached" marker immediately before `_attachDirectListener()` checked it, so the guard could never match and every call stacked another submit listener. Attachment is now idempotent and re-arms in place, which matters because `setupListener()` legitimately runs again after each XHR wrapper update.

# v9.1.20
## 08/11/2026

1. [](#bugfix)
    * [security] A reCAPTCHA v3 form no longer accepts a submission that names the v2 response field to skip the score check; the version now comes from configuration and the payload can only make validation stricter ([GHSA-89j6-8h38-2cc3](https://github.com/getgrav/grav/security/advisories/GHSA-89j6-8h38-2cc3)).

# v9.1.19
## 08/03/2026

1. [](#bugfix)
    * [security] Text a form definition places around a field, such as prepend and append labels, spacer titles and section text, is now escaped by default, with a `markdown: true` option for the fields that genuinely need HTML.
    * [security] A select option's `label` property is now quoted and escaped, so a label containing a space can no longer add its own attributes to the option.

# v9.1.18
## 07/30/2026

1. [](#bugfix)
    * The Basic Captcha dot counting challenge could ask for more dots than it had room to draw, leaving around a third of its challenges impossible to answer ([#640](https://github.com/getgrav/grav-plugin-form/issues/640)).
    * The Basic Captcha dot counting challenge now always includes dots in other colors, instead of sometimes filling every slot with the color being counted.
    * [security] The Basic Captcha position challenge accepted any word as its answer, so it let every submission through.
    * The Basic Captcha type selected in the plugin settings was ignored and always fell back to random characters.
    * The Basic Captcha math challenge produced an unanswerable puzzle when division was the only chosen operator.
    * A Basic Captcha math challenge whose answer is zero, such as 7 - 7, was rejected as though no answer had been given.
    * Basic Captcha character challenges containing a lowercase "x" ignored the configured image size, colors and text position.

2. [](#improved)
    * The dot counting challenge's grid size and the range of dots to count can now be configured.

# v9.1.17
## 07/26/2026

1. [](#improved)
    * Radio, toggle and checkboxes option labels can render HTML again by setting `markdown: true` on the field, the same flag that already enables markup in a field's label, help and description ([#639](https://github.com/getgrav/grav-plugin-form/issues/639)).

# v9.1.16
## 07/25/2026

1. [](#improved)
    * A theme can now override just the form's button loop through template blocks, matching how field markup can already be overridden, instead of having to copy the whole form template ([#638](https://github.com/getgrav/grav-plugin-form/pull/638)).

# v9.1.15
## 07/24/2026

1. [](#bugfix)
    * [security] Radio and toggle field option labels are now escaped instead of being rendered as raw HTML, so a form definition can no longer place a script in an option label that runs when the form is viewed ([GHSA-5xv4-g337-2pg7](https://github.com/getgrav/grav/security/advisories/GHSA-5xv4-g337-2pg7)).
    * The Cap captcha now actually uses the WASM binary that ships with the plugin. `cap.min.js` starts fetching it as soon as it runs and remembers whichever URL it resolved first, but `CAP_CUSTOM_WASM_URL` was only being set on `DOMContentLoaded`, which happens after that fetch has begun. Every visitor was therefore downloading the binary from the jsDelivr CDN, giving the contact form a third party dependency it does not need and leaking a request to anyone running one

# v9.1.14
## 07/21/2026

1. [](#bugfix)
    * Saving a form a second time into the same folder no longer fails with "Resolved path escapes the data directory" on Windows

# v9.1.13
## 07/15/2026

1. [](#bugfix)
    * A form's `redirect` now ignores an off-site destination that arrives through submitted form data, while redirects the site itself specifies keep working as before

# v9.1.12
## 07/14/2026

1. [](#bugfix)
    * Captcha validation, the `timestamp` and `ip` process actions, and YAML `save` no longer fatal with "Call to a member function on array" — five call sites still treated `Form::value()` as a Data object after the 9.1.11 sandbox fix changed it to return a plain array

# v9.1.11
## 07/13/2026

1. [](#bugfix)
    * Form `redirect` and `message` values that use Twig with submitted form data (such as `{{ form.value.email }}`) now resolve again under the content sandbox instead of passing through unevaluated

# v9.1.10
## 07/02/2026

1. [](#improved)
    * The `array` field's sort, remove, and add controls now get comfortable spacing and padded hit targets, with a muted look that brightens on hover and reads correctly on dark themes.
1. [](#bugfix)
    * Active tab labels in the `tabs` field no longer force black text, keeping them readable on dark themes.

# v9.1.9
## 06/30/2026

1. [](#bugfix)
    * The `form` page template now appears in the Add Page template list in the new Grav 2.0 admin.

# v9.1.8
## 06/25/2026

1. [](#bugfix)
    * Security: the form `save` action now rejects a `folder` setting that tries to escape the data directory, preventing form files from being written elsewhere on disk.
    * Security: the form `save` action now re-checks the filename after template processing, so submitted form values can no longer turn it into a disallowed file type or a path outside the data directory.

# v9.1.7
## 06/23/2026

1. [](#improved)
    * The `datetime` form field now renders a real date and time picker that follows the visitor's language and region, instead of falling back to a plain text box.

# v9.1.6
## 06/18/2026

1. [](#bugfix)
    * Failing a captcha (or any other validation error) no longer blocks you from correcting the form and resubmitting when refresh prevention is enabled.
    * Custom captcha failure messages set with the older `recaptcha_not_validated` key work again alongside the current `captcha_not_validated` key.

# v9.1.5
## 06/08/2026

1. [](#bugfix)
    * Fixed a typo in the form data email template that referenced a non-existent `emarkdown` filter, which on Grav 2.0 could cause form notification emails to arrive with the raw `{% include %}` tag in the body instead of the submitted data.

# v9.1.4
## 05/29/2026

1. [](#bugfix)
    * **FilePond previews for files whose names contain `#` or `?` no longer 404.** The `image_url` and `thumb_url` returned by the upload handler now percent-encode those characters in the path so the browser doesn't treat them as fragment/query delimiters.

# v9.1.3
## 05/06/2026

1. [](#bugfix)
    * Bumped `trilbymedia/cap-php` to `^1.0` (was `^0.1.1`) to pull in 1.0.0, which fixes a fatal `Cache key length must be less than 65 characters` error from `Psr16Storage` when using the Cap captcha provider with a strict PSR-16 cache backend (e.g. Grav's default cache). Cap challenge/redeem endpoints would 500 immediately on issuance.

# v9.1.2
## 04/30/2026

1. [](#bugfix)
    * Fixed PHP 8.1+ deprecation notice — explicit string casts where `null` was being passed to string-typed function arguments.

# v9.1.1
## 04/30/2026

1. [](#bugfix)
   * Fix Changelog date on v9.0.0 entry

# v9.1.0
## 04/29/2026

1. [](#new)
   * PHP 8.1 now set in dependencies
1. [](#bugfix)
   * [security] Fixed unauthenticated page-content overwrite via file upload (GHSA-w4rc-p66m-x6qq). Public form uploads now strip path components from the POST-supplied filename and hard-block page-content extensions (`md`, `yaml`, `yml`, `json`, `twig`, `ini`) regardless of the configurable dangerous-extensions list. A permissive `accept` policy combined with the default `destination: self@` could otherwise let an attacker overwrite the page's own `.md` and pivot to super-admin via a `process: save` action.

# v9.0.3
## 04/28/2026

1. [](#bugfix)
   * fix for selectize to support selectize with keys

# v9.0.2
## 04/27/2026

1. [](#improved)
   * Support saving keys in selectize field

# v9.0.2
## 04/25/2026

1. [](#bugfix)
   * Don't require PHP 8.1+ due to Cap POW Captcha

# v9.0.1
## 04/24/2026

1. [](#bugfix)
   * [security] Fixed stored XSS in select-field option text (GHSA-c2q3-p4jr-c55f). Removed the `|raw` filter from `templates/forms/fields/select/select.html.twig`; option labels — including taxonomy values that propagate cross-page through the admin's shared selection pool — are now autoescaped, so a lower-privileged editor can no longer inject script that runs in an admin's browser when they open any page editor.

# v9.0.0
## 04/21/2026

1. [](#new)
    * Added new open source Cap.js powered Proof of Work (POW) captcha option, local PHP-based server, so no 3rd party services required, and 'invisible', no checkboxes or visual interaction required.

# v8.2.1
## 12/28/2025

1. [](#bugfix)
    * Fix for bad `Twig::setEscaper()` logic

# v8.2.0
## 12/27/2025

1. [](#improved)
    - Use new `Twig::setEscaper()` helper if it exists
    - Automated form none refresh `refresh_nonce` (false by default)
1. [](#bugfix)
    - Fix spacer field [#623](https://github.com/getgrav/grav-plugin-form/pulls/623)
    - Fix number field

# v8.1.0
## 11/03/2025

1. [](#improved)
    - Added a field-based configuration of basic-captcha [#622](https://github.com/getgrav/grav-plugin-form/issues/622)
    - Improved filesize min/max error handling
2. [](#bugfix)
    - Fixed an issue with DropZone file field with `js_pipeline` enabled [#621](https://github.com/getgrav/grav-plugin-form/issues/621)
    - Fixed general pipeline issues with form javascript

# v8.0.6
## 10/07/2025

1. [](#bugfix)
   - Fixes recaptcha v2 regression issue [#617](https://github.com/getgrav/grav-plugin-form/issues/617)

# v8.0.5
## 09/23/2025

1. [](#bugfix)
   - Fixes captcha when form name contains hyphens [#618](https://github.com/getgrav/grav-plugin-form/issues/618)

# v8.0.4
## 08/28/2025

1. [](#bugfix)
   - Fixes `CaptchaManager::validateCaptcha()` not working with PHP 7.4

# v8.0.3
## 08/25/2025

1. [](#bugfix)
   - Fixes for basic captcha default size + blueprints

# v8.0.2
## 08/25/2025

1. [](#bugfix)
   - Case sensitivity issues with `ReCaptchaProvider` class

# v8.0.1
## 08/25/2025

1. [](#bugfix)
   - Fixed error: Default value of params with a class can only be null

# v8.0.0
## 08/25/2025

1. [](#new)
   - Rewrote XHR support to be more robust and easier to use
   - Added `hCpatcha` field support
   - Added `Turnstile` XHR support
   - Added ability to support 3rd party captcha mechanisms
   - Added `Filepond` field support for alternate upload type
   - Dropzone XHR support
   - PHP 8.4 compatibility
1. [](#improved)
   - Added support for `data_label:` in fields for use with data twig templates to override the displayed label
   - Matched formatting of minus operator in BasicCaptcha to plus operator [#596](https://github.com/getgrav/grav-plugin-form/pull/596)
   - Dynamic field proxying

# v7.4.2
## 10/28/2024

1. [](#improved)

- Enhanced the `input` tag to include a disabled attribute [$601](https://github.com/getgrav/grav-plugin-form/pull/601)
- Updated logging methods to support Monolog2+

# v7.4.1
## 10/22/2024

1. [](#improved)

- `honeypot` field tweaks

# v7.4.0
## 03/29/2024

1. [](#improved)
   - Better modular form support
   - Support for multiple Ajax/XHR forms on a single page either modular-based or manually injected
   - Yarn libraries updated
1. [](#bugfix)
   - Fixed an issue with cache being tied to `core` cache_id rather than the more appropriate `pages` cache_id, which could lead to form properties being cached even when modified.

# v7.3.0
## 12/14/2023

1. [](#new)
   - Added XHR/Ajax form submission as an option in the form blueprint. See [Learn Forms](https://learn.getgrav.org/17/forms/forms/how-to-ajax-submission) for details.

# v7.2.2
## 12/13/2023

1. [](#improved)
   - Add _inline errors_ for `file` field. Useful in combination with `form: no-validate: true` form setting.
   - Validate filename against `uploads_dangerous_extensions` when using the `save:` action
1. [](#bugfix)
   - Cleared 'basic captcha' value when invalid

# v7.2.1
## 06/27/2023

1. [](#improved)
   - Added some optional debug output to help isolate form loading problems
1. [](#bugfix)
   - More robust fix for multi-language form caching

# v7.2.0
## 06/21/2023

1. [](#bugfix)
   - Fixed a long-standing bug with cached forms not working properly in multi-language scenarios

# v7.1.3
## 05/09/2023

1. [](#improved)
   - Removed `FILTER_SANITIZE_STRING` input filter in favor of `htmlspecialchars(strip_tags())`
   - Fixed a deprecated message when using `Route::_toString()`
   - Require Grav `v1.7.41` as it contains `GRAV_SANITIZE_STRING` constant

# v7.1.2
## 01/08/2023

1. [](#bugfix)
   - Fixes issue with multiplication type BasicCaptcha Math Captcha [#587](https://github.com/getgrav/grav-plugin-form/issues/587)

# v7.1.1
## 11/29/2022

1. [](#bugfix)
   - Fix missing blueprint entries for Turnstile configuration [#583](https://github.com/getgrav/grav-plugin-form/issues/583)

# v7.1.0
## 11/16/2022

1. [](#new)
   - Added Cloudflare's `turnstile` captcha integration [documentation](https://learn.getgrav.org/17/forms/forms/fields-available#turnstile-field-cloudflare)

# v7.0.2
## 10/05/2022

1. [](#bugfix)
   - Fix for modular form definitions at root-level (useful for storing shared forms)

# v7.0.1
## 09/20/2022

1. [](#improved)
   - Provided some basic CSS styling for new captcha field

# v7.0.0
## 09/20/2022

1. [](#new)
   - Added a new custom `basic-captcha` option with **character** and **math** puzzles. No 3rd-part service required.

# v6.0.4
## 08/08/2022

1. [](#improved)
   - Added `attributes` to field [#573](https://github.com/getgrav/grav-plugin-form/pull/573)

# v6.0.3
## 05/05/2022

1. [](#bugfix)
   - Regression: Fixed broken `addForm()` method

# v6.0.2
## 05/02/2022

1. [](#bugfix)
   - Fixed `forms({ route: '/forms/_myform' })` not finding form from non-routable pages (second try)

# v6.0.1
## 04/25/2022

1. [](#improved)
   - Improved `prepare_form_field()` twig method to include `plain_name`
1. [](#bugfix)
   - Fixed `columns` and `column` fields with `.dotted` variables inside to ignore columns and column names
   - Fixed `forms({ route: '/forms/_myform' })` not finding forms from non-routable pages

# v6.0.0
## 03/28/2022

1. [](#improved)
   - Added log warning when trying to access form by non-unique name
   - Optimized form caching by not initializing the forms in `onPageProcessed` event anymore
   - **BACKWARD COMPATIBILITY**: As form initialization has been delayed, logic relaying on `onPageProcessed` with forms may not work anymore
1. [](#bugfix)
   - Fixed select field where option is iterable (#558)
   - Fixed `FormPlugin::getForm()` to properly search the current page first
   - Fixed `FormPlugin::getForm()` to ignore fallback if the page was given as parameter
   - Fixed dynamic forms to work with cache turned on
   - Fix nested `toggleable`: originalValue now checks with `??` instead of `is defined`

# v5.1.7
## 03/14/2022

1. [](#new)
   - Added `access` support for buttons
2. [](#bugfix)
   - Fixed tabs in the frontend to ensure JS is loaded

# v5.1.6
## 02/07/2022

1. [](#bugfix)
   - Fixed Select field when using OptGroups, not allowing key/values [#541](https://github.com/getgrav/grav-plugin-form/issues/541)
   - Support for translatable OptGroup labels in Select field [#540](https://github.com/getgrav/grav-plugin-form/issues/540)

# v5.1.5
## 01/24/2022

1. [](#bugfix)
   - Fixed case in selectize field where custom new entries would not be stored in non `multiple` lists

# v5.1.4
## 11/16/2021

1. [](#bugfix)
   - Fixed buttons no longer rendered [#537](https://github.com/getgrav/grav-plugin-form/issues/537)
   - Allow `select` field to customize `autocomplete` attribute

# v5.1.3
## 10/26/2021

1. [](#new)
   - Require **Grav 1.7.24**
   - Added support to disable a form, making it readonly
   - Added `|value_and_label` Twig filter to convert options to value/label pairs
1. [](#improved)
   - Improved Twig function `include_form_field()` to allow the second parameter to be an array of layouts

# v5.1.2
## 09/29/2021

1. [](#improved)
   - Improved support for Twig 2/3

# v5.1.1
## 09/14/2021

1. [](#new)
   - Require **Grav 1.7.21**
1. [](#bugfix)
   - Fixed accidental admin plugin requirement for YAML filter in the form
   - Fixed `GravForm.config` JS to have correct `current_url` and `current_params` settings
   - Fixed custom file upload and remove routes
   - Fixed bug where uploading file has no effect [#349](https://github.com/getgrav/grav-plugin-form/issues/349)
   - Fixed field with numeric field name in `prepare_form_fields()` [#530](https://github.com/getgrav/grav-plugin-form/issues/530)

# v5.1.0
## 08/31/2021

1. [](#new)
   - Require **Grav 1.7.19**
   - Added support for custom form layouts
   - Added Twig function `prepare_form_fields()` and `prepare_form_field()` to prepare form fields and field array
   - Added Twig function `include_form_field()` to get all include paths for the field type
   - Make `nonce` to a customizable field
1. [](#bugfix)
   - Fixed bad cookie value for remembering the position of nested tabs

# v5.0.3
## 06/15/2021

1. [](#improved)
   - Removed the windows `\r\n` line breaks + extraneous escaping in `data.txt.twig`
   - Use `base64_encode` filter rather than function

# v5.0.2
## 04/23/2021

1. [](#improved)
   - Better message for invalid nonce [#513](https://github.com/getgrav/grav-plugin-form/issues/513)
   - Better error if `Form::getPage()` gets called too early [#518](https://github.com/getgrav/grav-plugin-form/issues/518)
   - Added support for custom Toggle id

# v5.0.1
## 03/17/2021

1. [](#improved)
   - Updated `de` language [#510](https://github.com/getgrav/grav-plugin-form/pull/510)
   - Better field type definitions for avatar and file fields
1. [](#bugfix)
   - Fixed toggle highlight when there's no value
   - Fixed wrong selected values in `select` field with integer and boolean values
   - Fixed changelog display [#502](https://github.com/getgrav/grav-plugin-form/pull/502)

# v5.0.0
## 02/17/2021

1. [](#new)
   - Requires **Grav 1.7.0**
   - Allow admins to temporarily disable form process actions by setting the value to `false` [#481](https://github.com/getgrav/grav-plugin-form/pull/481)
1. [](#improved)
   - Add `id` attribute to hidden field [#495](https://github.com/getgrav/grav-plugin-form/pull/495)
   - Escape text as YAML in multi-line textarea [#464](https://github.com/getgrav/grav-plugin-form/pull/464)
1. [](#bugfix)
   - Fixed reCaptcha v3 incompatibility with multiple forms on the same page sharing different actions [#416](https://github.com/getgrav/grav-plugin-form/issues/416)
   - Toggle fields do not save `false` if they are `toggleable` [#497](https://github.com/getgrav/grav-plugin-form/issues/497)
   - Data template fixes [#494](https://github.com/getgrav/grav-plugin-form/pull/494)
   - Fix deprecated Twig method

# v4.3.1
## 01/31/2021

1. [](#improved)
   - Updated deprecated `Twig_SimpleFunction` code
   - Added Lithuanian translation [#485](https://github.com/getgrav/grav-plugin-form/pull/485)
1. [](#bugfix)
   - Fixed state of the checkbox if no value is provided
   - Fixed evaluating default value in `hidden` field (thanks @NicoHood)
   - Fixed default value to come from the `Form` in overridable field (thanks @NicoHood)
   - Fix for disabling `client_side_validation` [#482](https://github.com/getgrav/grav-plugin-form/pull/482)
   - Fix for translations in `select` field in data template [#475](https://github.com/getgrav/grav-plugin-form/pull/475)
   - PHPDoc fixes

# v4.3.0
## 12/14/2020

1. [](#new)
   - Added a new ‘condition’ attribute for tab for logic to process if it should display or not
1. [](#improved)
   - Added priority to form translations/config
1. [](#bugfix)
   - Fix admin access check [#463](https://github.com/getgrav/grav-plugin-form/pull/463)

# v4.2.0
## 12/02/2020

1. [](#improved)
   - Added support for arbitrary `attributes` on `form`, `textarea` and `checkbox` and `buttons`. [#447](https://github.com/getgrav/grav-plugin-form/issues/447) [#448](https://github.com/getgrav/grav-plugin-form/issues/448)
   - Better support for array field key/value when either key or value are left empty
   - Allow data-\* form parameters to be used as <form> attributes. [#336](https://github.com/getgrav/grav-plugin-form/pull/336)
   - Allow action param when including form partial [#410](https://github.com/getgrav/grav-plugin-form/pull/410)
   - Also support validate min/max for textarea [#455](https://github.com/getgrav/grav-plugin-form/pull/455)
   - Translate form labels also in text file [#444](https://github.com/getgrav/grav-plugin-form/pull/448)
1. [](#bugfix)
   - Fixed KeepAlive issue where too large of a session value would fire the keep alive immediately
   - Fixed stringable objects breaking the inputs
   - Remove unused route variable from `file` field
   - Fix condition for required attribute in toggle field [#451](https://github.com/getgrav/grav-plugin-form/pull/451)
   - Fix form data template when select field is set to multiple [#452](https://github.com/getgrav/grav-plugin-form/pull/452)
   - Fix has-errors for select and other fields [#454](https://github.com/getgrav/grav-plugin-form/pull/454)
   - Fix #453 section title level [#459](https://github.com/getgrav/grav-plugin-form/pull/459)

# v4.1.2
## 10/07/2020

1. [](#bugfix)
   - Added some missing class attributes

# v4.1.1
## 09/01/2020

1. [](#bugfix)
   - Key field should not escape the value

# v4.1.0
## 07/29/2020

1. [](#new)
   - Support JSON based form submissions
1. [](#improved)
   - Improved handling of error messages with more details + translation [#428](https://github.com/getgrav/grav-plugin-form/pull/428) [#429](https://github.com/getgrav/grav-plugin-form/pull/429)
   - Various improvements for nested form data in `data.html.twig` and `data.txt.twig`
   - Use `|length` rather than `|count` twig filter
   - Various language updates
1. [](#bugfix)
   - Disabled the EXIF library for Dropzone for fixing the orientation as it was getting applied twice [#1923](https://github.com/getgrav/grav-plugin-admin/issues/1923)
   - Forked Dropzone fo fix issue with Resize + EXIF orientation [#1923](https://github.com/getgrav/grav-plugin-admin/issues/1923)

# v4.0.10
## 06/08/2020

1. [](#improved)
   - Updated languages
1. [](#bugfix)
   - Fixed redirect causing empty form on homepage forms with no action set

# v4.0.9
## 06/03/2020

1. [](#bugfix)
   - Fixed bad `id` attribute on `checkbox` field [#421](https://github.com/getgrav/grav-plugin-form/issues/421)
   - Show the `description` span even for an empty description [#313](https://github.com/getgrav/grav-plugin-form/pull/313)

# v4.0.8
## 04/30/2020

1. [](#bugfix)
   - Fixed issue with `force_bool` in `toggle` field to be more robust

# v4.0.7
## 04/27/2020

1. [](#new)
   - Added ability to hide form fields in `data.html.twig` and `data.txt.twig` with `field.store: false`
1. [](#improved)
   - Updated node dependencies
   - Added new `force_bool: true|false` option to `toggle` field to cast strings for use in BC situations
1. [](#bugfix)
   - Fix markdown links in changelog [#415](https://github.com/getgrav/grav-plugin-form/pull/415)

# v4.0.6
## 03/19/2020

1. [](#new)
   - CHANGE: Form labels are now displayed in `raw` format so you can use HTML in them
   - Added support for `name` attribute on buttons [#411](https://github.com/getgrav/grav-plugin-form/issues/411)
1. [](#improved)
   - Added support for `classes` option in `avatar` field
   - Recompiled JS with latest NPM libraries
1. [](#bugfix)
   - Fixed password field outputting the contents to HTML (will now always be empty when loading the page)
   - Escape default output in `formdata.html.twig` [#384](https://github.com/getgrav/grav-plugin-form/issues/384)
   - Better JS rendering of captcha field scripts for VueJS template compatibility

# v4.0.5
## 03/05/2020

1. [](#bugfix)
   - Fixed form actions that post to page anchors should not have current base_url added (e.g. `#contact-us`)
   - Fixed toggleable buttons no longer holding false state [#406](https://github.com/getgrav/grav-plugin-form/issues/406)

# v4.0.4
## 02/25/2020

1. [](#bugfix)
   - Fix for `enctype` in multipart forms [#408](https://github.com/getgrav/grav-plugin-form/issues/408)

# v4.0.3
## 02/11/2020

1. [](#new)
   - Pass phpstan level 1 tests

# v4.0.2
## 02/03/2020

1. [](#improved)
   - Allow checkbox field to have custom value, default to 1
1. [](#bugfix)
   - Fixed `toggle` field not working with `toggleable: true`
   - Fixed fatal error when form type is disabled

# v4.0.1
## 01/02/2020

1. [](#improved)
   - Improve Grav 1.7 support by not using deprecated `$page->modular()` call
   - Use form scope if it is defined
1. [](#bugfix)
   - Fixed bad HTML in select, radio, key, toggle, checkbox ad textarea when using tabindex attribute
   - Fixed bad looking `tabs` field with a single tab in admin

# v4.0.0
## 11/06/2019

1. [](#new)
   - Added `tabindex` to global attributes of default field
   - Add ability to Sanitize SVGs on upload (Grav 1.7+ required)
1. [](#improved)
   - Deprecate `select_optgroup` as `select` can handle optgroups now
   - Added missing tabindex checks
   - Refactored field inheritance to make things more reliable
   - Removed jQuery dependency for the reCaptcha field and VanillaJS-ified it instead
   - Removed a stray `dump()` command
   - Refactored the base `templates/forms/default` twig templates to make things more extensible
   - Added a new `templates/forms/layouts` set of twit templates to allow for easier customization
1. [](#bugfix)
   - Fixed `Badly encoded JSON data` warning when uploading files [grav#2663](https://github.com/getgrav/grav/issues/2663)
   - Fixed a number of escaping issues [#368](https://github.com/getgrav/grav-plugin-form/issues/368)

# v3.0.9
## 09/19/2019

1. [](#improved)
   - Removed jQuery dependency for the reCaptcha field and VanillaJS-ified it instead
   - Updated to ReCaptcha library version `1.2.3`
1. [](#bugfix)
   - Fixed `Badly encoded JSON data` warning when uploading files [grav#2663](https://github.com/getgrav/grav/issues/2663)

# v3.0.8
## 08/14/2019

1. [](#improved)
   - Change form save action location to `user-data://` stream [#353](https://github.com/getgrav/grav-plugin-form/issues/353)
   - Updated `eu`, `fr` and `pl` language
   - Make `Form::initialize()` chainable
   - Added `folder` option to `save:` action with fallback
1. [](#bugfix)
   - Fixed Submit & Redirect not working as expected [#355](https://github.com/getgrav/grav-plugin-form/issues/355)
   - Fixed oversensitive refresh prevention [#354](https://github.com/getgrav/grav-plugin-form/issues/354)
   - Fixed issue with Form JS when pipeline is enabled [grav#2592](https://github.com/getgrav/grav/issues/2592)
   - Fixed `accept` for SVG in file field [#364](https://github.com/getgrav/grav-plugin-form/pull/364)
   - Fixed issue with plugin not returning expected form [#309](https://github.com/getgrav/grav-plugin-form/pull/309)
   - Fixed form message not showing up after reset process
   - Fixed form fields inside a single tab not using value from the form object if it is available
   - Fixed file form field failing resolution checks in certain circumstances

# v3.0.7
## 07/01/2019

1. [](#bugfix)
   - Fixed file upload when `$grav['user']` is not set [#352](https://github.com/getgrav/grav-plugin-form/issues/352)
   - Fixed label markdown being escaped [#356](https://github.com/getgrav/grav-plugin-form/pull/356)

# v3.0.6
## 06/24/2019

1. [](#bugfix)
   - Fixed regression breaking forms external to the page in some sites
   - Fixed regression with form action in sub-path folders

# v3.0.5
## 06/21/2019

1. [](#new)
   - Added support for form state saving with dynamic unique id appended to the URL
1. [](#improved)
   - Avoid creating form state if there is no data to be saved
1. [](#bugfix)
   - Fixed missing check for maximum allowed files in `files` field
   - Fixed unique form ids getting cached, they should change on every page reload

# v3.0.4
## 06/14/2019

1. [](#improved)
   - Captcha field: fail silently and display error in console if site_key was not defined
   - Support inline-errors, prepend, append in `textarea`
1. [](#bugfix)
   - Use less-strict comparison when checking version 3 [#344](https://github.com/getgrav/grav-plugin-form/issues/344)

# v3.0.3
## 05/09/2019

1. [](#new)
   - Added Text `field.copy-to-clipboard` which can be used by admin plugin
1. [](#bugfix)
   - Fixed Flex route issue in list page
   - Fix flex-height of signature field
   - Fix for broken `field.recaptcha_site_key` [#344](https://github.com/getgrav/grav-plugin-form/issues/344)
   - Fix for checkbox data lang string [#343](https://github.com/getgrav/grav-plugin-form/issues/343)
   - Fix for duplicate inline error messages [#337](https://github.com/getgrav/grav-plugin-form/issues/337)
   - Fixed bad folder permissions when creating folder for file uploads

# v3.0.2
## 04/22/2019

1. [](#new)
   - Support for Google Recaptcha theme (light/dark) doesn't work in v3 yet.
1. [](#improved)
   - Visual upgrade for form field descriptions [#335](https://github.com/getgrav/grav-plugin-form/pull/335)
1. [](#bugfix)
   - Fixed issue with `recaptcha_not_validated` property not being used

# v3.0.1
## 04/15/2019

1. [](#new)
   - Added support for form task in blueprint
1. [](#bugfix)
   - Fix url field output in list view

# v3.0.0
## 04/11/2019

1. [](#new)
   - Allow streams in `file` field widget [#119](https://github.com/getgrav/grav-plugin-form/issues/119)
   - Use new unified `|t` translate filter in all fields
   - Google reCAPTCHA v3 support added
   - Google reCAPTCHA v2 Invisible support added
   - Added mutliple forms with reCAPTCHA support
   - Form no longer extends `Grav\Common\Iterator` (may have some backward compatibility issues with plugins, likely not)
   - Form now uses `NestedArrayAccessWithGetters` (with '/' separator) and `FormTrait` traits
   - Added `view`, `key`, `ignore`, `section`, `toggle`, `tabs` and `tab` form fields
   - Added support for `toggleable` inputs, which can be disabled/enabled by user
   - Added `$grav['forms']` to allow plugins to better use forms [#307](https://github.com/getgrav/grav-plugin-form/pull/307)
   - Added support for custom form types
   - Forms can now remember their state after page reload with YAML `datasets: store-state: true` set in the fields
   - Added `clear-state` AJAX task
   - Added task to clear form flash
   - Added support for file-upload and file-remove tasks
   - Added ability to set a custom `clear_redirect_url` on a form
   - Added `Form::setMessage()` method
   - Added new form field templates for edit list table
   - Requires Grav 1.6.0-beta.7 (and optionally Admin 1.9.0-beta.7)
   - Backwards incompatibility: Do not allow static `Form::getNonce()` call, only `$form->getNonce()` works now
   - Backwards incompatibility: All form field twig files are required to extend `field.html.twig` to work properly
   - Allow using custom nonce field/action by setting `nonce.name` and `nonce.action` inside the form YAML
   - Added `html: true` support for form buttons (will not escape the button value)
   - Added `toggle`, `tabs` and `tab` form fields
   - Added support for toggleable inputs, which can be disabled/enabled by user
   - Added proper support for hiding form fields in blueprints by using dynamic property like `security@: admin.foobar` to any field
1. [](#improved)
   - Make fields `formname`, `uniqueid` and `honeypot` non-inputs in form validation
   - Update all Form classes to rely on `PageInterface` instead of `Page` class
   - Removed `media.upload_limit` references
   - Added field type `hidden` to `ip` and `timestamp` actions
   - Improved the `hidden` field logic to support `value` or `default` set
   - Set the message globally on `messages` object when using a redirect in form
   - Improved logic for finding the current form
   - Added support for data-sets in `textarea` and `select` fields
   - Simplify `shouldProcessForm()` logic
   - Do not cache flat forms list, regenerate it instead
   - Fixed some inconsistencies on how blueprints are handled
   - Improved uploads handling, added new `upload: true|false` process
   - Make `Form` implement `FormInterface`
   - Added `field.size` in `array`, `select`, and `textarea`
   - Enable forms in admin plugin
   - Removed submit of unchecked fields in frontend
   - Make sure that the images in the file field are not cached in browser
   - Updated code to use PHP 7.1 features
   - Added some extra blocks to `file` field to make it more extensible
   - Added `field.classes` to form field to allow customization
   - Used Google reCAPTCHA API all token validation
   - Better filename and mime type handling
   - Now using the new core Grav language prefix
   - Make all form fields to extend `field.html.twig`
1. [](#bugfix)
   - Fixed old way to access form name
   - Fixed minor bugs
   - Fixed null date/time in list view
   - Fixed forms not being cached properly
   - Fixed issue with `selectize`, automatically selecting an unintended value
   - Throw exception if you try to `add` to a file and don't provide `filename` [#324](https://github.com/getgrav/grav-plugin-form/issues/324)
   - Fixed file field saving with nested name
   - Fixed file saving if destination folder does not exist
   - Fixed FormFlash object not getting deleted on form post
   - Regression: Fixed ignored form action [#318](https://github.com/getgrav/grav-plugin-form/issues/318)
   - Regression: Fixed modular form submit not triggering the action sometimes
   - Fixed modular form submits without defined `action: /path` inside the form
   - Fixed form processing in nested modular pages
   - Fixed container fields breaking values from the child fields
   - Fixed form fields not accepting object values
   - Fixed some form fields having no value for nested field sets
   - Fixed double escaping of `file` type input JSON value
   - Fixed double locking of file when calling processor save
   - Fixed some missing backwards compatibility
   - Fixed some issues with flashed form
   - Fixed Twig 2 compatibility issue
   - Fixed files uploading before captcha check
   - Fixed files uploading before data has been stored
   - Fixed some issues with reCAPTCHA v3
   - Fixed error responses when file actions fail in the form
   - Pass unique_id when uploading files if available

# v2.16.4
## 12/14/2018

1. [](#improved)
   - Better handling of invalid file names during upload
   - Better MIME type checking of files during file upload
   - Do not rely on jQuery for merging languages from form fields [#290](https://github.com/getgrav/grav-plugin-form/issues/290) [#291](https://github.com/getgrav/grav-plugin-form/issues/291)
2. [](#bugfix)
   - Remove jQuery dependency in form.html.twig (#290)
3. [](#new)
   - Added Object.assign-polyfill (#291)

# v2.16.3
## 09/21/2018

1. [](#improved)
   - Use `Url:post()` to get the `$_POST` variable (allows common security checks/filtering for the POST data)
   - Various JS tweaks and enhancements
1. [](#bugfix)
   - Fixed issue where `select` set up as `multiple` and with `selectize: create: true` would not properly merge newly created values on rendering.

# v2.16.2
## 08/23/2018

1. [](#improved)
   - Switched to new Grav `Yaml` class to support Native + Fallback YAML libraries
   - Simple styling fixes for `array` field
1. [](#bugfix)
   - Fixed issue with translations of placeholder text in `array` field

# v2.16.1
## 08/20/2018

1. [](#new)
   - Fixed a regression issue with `file` & `array` field

# v2.16.0
## 08/20/2018

1. [](#new)
   - Added new `form.keep_alive` option to keep session alive [#275](https://github.com/getgrav/grav-plugin-form/issues/275)
   - Added `array` field for frontend use
1. [](#improved)
   - Improving compatibility `autocomplete` spec [#274](https://github.com/getgrav/grav-plugin-form/pull/274)

# v2.15.1
## 06/20/2018

1. [](#improved)
   - Including EXIF JS library in the modules dependencies to fix orientation when uploading images
1. [](#bugfix)
   - Fix HTML data template for checkboxes fields where 'use' property is "keys" [#258](https://github.com/getgrav/grav-plugin-form/pull/258)

# v2.15.0
## 05/31/2018

1. [](#new)
   - Added support for `Uri::post()`
   - Added support for `autocapitalize`, `inputmode`, and `spellcheck` options in field definitions

# v2.14.1
## 05/15/2018

1. [](#bugfix)
   - Fixed regression with select field, causing issues with filepicker field [grav-plugin-admin#1441](https://github.com/getgrav/grav-plugin-admin/issues/1441)

# v2.14.0
## 05/11/2018

1. [](#new)
   - Make `pagemedia` field available outside of pages context
   - Added option on fields to disable displaying of label (`display_label: false`)
   - Moved Dropzone HTML into an overridable Twig template
   - Added support for image upload delete in Dropzone `file` field
1. [](#improved)
   - Added support for `optgroup` within select field
   - Save forms only once (stops extra work being done)
   - Allow file field to pass dropzone options
   - Added datasets support to fields
   - Added `field.classes` support to display field
1. [](#bugfix)
   - Removed overridden class in `password` field
   - Worked around forms being lost if form cache expired before page cache, see [#240](https://github.com/getgrav/grav-plugin-form/pull/240)
   - Fixed default form in dynamically created page if header uses `forms` instead of old `form` field
   - Escape placeholder text in default field

# v2.13.3
## 04/13/2018

1. [](#new)
   - Added support to save form data in raw format (yaml or json)
   - Added new `timestamp` action to add a timestamp field

# v2.13.2
## 04/12/2018

1. [](#new)
   - Added event `onFormPrepareValidation` to allow some pre-processing before form validation
   - Added new `postfix` and `dateraw` options to "Save" action
1. [](#improved)
   - Added support for `nest_id` boolean flag to `fieldset` field to nest sub-fields with name of fieldset
   - Added classes attribute to `spacer` field
1. [](#bugfix)
   - Fixed `Form::setFields()` causing validation to fail on added and removed fields

# v2.13.1
## 03/21/2018

1. [](#improved)
   - CAPTCHA fallback to `cURL` if `Fopen` is not allowed [#224](https://github.com/getgrav/grav-plugin-form/pull/244)
   - Use `visibility:hidden` rather than `display:none` for honeypot field [#235](https://github.com/getgrav/grav-plugin-form/pull/235)
   - Added support for markdown in checkbox field [#233](https://github.com/getgrav/grav-plugin-form/pull/233)
   - Added option to control `inline_css: true|false` for fields such as honeypot
   - Added class and CSS for honeypot field

# v2.13.0
## 03/09/2018

1. [](#new)
   - Forced registration of `Form` page template for admin
   - Implemented support for `resolution` setting for images in file field
   - Implemented support for `resizeWidth`, `resizeHeight`, `resizeQuality` and updated Dropzone to latest version
   - Added a new `signature` field
1. [](#improved)
   - Force an `onPageProcessed()` event if page cache expires before form cache [#240](https://github.com/getgrav/grav-plugin-form/pull/240)
1. [](#bugfix)
   - Fixed an issue where unlimited size `0` was not being set properly in File field
   - `field.description` now translated and displays properly

# v2.12.0
## 02/22/2018

1. [](#new)
   - Added toggle to enable/disable client-side HTML5 validation
   - Added toggle to enable/disable inline-error messages
1. [](#improved)
   - Reformatted `form.php` plugin class for better readability
1. [](#bugfix)
   - Fixed an issue with in-content Twig forms not working because forms were not initialized yet

# v2.11.5
## 02/16/2018

1. [](#new)
   - Added support for `form: process: - call: ['Class', 'method']` for custom form handling
1. [](#bugfix)
   - Fixed regression in v2.11.4: Call to a member function post() on null [grav#1720](https://github.com/getgrav/grav/issues/1720)

# v2.11.4
## 02/15/2018

1. [](#improved)
   - Stopped Chrome from auto-completing admin user profile form [grav#1847](https://github.com/getgrav/grav/issues/1847)
   - Start using composer to autoload classes
   - Added support for `switch` to be treated as checkbox
1. [](#bugfix)
   - Fixed missing form submit in dynamically created pages

# v2.11.3
## 01/31/2018

1. [](#new)
   - Added support for `file` in **Display** field. Allows the ability to read a file and output it, works in combination with `|markdown` filter
   - Added `minlength` and `maxlength` to **Textarea** field [#231](https://github.com/getgrav/grav-plugin-form/pull/231)

# v2.11.2
## 01/22/2018

1. [](#new)
   - Added support for markdown in all form fields for `label`, `help`, and `description` when `markdown: true` is set on field

# v2.11.1
## 12/18/2017

1. [](#improved)
   - Updated default fields to make them more consistent with class names

# v2.11.0
## 12/05/2017

1. [](#new)
   - Added ability to set `novalidate: true` on form definition to turn off all HTML5 form validation
1. [](#improved)
   - Improved logic to handle dynamically added forms to be more reliable
   - Added Dutch Translation [#207](https://github.com/getgrav/grav-plugin-form/pull/207)
   - Improved both HTML and JSON error output by utilizing `form.status`
   - Code Cleanup
1. [](#bugfix)
   - Fix AJAX response message and wrong status [#211](https://github.com/getgrav/grav-plugin-form/pull/211)
   - Escaped YAML to form save action to prevent parsing errors [#206](https://github.com/getgrav/grav-plugin-form/pull/206)
   - Fixed RU translations [#204](https://github.com/getgrav/grav-plugin-form/pull/204)
   - Fixed nonce check fail not setting status to `error` [#213](https://github.com/getgrav/grav-plugin-form/issues/213)
   - Fixed validation fail not setting status to `error` [#209](https://github.com/getgrav/grav-plugin-form/issues/209)
   - Catch ValidationException to avoid potential fatal error
   - Fixed regression issue on reset fields
   - Removed `required` attribute in individual checkboxes as it forces all to be checked
   - Security fix to ensure file uploads are not manipulated mid-post - thnx @FLH!

# v2.10.0
## 10/26/2017

1. [](#new)
   - Added ability to 'remember' field values in cookie between submissions [#200](https://github.com/getgrav/grav-plugin-form/pull/200)
1. [](#improved)
   - Added back improved `filesize` option that falls back to PHP file upload limits by default [#202](https://github.com/getgrav/grav-plugin-form/issues/202)
   - Added missing file upload options into blueprints and language files
   - Added the ability for a form to have an `http_response_code` and use it for `form-messages.html.twig` (requires Grav v1.3.6+)

# v2.9.3
## 10/11/2017

1. [](#improved)
   - Removed `filesize` plugin configuration in favor of `system.media.upload_limit`
   - Consolidated `field.classes` and `field.wrapper_classes` in radio/checkbox/checkboxes [#193](https://github.com/getgrav/grav-plugin-form/issues/)
   - Remove trailing slash from form action [#195](https://github.com/getgrav/grav-plugin-form/issues/195)
   - Improved `honeypot` validation check [#198](https://github.com/getgrav/grav-plugin-form/issues/198)

# v2.9.2
## 09/30/2017

1. [](#improved)
   - Improved Polish translation
1. [](#bugfix)
   - Added missing `@input: false` attributes to some non-display fields [#189](https://github.com/getgrav/grav-plugin-form/issues/189)

# v2.9.1
## 09/14/2017

1. [](#bugfix)
   - Fixed backwards compatibility issue with conditional field [#188](https://github.com/getgrav/grav-plugin-form/pull/188)

# v2.9.0
## 09/07/2017

1. [](#new)
   - Added **Refresh Prevention** capabilities (Not enabled by default) [#184](https://github.com/getgrav/grav-plugin-form/issues/184)
   - Added support for field `attributes` [#176](https://github.com/getgrav/grav-plugin-form/pull/176)
   - Added global variables for setting form classes
   - Added support for new `select_optgroup` form field [#165](https://github.com/getgrav/grav-plugin-form/issues/165)
1. [](#improved)
   - Moved messages output into partial to allow style overriding
   - Logic cleanup
   - Updated Italian and Russian translations
1. [](#bugfix)
   - Fixed an issue with conditional field not always displaying properly
   - Only add Twig form variable if not already set
   - Fixed issue with multiple forms on a page failing on Captcha client-side validation [#182](https://github.com/getgrav/grav-plugin-form/issues/182)
   - Fixed issue with Ajax forms return full form HTML on error [#163](https://github.com/getgrav/grav-plugin-form/issues/163)

# v2.8.2
## 08/18/2017

1. [](#new)
   - Added new `columns` and `column` fields for controlled form layout

# v2.8.1
## 08/15/2017

1. [](#improved)
   - Added extra class support to the default field for more flexible styling

# v2.8.0
## 07/16/2017

1. [](#bugfix)
   - Fixed a typo in the spanish translation [#167](https://github.com/getgrav/grav-plugin-form/pull/167)

# v2.8.0-rc.2
## 06/22/2017

1. [](#improved)
   - Add default client-side validation for captcha, with error popup [#139](https://github.com/getgrav/grav-plugin-form/issues/139)
   - Added key observe for select
   - Added Czech translation
1. [](#bugfix)
   - Bug fix for radio type form field [#154](https://github.com/getgrav/grav-plugin-form/pull/154)
   - Remove double escaping [#155](https://github.com/getgrav/grav-plugin-form/issues/154)

# v2.8.0-rc.1
## 05/22/2017

1. [](#new)
   - Bundled as RC release for Grav/Admin RC releases

# v2.7.1
## 05/22/2017

1. [](#improved)
   - Force modular sub-pages with forms to set `$never_cache_twig = true` to improve form processing reliability [#153](https://github.com/getgrav/grav-plugin-form/issues/153)
   - Use new `Utils::getPagePathFromToken()` method

# v2.7.0
## 05/16/2017

1. [](#bugfix)
   - Fix issue with dynamically added forms (Registration, Profile, Comments, etc) not processed [#149](https://github.com/getgrav/grav-plugin-form/issues/149)
   - Fixed issue with nested values not being repopulated on form error [#140](https://github.com/getgrav/grav-plugin-form/issues/140)

# v2.6.0
## 05/04/2017

1. [](#new)
   - Allow form item replacement in redirect location [#144](https://github.com/getgrav/grav-plugin-form/issues/144)
1. [](#bugfix)
   - Fix regression with file uploads introduced in 2.5.0

# v2.5.0
## 04/24/2017

1. [](#new)
   - Support proper form handling with nested fields [#141](https://github.com/getgrav/grav-plugin-form/issues/141)
1. [](#bugfix)
   - Added check for valid Grav forms before trying to create a form object

# v2.4.0
## 04/19/2017

1. [](#new)
   - Added the ability for front-end forms to use advanced blueprint features such as `data-*@` and `config-*@`
   - Added support for dynamically added pages to process forms properly
   - Added a new avatar field for displaying account avatar
   - Added method to get all `data` from a form
   - Support `task` in button types
1. [](#improved)
   - Added `step` to range field [#136](https://github.com/getgrav/grav-plugin-form/issues/136)
   - Added a new default ajax handler twig template
   - Moved twig events to always process even if forms are not defined
   - Some code cleanup
   - Handle `null` with session-based form
   - Added support for append/prepend to number field
1. [](#bugfix)
   - Always process form events as long as a `$_POST` exists [login #101](https://github.com/getgrav/grav-plugin-login/issues/101)
   - Various fixes for `file` field
   - Allow manually added pages to process forms and upload files
   - Fixed issue with nested fileds not showing up in `data.*.twig` templates

# v2.3.1
## 03/23/2017

1. [](#bugfix)
   - Only include `outerclasses` DIV if defined [#135](https://github.com/getgrav/grav-plugin-form/issues/135)

# v2.3.0
## 03/17/2017

1. [](#new)
   - Ability to process any form on any page via `action:`. Super useful if you want to handle form processing on some other non-form page (or Ajax)
   - Added the ability for the form to set the `template:` to use to render the form processing response.
1. [](#bugfix)
   - Fix `number` field so it works with min value `0` [#130](https://github.com/getgrav/grav-plugin-form/issues/130)

# v2.2.0
## 03/13/2017

1. [](#new)
   - Added new `fieldset` form field [#125](https://github.com/getgrav/grav-plugin-form/issues/125)
   - Added new `conditional form field` to show fields only if some `condition` is set
1. [](#improved)
   - Added the option to have outer-classes on buttons [#124](https://github.com/getgrav/grav-plugin-form/issues/124)
   - Added the option to disable fields label if not defined [#126](https://github.com/getgrav/grav-plugin-form/issues/126)

# v2.1.1
## 02/17/2017

1. [](#improved)
   - Better default output for select, checkbox and checkboxes fields in the form destination page and in the emails sent via form submit [#121](https://github.com/getgrav/grav-plugin-form/issues/121)

# v2.1.0
## 02/10/2017

1. [](#improved)
   - Reworked logic so form caching is based on `Pages::getPagesCacheId()`
   - Added `url` option for button field
1. [](#bugfix)
   - Fixed issue with `honeypot` field not throwing exception properly

# v2.0.10
## 02/08/2017

1. [](#improved)
   - Optimistically set 'status' to `success` when requesting a form via Ajax. Form processing listeners should take care of setting status to something else
1. [](#bugfix)
   - File uploads are now adding a `__form-file-uploader__` POST field to better allow identifying them with Ajax
   - Require jQuery when using the File field, as it's needed by the form.min.js file required in the file upload functionality

# v2.0.9
## 01/24/2017

1. [](#bugfix)
   - Translate the labels in data.html.twig [https://github.com/getgrav/grav-plugin-comments/issues/38](https://github.com/getgrav/grav-plugin-comments/issues/38)
   - Fixed file input when `System` > `Twig` > `Autoescape` is set to `Yes`

# v2.0.8
## 12/13/2016

1. [](#new)
   - RC released as stable
   - Added a new `honeypot` field for form anti-spam protection

# v2.0.8-rc.1
## 11/26/2016

1. [](#bugfix)
   - Fixed Forms 2.0 changes for registration form [#101](https://github.com/getgrav/grav-plugin-form/issues/101)
   - Fixed errant reference to Grav DI container in Form#getPagePathFromToken [#105](https://github.com/getgrav/grav-plugin-form/issues/105)
   - Fixed issue with spacer fields being displayed first, not in order [#104](https://github.com/getgrav/grav-plugin-form/issues/104)

# v2.0.7
## 11/17/2016

1. [](#improved)
   - Added method to set all data in a form
   - Added params to form action URL
   - Added ability to add ids to buttons and to set them disabled
1. [](#bugfix)
   - Moved Files Upload GC logic to function in front-end only

# v2.0.6
## 10/19/2016

1. [](#bugfix)
   - Fixed translations for `display` field
   - Fixed [#95](https://github.com/getgrav/grav-plugin-form/issues/95) multilanguage forms submission
   - Fixed duplicate textarea class tag [#98](https://github.com/getgrav/grav-plugin-form/issues/98)

# v2.0.5
## 09/15/2016

1. [](#bugfix)
   - Fix passing updating the header through event, no need for return value

# v2.0.4
## 09/15/2016

1. [](#improved)
   - Allow filling the page header form dynamically (e.g. use case: Comments plugin)

# v2.0.3
## 09/12/2016

1. [](#improved)
   - Use `Page::slug()` for form name if not set in the form itself (better backwards compatibility)

# v2.0.2
## 09/08/2016

1. [](#improved)
   - Added support for Grav's autoescape twig setting
   - Allow to add additional markup fields in form and field twig overrides
   - Updated the french language translation

# v2.0.1
## 09/07/2016

1. [](#bugfix)
   - Fixed a backwards compatibility issue with Admin forms

# v2.0.0
## 09/07/2016

1. [](#new)
   - Forms now supports multiple forms per page!
   - Access forms from any other page within the current page
   - Instantiate forms directly in page content with Twig processing enabled
   - New Twig function to get forms data from any other page
   - Ability to use Twig in saved filename
   - Reworked the `file` field. All files get uploaded via Ajax and are stored upon Submit. Fully backward compatible, `file` field now includes also a `limit` and `filesize` option. The former determines how many files are allowed to be uploaded when in combination with `multiple: true` (default: 10), the latter determines the file size limit (in MB) allowed for each file (default: 5MB)
1. [](#improved)
   - Added several missing HTML5 form input field types [#87](https://github.com/getgrav/grav-plugin-form/issues/87)
   - Added Support for CSS id in form definition

# v1.3.2
## 08/10/2016

1. [](#improved)
   - Added Romanian translation
1. [](#bugfix)
   - Fixed an issue with Recaptcha secret throwing errors [#84](https://github.com/getgrav/grav-plugin-form/pull/84)

# v1.3.1
## 07/27/2016

1. [](#improved)
   - Added support for multiple emails in `email` field (add `multiple: true` to enable)
1. [](#bugfix)
   - Fixed backward incompatibility with forms submission and data retrieval [getgrav/grav#933](https://github.com/getgrav/grav/issues/933)

# v1.3.0
## 07/14/2016

1. [](#improved)
   - When uploading a file through a form, if the file is already existing prepend the current day and time to the filename instead of overwriting it.

# v1.3.0-rc.4
## 06/21/2016

1. [](#bugfix)
   - Fixed running on Grav 1.0.x

# v1.3.0-rc.3
## 06/17/2016

1. [](#new)
   - Set hints for checkboxes options and allow field descriptions

# v1.3.0-rc.2
## 06/08/2016

1. [](#new)
   - Allow to process Twig in a hidden field, by setting `evaluate: true`

# v1.3.0-rc.1
## 06/01/2016

1. [](#improved)
   - French updated

# v1.3.0-beta.6
## 05/23/2016

1. [](#new)
   - Added support for advanced blueprint functionality in forms
   - Added site-wide form options to set Google Captcha site + secret keys [#34](https://github.com/getgrav/grav-plugin-form/pull/34)
   - Session-based 'flash' storage of form for redirects [#48](https://github.com/getgrav/grav-plugin-form/issues/48)
   - Added ability to **append** to file if you include a `process: save: body:` template attribute [#65](https://github.com/getgrav/grav-plugin-form/issues/65)
1. [](#improved)
   - Support `keyname` form format like admin forms
   - Added backwards compatibility for Captcha field
   - Added 'markdown-notices' style output for better errors
   - Added `Forms::getValue()` method to retrieve values programatically
   - Changed `datetime` form field to simply extend `text` until implemented
   - Updated french language
1. [](#bugfix)
   - Refactored the files upload logic
   - Missing Language string
   - Fixed errors not getting output

# v1.3.0-beta.5
## 05/12/2016

1. [](#improved)
   - Moved form/field.html.twig file to the default folder, to be more easily extended in themes

# v1.3.0-beta.4
## 05/04/2016

1. [](#new)
   - Added support for `prepend` and `append` field attributes for Text input

# v1.3.0-beta.3
## 05/03/2016

1. [](#bugfix)
   - Fix for select field admin translation

# v1.3.0-beta.2
## 04/27/2016

1. [](#bugfix)
   - Fix for autoescape in spacer and display form fields
   - Fix issue with form reset action [#66](https://github.com/getgrav/grav-plugin-form/pull/66)

# v1.3.0-beta.1
## 04/20/2016

1. [](#new)
   - Added the HTML5 `range` input field with `min` and `max` parameters
1. [](#improved)
   - Allow to override classes in Form definition for the form element
   - Add more blocks in the Form twig template, so classes can be overridden more easily in themes
   - Reworked some fields to fit the new Admin
   - Use `scope` for form fields to allow fields to be excluded from the data by adding `input@: false` to their definition
   - Added german translation
   - Allow to add inline Twig to the form message definition
1. [](#bugfix)
   - Fixed the form action URL for home page forms
   - Fix stopping form events propagation, correctly stop when one event is stopped
   - Allow to translate the fields placeholders and the form message
   - Fix captcha javascript function ordering. Also, render it in the site active language
   - Support attribute `for="id"` on label for checkbox
   - Fix select fields with the multiple option enabled
   - Fixed select options escaping with autoescape on - [#502](https://github.com/getgrav/grav-plugin-admin/issues/502)

# v1.2.2
## 02/11/2016

1. [](#bugfix)
   - Fixed case issue when including form file.

# v1.2.1
## 02/11/2016

1. [](#new)
   - Allow placeholder for **select** field
1. [](#improved)
   - Use common language strings in blueprints
   - Use `for` attribute in labels
   - Improved `README.md`
   - Code lint
1. [](#bugfix)
   - Moved `nl2br` to correct place or will break for arrays

# v1.2.0
## 01/06/2016

1. [](#bugfix)
   - Correctly merge the file field configuration
   - restore full file information save

# v1.1.0
## 12/18/2015

1. [](#new)
   - Croatian translation
   - Added id, style, and disabled options to select fields
1. [](#improved)
   - Allow adding form labels and help text as lang strings
   - Allow translating field content
   - Allow translating button and checkbox labels
   - Allow adding classes to the form field container with `field.outerclasses`
   - Updated French translation
1. [](#bugfix)
   - Fixed error message on file upload
   - Fixed overriding defaults for the file type in forms

# v1.0.3
## 12/11/2015

1. [](#improved)
   - Updated languages
   - Allow an action to stop processing
1. [](#bugfix)
   - Fix captcha validation
   - Fix issue where Form was unsetting valid page

# v1.0.2
## 12/01/2015

1. [](#bugfix)
   - Fixed merge of defaults settings
   - Support for arrays in `data.txt.twig`
   - Fixed blueprint for admin

# v1.0.1
## 12/01/2015

1. [](#new)
   - New **file upload** field
   - Added modular form template
   - Spanish translation
   - Hungarian translation
   - Italian translation

# v1.0.0
## 11/21/2015

1. [](#new)
   - Server-side validation of forms #11
   - Added french translation
   - Added **nonce** form security
1. [](#improved)
   - Show a more meaningful error when the display page is not found
   - Added links to learn site for form examples
   - Label can be omitted
   - Allow user to set the CSS class for buttons
1. [](#bugfix)
   - Fixed multi-language forms
   - Checkbox is translatable
   - Minor fixes

# v0.6.0
## 10/21/2015

1. [](#bugfix)
   - Fixed for missing attributes in textarea field
   - Fixed checkbox inputs

# v0.5.0
## 10/15/2015

1. [](#new)
   - New `operation` param to allow different file saving strategies
   - Ability to add new file saving strategies
   - Now calls a `process()` method during form processing
1. [](#improved)
   - Added server-side captcha validation and removed front-end validation
   - Allow `filename` instead of `prefix`, `format` + `extension`
1. [](#bugfix)
   - Fixed radio inputs

# v0.4.0
## 9/16/2015

1. [](#new)
   - PHP server-side form validation
   - Added new Google Catpcha field with front-end validation
1. [](#improved)
   - Add defaults for forms, moved from the themes to the Form plugin
   - Store multi-line fields with line endings converted to HTML

# v0.3.0
## 9/11/2015

1. [](#improved)
   - Refactored all the forms fields

# v0.2.1
## 08/24/2015

1. [](#improved)
   - Translated tooltips

# v0.2.0
## 08/11/2015

1. [](#improved)
   - Disable `enable` in admin

# v0.1.0
## 08/04/2015

1. [](#new)
   - ChangeLog started...
