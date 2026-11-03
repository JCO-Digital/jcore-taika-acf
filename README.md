# JCORE Taika ACF

Lets Taika's AI assistants read and edit Advanced Custom Fields on posts and pages.

This file covers the repository and the development workflow. What the plugin does, and how to use it, is in [readme.txt](readme.txt).

## Requirements

- PHP 8.2+
- WordPress 6.9+
- [jcore-taika](https://github.com/JCO-Digital/jcore-taika) 0.5.0+ (declared with `Requires Plugins`)
- Advanced Custom Fields or ACF Pro, active on the site (checked at runtime, so either works)
- Node 22+ and [pnpm](https://pnpm.io/)
- [Composer](https://getcomposer.org/) and [WP-CLI](https://wp-cli.org/) (WP-CLI is only needed for the translation targets)

## Getting started

```sh
pnpm install
composer install
```

Then run a throwaway WordPress with the plugin mounted. It expects jcore-taika checked out next to this repository (`../jcore-taika`):

```sh
pnpm playground
```

That serves [WordPress Playground](https://wordpress.org/playground/) on <http://localhost:8830> from `.wp/blueprint.json`, logged in as `admin` / `password`, with jcore-taika, ACF and Plugin Check installed alongside it.

## Abilities

Registered through jcore-taika's `Registrar` on the `jcore_taika_register` action, under the `jcore-taika-acf` module, so they get core's guard rails (no MCP Adapter, annotations, `/status` reporting). The module is always reported; its abilities only while ACF is active. The gateway offers them only after staff enable them for a site.

| Ability | Kind | Capability |
| --- | --- | --- |
| `jcore-taika-acf/get-fields` | read | `edit_post` |
| `jcore-taika-acf/update-fields` | write, refuses live posts | `edit_post` |
| `jcore-taika-acf/publish-fields` | destructive, live posts only | `edit_post` + `publish_posts` |

They work on the post types jcore-taika works on (`jcore_taika_post_types`). describe-site gains a `fields` list per post type (via `jcore_taika_post_type_description`).

Writable field types: text, textarea, wysiwyg, email, url, number, range, select, radio, button group, checkbox, true/false, date, date-time, time, colour, image, file, gallery, post object, relationship and link. Everything else (repeater, group, flexible content, clone, …) is listed as read-only. Each field says which `value_format` it takes, and values are checked against it (choices, date formats, attachments and posts the user can see) before anything is saved.

Writes need `expected_version` from get-fields: a hash of the post's own version and its field values. A field write bumps the post's modified time, so a stale update-post is refused too, and tags the post with the gateway's request ID like core writes do.

Each ability also carries its gateway tool (`get_fields`, `update_fields`, `publish_fields`) with the description the model reads. Each release attaches `taika-tools.json`, generated in Playground with ACF active by jcore-taika's shared `taika-manifest.yml` workflow (the `manifest` job in `release.yml`), and the gateway reads its tools from there.

Names and schemas are a public contract with the gateway: add fields and bump the ability's schema version, never rename or remove one.

## Scripts

| Command                                  | What it does                                                 |
| ---------------------------------------- | ------------------------------------------------------------ |
| `pnpm check`                             | Everything CI lints: ESLint, Stylelint and PHPCS.            |
| `pnpm lint:js` / `lint:css` / `lint:php` | One linter at a time.                                        |
| `pnpm format`                            | Format `src/` with `wp-scripts format`.                      |
| `composer lint:fix`                      | Fix what PHPCBF can fix.                                     |
| `pnpm i18n`                              | Regenerate the POT, the MO files and the JS translation JSON. |
| `pnpm playground`                        | Serve the plugin in WordPress Playground.                    |

A `Makefile` wraps the same scripts (`make ci` is the entry point the shared publish workflow calls); it is a shim, not a second build system.

## Layout

```
jcore-taika-acf.php    Plugin header, constants, autoloader, bootstrap
uninstall.php   Nothing to remove: the plugin stores no data of its own
includes/       Classes; Jcore\TaikaAcf\Foo_Bar lives in includes/class-foo-bar.php
languages/      .po sources; .pot, .mo and .json are generated
```

## Releasing

Pushing to `main` runs `.github/workflows/release.yml`:

1. **check** – lint, build, then run Plugin Check against the tree minus `.distignore`. Also runs on pull requests.
2. **release** – [foonver](https://github.com/foonly/foonver) reads the conventional commits since the last tag, bumps the version, syncs it into `jcore-taika-acf.php`, `readme.txt` and `package.json`, writes the `== Changelog ==` section of `readme.txt` and pushes the tag.
3. **publish** – the reusable workflow in [jcore-update](https://github.com/JCO-Digital/jcore-update) builds the zip, attaches it to a GitHub release, registers the version with `update.jcore.fi`, pushes to the dist repository and posts to Slack.

Every commit that reaches `main` produces a release, so work on branches and merge through pull requests. Commit messages must follow [Conventional Commits](https://www.conventionalcommits.org/).

`.distignore` is the single list of what does not ship.

Plugin Check installs whatever `Requires Plugins` names with `wp plugin install`, which looks on wordpress.org. JCORE plugins aren't there, so `.wp-env.override.json` maps in `.wp/mu-plugins/jcore-plugin-sources.php`. It answers that lookup for every `jcore-*` slug with the plugin's latest GitHub release (`JCO-Digital/<slug>/releases/latest/download/<slug>.zip`), so `jcore-taika` is installed from its real release zip. That only works while the dependency's repository is public. Neither file ships. It's the override file because the action (v1.1.9) overwrites `.wp-env.json`, while wp-env always layers `.wp-env.override.json` on top and merges its `mappings`.

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).
