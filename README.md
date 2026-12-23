# Aniphelia

WooCommerce shop. The repository holds only our own code, not WordPress itself.

- `wp-content/themes/aniphelia`: the custom theme
- `wp-content/plugins/aniphelia-hub`: the custom plugin

## Deploy

A push to `main` runs `.github/workflows/deploy.yml`, which replaces those two folders on the
[test site](https://aniphelia.instawp.site), activates them, and checks that the live page serves the new commit.
Edits made to these folders on the site itself are lost on the next deploy.

To deploy another branch: Actions, Deploy to test site, Run workflow.

Repository secrets: `INSTAWP_HOST`, `INSTAWP_PORT`, `INSTAWP_USER`, `INSTAWP_PASSWORD`.
Optional variable: `INSTAWP_PATH`, the WordPress folder, if it can't be found automatically.
