# Captain Core

The framework under [CaptainPBX](https://www.captainpbx.com), an open source multi-tenant PBX for Debian 13 and Asterisk 22. Captain Core is the platform layer: request handling, tenancy, authentication, permissions, audit, background jobs, the Asterisk event pipeline, the Asterisk config compiler, the root system agent and the React admin shell. Product features (extensions, trunks, IVR, queues and the rest) live in [captainpbx-modules](https://github.com/captainpbx/captainpbx-modules).

## How it fits together

```
Browser (admin UI, user portal)         SIP / WebRTC phones
        │ HTTPS                                 │ SIP, RTP
      nginx ──► PHP-FPM (user captain)      Asterisk (user asterisk)
                 Captain Core + modules  ◄── AMI / CEL ── captain-events
                 │        │                              (event ingest)
          MariaDB      Redis ◄── captain-jobs (BullMQ worker)
                 │
                 └─ JSON verbs over a Unix socket ──► captain-system-agent (root)
```

- **Three users.** PHP, the CLI and the workers run as `captain`. Asterisk runs as `asterisk`. Only `captain-system-agent` runs as root, and it accepts a fixed list of named verbs (`firewall.apply`, `certs.acme.issue`, `network.apply`, `module.package.apply` and so on), never a command string. `exec` and friends are disabled in the PHP-FPM pool.
- **Config as code.** Modules save records to MariaDB. Sync & Apply asks every `ConfigProvider` and `DialplanProvider` for its fragments, validates them, writes `/var/lib/captainpbx/asterisk/*_captain.conf` and reloads only the Asterisk modules that need it. Nobody edits `/etc/asterisk` by hand.
- **Shared-schema tenancy that fails closed.** Tenant tables carry `tenant_id`. Repositories from `RecordsFactory::tenant()` add the filter to every query, and the tenant always comes from the server session, never from the request body.
- **Events.** `captain-events` reads AMI and CEL, normalizes them and fans them out to Redis stream lanes (call records, queue facts, presence). Modules consume them through `DomainEventConsumer`.
- **Jobs.** `captain-scheduler` finds due jobs, BullMQ in Redis queues them, and the Node worker in `jobs-worker/` runs `captain jobs:exec` with per-tenant fairness.

## Repository layout

| Path | Contents |
| --- | --- |
| `app/` | Symfony kernel, service and route configuration, `public/index.php` |
| `src/` | Framework code. Namespace `CaptainPbx\CaptainCore\…`, directories are lower case (`src/http/`, `src/tenancy/`) |
| `bin/captain` | Console entry point (`bin/captain list`) |
| `bin/captain-system-agent` | Root helper (Python 3) |
| `frontend/` | React 19 + TypeScript + Vite admin shell and shared UI kit (`src/ui/`) |
| `jobs-worker/` | BullMQ job worker (Node) |
| `portal-events/` | WebSocket service that pushes presence and queue snapshots to the browser |
| `database/` | Core migrations |
| `i18n/` | Shell translations |
| `deploy/` | Example nginx, PHP-FPM, systemd and Asterisk include files |
| `tests/` | PHPUnit tests for Core |
| `tools/` | Developer helpers |

Some places worth reading first:

- `app/config/services_modules.php`: how modules are discovered and which interfaces get tagged
- `src/config/ConfigurationManager.php`: Sync & Apply
- `src/database/repository/RecordsFactory.php`: tenant-scoped data access
- `src/http/`: request subscribers for CSRF, MFA, module permissions and read-only admins
- `src/telephony/`, `src/security/`, `src/tenancy/`: the ports modules use to talk to each other
- `frontend/src/App.tsx`: routes and shell

## Requirements

PHP 8.4 (with `pdo_mysql`, `sodium`, `intl`, `mbstring`), Composer, MariaDB, Redis, Node.js 20, nginx and Asterisk 22 built with PJSIP. The easiest way to get all of this is the CaptainPBX installer ISO from [captainpbx-distro](https://github.com/captainpbx/captainpbx-distro).

## Development setup

Clone Core and the modules side by side; Core looks for `../captainpbx-modules`:

```bash
git clone https://github.com/captainpbx/captaincore.git
git clone https://github.com/captainpbx/captainpbx-modules.git
cd captaincore
composer install
cp .env.example .env      # set DATABASE_URL, APP_SECRET and the CAPTAIN_* paths
sudo -u captain bin/captain db migrate
```

Frontend:

```bash
cd frontend
npm install
npm run dev      # Vite dev server
npm run build    # production bundle in frontend/dist
npm test         # Vitest
```

To turn an installed appliance into a development box that runs from git checkouts, see `tools/iso-to-devbox.sh`.

## Useful commands

```bash
sudo -u captain bin/captain list                     # everything
sudo -u captain bin/captain db migrate               # apply Core and module migrations
sudo -u captain bin/captain captain:asterisk:apply   # Sync & Apply
sudo -u captain bin/captain captain:modules:list     # installed modules and versions
sudo -u captain bin/captain debug:router             # every API route
```

Run PHP as `captain`, never as root.

## Tests

```bash
sudo -u captain ./vendor/bin/phpunit --testsuite "Captain Core"
sudo -u captain ./vendor/bin/phpunit --testsuite Extensions     # one module
sudo -u captain ./vendor/bin/phpunit --filter SecretBoxTest      # one class
```

Suites for each module are listed in `phpunit.xml.dist`.

## Related repositories

- [captainpbx-modules](https://github.com/captainpbx/captainpbx-modules): product modules
- [captainpbx-release](https://github.com/captainpbx/captainpbx-release): signed module packages for Captain Update Center
- [captainpbx-distro](https://github.com/captainpbx/captainpbx-distro): introduction, architecture and admin guides
- [captainpbx-issues](https://github.com/captainpbx/captainpbx-issues): bug reports and feature requests

## Contributing

Issues and pull requests are welcome. Keep feature code in its module, put shared contracts in Core as interfaces, add tests with your change, and run the suite you touched. Questions: crew@captainpbx.com.

## License

CaptainPBX is free software under the GNU Affero General Public License v3.0 or later ([LICENSE](LICENSE)), with additional terms under section 7 ([NOTICE](NOTICE)): keep the "Powered by CaptainPBX" attribution and source link in the UI, do not present a modified version as CaptainPBX, and follow the [trademark policy](TRADEMARKS.md). The software comes with no warranty; see the [telecommunications disclaimer](DISCLAIMER.md).
