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

## Club: points, forum, designs, Discord

One shop account carries points, rank, forum posts, saved designs and the Discord profile. The code is in
`aniphelia-hub/includes/club/`, the pages in the theme's `community/` folder and the forum templates.

- Everything is off after a deploy. Each part is switched on its own in wp-admin, "Клуб", "Включване": off, only for the
  team, or for everyone. A part that is off has no links, pages or styles in the shop.
- Points, limits, ranks and the poll are changed in the other tabs of "Клуб". The defaults are in `settings.php`.
- Points live in the `ani_points` table as rows, never as a stored total. `ani_points_set()` is the only way to write one:
  it brings the sum for one reason, such as an order, to a target, so that running it twice or refunding is safe.
- The forum is our own: topics are the `ani_topic` post type, replies are comments. Moderators use the usual WordPress
  screens. The role "Модератор" can do only that.
- Emails need a working mail service on the site. Points do not expire while the warning email cannot be sent.

Discord needs no bot process or extra hosting. Discord calls the site for commands (`/wp-json/aniphelia/v1/discord`, each
call is checked by its signature), and the site calls Discord for roles, news and message counts through WP-Cron.
The setup steps and the button that creates the roles, channels and commands are in "Клуб", "Discord". The keys can be
set there or in `wp-config.php`, which wins: `ANI_DISCORD_GUILD_ID`, `ANI_DISCORD_APP_ID`, `ANI_DISCORD_PUBLIC_KEY`,
`ANI_DISCORD_CLIENT_SECRET`, `ANI_DISCORD_BOT_TOKEN`. Never commit them.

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
