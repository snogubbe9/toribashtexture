# Toribash Texture

Source for [toribashtexture.com](https://toribashtexture.com) — share, preview and download Toribash textures.

## Layout

| Path | What |
|---|---|
| `public/` | Web root (`index.php` front controller, assets) |
| `app/` | PHP application code |
| `config/config.example.php` | Config template — the real file lives at `/etc/tbt/config.php` on the server |
| `.github/workflows/deploy.yml` | Push to `main` → syntax check → deploy to the VPS |

Not in git: uploads (`/var/www/tbt/storage/uploads`), 3D models, database, secrets (`/etc/tbt/`).

## Deploy

Every push to `main` deploys automatically. Manual re-run: **Actions → Deploy → Run workflow**.

Repo settings needed:
- Secret `DEPLOY_SSH_KEY` — private key for the `deploy` user on the VPS
- Secret `DEPLOY_KNOWN_HOSTS` — the VPS host key line
- Variable `DEPLOY_HOST` — VPS IP / hostname (optional; defaults to the current VPS IP)
