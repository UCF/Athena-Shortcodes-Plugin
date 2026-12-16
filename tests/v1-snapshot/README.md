# v1 snapshot test

On a site set to Athena v1, every 1.x release has to render exactly what 0.7.12 renders. That guarantee lets us release to the whole network at once, so this test checks it byte for byte.

```sh
tests/v1-snapshot/run.sh --url=http://localhost/wordpress/
```

Run it from a WordPress install where the plugin is active. Any WP-CLI global arguments, such as `--url` or `--path`, are passed through. It exits non-zero and prints a diff if anything differs.

- **What it renders:** every shortcode in `ATHENA_SC_Shortcode_Config::athena_sc_add_shortcode()`, generated from each shortcode's `fields()`. That covers each shortcode bare, each field with each of its values (every select option, plus an invalid one, and an escaping check for text fields), and all fields at once. Hand-written nested cases (grid, card, modal, tabs, accordion and others) are rendered both directly and through `the_content`. It also renders the captions, image classes, embeds and TinyMCE settings the plugin outputs.
- **How it compares:** it checks out the baseline (`--baseline=<ref>`, default `v0.7.12`) into a temporary git worktree, then renders the same fixture once with that copy and once with the working tree, with the plugin's options forced to fixed values and the framework version forced to v1.
- **Cases that crash in the baseline are skipped only for known errors.** A case that throws under 0.7.12 has no output to match. If the error is listed in `ATHENA_SC_KNOWN_BASELINE_ERRORS` in `compare.php`, the case is left out of the comparison and listed by name. Today the only entry is the `[nav-item]` fatal on libxml 2.15 and later, for content that starts with text. Any other baseline error fails the run, so an environment change can't quietly drop cases. Every other case still has to match byte for byte.
- **The working tree must never throw.** Any case that errors in the current render fails the run, including cases the baseline skips.
- **Debugging:** pass `--keep` to keep the fixture, both renders and their logs.

Fields are read from the working tree, so a new field is covered automatically.
