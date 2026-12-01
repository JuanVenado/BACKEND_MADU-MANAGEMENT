#!/usr/bin/env bash
set -Eeuo pipefail

root=/var/www/madu
backend_ref=${1:-origin/main}
frontend_ref=${2:-origin/main}

if [[ $(id -un) != madu ]]; then
    printf 'Ejecuta el despliegue como el usuario madu.\n' >&2
    exit 1
fi

exec 9>"$root/deploy.lock"
flock -n 9

backend_repo="$root/repos/backend"
frontend_repo="$root/repos/frontend"
shared_env="$root/shared/.env"

test -s "$shared_env"
grep -qE '^APP_KEY=base64:[A-Za-z0-9+/]{43}=$' "$shared_env" || {
    printf 'Define una APP_KEY válida en el entorno compartido.\n' >&2
    exit 1
}

git -C "$backend_repo" fetch --no-tags origin main
git -C "$frontend_repo" fetch --no-tags origin main
backend_sha=$(git -C "$backend_repo" rev-parse --verify --end-of-options "$backend_ref^{commit}")
frontend_sha=$(git -C "$frontend_repo" rev-parse --verify --end-of-options "$frontend_ref^{commit}")

release=$(mktemp -d "$root/releases/$(date -u +%Y%m%d%H%M%S)-XXXXXXXX")
build=$(mktemp -d)
linkdir=$(mktemp -d "$root/.activate-XXXXXXXX")
trap 'rm -rf -- "$build" "$linkdir"' EXIT

chmod 755 "$release"
mkdir "$release/backend"
git -C "$backend_repo" archive "$backend_sha" | tar -x -C "$release/backend"
git -C "$frontend_repo" archive "$frontend_sha" | tar -x -C "$build"

(
    cd "$build"
    npm ci --include=dev
    VITE_API_URL=/api npm run build
)
mkdir "$release/frontend"
cp -a "$build/dist/." "$release/frontend/"

(
    cd "$release/backend"
    ln -s "$shared_env" .env
    mv storage storage-template
    cp -rn storage-template/. "$root/shared/storage/"
    ln -s "$root/shared/storage" storage
    chmod 700 bootstrap/cache
    composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction
    php artisan config:cache
    php artisan migrate --force
)

printf 'backend %s\nfrontend %s\n' "$backend_sha" "$frontend_sha" > "$release/revisions"
ln -s "$release" "$linkdir/current"
mv -Tf "$linkdir/current" "$root/current"
printf 'Release activo: %s\nReinicia madu-worker y recarga PHP-FPM.\n' "$release"
