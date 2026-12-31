# Sysadmin mode

Keep Apache Basic Auth, the current Nagios users, CGI configuration and
reverse proxy. Sysadmin mode adds a personal sign-in for **browser SSH and
RDP only**. All normal permissions, including existing Nagios commands and
updater rights, remain unchanged. A shared Nagios identity still appears
in the native logs. This feature does not convert it to an individual account.

## Upgrade the web interface first

For monitoring alone, use **Check updates → Update now** and reload. You can
stop here. The updater downloads only `share.zip`. SSH and RDP default to off.

For remote access, back up your installation outside the web root and update
the PHP pages **before** adding remote settings. Previous releases exposed the
whole configuration to browser code. The browser updater preserves your local
`share/modern-ui-config.php`. For manual upgrades, preserve that file yourself.
Do not place the CLI, SQLite databases, backups or private keys in `share/`.

## Install or update Sysadmin Tools

Sysadmin Tools 1.0.0 ships separately. The following example assumes a
root-managed installation under `/usr/local/nagios` with PHP running as
`www-data`. Keep the script and its parent directories protected from writes
by the web worker. Only administrators should install or replace the CLI.

1. Download [sysadmin-tools.zip](https://github.com/smolisso/nagios-modern-ui/releases/download/0.15.0/sysadmin-tools.zip)
   from the [0.15.0 release](https://github.com/smolisso/nagios-modern-ui/releases/tag/0.15.0)
   to a trusted directory outside the web root. Compare the output of
   `sha256sum sysadmin-tools.zip` with the release digest before installing.
   The only entry should be `scripts/sysadmin-users.php`.

   ```sh
   work=$(mktemp -d)
   unzip sysadmin-tools.zip scripts/sysadmin-users.php -d "$work"
   sudo install -d -o root -g root -m 0755 /usr/local/nagios/scripts
   sudo install -o root -g root -m 0644 "$work/scripts/sysadmin-users.php" /usr/local/nagios/scripts/sysadmin-users.php
   cd /usr/local/nagios
   php scripts/sysadmin-users.php --version
   ```

   Expect `1.0.0`. The sidebar checks the version header of the file next to
   `share/` without executing it. Eligible operators see a notice if the tool
   is older, missing or unreadable. If PHP cannot read the header, check the
   version manually. Browser updates never write to `scripts/`. To upgrade
   the CLI, repeat this step with the matching release asset and reload.
   Existing accounts and trust files stay in place.

2. Check both PHP CLI and web PHP for PDO SQLite and Argon2id support.
   The CLI also needs POSIX. On Debian install the SQLite extension for
   the PHP version used by Apache or PHP-FPM, for example `php8.2-sqlite3`,
   and restart the appropriate PHP service or Apache module host.
   No separate database server is needed.

   ```sh
   php -r 'var_dump(extension_loaded("pdo_sqlite"), defined("PASSWORD_ARGON2ID"), function_exists("posix_geteuid"));'
   ```

3. For the first account, run the following command from `/usr/local/nagios`.

   ```sh
   sudo php scripts/sysadmin-users.php add alice
   ```

   Replace alice with an individual name. If the PHP worker runs under a
   different account, set it at first creation with
   `sudo NAGIOS_PHP_USER=apache php scripts/sysadmin-users.php add alice`.
   Enter a new personal password twice at the prompt (minimum 12 characters, maximum 1024 bytes).
   Names are case-sensitive at login. Use 1 to 64 ASCII letters, digits,
   dots, underscores or hyphens, beginning with a letter or digit.
   The shared name nagiosadmin is reserved. The command creates the SQLite
   account file and private session directory under
   `/var/lib/nagios-modern-ui/sysadmin/`. Keep its parent directory
   root-owned and protected. Only the session directory is writable by PHP.
   Keep the account database private and read-only to PHP.

## Enable and verify remote access

1. Copy the desired sections from the [configuration template](../share/modern-ui-config.php)
   into the existing return array. Keep the original Nagios identities
   (for example `['nagiosadmin']`) in `ssh.users` and `rdp.users`. The personal
   account is used only for the second sign-in. Set the public HTTPS origin,
   trusted proxy IPs if applicable, and allowed destination IPs or CIDRs.
2. Follow the [SSH](SSH.md#configure) or [RDP](RDP.md#install-on-nagios)
   instructions for dependencies, private trust directories and host flags.
   Enable only the configured protocols. Check the file with
   `php -l share/modern-ui-config.php`. Validate and reload Nagios after
   changing host definitions.
3. Reload the Nagios shell. Verify the normal dashboard and host website link
   work and that direct requests for `ssh.php` and `rdp.php` with a valid
   host are denied. Select **General → Sysadmin mode**, sign in and open a
   host with `_ssh_enabled 1` or `_rdp_enable 1`. The amber footer shows
   the personal username. Check a host without these flags as well.
4. Select **Exit** in the footer to lock remote access without leaving
   Nagios. All tabs sharing the cookie are affected. By default, access locks
   after **30 minutes of inactivity** or **8 hours from sign-in**, whichever
   comes first. Save work before exiting. New exchanges
   are denied on lock or expiry and disconnected workers time out. This
   does not sign out a Windows desktop or undo commands already sent.

If the menu is missing, verify that at least one enabled protocol allows
the authenticated Nagios user and the public HTTPS origin. Open
`sysadmin.php?check=1` under your Nagios URL while authenticated.
Check that `failed` is empty. This diagnostic uses web PHP, which may have
different modules from the CLI.

## Session limits

The optional top-level section in `share/modern-ui-config.php` accepts
positive integer seconds. Existing configurations use these defaults.

```php
'sysadmin' => [
    'idle_seconds' => 1800,
    'max_seconds' => 28800,
],
```

Keyboard, pointer, touch, wheel and paste activity in the Nagios shell,
its same-origin frames and the SSH and RDP tabs renew the idle timer.
Only an activity signal is sent to the session endpoint. Automatic refreshes,
status polls and remote output do not extend access. The server enforces the
maximum set at sign-in even during continuous use. SSH and RDP retain their
own independent connection limits.

On upgrade, reload the UI and reopen remote tabs. Existing unlocks keep
their original fixed expiry. The next sign-in upgrades the session table
automatically. No account changes are required.

## Operations

```sh
sudo php scripts/sysadmin-users.php list
sudo php scripts/sysadmin-users.php passwd alice
sudo php scripts/sysadmin-users.php disable alice
sudo php scripts/sysadmin-users.php enable alice
sudo php scripts/sysadmin-users.php delete alice
```

Type `yes` to confirm permanent deletion of the personal Sysadmin account.
Any other input cancels. Use `disable` for temporary suspension. Deletion
leaves the Apache and Nagios accounts untouched. Existing SSH and RDP
sessions lose access on their next request, even if the same username is
later recreated.

Password changes and account status changes invalidate existing sessions.
Every enabled personal account can unlock the remote protocols available
to its underlying Nagios identity. The SSH login and key still come from
SSH settings. Windows credentials are still required at connection time.
Use a dedicated low-privilege SSH account. No sudo rights are created.

The server checks the elevation cookie, Nagios identity and public origin
on each remote request. It stores a digest of the random cookie, limits
failed sign-ins to six per username or 100 total per five minutes and
sends unlock, denial, throttling and manual lock events to local syslog.
This is separate from SSH/RDP login auditing. Do not log request bodies
or cookies. Use one backend and a trusted, dedicated HTTPS origin. A
trusted proxy must preserve the public Host and Origin and overwrite
X-Forwarded-Proto, as in the SSH/RDP setup. Do not disable Basic Auth.

If storage or SQLite is unavailable, remote access remains locked.
The existing read-only diagnostics include a sysadmin_mode check.
Test with `php scripts/check-security.php` as a non-root user with
PDO SQLite, Argon2id and POSIX to include the session tests.
