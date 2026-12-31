# Browser SSH via PHP and OpenSSH (experimental)

**[Sysadmin mode](SYSADMIN.md) is required.** Keep the Nagios account in
the protocol's `users` list and unlock remote access with your personal
SQLite credentials under **General → Sysadmin mode**.

The browser sends HTTPS requests to Nagios. Each terminal starts a temporary
PHP CLI process that runs the OpenSSH client on the Nagios machine.
No permanent service or desktop SSH software is required. Use a test host first.

## Requirements

Install the [shared and SSH packages for your distribution](../README.md#prerequisites-for-remote-access)
on the Nagios server. Use the actual PHP worker account in the commands below.

- Linux with /proc, /dev/pts, Unix sockets and a private writable temp area
  shared by the PHP web workers on **one machine**. All requests in a session
  must reach that machine. The PHP worker needs permission to start children.
- PHP with proc_open enabled (tested with PHP 8.5, PHP 8.2 PTY support checked),
  PHP CLI with PTY support, OpenSSH client, setsid and stty. Check these as
  the PHP user, replacing www-data as appropriate:

  ```sh
  sudo -u www-data /usr/bin/php -r 'foreach (["php","ssh","setsid","stty"] as $x) echo $x, is_executable("/usr/bin/".$x) ? " OK\n" : " missing\n"; echo function_exists("proc_open") ? "proc_open OK\n" : "proc_open unavailable\n";'
  ```

  Check web PHP restrictions separately. CLI settings can differ from Apache
  or PHP-FPM. Do not weaken a shared server's isolation to make this work.

## Configure

1. Deploy the matching share/ files on top of a backed-up test installation.
   **Update the PHP pages first**. Older pages sent the entire configuration
   to JavaScript. Keep your local `share/modern-ui-config.php`, including its
   direct-access guard. The browser updater preserves this file.
2. Edit the `'ssh' => [...]` section of `share/modern-ui-config.php`. If it
   is missing, copy that section into the existing return array from the
   [template](../share/modern-ui-config.php). SSH stays disabled if the section is absent.
   Keep backups outside the web root and restrict configuration changes to
   administrators. [Prepare the host key directory](#host-key-verification)
   before connecting.
3. Set origin to the exact public HTTPS origin with no path or trailing slash.
   With local TLS leave trusted_proxies empty. If a proxy terminates TLS,
   list each trusted peer IP in `'trusted_proxies' => ['192.0.2.11', '192.0.2.12']`.
   The proxy must preserve the public Host and Origin, overwrite
   X-Forwarded-Proto and restrict direct
   backend access. This assumes REMOTE_ADDR is the actual peer. If it is
   rewritten, enforce TLS at the server and supply HTTPS=on only for verified
   requests instead. The backend HTTP port is immaterial.
4. Set users to the authenticated Nagios operators and allowed_addresses to
   IPv4 or IPv6 addresses and CIDR networks. For example,
   `'allowed_addresses' => ['192.0.2.10', '198.51.100.0/24', '2001:db8:1::/64']`.
   Use the network address with host bits zero. Invalid entries are ignored.
   Nagios host addresses must still be IP literals. CIDR rules apply only to
   destinations. Keep trusted_proxies restricted to exact proxy IPs. Each listed
   operator can use the permitted logins on all enabled and visible hosts in
   this list. Start with one host and one low-privilege SSH login.
5. Set `allowed_logins` and choose a `default_username` from that list. Set
   `'enabled' => true`, check the file with `php -l share/modern-ui-config.php`,
   add `_ssh_enabled 1` to the Nagios host, validate and
   reload Nagios. Optional host variables are `_ssh_username` and `_ssh_port`
   (default 22). Open Host Information, click the terminal icon next to
   the website link, click Connect and wait for the SSH password prompt.
   The address comes from objects.cache. The browser cannot supply a target.
6. Disable by setting `'enabled' => false`. Existing sessions are bound to
   the host and user. Nagios host permissions are checked at session start.
   Sessions without a browser heartbeat expire in about 20 seconds, including
   suspended tabs. Idle and maximum lifetimes also apply.

## Host key verification

Provision a private directory once on
the Nagios server. Substitute the actual PHP worker account for www-data.

```sh
sudo install -d -o www-data -g www-data -m 0700 /var/lib/nagios-modern-ui/ssh-known-hosts
```

The browser terminal uses one file for all authorized operators on this
installation, `/var/lib/nagios-modern-ui/ssh-known-hosts/known_hosts`.
OpenSSH creates it with mode 0600 on the first accepted key. An empty
directory is sufficient to display the terminal button. Keep this directory
outside the web root and persistent across updates.

For an unknown destination, verify the SHA256 fingerprint through a trusted
channel before typing `yes`. The client remembers the key for that IP and
port on the server. Answering `no` cancels the connection. A changed key
blocks login. Investigate changes before replacing any entries.
See [OpenSSH StrictHostKeyChecking](https://man.openbsd.org/ssh_config#StrictHostKeyChecking).

Trust decisions apply to every operator using the file. Restrict SSH access
to operators trusted to verify new host keys. Code running under the PHP
account can also change the file. Older preview trust stores are ignored.
Verify fingerprints again or provision the file with verified entries
before switching. Entries use the IP address or `[IP]:port` for custom ports.

## Missing terminal button

While signed in, open `modern_ui_host_url.php?host=HOSTNAME&ssh_check=1`
under the public Nagios base URL. This read-only PHP diagnostic requires
visibility of that host and either an explicitly listed SSH user or an
explicit system command administrator. It never opens a session. Check
`failed` first. Confirm the reported remote_addr independently before
trusting any proxy. A rewritten client IP must not be added as a proxy.
If `known_hosts_ready` is false, check that the PHP account owns the
directory (0700) and any existing file (0600). Neither may be a symlink.

## Trust and performance

Leave private_key null for interactive authentication. Never store a password
in the configuration. The HTTPS requests contain terminal input including
password keystrokes, so disable request-body tracing and protect the path
between the TLS proxy and PHP. Keep the web origin, PHP account, updater
and server trusted. Do not run web workers as root.

In optional key mode, specify an absolute path outside the web root to a
dedicated owner-only key (0600), readable by the PHP account, for example
`'private_key' => '/etc/nagios-modern-ui/id_ed25519'`. The login is
fixed and password_fallback permits an interactive fallback for that login.
**Any code running as that PHP account can read the key.** Do not use a
personal or fleet-wide key.

The browser polls less frequently while idle and closes the session on
communication errors to avoid replaying input. Before production use check the target PHP SAPI, load, proxy timeouts
and the effect of tab suspension. See [PHP proc_open](https://www.php.net/manual/en/function.proc-open.php)
and [OpenSSH client settings](https://man.openbsd.org/ssh_config).
