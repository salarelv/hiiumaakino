# Screening reminders

The programme and film pages offer a one-time browser notification per screening. Visitors can turn it off from the same browser until it is sent. **Lisa kalendrisse** downloads an `.ics` file with a one-hour alert and also works when push is unavailable. The event lasts the film's Kinola runtime, or has no end time when the film has none. A downloaded calendar event is a snapshot of the screening time.

## Enable Web Push

On the HTTPS WordPress site, keep Kinola active and use the `Europe/Tallinn` site timezone. Web Push requires 64-bit PHP 8.1 or later with the cURL, mbstring and OpenSSL extensions in both the web and CLI runtimes.

1. Run `composer install --no-dev --optimize-autoloader` in the theme directory or include the resulting `vendor/` directory with the deployed theme.
   `composer.json` replaces `paragonie/sodium_compat` because WordPress bundles its own copy and loads it when PHP lacks the sodium extension. Loading a second, newer copy from `vendor/` breaks WordPress. Web Push only uses P-256 keys through OpenSSL.
2. From the WordPress directory, run `wp hiiumaa-reminders keys` once and copy the two definitions into `wp-config.php`. Keep the private key in that configuration and keep the same key pair across deployments. Replacing it invalidates existing browser subscriptions.
3. Run `wp hiiumaa-reminders install` to create the reminder table. Run `wp hiiumaa-reminders send` once to verify that the CLI can load the configuration.
4. Schedule a server cron job at `:00`, `:15`, `:30` and `:45`. Keep the existing Kinola import running without site traffic as well. If the host has no separate job for WordPress cron, both jobs can run from one crontab entry. Replace the paths with the host's actual paths and run the job as the site user.

   ```cron
   */15 * * * * cd /path/to/wordpress && /path/to/wp cron event run --due-now && /path/to/wp hiiumaa-reminders send
   ```

If the site uses a page cache or CDN, purge its cache after setup. The service worker, manifest and calendar downloads use the `kino_reminder` query parameter on the WordPress home URL. The cache must respect their query strings and leave the reminder REST `POST` requests uncached.

The job reads the current imported screening time. An 18:30 screening is due at 17:30, and an 18:40 screening is due at the 17:45 check. If a visitor opts in less than an hour ahead, the job sends at the next check before showtime. Failed deliveries are retried while the screening is still ahead. The job removes reminders for cancelled or past screenings and browser subscriptions the push provider reports as expired.

iPhone and iPad visitors need iOS or iPadOS 16.4 or later and must open the site from a Home Screen install before granting notification permission. Tapping „Tuleta meelde“ in Safari opens a short install guide instead. Other browsers explain the permission prompt in a short dialog before the browser asks for permission.
