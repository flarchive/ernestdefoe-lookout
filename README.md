# Lookout

Uptime monitoring for forum owners, run from [ernestdefoe.online](https://ernestdefoe.online/lookout).
Register, add your forum or site, prove it's yours, and we tell you when it stops answering. Lookout only
sends alerts: it never changes anything on your site.

- Website, Flarum forum (the page **and** its API), port and heartbeat checks; SSL certificate expiry
- Every failure is re-checked, then confirmed from a second location before anyone is alerted
- Alerts by email and forum notification (your notification settings), Discord and signed webhooks
- A public status page with a badge, at uptime.ernestdefoe.online/your-page-name
- Community checks: forums running the free [Lookout Relay](https://github.com/ernestdefoe/lookout-relay) extension help confirm an outage from more places. No single forum's answer can cause or prevent an alert, and you can turn it off per monitor

**Free:** 5 monitors, checked every 5 minutes. **Pro** (also part of the Everything plan): 50 monitors,
1-minute checks and 5 status pages. If Pro ends, the extra monitors are paused and checks slow to 5 minutes;
nothing is deleted, and it all comes back when Pro does.

**Your data:** deleting your account deletes everything you had in Lookout, and the checker stops checking
your sites within 30 seconds. With flarum/gdpr enabled, your Lookout data is part of your data export and is
erased with you. A daily `lookout:prune` (Flarum's scheduler) purges hourly totals after 400 days.

## What this package is

This is the **forum side of the hosted Lookout service** on ernestdefoe.online: the pages where members add
sites, prove they own them, and choose their alerts. The checks themselves run in the Lookout checker, a
separate service with its own database, which isn't part of this package. Without it this extension has
nothing to show, so it isn't meant for installing on other forums.

To use Lookout, sign up or log in at [ernestdefoe.online](https://ernestdefoe.online) and open Lookout from
the sidebar.

Server settings come from `config-lookout.php` beside `config.php` (never committed); every key is in
[config-lookout.example.php](config-lookout.example.php).

## License

MIT
