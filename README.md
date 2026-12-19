# Recipe Tools for Nextcloud Cookbook

Share any recipe from the Nextcloud [Cookbook](https://apps.nextcloud.com/apps/cookbook) app by email, in two clicks.

Open a recipe, click the round **Share** button at the bottom right, type an email address, and click **Send**. The recipient gets a cleanly formatted email with:

- your note (pre-filled with "Here is a recipe for: <recipe name>", editable)
- the recipe title and description
- servings, prep, cook and total time
- the ingredients list
- numbered directions
- a link to the original recipe (if there is one)
- the recipe photo as an attachment

Replies go straight to the sender's own email address (as set in their Nextcloud profile).

Recipe Tools is a separate companion app. It does **not** modify Cookbook, its files or its database, so Cookbook updates won't break it and it won't break Cookbook.

## Requirements

- Nextcloud 34 or 35
- The Cookbook app (tested with 0.11.9 and 0.11.12)
- Working outgoing email in Nextcloud (*Administration settings → Basic settings → Email server* — use "Send email" to test it)

## Install

1. Download `recipetools-0.1.1.tar.gz` from the [Releases](https://github.com/TheRealMagicRat/recipetools/releases) page.
2. On your Nextcloud server, as root (adjust the path if your Nextcloud is not in `/var/www/nextcloud`):

```bash
tar xzf recipetools-0.1.1.tar.gz -C /var/www/nextcloud/apps
chown -R www-data:www-data /var/www/nextcloud/apps/recipetools
sudo -u www-data php /var/www/nextcloud/occ app:enable recipetools
```

Docker / AIO users: put the `recipetools` folder in your `custom_apps` folder instead, then enable it from *Apps → Disabled apps*.

Upgrading from 0.1.0: delete the old `recipetools` folder first, then follow the steps above, and run `sudo -u www-data php /var/www/nextcloud/occ upgrade`.

3. Open any Cookbook recipe and press Ctrl+F5 once. The **Share** button appears at the bottom right.

## Uninstall

```bash
sudo -u www-data php /var/www/nextcloud/occ app:disable recipetools
sudo -u www-data php /var/www/nextcloud/occ app:remove recipetools
```

## Notes

- Emails are sent through your Nextcloud server's own email settings.
- Each user can send up to 30 recipes per hour (to prevent misuse).
- Users can only share recipes they can see in their own Cookbook.
- No settings, no database tables, no tracking.

## License

AGPL-3.0-or-later. See [LICENSE](LICENSE).

Built by Pat Flanders with help from Claude (Anthropic). Feedback and bug reports welcome in [Issues](https://github.com/TheRealMagicRat/recipetools/issues).
