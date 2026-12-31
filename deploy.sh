#!/usr/bin/env bash
#
# Deploy the committed state of main to production .
#
#   ./deploy.sh            test, build, back up the prod DB, sync, migrate
#   ./deploy.sh --dry-run  build and show what would change on prod; touches nothing
#   ./deploy.sh --skip-tests
#
# GitHub Actions runs this after the tests pass on every push to main, see
# .github/workflows/tests.yml. Run it by hand only when that is not possible.
#
# The server is described in .env.deploy, which is never committed:
#   DEPLOY_HOST      user@host for SSH
#   DEPLOY_HOST_KEY  the server's public host key, as "ssh-ed25519 AAAA..."
#   DEPLOY_URL       address of the site, for the smoke test
#   DEPLOY_KEY       path of the private SSH key
#
# Only committed files are deployed: the script exports HEAD with
# `git archive`, adds the freshly built public/build, and rsyncs that to
# prod. Prod-only files (.env, database, storage, vendor) are never touched.

set -euo pipefail

DIR="www/kasica-prasica"
KEEP_BACKUPS=10

DRY_RUN=0
SKIP_TESTS=0
for arg in "$@"; do
    case "$arg" in
        --dry-run) DRY_RUN=1 ;;
        --skip-tests) SKIP_TESTS=1 ;;
        *) echo "Unknown option: $arg" >&2; exit 1 ;;
    esac
done

remote() { "${SSH[@]}" "$HOST" "$@"; }
step() { printf '\n\033[1;34m==> %s\033[0m\n' "$*"; }
fail() { printf '\033[1;31m%s\033[0m\n' "$*" >&2; exit 1; }

cd "$(dirname "$0")"

[ -f .env.deploy ] || fail "Missing .env.deploy. The top of deploy.sh lists what goes in it."
# shellcheck source=/dev/null
. ./.env.deploy
HOST="${DEPLOY_HOST:?}"
URL="${DEPLOY_URL:?}"
KEY="${DEPLOY_KEY:?}"

# Workflow logs are public, so keep the server out of them.
if [ -n "${GITHUB_ACTIONS:-}" ]; then
    echo "::add-mask::$HOST"
    echo "::add-mask::${HOST#*@}"
    echo "::add-mask::${URL#*://}"
fi

TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT

# Only talk to a server that presents the expected host key.
echo "${HOST#*@} ${DEPLOY_HOST_KEY:?}" > "$TMP/known_hosts"
SSH=(ssh -i "$KEY" -o IdentitiesOnly=yes -o BatchMode=yes
    -o StrictHostKeyChecking=yes -o "UserKnownHostsFile=$TMP/known_hosts")

step "Checking the working tree"
[ "$(git rev-parse --abbrev-ref HEAD)" = "main" ] || fail "Not on main."
git diff --quiet && git diff --cached --quiet || fail "Uncommitted changes. Commit or stash them first."
git fetch -q origin main
if [ -n "${GITHUB_ACTIONS:-}" ] && [ "$(git rev-parse HEAD)" != "$(git rev-parse origin/main)" ]; then
    echo "::notice::Skipped: main has a newer commit, and its own run deploys it."
    exit 0
fi
[ "$(git rev-parse HEAD)" = "$(git rev-parse origin/main)" ] || fail "HEAD differs from origin/main. Push (or pull) first."
REV="$(git rev-parse --short HEAD)"
echo "Deploying $REV: $(git log -1 --format=%s)"

LIVE="$(remote "cat $DIR/REVISION 2>/dev/null" || true)"
if [ -n "$LIVE" ]; then
    echo "Live on prod: $LIVE"
    if git cat-file -e "$LIVE^{commit}" 2>/dev/null; then
        git --no-pager log --oneline "$LIVE..HEAD"
    fi
fi

if [ "$SKIP_TESTS" -eq 0 ] && [ "$DRY_RUN" -eq 0 ]; then
    step "Running tests"
    php artisan test --parallel
fi

step "Building frontend assets"
npm run build >/dev/null

step "Exporting $REV"
EXPORT="$TMP/export"
mkdir "$EXPORT"
git archive HEAD | tar -x -C "$EXPORT"
cp -r public/build "$EXPORT/public/build"
echo "$REV" > "$EXPORT/REVISION"

RSYNC=(rsync -rlc --delete --itemize-changes -e "${SSH[*]}"
    --exclude='/.env'
    --exclude='/.env.*'
    --exclude='/.git/'
    --exclude='/.github/'
    --exclude='/.cursor/'
    --exclude='/node_modules/'
    --exclude='/vendor/'
    --exclude='/storage/'
    --exclude='/tests/'
    --exclude='/bootstrap/cache/'
    --exclude='/database/*.sqlite*'
    --exclude='/public/storage'
    --exclude='/public/hot')

if [ "$DRY_RUN" -eq 1 ]; then
    step "Dry run: changes rsync would make on prod"
    "${RSYNC[@]}" --dry-run "$EXPORT/" "$HOST:$DIR/" | grep -v '^\.d' || echo "(no file changes)"
    echo
    echo "Nothing was changed."
    exit 0
fi

step "Backing up the prod database"
STAMP="$(date +%Y%m%d-%H%M%S)"
remote "mkdir -p ~/backups \
    && sqlite3 $DIR/database/database.sqlite \".backup \$HOME/backups/db-$STAMP-before-$REV.sqlite\" \
    && ls -1t ~/backups/db-*.sqlite | tail -n +$((KEEP_BACKUPS + 1)) | xargs -r rm -- \
    && echo \"Saved ~/backups/db-$STAMP-before-$REV.sqlite\""

step "Syncing files"
"${RSYNC[@]}" "$EXPORT/" "$HOST:$DIR/" | grep -v '^\.d' || echo "(no file changes)"

step "Installing dependencies, migrating, caching"
remote "cd $DIR \
    && composer install --no-dev --optimize-autoloader --no-interaction --quiet \
    && php artisan migrate --force \
    && php artisan optimize"

step "Smoke test"
CODE="$(curl -s -o /dev/null -w '%{http_code}' "$URL/login")"
[ "$CODE" = "200" ] || fail "Login page returned HTTP $CODE. Check storage/logs/laravel.log on prod."
echo "Login page: HTTP 200"

printf '\n\033[1;32mDeployed %s.\033[0m\n' "$REV"
