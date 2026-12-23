# Aniphelia

WooCommerce shop. The repository holds only our own code, not WordPress itself.

- `wp-content/themes/aniphelia`: the custom theme
- `wp-content/plugins/aniphelia-hub`: the custom plugin

## Deploy

A push to `main` runs `.github/workflows/release.yml`, which copies each folder to its own release branch.
Each folder on the [test site](https://aniphelia.instawp.site) is a git checkout of its branch:

| Branch | Folder on the site |
| --- | --- |
| `release/theme` | `wp-content/themes/aniphelia` |
| `release/plugin` | `wp-content/plugins/aniphelia-hub` |

The site does not update by itself. When the workflow has finished, run this on the site, over SSH or with the InstaWP
connector's `run_command`:

```sh
cd /web/aniphelia.instawp.site/public_html/wp-content
for d in themes/aniphelia plugins/aniphelia-hub; do
	git -C "$d" fetch -q origin && git -C "$d" reset --hard '@{u}'
done
```

The git data is in `/web/aniphelia.instawp.site/private/git`, outside the public folder. The site reads GitHub without
a login, so this works only while the repository is public. Before making it private, create an SSH key on the site, add it
to the repository as a read-only deploy key, and switch both checkouts to the SSH address.

Never edit the release branches or the folders on the site by hand: the next deploy replaces them.

The page source shows what is live, in the `aniphelia-theme-build` and `aniphelia-plugin-build` tags. Compare with
`git rev-parse main:wp-content/themes/aniphelia` and `git rev-parse main:wp-content/plugins/aniphelia-hub`.
Pages can be cached for up to 10 minutes, so add a random query string such as `?x=123` when checking.
