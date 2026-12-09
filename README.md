# Nezer Motors — WordPress Theme

Custom WordPress theme for **Nezer Motors**, Nyeri, Kenya — a two-branch
automotive service group:

| Branch | Location | Services |
|---|---|---|
| **AutoCare Express** | Kingongo | Mechanical repairs, engine overhaul, suspension and shocks, general service |
| **QwikFix** | Shell Kingongo | Tyres, wheel alignment, batteries, oil changes, fast-fit servicing |

Open Monday to Saturday, 8AM–5PM.

The theme is a dark, glassmorphism design built on Tailwind CSS v4,
Alpine.js and GSAP. It ships with page templates, a contact system with an
admin inbox, SEO and social-share metadata, self-hosted fonts, and one-click
updates straight from this repository's GitHub releases.

[![CI](https://github.com/Wyllymk/nezer-motors/actions/workflows/ci.yml/badge.svg)](https://github.com/Wyllymk/nezer-motors/actions/workflows/ci.yml)

---

## Features

### Pages and templates

Pages are normal WordPress pages; each one gets its layout from a page template:

| Template | Use for |
|---|---|
| *Default* (`page.php`) | Standard content page |
| `About` | Company story, team, brands |
| `AutoCare Express` | Branch page for mechanical work |
| `QwikFix` | Branch page for tyres and fast-fit work |
| `Contact Page` | Branch picker, contact form, map, opening hours |
| `Coming Soon` | Launch holding page (noindex, no sitemap entry) |

The front page uses `front-page.php`. Branch pages print `LocalBusiness`
structured data, so search engines can show the address and hours.

### Contact system

- AJAX contact form with a nonce check and a honeypot field.
- Submissions are saved to the database in `{prefix}nm_contact_submissions`,
  with IP address, user agent, referrer and a spam score.
- Email notifications to the team and an auto-reply to the customer, per branch
  if you set branch recipients.
- Admin inbox under **Contact Forms** in wp-admin: status tabs, search, branch
  filter, bulk actions, CSV export, resend email, admin notes.
- Spam control: keyword scoring, blocked emails and IPs, rate limit per IP.
- Daily cron job deletes old submissions (default 90 days).
- See [INTEGRATION.md](INTEGRATION.md) for the full admin and database reference.

### Search and social

- Per-page `<title>` and meta description.
- One canonical URL per page (core's duplicate is removed).
- Open Graph and Twitter Card tags with a 1200×630 share image, so a shared
  link shows the right title, text and picture on WhatsApp, Facebook, X and
  LinkedIn.
- Uses the featured image as the share image when a page has one.
- `Coming Soon` and 404 pages are `noindex`.

### Performance

- Compiled, minified Tailwind CSS and JavaScript — no runtime CSS framework.
- Self-hosted WOFF2 fonts with `font-display: swap` and preload of the three
  faces used above the fold. TTF fallbacks are kept.
- Tailwind Typography styles applied to the front end, block editor and classic
  editor from one constant.
- WordPress core block styles that the theme does not use are dequeued.

### Security

- Contact form input is length-limited and sanitised; subject and From name are
  cleaned of CRLF to block header injection.
- Rate limiting uses the real client IP only, not spoofable forwarded headers
  (see `nezer_motors_trusted_proxy_headers` if you sit behind a trusted proxy).
- AJAX endpoints reject requests without a valid nonce.
- Security headers are sent with every response.

### One-click updates

The theme updates itself from **GitHub releases** of this repository:

- Every `v*` tag builds `nezer-motors.zip` and attaches it to a release.
- The installed theme lists the release in **Dashboard → Updates** and
  **Appearance → Themes**, so you click **Update now** — no FTP, no plugin.
- Switch on **Enable auto-updates** on the theme card and new releases install
  on their own.

See [Theme updates](#theme-updates-in-wordpress) for configuration.

---

## Requirements

| | |
|---|---|
| WordPress | 6.0 or newer (tested to 6.7) |
| PHP | 8.0 or newer |
| Node.js | 20 or newer (development and builds only) |
| Build tools | npm |

The theme has no plugin dependencies.

---

## Installation

### From a release (recommended)

1. Download `nezer-motors.zip` from the
   [latest release](https://github.com/Wyllymk/nezer-motors/releases/latest).
2. In wp-admin go to **Appearance → Themes → Add New → Upload Theme**.
3. Choose the zip, click **Install Now**, then **Activate**.

### From a git checkout (development)

The repository root holds the build tools; the theme itself lives in `theme/`.

```bash
cd wp-content/themes
git clone https://github.com/Wyllymk/nezer-motors.git nezer-motors
cd nezer-motors
npm ci
npm run production     # builds theme/style.css and theme/js/*.min.js
```

Then activate **Nezer Motors** under **Appearance → Themes**. WordPress reads
the stylesheet header from the built `theme/style.css`, so run the production
build before you activate.

---

## After activation

1. **Create the pages** — Home, About, AutoCare Express, QwikFix, Contact — and
   pick the matching template in **Page → Attributes → Template**.
2. **Set the front page** in **Settings → Reading**.
3. **Menus** — assign a menu to *Primary* and one to *Footer Menu* in
   **Appearance → Menus**.
4. **Contact Forms → Settings** — add the recipient email addresses, and branch
   recipients if AutoCare and QwikFix go to different inboxes.
5. **Permalinks** — use *Post name* in **Settings → Permalinks** so the sitemap
   at `/wp-sitemap.xml` works.

---

## Development

```bash
npm install            # install toolchain
npm run dev            # one-off development build
npm run watch          # rebuild on change (Tailwind, editor CSS, esbuild)
npm run production     # minified production build
npm run zip            # create nezer-motors.zip from the theme folder
npm run bundle         # production + zip (what a release does)
npm run lint           # prettier + eslint
npm run lint-fix       # fix formatting and lint issues
```

Styles are written in the `tailwind/` folder (`tailwind/tailwind.css` is the
entry point). `theme/style.css` and `theme/js/*.min.js` are build output and are
not committed — CI builds them.

### Repository layout

```
.
├── .github/workflows/    CI and tag-driven release workflows
├── javascript/           script.js, block-editor.js (bundled to theme/js)
├── node_scripts/zip.js    builds the distributable zip
├── tailwind/             Tailwind sources, fonts, custom CSS
├── theme/                the WordPress theme itself (this is what ships)
│   ├── assets/           fonts, images, favicons
│   ├── inc/              theme modules (see below)
│   ├── js/               built JavaScript
│   ├── page-templates/   About, AutoCare Express, QwikFix, Contact, Coming Soon
│   ├── template-parts/   header, footer, content, WhatsApp widget
│   ├── functions.php     theme setup and loading
│   └── style.css         built stylesheet (generated)
├── AGENTS.md             project rules for coding agents
├── INTEGRATION.md        contact admin reference
└── README.md
```

### Theme modules (`theme/inc/`)

| File | Purpose |
|---|---|
| `custom-functions.php` | Loads the modules, defines brand constants, font preload, security headers |
| `seo.php` | Titles, descriptions, canonical, Open Graph, Twitter, LocalBusiness schema |
| `updater.php` | GitHub release updates, admin notice, Site Health test |
| `ajax-contact.php` | Contact form AJAX endpoint, validation, rate limit, spam scoring |
| `admin-contact.php` | Submissions table, admin inbox, settings, CSV export, cron |
| `mail.php` | Notification and auto-reply emails |
| `utilities.php` | Helpers (client IP, escaping, formatting) |
| `template-tags.php` | Template output helpers |
| `template-functions.php` | Hooks that change core output |

### Brand constants

Set in `theme/inc/custom-functions.php`:

| Constant | Default | Meaning |
|---|---|---|
| `NM_EMAIL` | `sales@nezermotors.com` | Enquiry recipient and From address |
| `NM_WA_NUM` | `254733204672` | WhatsApp number for the floating chat widget |
| `NM_VERSION` / `NM_DIR` / `NM_URI` | — | Internal paths and versions |

Fonts live in `theme/assets/fonts/`: **Rajdhani** (headings), **Barlow**
(body), **DM Sans** (variable, UI). Colours and type scale are defined in
`tailwind/tailwind-theme.css`.

---

## Releases

A release is created from a tag. The version number has one source of truth:

`tailwind/custom/file-header.css` → `Version:`

The release workflow copies it into the bundled `style.css`, which is what
WordPress compares against the installed theme. If the tag and that file
disagree, the workflow stops.

```bash
# 1. bump the version (for example 1.2.0)
#    tailwind/custom/file-header.css → Version: 1.2.0

# 2. commit it
git commit -am "Bump version to 1.2.0"

# 3. tag and push
git tag v1.2.0
git push origin master v1.2.0
```

`.github/workflows/release.yml` then:

1. installs dependencies and builds production assets,
2. refuses the tag if `file-header.css` declares a different version,
3. builds `nezer-motors.zip` and checks that it contains `functions.php`,
   `inc/updater.php`, `style.css` and `js/script.min.js`,
4. creates the GitHub release and attaches the zip.

`.github/workflows/ci.yml` runs on every branch and pull request: PHP syntax
check on every theme file, a full build and zip verification, and
prettier/eslint.

---

## Theme updates in WordPress

`theme/inc/updater.php` reads the latest release and offers it as a normal
theme update. Two settings are available in `wp-config.php`:

```php
// Only needed for a private fork. A public repository works without a token,
// but anonymous requests are limited to 60 per hour per IP.
define( 'NM_GITHUB_TOKEN', 'github_pat_xxxxxxxx' );

// Point the updater at a fork instead of wyllymk/nezer-motors.
define( 'NM_GITHUB_REPO', 'owner/repo' );
```

The updater is deliberately loud about failure. The last release it read
successfully is kept, failures are recorded and backed off for 15 minutes, and
an admin notice plus a **Tools → Site Health** test explain what went wrong
(404, expired token, rate limit). A failed check never looks like "up to date".

**Troubleshooting**

| Symptom | Cause |
|---|---|
| Notice: GitHub answered 403 | Anonymous API rate limit (60/hour). Add `NM_GITHUB_TOKEN`. |
| Notice: GitHub answered 404 | Wrong `NM_GITHUB_REPO`, or a private repo without a token. |
| No update offered | The release version is not newer than the installed one, or the transient is cached for 6 hours. |

---

## License

GNU General Public License v2 or later — see [LICENSE](LICENSE).

Based on [_tw](https://underscoretw.com/) by Greg Sullivan, which is based on
[Underscores](https://underscores.me/) and
[Varia](https://github.com/Automattic/themes/tree/master/varia) by Automattic.
