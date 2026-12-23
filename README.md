# Aniphelia

WooCommerce shop. The repository holds only our own code, not WordPress itself.

- `wp-content/themes/aniphelia`: the custom theme
- `wp-content/plugins/aniphelia-hub`: the custom plugin

## Deploy

A push to `main` runs `.github/workflows/release.yml`, which copies each folder to its own release branch.
InstaWP Deployments then places each branch on the [test site](https://aniphelia.instawp.site):

| Branch | Folder on the site |
| --- | --- |
| `release/theme` | `wp-content/themes/aniphelia` |
| `release/plugin` | `wp-content/plugins/aniphelia-hub` |

Never edit the release branches or the folders on the site by hand: the next deploy replaces them.

The page source shows what is live, in the `aniphelia-theme-build` and `aniphelia-plugin-build` tags. Compare with
`git rev-parse main:wp-content/themes/aniphelia` and `git rev-parse main:wp-content/plugins/aniphelia-hub`.
