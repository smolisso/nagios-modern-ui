# Browser Remote Desktop (experimental)

**[Sysadmin mode](SYSADMIN.md) is required.** Keep the Nagios account in
the protocol's `users` list and unlock remote access with your personal
SQLite credentials under **General → Sysadmin mode**.

Host Information opens a Windows desktop in a new tab. Each connection
asks for a Windows username and password. Users can supply a domain in
the separate field or sign in as `DOMAIN\user` or `user@example.org`.
The Nagios server initiates the connection. Test on a non-production host first.

## Install on Nagios

1. On a Debian 12 server with PHP CLI, install the graphical client and virtual display.

   ```sh
   apt install freerdp2-x11 tigervnc-standalone-server xauth
   ```

   Use PHP 7.4 or newer with OpenSSL, `proc_open`, Unix sockets, `/proc`, `setsid`
   and a private writable temporary area shared by the web and CLI PHP processes.
   The tested Debian environment used PHP 8.2 and FreeRDP 2.11.7.
   The worker looks for the binaries under `/usr/bin`. It also recognizes
   `xfreerdp3` and `Xvnc`. Use a dedicated, unprivileged PHP account.

2. Back up your existing configuration outside the web root. Deploy all matching
   `share/` files before adding any remote settings. Older pages exported the
   complete configuration to JavaScript. Keep the local `modern-ui-config.php`
   and its direct-access guard. The browser updater preserves this file.
   Use the `rdp` section from the [repository template](../share/modern-ui-config.php).

3. Insert the following section **inside the existing return array** in
   `/usr/local/nagios/share/modern-ui-config.php`. Replace the examples.
   Use the public HTTPS origin without a path or trailing slash. Start with one
   authorized operator and a single Windows IP.

   ```php
   'rdp' => [
       'enabled' => true,
       'trust_on_first_use' => true,
       'clipboard_export' => true,
       'clipboard_import' => true,
       'origin' => 'https://nagios.example.org',
       'trusted_proxies' => [],
       'users' => ['alice'],
       'allowed_addresses' => ['192.0.2.10'],
       'idle_seconds' => 600,
       'max_seconds' => 3600,
       'max_sessions' => 2,
   ],
   ```

   Use exact proxy peer IPs in `trusted_proxies` for TLS termination, for
   example `['192.0.2.11', '192.0.2.12']`. The proxy must preserve the public
   Host and Origin, overwrite X-Forwarded-Proto and restrict direct backend
   access. Check that REMOTE_ADDR is the proxy peer. Protect the hop to PHP.
   With direct HTTPS leave the list empty. IPs and canonical CIDRs are accepted
   in `allowed_addresses`. Nagios users also need visibility of the host.
   Check syntax with `php -l /usr/local/nagios/share/modern-ui-config.php`.

4. Add this variable to a Nagios host or Windows template.

   ```text
   _rdp_enable 1
   ```

   The destination comes from the effective Nagios host address and must be
   a literal IP. Optional `_rdp_port` defaults to 3389. Enable Windows Remote
   Desktop with NLA and allow access from the Nagios machine. Limit the
   machine's outbound connectivity to approved destinations.

5. Create the private RDP trust directory once per Nagios server. Use the
   account running web PHP. For Debian's default account run as root:

   ```sh
   install -d -o www-data -g www-data -m 0700 /var/lib/nagios-modern-ui/rdp-known-hosts
   ```

   Existing preview configurations default to `trust_on_first_use` enabled.
   No file needs to be created manually. SSH trust is stored separately.

6. Validate and reload Nagios if you changed host definitions. Open Host
   Information and click the RDP monitor. On the first visit, check the
   server, port, expiration and complete SHA-256 fingerprint using an
   independent trusted channel. For example, on a trusted Windows console
   export the active RDP listener certificate in DER format and run
   `certutil -hashfile server.cer SHA256`. The usual Windows SHA-1 thumbprint
   identifies the certificate but is not the value displayed here.

   Select **Trust and continue** only after the values match. **Cancel**
   leaves the trust file untouched. Enter your Windows credentials and
   select **Connect**. Use **Full screen** or **Disconnect** in the header.
   Disconnecting leaves Windows sign-out behavior to the remote host.

## Certificate trust and renewal

The PHP server negotiates RDP with NLA and inspects the TLS certificate
without sending credentials. It checks again at confirmation and before
starting FreeRDP with the approved fingerprint. These short visits may
appear in the remote server's connection logs.

All RDP operators for a host can approve its first fingerprint. The file
`/var/lib/nagios-modern-ui/rdp-known-hosts/known_hosts` is shared across
operators on the same Nagios server, keyed by IP and port. Each line contains
`[address]:port`, a space and 64 lowercase hexadecimal digits. Protect and
back up this file. Every new session still requires Windows credentials.

An expired, premature or changed certificate blocks access. There is no
browser override. After an intentional renewal, independently verify the
new SHA-256 fingerprint. An administrator can update only the affected
entry during maintenance, keeping ownership and mode 0600. Keep the
directory at 0700. Do not clear the entire file.

An explicit `_rdp_fingerprint` in the Nagios host definition takes precedence
over stored trust. Use 64 hexadecimal digits with or without colons.
For deployments with centrally trusted certificates, set
`'trust_on_first_use' => false` to use FreeRDP CA and name validation
for hosts without an explicit fingerprint. This mode does not use the
trust directory or offer browser enrollment.

## Copy and paste with Chrome

Click inside the remote desktop so it has keyboard focus. To copy remote
text, select it, press **Ctrl+C** and wait for **Copied to PC** before
switching windows. To paste local text, copy it on your PC, focus the remote
input and press **Ctrl+V**. If Chrome blocks either shortcut, a **Copy to PC**
or **Paste to RDP** button appears in the header for manual transfer.

Only plain text is supported. Paste up to 48 KiB per operation, measured
in UTF-8 with Windows line endings. Images and files are unsupported.
Windows must allow clipboard redirection. Reconnect after updating the
worker or changing clipboard settings.

- `clipboard_export` allows RDP text to reach the browser. Only the next
  update shortly after Ctrl+C in the focused desktop can write to your
  system clipboard. Updates in the background are ignored.
- `clipboard_import` allows local text to reach RDP through a browser
  paste event or the manual dialog. The page never polls the local clipboard.
- Both directions default to enabled. In older configurations without
  `clipboard_import`, it follows `clipboard_export`. Set both to `false` to
  disable redirection. Local and Windows clipboard history may retain text
  after disconnect.

## Diagnostics

While signed in, open `modern_ui_host_url.php?host=HOSTNAME&rdp_check=1`
under the public Nagios base URL. This checks access, configuration, executable
paths and the cached host settings. It does not open a connection, test
the remote certificate, or prove that Windows accepts a login. The diagnostic
requires host visibility and either an RDP operator or a system command admin.
Look for `rdp_button` and `failed`. The `certificate_mode` field identifies
`first_use`, `configured` or `ca`. The `fingerprint_valid` check covers only
the format of the optional host setting. `remote_certificate_checked` is
always false in this diagnostic. If `known_hosts_ready` fails, check the
trust directory and file permissions in step 5. On startup failures check the CLI
environment and PHP process permissions, including X11 socket creation in
`/tmp/.X11-unix`. Ensure requests reach the same server and PHP pool.

## Design and test scope

The RDP endpoint uses a temporary PHP CLI worker, TigerVNC virtual display and
FreeRDP process per tab. VNC is confined to a private Unix socket, with
X authority and no TCP display listener. The included noVNC 1.7.0 client
exchanges binary screen updates and input through same-origin POSTs. There
is no additional persistent service or WebSocket proxy. See the bundled
[noVNC license](../share/vendor/novnc/LICENSE.txt).

Credentials travel through the HTTPS proxy and PHP. They are passed through
a pipe to FreeRDP. The application does not persist them or put passwords
in command-line arguments. Disable request-body logging, tracing and core
dumps. Use trusted operators and isolate the PHP account from other apps.
Anyone controlling that account can access sessions. The browser's own
password manager is outside the application's control.

The desktop is fixed at 1280×720 and scaled to the viewport. Drive sharing
is disabled. Keep the tab active. Sessions expire after
roughly 20 seconds without a request, after inactivity or at the configured
maximum duration. The session limit applies per PHP account and machine.
The desktop client uses frequent requests and is intended for occasional admin
work. Measure load before enabling more operators.

Local Chrome checks used a FreeRDP test server, including NLA and a verified
test fingerprint. Native Windows and real reverse-proxy behavior still need
verification. FreeRDP 3 showed a pointer offset against the lab server.
The Debian 12 FreeRDP 2 setup delivered the tested clicks at the expected
scaled coordinates.
