# Project instructions

## Commit messages

- No AI attribution. Do not add `Co-Authored-By`, "Generated with ..." lines,
  tool names or agent names to commit messages, code comments, docs or release
  notes. Write the message as the maintainer.

## Versioning

- The version source is `tailwind/custom/file-header.css`. Bump `Version:` there
  before you tag. The release workflow refuses a tag that does not match it.

## Releases

- Push a `v*` tag to publish a release. `.github/workflows/release.yml` builds
  `nezer-motors.zip` and attaches it to the release; the theme updater
  (`theme/inc/updater.php`) offers it in Appearance → Themes.
- Do not commit `nezer-motors.zip` or `node_modules/`.
