# Recipe Tools for Nextcloud Cookbook

Extra tools for the Nextcloud [Cookbook](https://apps.nextcloud.com/apps/cookbook) app:

- **Share** any recipe by email, in two clicks.
- **Print Cookbook**: turn your whole cookbook, or just the categories you pick, into one PDF book.

## Share a recipe by email

Open a recipe, click the round **Share** button at the bottom right, type an email address, and click **Send**. The recipient gets a cleanly formatted email with:

- your note (pre-filled with "Here is a recipe for: <recipe name>", editable)
- the recipe title and description
- servings, prep, cook and total time
- the ingredients list
- numbered directions
- a link to the original recipe (if there is one)
- the recipe photo as an attachment

Replies go straight to the sender's own email address (as set in their Nextcloud profile).

## Print your cookbook to PDF

On any Cookbook list page, click **Print Cookbook** at the bottom right. Type a book title, tick the categories you want (or leave *All recipes* ticked), choose full photos, small photos or no photos, and click **Create PDF**. The book has:

- a cover page with your title, the number of recipes and the date
- a contents page grouped by category, with page numbers
- a section for each category (A–Z, "Uncategorized" last), each recipe starting on a new page with its photo, description, servings and times, ingredients, numbered directions and source link
- an A–Z index of recipe names at the back
- page numbers and the book title at the bottom of every page

The PDF is saved in your Nextcloud Files in a folder called **Cookbook PDFs**, and the window offers **Download PDF** and **Open in Files** buttons when it's done. US Letter size.

About 400 recipes takes roughly 30 seconds with full photos (about 700 pages, 90 MB), 15 seconds with small photos (about 7 MB, easy to email), or 7 seconds with no photos.

## About

Recipe Tools is a separate companion app. It does **not** modify Cookbook, its files or its database, so Cookbook updates won't break it and it won't break Cookbook.

## Requirements

- Nextcloud 34 or 35
- The Cookbook app (tested with 0.11.9 and 0.11.12)
- Working outgoing email in Nextcloud (*Administration settings → Basic settings → Email server* — use "Send email" to test it)

## Install

1. Download `recipetools-0.2.0.tar.gz` from the [Releases](https://github.com/TheRealMagicRat/recipetools/releases) page.
2. On your Nextcloud server, as root (adjust the path if your Nextcloud is not in `/var/www/nextcloud`):

```bash
tar xzf recipetools-0.2.0.tar.gz -C /var/www/nextcloud/apps
chown -R www-data:www-data /var/www/nextcloud/apps/recipetools
sudo -u www-data php /var/www/nextcloud/occ app:enable recipetools
```

Docker / AIO users: put the `recipetools` folder in your `custom_apps` folder instead, then enable it from *Apps → Disabled apps*.

Upgrading from an earlier version: delete the old `recipetools` folder first, then follow the steps above, and run `sudo -u www-data php /var/www/nextcloud/occ upgrade`.

3. Open Cookbook and press Ctrl+F5 once. **Print Cookbook** appears at the bottom right of the recipe lists, and **Share** at the bottom right of each recipe.

## Uninstall

```bash
sudo -u www-data php /var/www/nextcloud/occ app:disable recipetools
sudo -u www-data php /var/www/nextcloud/occ app:remove recipetools
```

## Notes

- Emails are sent through your Nextcloud server's own email settings.
- Each user can send up to 30 recipes and build up to 20 PDFs per hour (to prevent misuse).
- Users can only share or print recipes in their own Cookbook. Recipe Tools only reads recipes; it never changes them.
- No settings, no database tables, no tracking.

## License

AGPL-3.0-or-later. See [LICENSE](LICENSE).

The PDF is made with [TCPDF](https://github.com/tecnickcom/TCPDF) 6.11.4 (LGPL-3.0, included in `3rdparty/tcpdf` with its license) and the DejaVu Sans font.

Built by Pat Flanders with help from Claude (Anthropic). Feedback and bug reports welcome in [Issues](https://github.com/TheRealMagicRat/recipetools/issues).
