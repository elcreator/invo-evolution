# Evolution CMS + Phalcon: the INVO demo

You have a service written in Phalcon. It needs a landing page, pricing,
documentation with a table of contents, terms and a privacy policy, and
people who are not developers have to keep them up to date. This demo shows
how Evolution CMS gives you that without the app changing a line:

* the official [Phalcon INVO](https://github.com/phalcon/invo) application is
  installed **unchanged**: its controllers, forms, models, ACL and Volt views
  answer under `/app/`;
* its home, about and contact screens become CMS pages, and docs, pricing and
  legal pages are added next to them. Editors manage all of these in the
  Evolution manager: the page tree, rich text, template variables and chunks;
* both halves share **one layout, one Phalcon DI and one database**, through
  [aPhalcon](https://github.com/elcreator/aPhalcon). The CMS pages are
  rendered by Phalcon from Latte templates, and INVO's screens are wrapped in
  the same layout. The menu, the footer and the announcement bar are the
  same everywhere, and all of them are edited in the manager;
* Evolution is installed **next to the web root, not inside it**
  (`php artisan site:link`), behind nginx running Evolution's own `ng.inx`
  with its "outside the web root" lines.

## See it in action

[![One site, two apps: CMS pages and the INVO app in one layout](https://raw.githubusercontent.com/elcreator/videoassets/main/invo-evolution/01-one-site-two-apps.webp)](https://raw.githubusercontent.com/elcreator/videoassets/main/invo-evolution/01-one-site-two-apps.mp4)

More: [all 13 demo clips](https://github.com/elcreator/videoassets/blob/main/invo-evolution/README.md)

## Quick start (Docker)

```bash
docker compose up -d --build
docker compose logs -f site      # the first start installs everything (a few minutes)
```

| | |
|---|---|
| Site | <http://localhost:8300/> |
| Docs | <http://localhost:8300/docs> |
| The INVO app | <http://localhost:8300/app/session/index>, `demo` / `phalcon` |
| Manager | <http://localhost:8300/manager/>, `admin` / `Invo-Demo-2026` |

Set `PORT` and `ADMIN_PASSWORD` in the environment to change those. These are
published demo credentials: do not expose the stack as it is.

On Windows, if the build stops with `additional privileges requested: pass
"--allow=fs.read=docker\\Dockerfile"`, the shell's working directory has a lowercase
drive letter (`c:\…`, as some editors open terminals). This is a Docker Buildx bug: its
file-access check compares paths case-sensitively. Run the command from the same folder
spelled `C:\…` (`cd /d C:\path\to\invo-evolution` in cmd), or set
`BUILDX_BAKE_ENTITLEMENTS_FS=0` for that one command.

## On a server

`install.sh` does the whole job on a Debian or Ubuntu host. Run it as root. The
host needs PHP >= 8.4.1 with Phalcon 5 and PHP-FPM, plus nginx, Composer, git,
unzip and curl:

```bash
SITE_ROOT=/var/www/example.com SITE_DOMAIN=example.com \
DB_TYPE=mysql DB_HOST=127.0.0.1 DB_NAME=evo DB_USER=evo DB_PASSWORD=secret \
TLS=1 SSL_CERT=/etc/letsencrypt/live/example.com/fullchain.pem \
      SSL_KEY=/etc/letsencrypt/live/example.com/privkey.pem \
PHP_BACKEND=unix:/run/php/php8.4-fpm.sock \
./install.sh
```

The script runs these steps:

1. It downloads Evolution CMS (`EVO_REF`, `3.6.x` by default) into
   `$SITE_ROOT/evolution`, runs `composer install`, and installs it with
   `install/cli-install.php`.
2. `php artisan site:link $SITE_ROOT/public_html` puts the entry points
   (`index.php`, `manager`, `assets`) into the web root as links. `core/` is
   never under it.
3. It renders `/etc/nginx/conf.d/<domain>.conf` from the site's `ng.inx`, with
   the root set to the public folder, the PHP handler and the ACME root
   switched to their "outside the web root" variants, and the PHP allowlist,
   the denies and the manager section kept. `TLS=0` turns it into a plain
   HTTP server for a local demo. The config is checked with `nginx -t`.
4. It installs `elcreator/aphalcon` with `php artisan package:installrequire`.
5. It clones INVO (`INVO_REPO` / `INVO_REF`, or a local `INVO_SRC`) into the
   `evo-demo/phalcon-invo` package under `core/custom/packages/` and installs
   that package the same way.
6. `php artisan invo:install` creates INVO's tables (`evo_invo_*`) with INVO's
   seed data, the templates, template variables, chunks and pages, and points
   `site_start` and `error_page` at the new pages.

Run it again at any time: every step is idempotent. Pages, chunks, views and
configs that editors have changed are kept unless you pass `FORCE=1`. The
variables are documented at the top of the script.

[![Outside the web root: links in public_html, nginx root, core/ answers 404](https://raw.githubusercontent.com/elcreator/videoassets/main/invo-evolution/13-outside-the-web-root.webp)](https://raw.githubusercontent.com/elcreator/videoassets/main/invo-evolution/13-outside-the-web-root.mp4)

## What is where

| What you see | Rendered by | Edited in |
|---|---|---|
| `/`, `/pricing`, `/docs/…`, `/about`, `/contact`, `/legal/…`, 404 | aPhalcon's front controller, from `views/invo-*.latte` | Manager → Resources |
| `/app/…`: sign in, sign up, invoices, companies, products, profile | INVO's `Phalcon\Mvc\Application` | INVO's code |
| Navigation, footer, announcement bar, login-page text | `views/invo-layout.latte`, shared by both | Resources (menu order, *Show in menu*), Elements → Chunks |
| Page templates | Latte files in `views/` | Elements → Templates (*In a file*) |
| Contact form messages | INVO's `Contact` model, `evo_invo_contact` | listed on the manager's dashboard |

Page bodies are edited in dTui.editor, the rich-text editor Evolution 3.6
ships: the installer makes it the site's editor (`which_editor`), since the
CMS's default names TinyMCE4, which 3.6 does not include.

The CMS side gives editors these page types:

* **Landing** (`invo-home`): the hero's eyebrow, button text, link and image are
  template variables. The feature cards are the page's child documents.
* **Pricing** (`invo-pricing`): one plan per child document (`invo-plan`), with
  the price, period, button text and a *highlighted* checkbox as template
  variables.
* **Docs** (`invo-docs`): the section's page tree on the left and
  previous/next in reading order. The *On this page* list is built from the
  page's own `h2`/`h3` headings, so a new page in the resource tree is all a
  new doc needs.
* **Legal** (`invo-legal`): a table of contents and the date the page was last
  edited.
* **Contact** (`invo-contact`): the text comes from the CMS, the form is
  INVO's. It posts to `/app/contact/send`, where INVO's `ContactForm`
  validates it and INVO's `Contact` model stores it. Errors and the thank-you
  message come back to the page as flash messages.

[![Pricing plans are child documents with TVs](https://raw.githubusercontent.com/elcreator/videoassets/main/invo-evolution/02-pricing-plans-tvs.webp)](https://raw.githubusercontent.com/elcreator/videoassets/main/invo-evolution/02-pricing-plans-tvs.mp4)

[![Docs: page tree, table of contents, reading order](https://raw.githubusercontent.com/elcreator/videoassets/main/invo-evolution/03-docs-tree-toc.webp)](https://raw.githubusercontent.com/elcreator/videoassets/main/invo-evolution/03-docs-tree-toc.mp4)

[![A new docs page needs no code](https://raw.githubusercontent.com/elcreator/videoassets/main/invo-evolution/04-new-docs-page.webp)](https://raw.githubusercontent.com/elcreator/videoassets/main/invo-evolution/04-new-docs-page.mp4)

## How the app is plugged in

`package/` is a regular Evolution CMS package. INVO's sources are copied in
at install time and are not part of this repository:

* `src/Phalcon/InvoProvider.php` registers INVO's services into aPhalcon's DI
  instead of INVO's own. The `db` service is the CMS connection. Models get
  the `evo_invo_` table prefix through `setModelPrefix()`, the app's base URI
  is `/app/` and its static files live in `/assets/invo/`, and flash
  messages are stored in the session.
* `config/aphalcon.php` tells aPhalcon to mount `Phalcon\Mvc\Application`
  at `/app/` and to render all other paths from the documents
  (`frontend.takeover`).
* `volt/` replaces three of INVO's Volt files. `index.volt` hands the
  rendered screen to the shared Latte layout, `layouts/main.volt` loses the
  navigation and footer that moved there, and `session/index.volt` takes its
  side text from a chunk.
* `src/Phalcon/CmsPagesPlugin.php`, a dispatcher listener, sends INVO's
  `index`, `about` and `contact/index` screens to the CMS pages that
  replaced them.
* `src/Phalcon/Portal.php` is the `portal` DI service the layout calls
  through `{phalcon('portal')}`. It provides the menu, the docs tree, the
  table of contents, chunks, and the visitor's INVO session (it never starts
  a session for a visitor who has none). The page tree comes from aPhalcon's
  `Documents` (`children()`, `ancestors()`, `tvs()`).
* Page bodies are printed with aPhalcon's `|evo` filter (`{$content|evo}`),
  so what an editor writes in the rich-text field goes through the CMS
  parser: links from the link picker (`[~id~]`), `{{chunks}}`,
  `[[snippets]]`, `[(settings)]` and `[*fields*]` of the page. The templates
  themselves stay Latte.

[![One session for the CMS pages and the app](https://raw.githubusercontent.com/elcreator/videoassets/main/invo-evolution/06-shared-session.webp)](https://raw.githubusercontent.com/elcreator/videoassets/main/invo-evolution/06-shared-session.mp4)

[![INVO's own CRUD, unchanged](https://raw.githubusercontent.com/elcreator/videoassets/main/invo-evolution/07-invo-companies-crud.webp)](https://raw.githubusercontent.com/elcreator/videoassets/main/invo-evolution/07-invo-companies-crud.mp4)

[![Replaced INVO screens redirect; unknown paths get the CMS 404](https://raw.githubusercontent.com/elcreator/videoassets/main/invo-evolution/12-redirects-and-404.webp)](https://raw.githubusercontent.com/elcreator/videoassets/main/invo-evolution/12-redirects-and-404.mp4)

## Tests

```bash
docker run --rm --entrypoint sh -v "$PWD":/w -w /w evo-invo-demo:3.6 -c "composer install -q && vendor/bin/phpunit"
```

## Demo clips

- [Legal pages: contents and last-updated date](https://raw.githubusercontent.com/elcreator/videoassets/main/invo-evolution/05-legal-pages.mp4)
- [Contact form: CMS text, INVO handling, manager dashboard](https://raw.githubusercontent.com/elcreator/videoassets/main/invo-evolution/08-contact-form.mp4)
- [The announcement bar is a chunk](https://raw.githubusercontent.com/elcreator/videoassets/main/invo-evolution/09-announcement-chunk.mp4)
- [The landing hero's template variables](https://raw.githubusercontent.com/elcreator/videoassets/main/invo-evolution/10-landing-hero-tvs.mp4)
- [Templates are Latte files edited in the manager](https://raw.githubusercontent.com/elcreator/videoassets/main/invo-evolution/11-templates-in-files.mp4)

## Licenses

This repository is GPL-3.0-or-later. INVO is BSD-3-Clause; its `LICENSE` is
copied into the package next to its sources.
