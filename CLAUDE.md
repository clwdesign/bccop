# CLAUDE.md

Guidance for Claude Code when working in this repository.

## Project overview

BCCOP site: **Drupal 11** with **CiviCRM 6.19** integrated, built by Weaver.

- Composer project based on `drupal/recommended-project`. The docroot is `web/`.
- PHP 8.4, MariaDB 11.8, nginx-fpm (all under DDEV).
- Main branch: `main`. Current working branch: `civicrm-demo`.
- `vendor/`, `web/core/` and `web/modules/contrib/` are **committed to git**. Composer changes therefore show up as large diffs.

## Hard rules

1. **Never modify core or third-party code.** Do not touch:
   - `web/core/`
   - `vendor/`, including `vendor/civicrm/civicrm-core` and `civicrm-packages`
   - `web/modules/contrib/`, `web/themes/contrib/`, `web/profiles/contrib/`, `web/libraries/`
   - Drupal scaffold files in `web/` (`index.php`, `update.php`, `autoload.php`, `robots.txt`, `.htaccess`, etc.)

   To change their behaviour, use hooks, event subscribers, service decorators, plugin overrides, theme overrides or CiviCRM hooks/extensions in custom code. If a patch really is unavoidable, propose it as a `cweagans/composer-patches` entry in `composer.json` (with justification) and never edit the files directly.

2. **All code changes go to the user for review first.**
   - Before editing any file, describe the change and show the proposed diff or code. Then wait for explicit approval.
   - Approval applies to the change that was shown. Changes you discover later in the same task need their own approval.
   - Never `git commit`, `git push`, merge, or create branches/PRs unless the user asks.
   - Never commit or stage `CLAUDE.md`. It stays local and untracked.
   - Never run commands that change the site's state without asking first. Examples: `composer require/update/remove`, `drush updb`, `drush cim/cex`, `drush en/pmu`, `cv` API writes, DB imports, `ddev delete`.
   - Read-only commands are fine without asking. Examples: `drush status`, `drush pml`, `drush config:get`, `cv api4 ... get`, `git status/diff/log`, reading logs.

3. **Never read, print or commit secrets.** That covers `web/sites/default/settings*.php`, `civicrm.settings.php`, `civicrm-dreamhost.settings.php`, `.env`, and anything in `private/` or `civicrm_private/`. Only open these when the task needs it, and never echo credentials, hash salts or site keys.

## Local development (DDEV)

All PHP, Composer, Drush and CiviCRM CLI commands run **inside DDEV**, never on the Windows host. (Exception: the theme's npm/Tailwind build runs on Windows; see Custom theme below.)

```bash
ddev start                 # start the project (https://bccop-civicrm.ddev.site)
ddev describe              # URLs, DB credentials, services
ddev drush status
ddev drush cr              # clear Drupal caches
ddev drush uli             # one-time admin login link
ddev composer <cmd>        # Composer (ask before require/update/remove)
ddev exec cv flush         # clear CiviCRM caches
ddev exec cv api4 Contact.get +l 5   # CiviCRM APIv4 (read-only example)
ddev xdebug on|off         # toggle Xdebug (off by default)
ddev logs                  # container logs
ddev launch /mailpit       # captured outgoing mail
ddev export-db / ddev import-db   # ask before importing
ddev snapshot              # take one before risky DB operations
```

`ddev drush civicrm:*` commands are also available through `drupal/civicrm_drush`.

## Directory layout

| Path | Purpose |
|---|---|
| `web/modules/custom/` | **Custom Drupal modules: where our code lives** |
| `web/themes/custom/` | Custom themes (`bccop` front-end theme; admin theme is Gin) |
| `web/modules/contrib/`, `web/core/`, `vendor/` | Composer-managed. Do not edit |
| `web/sites/default/files/` | Public files (gitignored) |
| `web/sites/default/files/sync/` | Drupal config sync directory (DDEV default, gitignored) |
| `web/sites/default/files/civicrm/` | CiviCRM public files/templates cache |
| `private/` | Drupal private files (gitignored) |
| `civicrm_private/` | CiviCRM private dirs: `ConfigAndLog/` (logs), `custom/`, `upload/` (gitignored) |
| `recipes/` | Drupal recipes |

### Custom modules

- `bccop_webforms`: package "Weaver", Drupal 11 only (`^11.3`). Hooks are OOP `#[Hook]` classes in `src/Hook/` (no procedural hooks in the `.module` file; it only keeps the legacy submit callbacks referenced by name). `src/Hook/FormHooks.php` holds the form alters (`user_form` title/class, Member webform action buttons + tooltips + back button, collapsing details on `webform_settings_submissions_form`). It also has a settings form (`src/Form/BCCOPWebformsSettingsForm.php`) and a theme negotiator (`src/Theme/SwitcherNegotiator.php`, registered in `bccop_webforms.services.yml`) that forces the site's default front-end theme (`system.theme:default`) on webform submission view/edit routes, including `/admin/...` paths. `src/Hook/WebformNavDefaultHooks.php` seeds new "Member" webforms with defaults from `defaults/*.yml` (settings, plus webformnavigation, webform_entity_print and webformautosave third-party settings). Shared helper methods for this module live in `src/BCCOPWebformsService.php` (service `Drupal\bccop_webforms\BCCOPWebformsService`, autowired): add new helpers there as methods, not as procedural functions in the `.module` file. To add another module's third-party defaults, add a `defaults/member_<module>_settings.yml` file and an entry in the `THIRD_PARTY_SETTINGS_FILES` map.

### Custom theme

- `bccop` ("COABC BCCOP Website Theme"): base theme `stable9`, styled with **Tailwind CSS v4** (CLI, no config file).
  - Edit `src/css/tailwind.css` (design tokens go in its `@theme` block). Never edit anything in `css/`: it is compiled output, but it is committed so the server needs no Node.
  - Tailwind scans the theme folder plus `web/modules/custom` for class names.
  - **Styling can live in markup or in CSS.** Templates (Twig) and render arrays may use Tailwind utility classes directly, plus any classes or `data-*` attributes a JS library needs. Writing/overriding templates with utility classes is encouraged.
  - **Rule for CSS files: when writing CSS, use Tailwind `@apply` instead of longform properties.** Fall back to plain CSS properties only when no utility (or arbitrary value like `border-b-[3px]`) can express them. Use Tailwind palette/theme values rather than hard-coded hex. Typical CSS-file cases: markup we can't easily change (core/contrib/CiviCRM output, targeted by selector) and shared component classes.
  - Separate stylesheets live in `src/css/<name>.css`, start with `@reference "./tailwind.css";` (gives access to utilities and `@theme` tokens without re-emitting Tailwind), compile to `css/<name>.css`, and need: an extra `&& tailwindcss -i ... -o ... --minify` step in the `build` script, a new `watch:<name>` script added to the `concurrently` list in `watch`, and an entry in `bccop.libraries.yml`.
  - The user runs npm from **Git Bash**, but npm still executes scripts with `cmd.exe`. Keep `package.json` scripts cmd-compatible: `&&` is fine; never use `&` for parallel jobs, `wait`, or other bash-only syntax (use `concurrently`).
  - After `npm run watch` (unminified output), run `npm run build` before committing.
  - **UI components: Flowbite 4.0.2** (tooltips, modals, drawers, accordions/collapse, dropdowns, tabs, etc.). Build components by following Flowbite's markup (utility classes + `data-*` attributes such as `data-tooltip-target`, `data-modal-target`) in Twig templates. Its semantic tokens (`bg-brand`, `text-heading`, `text-body`, …) come from `@import "flowbite/src/themes/default"` in `tailwind.css`.
    - `js/vendor/` is generated by `npm run copy:vendor` (part of `build`) from `node_modules/flowbite/dist`. Never edit it; it is committed so the server needs no Node.
    - Library `bccop/flowbite` (attached globally in `bccop.info.yml`) loads `js/vendor/flowbite.min.js` plus `js/flowbite-drupal.js`, a Drupal behavior that calls `window.initFlowbite()` after AJAX (webform paging/autosave). Flowbite self-initialises on page load.
    - For tooltips on form elements built in PHP, use `BCCOPWebformsService::attachTooltip($element, $id, $text, $placement = 'top')` (`bccop_webforms/src/BCCOPWebformsService.php`). It sets `data-tooltip-target`/`data-tooltip-placement`/`aria-describedby` and appends the tooltip `<div>` as `#suffix`. Don't use Bootstrap-style `data-toggle="tooltip"` or `title` for tooltips.    - When upgrading Flowbite, pin a release at least two weeks old, update `version` in `bccop.libraries.yml`, and rebuild.
  - **PDF print styles: `src/css/print.css` → `css/print.css`**, library `bccop/print`, attached to every Entity Print PDF via `entity_print: all: 'bccop/print'` in `bccop.info.yml`. PDFs are rendered by **Dompdf**, which ignores `@layer`, can't parse `oklch()`, and turns flex/grid into block. So in `print.css`: define every colour used as hex in its `@theme inline` block (makes `@apply` emit literal values), avoid flex/grid utilities, set border widths per side explicitly (no preflight in PDFs), and avoid weights the PDF font lacks (DejaVu Sans has normal/bold only; `font-semibold` falls back to a serif font). Scope selectors under `.page` to override Webform's print CSS. Check output via `/print/pdf/webform_submission/{sid}/debug` (HTML) and the real PDF at `/print/pdf/webform_submission/{sid}`.
  - Current stylesheets: `tailwind.css` → `css/style.css` (main), `local-tasks.css` → `css/local-tasks.css` (primary/secondary tabs and breadcrumbs on webform submission pages, targeted by block ID; the breadcrumb section may be temporary).
  - **Exception to the DDEV rule: theme npm commands run on the Windows host**, from `web/themes/custom/bccop` (Node 25 / npm 11 on the host). `node_modules` contains Windows-only native binaries (lightningcss, oxide), so never run `npm install`/`npm run` for the theme inside DDEV: it fails, and reinstalling there would break the Windows setup.
    ```powershell
    npm run build   # minified build of all stylesheets
    npm run watch   # during development
    ```

## Coding conventions

- Follow Drupal coding standards (2-space indent, PSR-4 under `src/`, docblocks on functions/classes). `.editorconfig` applies.
- Custom module machine names use the `bccop_` prefix, and `package: 'Weaver'` in `.info.yml`.
- `core_version_requirement: ^10.6 || ^11.3` (or `^11` for new modules).
- Prefer dependency injection in classes (forms, controllers, plugins, services) over `\Drupal::` static calls. In `.module` files, keep procedural hooks thin and delegate to services. Use OOP `#[Hook]` attribute classes where appropriate for Drupal 11.
- Use CiviCRM **APIv4** (`\Civi\Api4\...` or `civicrm_api4()`), not APIv3 or direct SQL against `civicrm_*` tables. Call `\Drupal::service('civicrm')->initialize()` before using the CiviCRM API from Drupal code.
- CiviCRM customisations go in Drupal hooks/custom modules or in a CiviCRM extension (scaffold with `ddev exec civix`). Never edit CiviCRM core templates or PHP. Use template overrides via a custom templates dir or an extension.
- Debug output (`dpm()`, `kint()`, `var_dump`) must not be left in proposed code. Devel is a dev-only dependency.
- Mail: `mail_safety` and DDEV Mailpit catch outgoing mail locally. Don't disable them.

## Configuration management

- Config is exported to `web/sites/default/files/sync/`, which is currently **gitignored**. Ask before any `drush cex`/`cim`.
- Many CiviCRM settings live in the database, not in Drupal config. Note this when proposing changes that need manual admin steps.

## Verifying changes (after approval)

```bash
ddev drush cr
ddev exec cv flush                  # if CiviCRM is affected
ddev drush watchdog:show --count=20 # recent Drupal log entries
tail civicrm_private/ConfigAndLog/CiviCRM.*.log
```
