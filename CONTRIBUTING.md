# Contributing to madLink

Thanks for helping. madLink is maintained by one person, so a contribution that is easy to review gets merged fastest. This guide covers the development setup, the rules a change has to follow, and what a pull request needs.

## Before you start

- **Bugs and questions:** open an issue in the [issue tracker](https://github.com/madLinux7/madLink/issues).
- **Security vulnerabilities:** report them privately through [GitHub's vulnerability form](https://github.com/madLinux7/madLink/security/advisories/new), never in a public issue.
- **Larger changes:** for anything bigger than a small fix, open an issue first and describe what you want to change. Agreeing on the approach before you write code saves you a rejected pull request.
- **Themes** are separate packages with their own repositories. The [theme contract](docs/theme-contract.md) specifies what a theme may contain and use.

## What the project protects

madLink is privacy-first. A pull request that breaks one of these rules is not merged:

- Public visitor routes set no cookies and start no session.
- Visitor IP addresses are used only for the GeoIP lookup, then discarded. They are never stored or logged.
- No CDNs: scripts, styles and fonts are served from the instance itself.
- Everything works on SQLite, the default database.
- Every feature is reachable through the REST API; the dashboard is one client of it.

[CODING_STANDARDS.md](CODING_STANDARDS.md) explains these rules and the others reviewers check, grouped by area. Read the sections your change touches.

## Development setup

You need:

- Docker Engine with the Docker Compose plugin 2.24 or newer
- Node.js 20.19 or newer
- pnpm 12.9 or newer
- [Mago](https://github.com/carthage-software/mago) 1.65 or newer, for PHP linting and static analysis
- `jq` and `curl`, to fetch the theme packages the tests use

PHP and Composer run inside the development container, so the host does not need them.

Once the container is running, run PHP commands through `./dex`, a small Bash script in the repository root. It executes them in the container as your own user, so files they write stay yours. Call it from the repository root. The script comes from [dex](https://github.com/madLinux7/dex) v0.2; you do not need to install anything.

### First run

```bash
git clone https://github.com/madLinux7/madLink.git
cd madLink
cp .env.dev.example .env
pnpm install
pnpm --dir dashboard install

docker compose -f docker-compose.dev.yml build
docker compose -f docker-compose.dev.yml run --rm --no-deps --user "$(id -u):$(id -g)" --entrypoint composer app install
docker compose -f docker-compose.dev.yml run --rm --no-deps --user "$(id -u):$(id -g)" --entrypoint php app artisan key:generate
pnpm run build
pnpm --dir dashboard run build
docker compose -f docker-compose.dev.yml up -d
```

If your user ID is not 1000, add `LOCAL_UID` and `LOCAL_GID` with your IDs to `.env` before starting the container. When the container starts, it applies migrations and installs the core themes, which needs access to GitHub.

Open <http://localhost:8080/dashboard> and create the first account. It becomes the superadmin of your local instance.

### Daily work

```bash
./dex --up -d        # start the app on port 8080
pnpm dev dashboard   # dashboard dev server with hot reload
```

Vite asks for port 5173, which the container already publishes, so the dashboard dev server usually starts on 5174. Use the URL Vite prints. Port 8080 serves the last dashboard build; run `pnpm --dir dashboard run build` to update it.

### Theme packages for the test suite

The tests run against pinned copies of the official themes and refuse to start without them. Fetch them once, and again whenever `tests/Fixtures/official-themes.lock.json` changes:

```bash
mkdir -p storage/app/theme-archives
jq -r '.entries[] | "\(.slug)-\(.theme_version) \(.repository_url)/archive/\(.commit).tar.gz"' \
  tests/Fixtures/official-themes.lock.json |
  while read -r name url; do curl -fsSL "$url" -o "storage/app/theme-archives/$name.tar.gz"; done
./dex php docker/theme-checker/prepare-official-themes.php storage/app/theme-archives
```

The script checks every file against the lock and stops if a package differs.

## Before you open a pull request

The [checks workflow](.github/workflows/checks.yml) runs Pint on the PHP files you changed, the PHP tests, the dashboard lint and build, and the theme runtime tests on every pull request. It does not run Mago or the Blade formatter. Run the checks for what you changed before you push:

| You changed | Run |
| --- | --- |
| PHP | `./dex vendor/bin/pint --dirty`, then `mago lint <paths>` and `mago analyze <paths>` for the files you changed |
| PHP behaviour | `./dex php artisan test --compact`; add or update a PHPUnit test for the change |
| Dashboard | `pnpm --dir dashboard run lint` and `pnpm --dir dashboard run build` (the build includes type checking) |
| Blade templates | `pnpm run format:blade:check <files>` |
| Theme rendering or the theme runtime | `node --test tests/theme-runtime.test.mjs` |
| Anything visible | Check it in the browser on desktop and mobile, in light and dark mode |

The repository has existing Mago findings and no baseline. Fix the findings your change introduces and leave the rest.

New user-facing text needs German and English translations: `dashboard/src/i18n/` for the dashboard, `lang/` for Laravel.

## Pull requests

- Keep one topic per pull request.
- Write commit messages in English, following [Conventional Commits](https://www.conventionalcommits.org/).
- In the description, say what changed and why, and how you tested it. Add screenshots for UI changes.
- A change to a stored format ships a migration that converts existing data. Add a new migration instead of editing one that has shipped in a release.

### AI-assisted contributions

Using coding agents is fine; the maintainer uses them too. You are responsible for every line you submit, so read and understand it before you open the pull request. `AGENTS.md` holds the instructions agents need for this repository. Harden your code before you submit it, for example with [Cloudflare's security audit skill](https://github.com/cloudflare/security-audit-skill): code from outside contributors is pentested before it is merged.

## License

madLink is licensed under [AGPL-3.0-or-later](LICENSE). By opening a pull request, you agree that your contribution is licensed under the same terms.
