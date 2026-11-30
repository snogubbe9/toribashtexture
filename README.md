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
- Optional secret `DEPLOY_KNOWN_HOSTS` — extra host key lines (the VPS key is pinned in the workflow)
- Optional `DEPLOY_HOST` (variable or secret) — defaults to the VPS IP in the workflow
