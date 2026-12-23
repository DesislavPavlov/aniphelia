# Aniphelia

WooCommerce shop. The repository holds only our own code, not WordPress itself.

- `wp-content/themes/aniphelia`: the custom theme
- `wp-content/plugins/aniphelia-hub`: the custom plugin

## How it is built

- The plugin holds what must survive a change of theme: the anime and collection groups, shop filters, search, the
  cart quantity call, and the setup commands.
- The theme holds everything visible: header with mega menu, home page, shop, product, cart drawer, cart and checkout.
  Colours are CSS variables at the top of `assets/css/main.css`, one block for each of the four themes.
- Garments are drawn from `assets/sprite.svg` until a product gets a photo. The photo then replaces the drawing by itself.
- Scripts are plain JavaScript without a build step. The one exception is the Three.js bundle, see `bin/studio/README.md`.

Setup commands, run on the site with WP-CLI. All can be run again safely:

| Command | What it does |
| --- | --- |
| `wp aniphelia setup` | Creates categories, anime, colours, sizes, pages and delivery. Shop settings are written only the first time; add `--reset-settings` to write them again. |
| `wp aniphelia demo` | Adds 25 placeholder products (`DEMO-01` to `DEMO-25`) and shows the test shop notice. |
| `wp aniphelia demo-remove` | Removes the placeholder products and the notice. Run it before real sales. |

## Design studio

The page `/studio/` shows a blank garment in 3D. The shopper uploads a PNG, places it and adds the garment to the cart.
Browsers without WebGL get a flat drawing instead (`/studio/?2d` shows it).

- A product appears in the studio when its `_ani_custom` field is `yes`. Its clothing category chooses the model.
- Print prices and limits are in WooCommerce, Settings, Products, "Студио за дизайн". While the price of an area is empty
  the studio says "предстои", and a print there can be ordered only while the test shop notice is on.
- The server checks every upload and placement again. Files are stored outside the public folder, in
  `private/aniphelia-art` next to `public_html`, or in the folder set by `ANI_ART_DIR`. Include it in backups.
- Files that no order uses are deleted after 14 days. Files of an order are kept. The order screen has the original PNG,
  its size and its place.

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
