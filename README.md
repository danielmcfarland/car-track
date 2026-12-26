# Car Track

A small Laravel app for keeping track of UK cars. Enter a registration and it looks the car up with the
[DVLA Vehicle Enquiry Service](https://developer-portal.driver-vehicle-licensing.api.gov.uk/), stores the details, and
lets you record known mileages by date. Sign-in is through your own OpenID Connect (OIDC) provider, and data lives in a
single SQLite file.

Each user sees only their own cars.

| Stored | Source |
| --- | --- |
| Registration | You |
| Make, fuel type, engine size (cc) | DVLA |
| First registration date | DVLA, which only gives the month and year. Saved as the 1st of that month |
| Model | You. **The DVLA API does not provide the model** |
| Mileage records (date, miles) | You |

## Before you start

1. **DVLA API key**: apply through the
   [DVLA developer portal](https://developer-portal.driver-vehicle-licensing.api.gov.uk/).
2. **OIDC client**: register a confidential web application with your provider (Authentik, Keycloak, Auth0, Entra ID,
   Google and so on) using this redirect URI:

   ```
   <APP_URL>/auth/callback      e.g. http://localhost:8000/auth/callback
   ```

   The provider must sign ID tokens with an asymmetric key (such as RS256), not HS256. In Authentik, that means
   selecting a signing key on the provider.

## Configuration

Settings come from a `.env` file. Copy [`.env.example`](.env.example) and fill it in. Write values without quotes.

| Variable | Required | Purpose |
| --- | --- | --- |
| `APP_URL` | Yes | Public URL, without a trailing slash. Used to build the OIDC redirect URI |
| `DVLA_API_KEY` | Yes | DVLA Vehicle Enquiry Service key |
| `OIDC_ISSUER` | Yes | The part of the provider's discovery URL before `/.well-known/openid-configuration` |
| `OIDC_CLIENT_ID` | Yes | OIDC client ID |
| `OIDC_CLIENT_SECRET` | Usually | OIDC client secret. Leave empty for a public client |
| `OIDC_ALLOWED_EMAILS` | No | Comma-separated emails allowed to sign in. **When empty, anyone your provider authenticates can sign in**, so set this for a public provider such as Google |
| `OIDC_SCOPES` | No | Defaults to `openid profile email` |
| `APP_KEY` | No | Encryption key. With Docker, one is generated and kept in the data volume if this is empty |
| `DVLA_API_URL` | No | Override to use the DVLA test environment |
| `TRUSTED_PROXIES` | No | Reverse proxy IPs or CIDRs, or `*`. Defaults to private networks |

`.env` holds secrets. It is ignored by git and is not copied into the image.

## Run with Docker

The image is published to the GitHub Container Registry for amd64 and arm64:

```
ghcr.io/danielmcfarland/car-track:latest
```

While the package is private, sign in first with a
[personal access token (classic)](https://github.com/settings/tokens) that has the `read:packages` scope:

```sh
docker login ghcr.io -u <github-username>
```

### Docker Compose

Put [`compose.yaml`](compose.yaml) and your `.env` in the same directory, then:

```sh
docker compose up -d
```

Open <http://localhost:8000>. To upgrade:

```sh
docker compose pull && docker compose up -d
```

### Docker

```sh
docker run -d --name car-track --restart unless-stopped \
  --env-file .env -p 8000:8000 -v car-track-data:/data \
  ghcr.io/danielmcfarland/car-track:latest
```

### Good to know

- **Data**: `/data` holds `database.sqlite` and the generated `app.key`. Keep it on a volume or you will lose
  everything when the container is replaced. A host directory
  works too: the container sets its ownership to UID 82 on startup, then runs the app as that unprivileged user.
- **Migrations** run each time the container starts.
- **Configuration changes** need the container recreating: `docker compose up -d`.
- **HTTPS**: the container serves plain HTTP on port 8000. For anything beyond localhost, put a reverse proxy such as
  Caddy, Traefik or nginx in front, have it send the `X-Forwarded-*` headers, and set `APP_URL` to the `https://` URL.
- **`localhost` providers**: inside the container, `localhost` is the container itself. `OIDC_ISSUER` must be a URL
  that both your browser and the container can reach.
- **Health check**: `GET /up`.
- **Logs**: `docker compose logs -f`.

### Backup

```sh
docker compose stop
docker compose cp app:/data ./backup
docker compose start
```

### Build it yourself

```sh
docker build -t car-track .
```

## Publishing the image

[The CI workflow](.github/workflows/ci.yml) runs the tests, then builds and pushes the image using the built-in
`GITHUB_TOKEN`, so there are no secrets to set up.

- A push to `main` publishes `latest`.
- A tag such as `v1.2.0` publishes `1.2.0`, `1.2` and `latest`.
- Pull requests build the image without publishing it.

To allow pulls without signing in, open the package on GitHub after the first publish and change its visibility to
public under **Package settings**. This makes the image's contents, including the app's source code, public.

## Local development

Needs PHP 8.3 or later with the SQLite extension, and Composer. There is no front-end build step.

```sh
composer setup      # installs dependencies, creates .env and the app key, runs migrations
php artisan serve   # http://localhost:8000
```

Fill in `.env` and uncomment the development settings at the bottom of it.

```sh
composer test       # tests
vendor/bin/pint     # code style
```
